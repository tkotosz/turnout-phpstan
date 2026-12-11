<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\Runs;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;

final class Visitor {}
final class Greeting {}
final class InvalidName implements DomainError {}
final class Settings {}

#[NoThrow]
final class Greet { public function __invoke(Visitor $v): Greeting|InvalidName { return spl_object_id($v) > 0 ? new Greeting() : new InvalidName(); } }

/** A use case: makes a pipeline. */
final class Visit
{
    /** @return Pipeline<Visitor, Greeting, InvalidName> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Visitor::class)->pipe(Greet::class);
    }
}

function runs(Pipelines $pipelines): void
{
    // the input is not what the pipeline the class makes takes
    // error: turnout.className: run(): Visit (named by class) takes Turnout\PHPStan\Extension\Tests\Runs\Visitor, Turnout\PHPStan\Extension\Tests\Runs\Greeting given.
    $pipelines->run(Visit::class, new Greeting());

    // a step where a pipeline goes
    // error: turnout.className: run(): Greet (named by class) makes no pipeline: its __invoke() must take nothing and return one.
    $pipelines->run(Greet::class, new Visitor());

    // a class with no __invoke()
    // error: turnout.className: resolve(): Settings (named by class) has no __invoke(): it is no step, and makes no pipeline.
    $pipelines->resolve(Settings::class);

    // a pipeline built by hand, given the wrong input: PHPStan's own check (it infers the pipeline's
    // type from the input too, so it says the pipeline does not fit)
    // error: argument.type: Parameter #1 $pipeline of method Turnout\Pipelines::run() expects class-string|Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Runs\Greeting
    $pipelines->run(Pipeline::for(Visitor::class)->pipe(Greet::class), new Greeting());
}
