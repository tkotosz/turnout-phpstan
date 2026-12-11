<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\ClassNames;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ClassStringType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;

/**
 * A class named in a pipeline call, checked as its object would be (see ClassNameCalls): a step
 * must take what the pipeline gives, a handler the errors it names; where a pipeline goes, the
 * class must make one. Reported as `turnout.className`.
 *
 * @implements Rule<Expr\CallLike>
 */
final readonly class ClassNameRule implements Rule
{
    private const array PARTS = ['all', 'validateAll'];

    public function __construct(private ClassNameCalls $calls)
    {
    }

    public function getNodeType(): string
    {
        return Expr\CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $call = $this->calls->of($node, $scope);
        if ($call === null || !$call->name instanceof Node\Identifier) {
            return [];
        }
        $method = $call->name->toString();
        $on = $call instanceof Expr\MethodCall ? $scope->getType($call->var) : new ObjectType(ClassNameCalls::PIPELINE);
        $variants = $on->getMethod($method, $scope)->getVariants();
        $acceptor = ParametersAcceptorSelector::selectFromArgs($scope, $call->getArgs(), $variants);
        $parameters = $acceptor->getParameters();
        $original = array_values($node->getArgs());
        $run = $call instanceof Expr\MethodCall && $this->calls->isRun($call, $scope);
        if ($run && $method === 'run') {
            // the input first: given the wrong one, PHPStan infers the pipeline's type from it too
            $input = $this->input($call, $scope);
            if ($input !== []) {
                return $input;
            }
        }
        $errors = [];
        foreach ($call->getArgs() as $position => $arg) {
            if ($arg->value === ($original[$position]->value ?? null)) {
                continue; // named no class: PHPStan checks it as written
            }
            if (in_array($method, self::PARTS, true) && $arg->value instanceof Expr\Array_) {
                array_push($errors, ...$this->parts($method, $arg->value, $scope));
                continue;
            }
            $parameter = self::parameter($parameters, $arg, $position, $acceptor->isVariadic());
            $class = $arg->value->getAttribute(ClassNameCalls::CLASS_NAMED);
            $given = $scope->getType($arg->value);
            if (
                !is_string($class)
                || $parameter === null
                || $parameter->getType()->accepts($given, $scope->isDeclareStrictTypes())->yes()
            ) {
                continue;
            }
            $construct = $call instanceof Expr\StaticCall || $run; // where a pipeline goes
            $errors[] = $this->error($method, $class, $given, $parameter->getType(), $construct);
        }
        return $errors;
    }

    /**
     * `Pipelines::run()`'s input, checked against what the pipeline named by class takes (its
     * `TIn`; PHPStan can't: it reads the class name, not the pipeline the class makes).
     *
     * @return list<IdentifierRuleError>
     */
    private function input(Expr\MethodCall $call, Scope $scope): array
    {
        $args = array_values($call->getArgs());
        $named = $args[0]->value ?? null;
        $class = $named?->getAttribute(ClassNameCalls::CLASS_NAMED);
        $input = $args[1] ?? null;
        if ($named === null || !is_string($class) || $input === null) {
            return [];
        }
        $expected = $scope->getType($named)->getTemplateType(ClassNameCalls::PIPELINE, 'TIn');
        $given = $scope->getType($input->value);
        if ($expected instanceof ErrorType) {
            return []; // no pipeline: reported as such
        }
        if ($expected->accepts($given, $scope->isDeclareStrictTypes())->yes()) {
            return [];
        }
        $level = VerbosityLevel::getRecommendedLevelByType($expected, $given);

        return [
            RuleErrorBuilder::message(sprintf(
                'run(): %s (named by class) takes %s, %s given.',
                self::short($class),
                $expected->describe($level),
                $given->describe($level),
            ))->identifier('turnout.className')->build(),
        ];
    }

    /** @return list<IdentifierRuleError> each part that is no pipeline */
    private function parts(string $method, Expr\Array_ $parts, Scope $scope): array
    {
        $pipeline = new ObjectType(ClassNameCalls::PIPELINE);
        $errors = [];
        foreach ($parts->items as $item) {
            $given = $scope->getType($item->value);
            $class = $item->value->getAttribute(ClassNameCalls::CLASS_NAMED);
            if (
                $pipeline->isSuperTypeOf($given)->yes()
                || $item->value->getAttribute(ClassNameCalls::NO_CLASS) === true
            ) {
                continue; // a pipeline; or a class that does not exist, which PHPStan reports
            }
            $part = $item->key === null
                ? 'a part'
                : 'the part ' . $scope->getType($item->key)->describe(VerbosityLevel::value());
            $errors[] = RuleErrorBuilder::message(
                is_string($class)
                    ? sprintf(
                        '%s(): %s, %s named by class, makes no pipeline: '
                        . 'its __invoke() must take nothing and return one.',
                        $method,
                        $part,
                        self::short($class),
                    )
                    : sprintf(
                        '%s(): %s is no pipeline: %s given.',
                        $method,
                        $part,
                        $given->describe(VerbosityLevel::typeOnly()),
                    ),
            )
                ->identifier('turnout.className')
                ->line($item->getStartLine())
                ->build();
        }

        return $errors;
    }

    /**
     * The parameter an argument is given for: by its name, or by its position (the last one, a
     * variadic one, for those after it).
     *
     * @param list<ParameterReflection> $parameters
     */
    private static function parameter(
        array $parameters,
        Node\Arg $arg,
        int $position,
        bool $variadic,
    ): ?ParameterReflection {
        if ($arg->name !== null) {
            foreach ($parameters as $parameter) {
                if ($parameter->getName() === $arg->name->toString()) {
                    return $parameter;
                }
            }

            return null;
        }

        return $parameters[$position]
            ?? ($variadic && $parameters !== [] ? $parameters[array_key_last($parameters)] : null);
    }

    private function error(
        string $method,
        string $class,
        Type $given,
        Type $expected,
        bool $construct,
    ): IdentifierRuleError {
        // the class name the library's PHPDoc also takes is not what is checked here: its object is
        $expected = TypeCombinator::remove($expected, new ClassStringType());
        $named = self::short($class) . ' (named by class)';
        if (!$given->hasMethod('__invoke')->yes()) {
            $message = sprintf(
                '%s(): %s has no __invoke(): %s.',
                $method,
                $named,
                // answering() takes what makes the answers, and a pipeline
                $method === 'answering'
                    ? 'it makes no answers, and no pipeline'
                    : 'it is no step, and makes no pipeline',
            );
        } elseif ($construct && !(new ObjectType(ClassNameCalls::PIPELINE))->isSuperTypeOf($given)->yes()) {
            $message = sprintf(
                '%s(): %s makes no pipeline: its __invoke() must take nothing and return one.',
                $method,
                $named,
            );
        } else {
            $level = VerbosityLevel::getRecommendedLevelByType($expected, $given);
            $message = sprintf(
                '%s(): %s does not fit: it expects %s, %s given.',
                $method,
                $named,
                $expected->describe($level),
                $given->describe($level),
            );
        }

        return RuleErrorBuilder::message($message)->identifier('turnout.className')->build();
    }

    private static function short(string $class): string
    {
        $at = strrpos($class, '\\');

        return $at === false ? $class : substr($class, $at + 1);
    }
}
