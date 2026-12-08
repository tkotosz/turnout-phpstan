<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\ClassNames;

use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Type;

/** A pipeline call given classes by name, typed as the same call given their objects (see ClassNameCalls). */
final readonly class ClassNameTypes implements ExpressionTypeResolverExtension
{
    public function __construct(private ClassNameCalls $calls)
    {
    }

    public function getType(Expr $expr, Scope $scope): ?Type
    {
        $call = $this->calls->of($expr, $scope);

        return $call === null ? null : $scope->getType($call);
    }
}
