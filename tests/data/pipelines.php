<?php

declare(strict_types=1);

namespace Pipeline\PHPStan\Extension\Tests\Data;

use Pipeline\BrokenPipe;
use Pipeline\Construct;
use Pipeline\DomainError;
use Pipeline\NoThrow;
use Pipeline\Pipeline;

use function PHPStan\Testing\assertType;

final class Request {}
final class User {}
final class Response {}
final class UserNotFound implements DomainError {}

final class FindUser { public function __invoke(Request $r): User|UserNotFound { return new User(); } }

// a step that may throw adds a BrokenPipe; one marked with the library's attribute does not
$find = Pipeline::for(Request::class)->pipe(new FindUser());
assertType('Pipeline\Pipeline<Pipeline\PHPStan\Extension\Tests\Data\Request, Pipeline\PHPStan\Extension\Tests\Data\User, Pipeline\BrokenPipe|Pipeline\PHPStan\Extension\Tests\Data\UserNotFound>', $find);
$found = $find->pipe(#[NoThrow] static fn (User $u): Response => new Response());
assertType('Pipeline\Pipeline<Pipeline\PHPStan\Extension\Tests\Data\Request, Pipeline\PHPStan\Extension\Tests\Data\Response, Pipeline\BrokenPipe|Pipeline\PHPStan\Extension\Tests\Data\UserNotFound>', $found);

// a handler takes its errors off; every one handled, by handlers that throw nothing: none left
$answered = $found
    ->pipeError(#[NoThrow] static fn (UserNotFound $e): Response => new Response())
    ->pipeError(#[NoThrow] static fn (BrokenPipe $e): Response => new Response());
assertType('Pipeline\Pipeline<Pipeline\PHPStan\Extension\Tests\Data\Request, Pipeline\PHPStan\Extension\Tests\Data\Response, *NEVER*>', $answered);

// all: the parts' values by name
assertType('Pipeline\Pipeline<Pipeline\PHPStan\Extension\Tests\Data\Request, array{user: Pipeline\PHPStan\Extension\Tests\Data\User, again: Pipeline\PHPStan\Extension\Tests\Data\User}, Pipeline\BrokenPipe|Pipeline\PHPStan\Extension\Tests\Data\UserNotFound>', Construct::all(['user' => $find, 'again' => $find]));
