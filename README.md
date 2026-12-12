# PHPStan support for Turnout

[![License](https://poser.pugx.org/tkotosz/turnout-phpstan/license)](https://packagist.org/packages/tkotosz/turnout-phpstan)
[![Latest Stable Version](https://poser.pugx.org/tkotosz/turnout-phpstan/version)](https://packagist.org/packages/tkotosz/turnout-phpstan)
[![CI](https://github.com/tkotosz/turnout-phpstan/actions/workflows/ci.yml/badge.svg)](https://github.com/tkotosz/turnout-phpstan/actions/workflows/ci.yml)

PHPStan works out which errors a pipeline can end with, whether every one is handled, and whether a
step that says it throws nothing really does not. Install it beside the library:

```sh
composer require tkotosz/turnout-pipeline
composer require --dev tkotosz/turnout-phpstan
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) it is picked up
by itself, with the two general extensions it builds on; otherwise include all three:

```yaml
includes:
    - vendor/tkotosz/phpstan-utility-types/extension.neon
    - vendor/tkotosz/phpstan-no-throw/extension.neon
    - vendor/tkotosz/turnout-phpstan/extension.neon
```

The library's types are in its own PHPDoc, written with the two general extensions:

- `tkotosz/phpstan-utility-types`: `Exclude`, `TemplateTypes`, `IntersectionOf`;
- `tkotosz/phpstan-no-throw`: code declaring it throws nothing, checked; `DeclaredThrows`.

`#[NoThrow]` (from `tkotosz/no-throw`) declares code throws nothing beside `@throws void`;
`tkotosz/phpstan-no-throw` knows it by itself. See the library's documentation, "PHPStan".

It reads a class named for a step as its object (the library's "Steps named by class"):

- A pipeline call given classes by name (`->pipe(SaveUser::class)`, `Pipeline::choose(GetUser::class)`,
  `Pipeline::all(['user' => GetUser::class])`, `Pipeline::answering(ConfirmFromRequest::class, …)`)
  is typed as the same call given their objects; a
  class that makes a pipeline (its `__invoke()` takes nothing and returns one) as the pipeline its
  `@return` names. The library's own PHPDoc types it, so the types are the ones objects would give.
- Each class named is checked as its object would be: a step taking something else than what the
  pipeline gives is reported (`turnout.className`), and so is a class with no `__invoke()`, or one
  making no pipeline where a pipeline goes.
- PHPStan's own errors that only say it cannot read a class name as a step (the call's template
  types not inferred; for `all()`, a class name where a pipeline goes) are dropped on those calls.

It types `Pipeline::all()` and `Pipeline::validateAll()` with their parts' types as they are:
PHPStan, inferring the parts from the call, widens the types inside a generic class's type
argument (a part giving a `non-empty-string` would give a `string`). The types are the library's
own PHPDoc, given the parts as written.

It checks a step's `#[Effects]` mark (the library's "Steps that yield effects") against its type,
for a step, an action or a handler given to `pipe()`, `tee()` or `pipeError()` (an object, a class
named, a closure). The library's PHPDoc types a generator yielding effects as what it returns; the
run drives only a step marked `#[Effects]`, so the two must agree (`turnout.effects`):

- a generator yielding effects without the mark is reported: its generator would be a value, and
  its code would never run;
- the mark on a callable declaring no generator yielding effects is reported: the run would fail
  on it.

For the web framework (`tkotosz/turnout`), it reads a route's pattern:

- `Route::get('/users/{name}/orders/{id:int}')` is a `Route<array{name: non-empty-string, id:
  int}>`, so the step after it gets `Matched<array{name: non-empty-string, id: int}>`, and one
  taking other parameters is refused by the pipeline's own typing. The pattern is read by the
  framework's own parser, so the two never disagree; a pattern that is not a constant keeps the
  declared `Route<array<string, string|int>>`.
- A constant pattern that is not one (`Route::get('/files/{name}.json')`) is reported where it is
  written (`turnout.routePattern`), with the reason the framework would throw.

And it reads a class named where the framework's `Pipelines` resolves or runs a pipeline, as
where a pipeline names it: `$pipelines->run(SignUp::class, $newUser)` is typed as the pipeline
`SignUp` makes run on it (its value or its errors), `$pipelines->resolve(SignUp::class)` as that
pipeline; an input the pipeline doesn't take, and a class making no pipeline, are reported
(`turnout.className`).

## Development

```sh
composer install       # the library and the framework, from the folders beside this one until published
vendor/bin/phpunit     # pipelines, classes named and routes typed with the three extensions; misuse reported; #[Effects] marks checked
vendor/bin/phpstan analyse
vendor/bin/phpcs       # code style (PSR-12, classes imported with use); vendor/bin/phpcbf fixes it
```

The route tests (the PHPUnit group `framework`) need the framework installed. CI leaves them out
until the framework's repository is public: `vendor/bin/phpunit --exclude-group framework`.

## License

MIT, see `LICENSE`.
