<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Parts;

use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ConditionalTypeForParameter;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\TypeUtils;
use Turnout\PHPStan\Extension\ClassNames\ClassNameCalls;

/**
 * `Pipeline::all()` and `Pipeline::validateAll()` typed with their parts as they are. The
 * library's PHPDoc says what they give from the parts (`TParts`); PHPStan, inferring `TParts`
 * from the call, widens the types inside it, as it does for a type argument of a generic class
 * (a part giving a `non-empty-string` would give a `string`). Here `TParts` is the parts' type
 * itself, put into the same PHPDoc: the library's types, without the widening. A call whose parts
 * are not pipelines by name is left to PHPStan (which reports it).
 */
final readonly class PartsReturnType implements DynamicStaticMethodReturnTypeExtension
{
    /** the constructs taking parts by name */
    private const array METHODS = ['all', 'validateAll'];

    public function getClass(): string
    {
        /** @var class-string $pipeline the library's Pipeline, installed with this extension */
        $pipeline = ClassNameCalls::PIPELINE;

        return $pipeline;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return in_array($methodReflection->getName(), self::METHODS, true);
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope,
    ): ?Type {
        $argument = $methodCall->getArgs()[0] ?? null;
        $variant = $methodReflection->getVariants()[0] ?? null;
        $template = $variant?->getTemplateTypeMap()->getType('TParts');
        if ($argument === null || $variant === null || !$template instanceof TemplateType) {
            return null;
        }
        $parts = $scope->getType($argument->value);
        if (!$parts->isConstantArray()->yes() || !$template->getBound()->isSuperTypeOf($parts)->yes()) {
            return null;
        }
        $into = self::into($methodCall, $scope);
        if ($into === false) {
            return null;
        }
        // the PHPDoc's TParts replaced by the parts' type; `($into is null ? … : …)` settled by the
        // call (the values by name, or the class named, TInto); then the types worked out
        $returned = TypeTraverser::map(
            $variant->getReturnType(),
            static function (Type $type, callable $traverse) use ($template, $parts, $into): Type {
                if ($type instanceof ConditionalTypeForParameter && $type->getParameterName() === '$into') {
                    return $traverse($into === null ? $type->getIf() : $type->getElse());
                }
                if ($type instanceof TemplateType && $type->getName() === $template->getName()) {
                    return $parts;
                }
                if ($type instanceof TemplateType && $type->getName() === 'TInto' && $into !== null) {
                    return $into;
                }

                return $traverse($type);
            },
        );

        return TypeUtils::resolveLateResolvableTypes($returned);
    }

    /**
     * The class the values are made into: null when `into` is not given (or given null), its
     * object type when it is a class named as written; false when it can't be read here.
     */
    private static function into(StaticCall $call, Scope $scope): Type|false|null
    {
        $argument = null;
        foreach ($call->getArgs() as $position => $arg) {
            if ($arg->name?->toString() === 'into' || ($arg->name === null && $position === 1)) {
                $argument = $arg;
            }
        }
        if ($argument === null) {
            return null;
        }
        $type = $scope->getType($argument->value);
        if ($type->isNull()->yes()) {
            return null;
        }
        $classes = $type->getConstantStrings();
        if (count($classes) !== 1) {
            return false;
        }

        return new ObjectType($classes[0]->getValue());
    }
}
