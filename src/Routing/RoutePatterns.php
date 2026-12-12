<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Routing;

use InvalidArgumentException;
use LogicException;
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
    /** the framework's classes, by name: this package does not require the framework */
    public const string ROUTE = 'Turnout\Http\Routing\Route';
    public const string PATTERN = 'Turnout\Http\Routing\Pattern';

    /** the methods making a route, each by the position of its pattern */
    private const array METHODS = ['get' => 0, 'post' => 0, 'put' => 0, 'patch' => 0, 'delete' => 0, 'of' => 1];

    /** The framework's Route class, by name: a string, as it may not be installed. */
    public static function route(): string
    {
        return self::ROUTE;
    }

    /** Whether the framework is installed: without it, routes are left as they are. */
    public static function framework(): bool
    {
        return self::installed(self::PATTERN);
    }

    /**
     * The parameters a pattern names, read by the framework's own parser (`Pattern::of()`), so
     * the two never disagree.
     *
     * @return array<string, 'string'|'int'>
     * @throws InvalidArgumentException when it is not a pattern, saying why (the framework's reason)
     */
    public static function parameters(string $pattern): array
    {
        return self::parse(self::PATTERN, $pattern);
    }

    /** @param string $class a class by name, which may not be installed: a parameter, so PHPStan reads this the same either way */
    private static function installed(string $class): bool
    {
        return class_exists($class);
    }

    /**
     * @param string $parser the framework's Pattern class, by name: PHPStan reads this package the
     *                       same with the framework installed or not
     * @return array<string, 'string'|'int'>
     * @throws InvalidArgumentException when it is not a pattern
     */
    private static function parse(string $parser, string $pattern): array
    {
        if (!class_exists($parser) || !method_exists($parser, 'of')) {
            throw new LogicException('The framework is not installed: check framework() first');
        }
        $parsed = $parser::of($pattern);
        if (!is_object($parsed) || !method_exists($parsed, 'parameters')) {
            throw new LogicException("The framework's Pattern::of() gave no pattern");
        }
        /** @var array<string, 'string'|'int'> $parameters the framework's Pattern::parameters() */
        $parameters = $parsed->parameters();

        return $parameters;
    }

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
