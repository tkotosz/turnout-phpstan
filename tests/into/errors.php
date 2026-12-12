<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\Into;

use Turnout\Pipeline\Pipeline;

final class Request {}
final class User {}

final class Profile
{
    public function __construct(public User $user, public int $orders, public string $note = '')
    {
    }
}

$user = Pipeline::for(Request::class)->pipe(static fn (Request $r): User => new User());
$orders = Pipeline::for(Request::class)->pipe(static fn (Request $r): int => 3);
$text = Pipeline::for(Request::class)->pipe(static fn (Request $r): string => 'three');

// fits: every parameter given (the one with a default may be left out), each its type
Pipeline::all(['user' => $user, 'orders' => $orders], into: Profile::class);
Pipeline::validateAll(['orders' => $orders, 'user' => $user, 'note' => $text], into: Profile::class);

// error: turnout.into: all(into:
Pipeline::all(['user' => $user, 'orders' => $orders, 'extra' => $text], into: Profile::class);

// error: turnout.into: validateAll(into:
Pipeline::validateAll(['user' => $user], into: Profile::class);

// error: turnout.into: all(into:
Pipeline::all(['user' => $user, 'orders' => $text], into: Profile::class);
