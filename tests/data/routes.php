<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\Data\Routes;

use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\Pipeline;

use function PHPStan\Testing\assertType;

// the parameters a pattern names, typed: {name} a non-empty string, {id:int} an int
assertType('Turnout\Http\Routing\Route<array{name: non-empty-string, id: int}>', Route::get('/users/{name}/orders/{id:int}'));
assertType('Turnout\Http\Routing\Route<array{}>', Route::post('/users'));
assertType('Turnout\Http\Routing\Route<array{name: non-empty-string}>', Route::put('/users/{name:string}'));
assertType('Turnout\Http\Routing\Route<array{id: int}>', Route::patch('/orders/{id:int}'));
assertType('Turnout\Http\Routing\Route<array{id: int}>', Route::delete('/orders/{id:int}'));
assertType('Turnout\Http\Routing\Route<array{}>', Route::of('OPTIONS', '/'));
assertType('Turnout\Http\Routing\Route<array{id: int}>', Route::of(pattern: '/orders/{id:int}', method: 'GET'));

// one of two constant patterns: either route
$pattern = rand(0, 1) === 1 ? '/users/{name}' : '/orders/{id:int}';
assertType('Turnout\Http\Routing\Route<array{id: int}>|Turnout\Http\Routing\Route<array{name: non-empty-string}>', Route::get($pattern));

// a pattern not known: what the route declares
function anyPattern(string $pattern): void
{
    assertType('Turnout\Http\Routing\Route<array<string, int|string>>', Route::get($pattern));
}

// the step after a route gets the parameters typed
$show = Pipeline::for(ServerRequestInterface::class)
    ->pipe(Route::get('/users/{name}/orders/{id:int}'))
    ->pipe(static function (Matched $matched): int {
        assertType('Turnout\Http\Routing\Matched<array{name: non-empty-string, id: int}>', $matched);

        return $matched->params['id'];
    });
assertType('Turnout\Pipeline\Pipeline<Psr\Http\Message\ServerRequestInterface, int, Turnout\Pipeline\BrokenPipe|Turnout\Pipeline\NotAccepted>', $show);
