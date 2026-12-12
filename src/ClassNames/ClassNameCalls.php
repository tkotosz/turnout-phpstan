<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\ClassNames;

use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Expr\TypeExpr;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * A pipeline call given classes by name, as the same call given their objects:
 * `->pipe(SaveUser::class)` is `->pipe(<a SaveUser>)`, and a class that makes a pipeline (its
 * `__invoke()` takes nothing and returns one) stands for that pipeline. The call as rewritten is
 * typed and checked by the library's own PHPDoc, so nothing of its typing is copied here. Each
 * argument rewritten keeps the class it names (`CLASS_NAMED`); a class that does not exist is
 * `mixed` (PHPStan reports it). A call given no class name is not rewritten (so a call as
 * rewritten is never rewritten again).
 *
 * For the framework (tkotosz/turnout, named as a string: the extension installs without it): the
 * pipeline `Pipelines::resolve()` and `run()` take as their first argument may be named by class
 * too, as where a pipeline names it: `$pipelines->run(SignUp::class, $newUser)`.
 */
final readonly class ClassNameCalls
{
    /** The attribute on a rewritten argument naming its class. */
    public const string CLASS_NAMED = 'turnoutClassNamed';

    /** The attribute on a rewritten argument naming a class that does not exist. */
    public const string NO_CLASS = 'turnoutNoClass';

    public const string PIPELINE = 'Turnout\Pipeline\Pipeline';

    /** The framework's service resolving and running pipelines. */
    public const string PIPELINES = 'Turnout\Pipelines';

    /** Its methods taking a pipeline first. */
    private const array RUNS = ['resolve', 'run'];

    /** Pipeline's methods taking a step, an action or a handler. */
    private const array STEPS = ['pipe', 'tee', 'pipeError'];

    /** Pipeline's constructs, taking pipelines (or parts by name). */
    private const array CONSTRUCTS = ['choose', 'each', 'validateEach', 'all', 'validateAll', 'answering'];

    /** the constructs whose values may be made into a class (`into`), which names no step */
    private const array INTO = ['all', 'validateAll'];

    public function __construct(private ReflectionProvider $reflection)
    {
    }

    /** The call it stands for; null for a call that is not a pipeline's, or names no class. */
    public function of(Expr $expr, Scope $scope): Expr\MethodCall|Expr\StaticCall|null
    {
        if (
            !$expr instanceof Expr\MethodCall && !$expr instanceof Expr\StaticCall
            || !$expr->name instanceof Identifier
            || $expr->isFirstClassCallable()
        ) {
            return null;
        }
        $method = $expr->name->toString();
        if ($expr instanceof Expr\MethodCall && $this->isRun($expr, $scope)) {
            $args = array_values($expr->getArgs());
            if ($args === []) {
                return null;
            }
            $first = $this->arg($args[0], $scope);

            return $first === $args[0]
                ? null
                : new Expr\MethodCall(
                    new TypeExpr($scope->getType($expr->var)),
                    $expr->name,
                    [$first, ...array_slice($args, 1)],
                    $expr->getAttributes(),
                );
        }
        if ($expr instanceof Expr\MethodCall) {
            $on = $scope->getType($expr->var);
            if (!in_array($method, self::STEPS, true) || !(new ObjectType(self::PIPELINE))->isSuperTypeOf($on)->yes()) {
                return null;
            }
            $args = $this->args($expr->getArgs(), $scope);

            return $args === null
                ? null
                : new Expr\MethodCall(new TypeExpr($on), $expr->name, $args, $expr->getAttributes());
        }
        if (
            !in_array($method, self::CONSTRUCTS, true)
            || !$expr->class instanceof Name
            || $scope->resolveName($expr->class) !== self::PIPELINE
        ) {
            return null;
        }
        $args = $this->args($expr->getArgs(), $scope, kept: in_array($method, self::INTO, true) ? 'into' : null);

        return $args === null ? null : new Expr\StaticCall($expr->class, $expr->name, $args, $expr->getAttributes());
    }

    /** Whether the call is the framework's `Pipelines::resolve()` or `run()`. */
    public function isRun(Expr\MethodCall $call, Scope $scope): bool
    {
        return $call->name instanceof Identifier
            && in_array($call->name->toString(), self::RUNS, true)
            && (new ObjectType(self::PIPELINES))->isSuperTypeOf($scope->getType($call->var))->yes();
    }

    /**
     * @param array<Arg> $args
     * @param string|null $kept the parameter left as written: `into`, the class the values are made
     *     into (the second argument, or named), which is no step
     * @return list<Arg>|null null when none names a class
     */
    private function args(array $args, Scope $scope, ?string $kept = null): ?array
    {
        $rewritten = array_map(
            fn (Arg $arg, int $position): Arg => $kept !== null
                && ($arg->name?->toString() === $kept || ($arg->name === null && $position === 1))
                ? $arg
                : $this->arg($arg, $scope),
            array_values($args),
            array_keys(array_values($args)),
        );

        return $rewritten === array_values($args) ? null : $rewritten;
    }

    /** The argument, rewritten when it names a class (or is an array of parts, some named by class). */
    private function arg(Arg $arg, Scope $scope): Arg
    {
        $value = $this->value($arg->value, $scope);

        return $value === $arg->value
            ? $arg
            : new Arg($value, $arg->byRef, $arg->unpack, $arg->getAttributes(), $arg->name);
    }

    private function value(Expr $value, Scope $scope): Expr
    {
        if ($value instanceof Expr\Array_) {
            $items = [];
            foreach ($value->items as $item) {
                $itemValue = $this->value($item->value, $scope);
                $items[] = $itemValue === $item->value
                    ? $item
                    : new ArrayItem($itemValue, $item->key, $item->byRef, $item->getAttributes(), $item->unpack);
            }

            return $items === $value->items ? $value : new Expr\Array_($items, $value->getAttributes());
        }
        if (
            $value instanceof Expr\ClassConstFetch
            && $value->name instanceof Identifier
            && $value->name->toLowerString() === 'class'
            && $value->class instanceof Name
            && !$this->reflection->hasClass($scope->resolveName($value->class))
        ) {
            // a class that does not exist: PHPStan reports it; nothing else is said of the call
            $missing = new TypeExpr(new MixedType());
            $missing->setAttribute(self::NO_CLASS, true);

            return $missing;
        }
        $strings = $scope->getType($value)->getConstantStrings();
        if (count($strings) !== 1 || !$this->reflection->hasClass($strings[0]->getValue())) {
            return $value;
        }
        $class = $this->reflection->getClass($strings[0]->getValue())->getName();
        $object = new ObjectType($class);
        $named = new TypeExpr($this->made($object, $scope) ?? $object);
        $named->setAttribute(self::CLASS_NAMED, $class);

        return $named;
    }

    /** The pipeline a class makes: its `__invoke()` takes nothing and returns one; null for any other class. */
    private function made(ObjectType $class, Scope $scope): ?Type
    {
        if (!$class->hasMethod('__invoke')->yes()) {
            return null;
        }
        foreach ($class->getMethod('__invoke', $scope)->getVariants() as $variant) {
            if (
                $variant->getParameters() === []
                && (new ObjectType(self::PIPELINE))->isSuperTypeOf($variant->getReturnType())->yes()
            ) {
                return $variant->getReturnType();
            }
        }

        return null;
    }
}
