<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\Data;

use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\Pipeline;

use function PHPStan\Testing\assertType;

final class Request {}
final class User {}
final class Response {}
final class UserNotFound implements DomainError {}

final class FindUser { public function __invoke(Request $r): User|UserNotFound { return new User(); } }

// a step that may throw adds a BrokenPipe; one marked with the library's attribute does not
$find = Pipeline::for(Request::class)->pipe(new FindUser());
assertType('Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Data\Request, Turnout\PHPStan\Extension\Tests\Data\User, Turnout\PHPStan\Extension\Tests\Data\UserNotFound|Turnout\Pipeline\BrokenPipe>', $find);
$found = $find->pipe(#[NoThrow] static fn (User $u): Response => new Response());
assertType('Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Data\Request, Turnout\PHPStan\Extension\Tests\Data\Response, Turnout\PHPStan\Extension\Tests\Data\UserNotFound|Turnout\Pipeline\BrokenPipe>', $found);

// a handler takes its errors off; every one handled, by handlers that throw nothing: none left
$answered = $found
    ->pipeError(#[NoThrow] static fn (UserNotFound $e): Response => new Response())
    ->pipeError(#[NoThrow] static fn (BrokenPipe $e): Response => new Response());
assertType('Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Data\Request, Turnout\PHPStan\Extension\Tests\Data\Response, *NEVER*>', $answered);

// all: the parts' values by name
assertType('Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Data\Request, array{user: Turnout\PHPStan\Extension\Tests\Data\User, again: Turnout\PHPStan\Extension\Tests\Data\User}, Turnout\PHPStan\Extension\Tests\Data\UserNotFound|Turnout\Pipeline\BrokenPipe>', Pipeline::all(['user' => $find, 'again' => $find]));

// the parts' types as they are: a non-empty string stays one (PHPStan would widen it, as a type
// argument of the Pipeline the call gives)
final class NameOf { /** @return non-empty-string */ public function __invoke(User $u): string { return 'ada'; } }
$name = Pipeline::for(User::class)->pipe(new NameOf());
assertType('Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Data\User, non-empty-string, Turnout\Pipeline\BrokenPipe>', $name);
assertType('Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Data\User, array{name: non-empty-string, again: non-empty-string}, Turnout\Pipeline\BrokenPipe>', Pipeline::all(['name' => $name, 'again' => $name]));
assertType('Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Data\User, array{name: non-empty-string}, Turnout\Pipeline\BrokenPipe>', Pipeline::validateAll(['name' => $name]));
