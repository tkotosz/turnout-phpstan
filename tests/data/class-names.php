<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\Data\ClassNames;

use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

use function PHPStan\Testing\assertType;

final class Request { #[NoThrow] public function __construct(public string $path = '/') {} }
final class User {}
final class Response { #[NoThrow] public function __construct(public int $status = 200) {} }
final class UserNotFound implements DomainError { #[NoThrow] public function __construct() {} }
final class Users { public function find(string $path): ?User { return $path === '/users/ada' ? new User() : null; } }

/** May throw: adds a BrokenPipe. Needs Users: named by class, the container makes it. */
final readonly class FindUser
{
    public function __construct(private Users $users) {}
    public function __invoke(Request $r): User|UserNotFound { return $this->users->find($r->path) ?? new UserNotFound(); }
}
#[NoThrow]
final class Answer { public function __invoke(User $u): Response { return new Response(); } }
#[NoThrow]
final class AnswerNotFound { public function __invoke(UserNotFound $e): Response { return new Response(404); } }
#[NoThrow]
final class Log { public function __invoke(Request $r): void {} }

/** Makes a pipeline, naming its steps by class. */
final class GetUser
{
    /** @return Pipeline<Request, Response, UserNotFound|NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Request::class, 'Get user')
            ->pipe(static fn (Request $r): Request|NotAccepted => str_starts_with($r->path, '/users/') ? $r : new NotAccepted())
            ->pipe(FindUser::class)
            ->pipe(Answer::class);
    }
}
/** Makes a pipeline. */
final class Health
{
    /** @return Pipeline<Request, Response, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Request::class, 'Health')->pipe(#[NoThrow] static function (Request $r): Response { return new Response(); });
    }
}
/** Makes a handler pipeline. */
final class AnswerNotFoundMade
{
    /** @return Pipeline<UserNotFound, Response, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(UserNotFound::class)->pipe(new AnswerNotFound());
    }
}

/** Each call given classes by name has the type of the same call given their objects. */
/** Answers a request's questions (none here): may throw, so `answering` adds a BrokenPipe. */
final class RequestAnswers
{
    /** @return list<\Turnout\Pipeline\Answer<*>> */
    public function __invoke(Request $r): array { return []; }
}
/** The same, marked NoThrow: `answering` gives what its pipeline gives. */
#[NoThrow]
final class QuietAnswers
{
    /** @return list<\Turnout\Pipeline\Answer<*>> */
    public function __invoke(Request $r): array { return []; }
}

function typed(Users $users): void
{
    // a step that may throw, then one marked NoThrow
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe>', Pipeline::for(Request::class)->pipe(new FindUser($users))->pipe(new Answer()));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe>', Pipeline::for(Request::class)->pipe(FindUser::class)->pipe(Answer::class));
    // a handler takes its errors off
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\Pipeline\\BrokenPipe>', Pipeline::for(Request::class)->pipe(new FindUser($users))->pipe(new Answer())->pipeError(new AnswerNotFound()));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\Pipeline\\BrokenPipe>', Pipeline::for(Request::class)->pipe(FindUser::class)->pipe(Answer::class)->pipeError(AnswerNotFound::class));
    // a tee, beside a closure marked NoThrow
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, string, *NEVER*>', Pipeline::for(Request::class)->tee(new Log())->pipe(#[NoThrow] static fn (Request $r): string => $r->path));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, string, *NEVER*>', Pipeline::for(Request::class)->tee(Log::class)->pipe(#[NoThrow] static fn (Request $r): string => $r->path));
    // the step named by argument name
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\User, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe>', Pipeline::for(Request::class)->pipe(name: 'find', step: new FindUser($users)));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\User, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe>', Pipeline::for(Request::class)->pipe(name: 'find', step: FindUser::class));
    // a class making a pipeline, where a step goes
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NotAccepted>', Pipeline::for(Request::class)->pipe((new GetUser())()));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NotAccepted>', Pipeline::for(Request::class)->pipe(GetUser::class));
    // a class making a pipeline, where a handler goes
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response|Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\User, Turnout\\Pipeline\\BrokenPipe>', Pipeline::for(Request::class)->pipe(new FindUser($users))->pipeError((new AnswerNotFoundMade())()));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response|Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\User, Turnout\\Pipeline\\BrokenPipe>', Pipeline::for(Request::class)->pipe(FindUser::class)->pipeError(AnswerNotFoundMade::class));
    // choose
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NoneAccepted>', Pipeline::choose(new GetUser(), new Health()));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NoneAccepted>', Pipeline::choose(GetUser::class, Health::class));
    // choose, a class beside a pipeline
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NoneAccepted>', Pipeline::choose(new GetUser(), (new Health())()));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NoneAccepted>', Pipeline::choose(GetUser::class, (new Health())()));
    // each
    assertType('Turnout\\Pipeline\\Pipeline<iterable<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request>, list<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response>, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NotAccepted>', Pipeline::each(new GetUser()));
    assertType('Turnout\\Pipeline\\Pipeline<iterable<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request>, list<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response>, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NotAccepted>', Pipeline::each(GetUser::class));
    // validateEach
    assertType('Turnout\\Pipeline\\Pipeline<iterable<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request>, list<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response>, Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\Invalid<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\NotAccepted>>', Pipeline::validateEach(new GetUser()));
    assertType('Turnout\\Pipeline\\Pipeline<iterable<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request>, list<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response>, Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\Invalid<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\NotAccepted>>', Pipeline::validateEach(GetUser::class));
    // all
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, array{user: Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, health: Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response}, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NotAccepted>', Pipeline::all(['user' => (new GetUser())(), 'health' => (new Health())()]));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, array{user: Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, health: Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response}, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NotAccepted>', Pipeline::all(['user' => GetUser::class, 'health' => Health::class]));
    // validateAll
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, array{user: Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, health: Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response}, Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\Invalid<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\NotAccepted>>', Pipeline::validateAll(['user' => (new GetUser())(), 'health' => (new Health())()]));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, array{user: Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, health: Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response}, Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\Invalid<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\NotAccepted>>', Pipeline::validateAll(['user' => GetUser::class, 'health' => (new Health())()]));
    // answering: what its pipeline gives; a BrokenPipe when what makes the answers may throw
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, *NEVER*>', Pipeline::answering(QuietAnswers::class, Health::class));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, *NEVER*>', Pipeline::answering(new QuietAnswers(), new Health()));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\Pipeline\\BrokenPipe>', Pipeline::answering(RequestAnswers::class, Health::class));
    assertType('Turnout\\Pipeline\\Pipeline<Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Request, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\Response, Turnout\\PHPStan\\Extension\\Tests\\Data\\ClassNames\\UserNotFound|Turnout\\Pipeline\\BrokenPipe|Turnout\\Pipeline\\NotAccepted>', Pipeline::answering(RequestAnswers::class, GetUser::class));
}
