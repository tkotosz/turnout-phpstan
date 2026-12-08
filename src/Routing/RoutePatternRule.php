<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Routing;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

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
        if (!$node->class instanceof Name || $scope->resolveName($node->class) !== RoutePatterns::ROUTE || !class_exists(RoutePatterns::PATTERN)) {
            return [];
        }
        $errors = [];
        foreach (RoutePatterns::of($node, $scope) ?? [] as $pattern) {
            try {
                call_user_func([RoutePatterns::PATTERN, 'of'], $pattern->getValue());
            } catch (\InvalidArgumentException $wrong) {
                $errors[] = RuleErrorBuilder::message("Route pattern {$pattern->describe(\PHPStan\Type\VerbosityLevel::precise())} is not one: {$wrong->getMessage()}.")
                    ->identifier('turnout.routePattern')
                    ->build();
            }
        }

        return $errors;
    }
}
