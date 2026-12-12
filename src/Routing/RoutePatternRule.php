<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Routing;

use InvalidArgumentException;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\VerbosityLevel;

/**
 * A route made with a constant pattern that is not one (`Route::get('/files/{name}.json')`) is
 * reported where it is written, with the reason the framework gives: it would throw when the
 * route is made.
 *
 * @implements Rule<StaticCall>
 */
final class RoutePatternRule implements Rule
{
    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (
            !$node->class instanceof Name
            || $scope->resolveName($node->class) !== RoutePatterns::ROUTE
            || !RoutePatterns::framework()
        ) {
            return [];
        }
        $errors = [];
        foreach (RoutePatterns::of($node, $scope) ?? [] as $pattern) {
            try {
                RoutePatterns::parameters($pattern->getValue());
            } catch (InvalidArgumentException $wrong) {
                $errors[] = RuleErrorBuilder::message(
                    'Route pattern ' . $pattern->describe(VerbosityLevel::precise())
                    . " is not one: {$wrong->getMessage()}.",
                )
                    ->identifier('turnout.routePattern')
                    ->build();
            }
        }

        return $errors;
    }
}
