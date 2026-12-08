<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Routing;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantStringType;

/**
 * @internal The calls making a route (`Route::get('/users/{name}')`, `Route::of('OPTIONS', '/')`),
 * and the constant patterns they are given, for the return type and the rule alike.
 */
final class RoutePatterns
{
    public const string ROUTE = 'Turnout\Http\Routing\Route';
    public const string PATTERN = 'Turnout\Http\Routing\Pattern';

    /** the methods making a route, each by the position of its pattern */
    private const array METHODS = ['get' => 0, 'post' => 0, 'put' => 0, 'patch' => 0, 'delete' => 0, 'of' => 1];

    public static function makesARoute(string $method): bool
    {
        return isset(self::METHODS[strtolower($method)]);
    }

    /**
     * The patterns a call is given: each constant string it may be; null when it is not known
     * (not a constant, or not the call making a route).
     *
     * @return list<ConstantStringType>|null
     */
    public static function of(StaticCall $call, Scope $scope): ?array
    {
        if (!$call->name instanceof Identifier || !self::makesARoute($call->name->name)) {
            return null;
        }
        $position = self::METHODS[strtolower($call->name->name)];
        $argument = self::argument($call, $position);
        if ($argument === null) {
            return null;
        }
        $patterns = $scope->getType($argument->value)->getConstantStrings();

        return $patterns === [] ? null : $patterns;
    }

    private static function argument(StaticCall $call, int $position): ?Arg
    {
        foreach ($call->getArgs() as $index => $argument) {
            if ($argument->name !== null ? $argument->name->name === 'pattern' : $index === $position) {
                return $argument;
            }
        }

        return null;
    }
}
