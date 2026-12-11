<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\ClassNames;

use Turnout\Pipeline\DomainError;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\Pipeline;

final class Request {}
final class Response { #[NoThrow] public function __construct() {} }
final class Unreadable implements DomainError {}
final class Settings {}

#[NoThrow]
final class Parse { public function __invoke(Request $r): int|Unreadable { return spl_object_id($r) > 0 ? 1 : new Unreadable(); } }
#[NoThrow]
final class Double { public function __invoke(int $n): int { return $n * 2; } }
#[NoThrow]
final class Answer { public function __invoke(Request $r): Response { return new Response(); } }
#[NoThrow]
final class AnswerUnreadable { public function __invoke(Unreadable $e): Response { return new Response(); } }
#[NoThrow]
final class RequestAnswers { /** @return list<\Turnout\Pipeline\Answer<*>> */ public function __invoke(Request $r): array { return []; } }
#[NoThrow]
final class NumberAnswers { /** @return list<\Turnout\Pipeline\Answer<*>> */ public function __invoke(int $n): array { return []; } }

/** Makes a pipeline. */
final class Health
{
    /** @return Pipeline<Request, Response, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Request::class)->pipe(Answer::class);
    }
}

// each as an object would be: a step taking something else than what the pipeline gives
// error: turnout.className: pipe(): Double (named by class) does not fit: it expects callable(Turnout\PHPStan\Extension\Tests\ClassNames\Request): int
Pipeline::for(Request::class)->pipe(Double::class);

// error: turnout.className: pipe(): Answer (named by class) does not fit: it expects callable(int): Turnout\PHPStan\Extension\Tests\ClassNames\Response
Pipeline::for(Request::class)->pipe(Parse::class)->pipe(Answer::class);

// error: turnout.className: tee(): Double (named by class) does not fit
Pipeline::for(Request::class)->tee(Double::class);

// a class with no __invoke(): no step
// error: turnout.className: pipe(): Settings (named by class) has no __invoke(): it is no step, and makes no pipeline.
Pipeline::for(Request::class)->pipe(Settings::class);

// a step where a pipeline goes
// error: turnout.className: choose(): Answer (named by class) makes no pipeline: its __invoke() must take nothing and return one.
Pipeline::choose(Health::class, Answer::class);

// error: turnout.className: each(): Answer (named by class) makes no pipeline: its __invoke() must take nothing and return one.
Pipeline::each(Answer::class);

Pipeline::all([
    'health' => Health::class,
    // error: turnout.className: all(): the part 'answer', Answer named by class, makes no pipeline: its __invoke() must take nothing and return one.
    'answer' => Answer::class,
]);

Pipeline::validateAll([
    'health' => Health::class,
    // error: turnout.className: validateAll(): the part 'count' is no pipeline: int given.
    'count' => 3,
]);

// answering: what makes the answers, and the pipeline, as their objects would be
// error: turnout.className: answering(): Settings (named by class) has no __invoke(): it makes no answers, and no pipeline.
Pipeline::answering(Settings::class, Health::class);
// answers taking another input than the pipeline: the pipeline does not fit them
// error: turnout.className: answering(): Health (named by class) does not fit
Pipeline::answering(NumberAnswers::class, Health::class);
// error: turnout.className: answering(): Answer (named by class) makes no pipeline: its __invoke() must take nothing and return one.
Pipeline::answering(RequestAnswers::class, Answer::class);

// a closure beside class names is checked by PHPStan as written
// error: argument.type: Parameter #1 $step of method
Pipeline::for(Request::class)->pipe(Parse::class)->pipe(static fn (string $s): int => 1);

// a class that does not exist, by PHPStan itself
// error: class.notFound: Class Turnout\PHPStan\Extension\Tests\ClassNames\Nowhere not found.
Pipeline::for(Request::class)->pipe(Nowhere::class);

// what is right is not reported
Pipeline::for(Request::class)
    ->pipe(Parse::class)
    ->pipe(Double::class)
    ->pipeError(AnswerUnreadable::class);
Pipeline::choose(Health::class)->pipe(static fn (Response $r): int => 1);
Pipeline::all(['health' => Health::class, 'again' => Pipeline::for(Request::class)->pipe(Answer::class)]);
Pipeline::answering(RequestAnswers::class, Health::class);
