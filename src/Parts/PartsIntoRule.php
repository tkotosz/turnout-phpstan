<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Parts;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\VerbosityLevel;
use Turnout\PHPStan\Extension\ClassNames\ClassNameCalls;

/**
 * `all([...], into: Profile::class)` and `validateAll(...)`: the parts checked against the class's
 * constructor where it is written, as a call to it would be. A part named like no parameter, a
 * parameter no part gives (and with no default), a part's value the parameter does not take: each
 * reported, naming the part.
 *
 * @implements Rule<StaticCall>
 */
final readonly class PartsIntoRule implements Rule
{
    /** the constructs whose values may be made into a class */
    private const array METHODS = ['all', 'validateAll'];

    public function __construct(private ReflectionProvider $reflection)
    {
    }

    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (
            !$node->name instanceof Identifier
            || !in_array($method = $node->name->toString(), self::METHODS, true)
            || !$node->class instanceof Name
            || $scope->resolveName($node->class) !== ClassNameCalls::PIPELINE
        ) {
            return [];
        }
        [$parts, $into] = self::arguments($node);
        if ($parts === null || $into === null) {
            return [];
        }
        $classes = $scope->getType($into->value)->getConstantStrings();
        if (count($classes) !== 1 || !$this->reflection->hasClass($classes[0]->getValue())) {
            return [];
        }
        $class = $this->reflection->getClass($classes[0]->getValue());
        $made = $scope->getType(new StaticCall($node->class, $node->name, [$parts]));
        $values = $made->getTemplateType(ClassNameCalls::PIPELINE, 'TOut');
        if (
            !$values->isConstantArray()->yes()
            || count($values->getConstantArrays()) !== 1
            || !$class->hasConstructor()
        ) {
            return [];
        }
        $shape = $values->getConstantArrays()[0];
        $parameters = [];
        foreach ($class->getConstructor()->getOnlyVariant()->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }
        $name = $class->getDisplayName();
        $errors = [];
        foreach ($shape->getKeyTypes() as $index => $key) {
            $part = (string) $key->getValue();
            $value = $shape->getValueTypes()[$index];
            $parameter = $parameters[$part] ?? null;
            if ($parameter === null) {
                $errors[] = self::error(
                    "$method(into: $name): the part '$part' is named like no parameter of its constructor.",
                );
            } elseif (!$parameter->getType()->accepts($value, $scope->isDeclareStrictTypes())->yes()) {
                $errors[] = self::error(sprintf(
                    "%s(into: %s): the part '%s' gives %s, the parameter \$%s takes %s.",
                    $method,
                    $name,
                    $part,
                    $value->describe(VerbosityLevel::typeOnly()),
                    $part,
                    $parameter->getType()->describe(VerbosityLevel::typeOnly()),
                ));
            }
            unset($parameters[$part]);
        }
        foreach ($parameters as $left => $parameter) {
            if (!$parameter->isOptional()) {
                $errors[] = self::error("$method(into: $name): no part gives the parameter \$$left.");
            }
        }

        return $errors;
    }

    /** @return array{?Arg, ?Arg} the parts, and the class they are made into, as given */
    private static function arguments(StaticCall $call): array
    {
        $parts = null;
        $into = null;
        foreach (array_values($call->getArgs()) as $position => $arg) {
            $named = $arg->name?->toString();
            if ($named === 'parts' || ($named === null && $position === 0)) {
                $parts = $arg;
            } elseif ($named === 'into' || ($named === null && $position === 1)) {
                $into = $arg;
            }
        }

        return [$parts, $into];
    }

    private static function error(string $message): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier('turnout.into')->build();
    }
}
