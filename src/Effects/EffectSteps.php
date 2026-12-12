<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Effects;

use Generator;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Steps marked #[Effects] (the library's `Turnout\Pipeline\Effects`): a callable given to
 * `pipe()`, `tee()` or `pipeError()` whose `__invoke()` (or closure) carries the attribute, and
 * whether it declares a generator yielding effects. The library's PHPDoc types such a generator as
 * what it returns; EffectsRule checks the mark and the type agree, so the run (which goes by the
 * mark) and PHPStan (which goes by the type) see the same step.
 */
final readonly class EffectSteps
{
    public const string EFFECTS = 'Turnout\Pipeline\Effects';

    public const string EFFECT = 'Turnout\Pipeline\Effect';

    public function __construct(private ReflectionProvider $reflection)
    {
    }

    /**
     * Whether what is given as a step is marked: a closure by its own attributes; anything else
     * (an object, or a class named) by its class's `__invoke()`.
     */
    public function marked(Expr $given, Type $type, Scope $scope): bool
    {
        if ($given instanceof Expr\Closure || $given instanceof Expr\ArrowFunction) {
            foreach ($given->attrGroups as $group) {
                foreach ($group->attrs as $attribute) {
                    if ($scope->resolveName($attribute->name) === self::EFFECTS) {
                        return true;
                    }
                }
            }

            return false;
        }
        $classes = $type->getObjectClassNames();
        if (count($classes) !== 1 || !$this->reflection->hasClass($classes[0])) {
            return false;
        }
        $class = $this->reflection->getClass($classes[0]);
        if (!$class->hasNativeMethod('__invoke')) {
            return false;
        }

        return $class->getNativeReflection()->getMethod('__invoke')->getAttributes(self::EFFECTS) !== [];
    }

    /** Whether it declares a generator yielding effects (and only effects). */
    public function yieldsEffects(Type $callable, Scope $scope): bool
    {
        $return = $this->declared($callable, $scope);
        if ($return === null || !(new ObjectType(Generator::class))->isSuperTypeOf($return)->yes()) {
            return false;
        }
        $yields = $return->getTemplateType(Generator::class, 'TValue');

        return !$yields instanceof NeverType && (new ObjectType(self::EFFECT))->isSuperTypeOf($yields)->yes();
    }

    private function declared(Type $callable, Scope $scope): ?Type
    {
        if (!$callable->isCallable()->yes()) {
            return null;
        }
        $acceptor = $callable->getCallableParametersAcceptors($scope)[0] ?? null;

        return $acceptor?->getReturnType();
    }
}
