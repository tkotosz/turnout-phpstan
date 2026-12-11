<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Effects;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use Turnout\PHPStan\Extension\ClassNames\ClassNameCalls;

/**
 * A step, an action or a handler given to `pipe()`, `tee()` or `pipeError()` whose mark and type
 * disagree (`turnout.effects`):
 *
 * - marked #[Effects], but declaring no generator yielding effects: the run would fail on it;
 * - declaring a generator yielding effects, but not marked: its generator would be a value and
 *   never run (no question asked, nothing done).
 *
 * @implements Rule<Expr\MethodCall>
 */
final readonly class EffectsRule implements Rule
{
    private const array STEPS = ['pipe', 'tee', 'pipeError'];

    public function __construct(private EffectSteps $steps, private ReflectionProvider $reflection)
    {
    }

    public function getNodeType(): string
    {
        return Expr\MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (
            !$node->name instanceof Identifier || !in_array($method = $node->name->toString(), self::STEPS, true)
            || !(new ObjectType(ClassNameCalls::PIPELINE))->isSuperTypeOf($scope->getType($node->var))->yes()
        ) {
            return [];
        }
        $given = $node->getArgs()[0]->value ?? null;
        if ($given === null) {
            return [];
        }
        [$type, $what] = $this->step($given, $scope);
        if ($type === null) {
            return [];
        }
        $marked = $this->steps->marked($given, $type, $scope);
        $yields = $this->steps->yieldsEffects($type, $scope);
        if ($marked && !$yields) {
            return [
                RuleErrorBuilder::message(sprintf(
                    '%s(): %s is marked #[Effects] but declares no generator yielding effects: '
                    . 'declare @return \Generator<int, TheEffects, mixed, WhatItGives>.',
                    $method,
                    $what,
                ))
                    ->identifier('turnout.effects')
                    ->build(),
            ];
        }
        if (!$marked && $yields) {
            return [
                RuleErrorBuilder::message(sprintf(
                    '%s(): %s yields effects but is not marked #[Effects]: '
                    . 'its generator would be a value and never run.',
                    $method,
                    $what,
                ))
                    ->identifier('turnout.effects')
                    ->tip('Mark its __invoke() (or the closure) #[Effects].')
                    ->build(),
            ];
        }

        return [];
    }

    /**
     * What is given, as a callable type, and how to name it: a class named (its object), an
     * object, or a closure.
     *
     * @return array{?Type, string}
     */
    private function step(Expr $given, Scope $scope): array
    {
        $type = $scope->getType($given);
        $strings = $type->getConstantStrings();
        if (count($strings) === 1 && $this->reflection->hasClass($strings[0]->getValue())) {
            $class = $this->reflection->getClass($strings[0]->getValue());

            return [new ObjectType($class->getName()), self::short($class->getName()) . ' (named by class)'];
        }
        if ($given instanceof Expr\Closure || $given instanceof Expr\ArrowFunction) {
            return [$type, 'the closure'];
        }
        $classes = $type->getObjectClassNames();

        return count($classes) === 1 ? [$type, self::short($classes[0])] : [null, ''];
    }

    private static function short(string $class): string
    {
        $at = strrpos($class, '\\');

        return $at === false ? $class : substr($class, $at + 1);
    }
}
