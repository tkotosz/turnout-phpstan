<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Routing;

use InvalidArgumentException;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * A route's parameters typed from its pattern: `Route::get('/users/{name}/orders/{id:int}')` is a
 * `Route<array{name: non-empty-string, id: int}>`. The pattern is read by the framework's own
 * parser (`Pattern`), so the two never disagree. A pattern that is not a constant keeps the
 * declared `Route<array<string, string|int>>`; one that is not a pattern too (reported by
 * `RoutePatternRule`).
 */
final class RouteReturnType implements DynamicStaticMethodReturnTypeExtension
{
    public function getClass(): string
    {
        /** @var class-string $route the framework's Route, which may not be installed (then the extension is never asked) */
        $route = RoutePatterns::route();

        return $route;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return RoutePatterns::makesARoute($methodReflection->getName());
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope,
    ): ?Type {
        $patterns = RoutePatterns::of($methodCall, $scope);
        if ($patterns === null || !RoutePatterns::framework()) {
            return null;
        }
        $routes = [];
        foreach ($patterns as $pattern) {
            $parameters = self::parameters($pattern);
            if ($parameters === null) {
                return null;
            }
            $routes[] = new GenericObjectType(RoutePatterns::ROUTE, [$parameters]);
        }

        return TypeCombinator::union(...$routes);
    }

    /** The parameters' shape; null for a pattern that is not one. */
    private static function parameters(ConstantStringType $pattern): ?Type
    {
        try {
            $named = RoutePatterns::parameters($pattern->getValue());
        } catch (InvalidArgumentException) {
            return null;
        }
        $shape = ConstantArrayTypeBuilder::createEmpty();
        foreach ($named as $name => $type) {
            $shape->setOffsetValueType(
                new ConstantStringType($name),
                $type === 'int'
                    ? new IntegerType()
                    : new IntersectionType([new StringType(), new AccessoryNonEmptyStringType()]),
            );
        }

        return $shape->getArray();
    }
}
