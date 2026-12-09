<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\Effects;

use Turnout\Pipeline\Ask;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Effect;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;

final class Matches {}
final class Deleted {}
final class NotConfirmed implements DomainError {}

/** @implements Effect<bool> */
final class Confirm implements Effect {}

final class Delete
{
    /** @return \Generator<int, Confirm|Progress, mixed, Deleted|NotConfirmed> */
    #[Effects]
    public function __invoke(Matches $m): \Generator
    {
        $sure = yield from Ask::for(new Confirm());
        yield new Progress(1, 1);

        return $sure === true ? new Deleted() : new NotConfirmed();
    }
}

/** Delete, its mark forgotten. */
final class DeleteUnmarked
{
    /** @return \Generator<int, Confirm, mixed, Deleted> */
    public function __invoke(Matches $m): \Generator
    {
        yield new Confirm();

        return new Deleted();
    }
}

/** Marked, but gives a plain value. */
final class MarkedPlain
{
    #[Effects]
    public function __invoke(Matches $m): Deleted
    {
        return new Deleted();
    }
}

/** A lazy list: a generator of values, rightly not marked. */
final class Rows
{
    /** @return \Generator<int, string> */
    public function __invoke(Matches $m): \Generator
    {
        yield 'a';
    }
}

// right: marked and yielding effects, as an object, by class, as a closure; a lazy list not marked
Pipeline::for(Matches::class)->pipe(new Delete());
Pipeline::for(Matches::class)->pipe(Delete::class);
Pipeline::for(Matches::class)->pipe(
    /** @return \Generator<int, Progress, mixed, int> */
    #[Effects] static function (Matches $m): \Generator {
        yield new Progress(1);

        return 1;
    },
);
Pipeline::for(Matches::class)->pipe(new Rows());

// error: turnout.effects: pipe(): DeleteUnmarked yields effects but is not marked #[Effects]
Pipeline::for(Matches::class)->pipe(new DeleteUnmarked());

// error: turnout.effects: pipe(): DeleteUnmarked (named by class) yields effects but is not marked #[Effects]
Pipeline::for(Matches::class)->pipe(DeleteUnmarked::class);

// error: turnout.effects: tee(): DeleteUnmarked yields effects but is not marked #[Effects]
Pipeline::for(Matches::class)->tee(new DeleteUnmarked());

// error: turnout.effects: pipe(): the closure yields effects but is not marked #[Effects]
Pipeline::for(Matches::class)->pipe(
    /** @return \Generator<int, Progress, mixed, int> */
    static function (Matches $m): \Generator {
        yield new Progress(1);

        return 1;
    },
);

// error: turnout.effects: pipe(): MarkedPlain is marked #[Effects] but declares no generator yielding effects
Pipeline::for(Matches::class)->pipe(new MarkedPlain());

// error: turnout.effects: pipeError(): the closure is marked #[Effects] but declares no generator yielding effects
Pipeline::for(Matches::class)->pipe(new Delete())->pipeError(#[Effects] static fn (NotConfirmed $e): string => 'no');
