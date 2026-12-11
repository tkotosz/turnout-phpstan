<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\ClassNames;

use PhpParser\Node;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;

/**
 * PHPStan's own errors on a pipeline call given classes by name, which only say it cannot read a
 * class name as its object: it cannot infer the call's template types from it
 * (`argument.templateType`), and for `all()` and `validateAll()`, whose parts must be pipelines, it
 * finds a class name where a pipeline goes (`argument.type`). ClassNameTypes types such a call and
 * ClassNameRule checks it as the call given the objects, so those errors are dropped there, and
 * nowhere else.
 */
final readonly class ClassNameErrors implements IgnoreErrorExtension
{
    private const array PARTS = ['all', 'validateAll'];

    public function __construct(private ClassNameCalls $calls)
    {
    }

    public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
    {
        $identifier = $error->getIdentifier();
        if ($identifier !== 'argument.templateType' && $identifier !== 'argument.type' || !$node instanceof Node\Expr) {
            return false;
        }
        $call = $this->calls->of($node, $scope);
        if ($call === null) {
            return false;
        }

        return $identifier === 'argument.templateType'
            || (
                $call instanceof Node\Expr\StaticCall
                && $call->name instanceof Node\Identifier
                && in_array($call->name->toString(), self::PARTS, true)
            );
    }
}
