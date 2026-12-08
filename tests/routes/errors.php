<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\Routes;

use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\Pipeline;

// error: turnout.routePattern: Route pattern '/files/{name}.json' is not one: A parameter is a whole segment
Route::get('/files/{name}.json');

// error: turnout.routePattern: Route pattern '/orders/{id:uuid}' is not one: A parameter is a string or an int, not "uuid"
Route::of('GET', '/orders/{id:uuid}');

// error: turnout.routePattern: Route pattern 'users' is not one: A route's pattern starts with /
Route::post(pattern: 'users');

/** @param Matched<array{id: string}> $matched */
function showById(Matched $matched): string
{
    return $matched->params['id'];
}

/** @param Matched<array{name: string, id: int}> $matched */
function showOrder(Matched $matched): string
{
    return "{$matched->params['name']} {$matched->params['id']}";
}

// a step taking other parameters than the route gives: refused by the pipeline's own typing
Pipeline::for(ServerRequestInterface::class)
    ->pipe(Route::get('/orders/{id:int}'))
    // error: argument.type: Parameter #1 $step of method Turnout\Pipeline\Pipeline
    ->pipe(showById(...));

// the parameters it takes: fine
Pipeline::for(ServerRequestInterface::class)
    ->pipe(Route::get('/users/{name}/orders/{id:int}'))
    ->pipe(showOrder(...));
