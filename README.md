# PHPStan support for Turnout

PHPStan works out which errors a pipeline can end with, whether every one is handled, and whether a
step that says it throws nothing really does not. Install it beside the library:

```sh
composer require turnout/pipeline
composer require --dev turnout/phpstan-extension
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) it is picked up
by itself, with the two general extensions it builds on; otherwise include all three:

```yaml
includes:
    - vendor/turnout/phpstan-utility-types/extension.neon
    - vendor/turnout/phpstan-no-throw/extension.neon
    - vendor/turnout/phpstan-extension/extension.neon
```

The library's types are in its own PHPDoc, written with the two general extensions:

- `turnout/phpstan-utility-types`: `Exclude`, `TemplateTypes`, `IntersectionOf`;
- `turnout/phpstan-no-throw`: code declaring it throws nothing, checked; `DeclaredThrows`.

This package adds the library's own attribute, `#[NoThrow]`, to what declares code throws nothing
(beside `@throws void`). See the library's documentation, "PHPStan".

For the web framework (`turnout/turnout`), it reads a route's pattern:

- `Route::get('/users/{name}/orders/{id:int}')` is a `Route<array{name: non-empty-string, id:
  int}>`, so the step after it gets `Matched<array{name: non-empty-string, id: int}>`, and one
  taking other parameters is refused by the pipeline's own typing. The pattern is read by the
  framework's own parser, so the two never disagree; a pattern that is not a constant keeps the
  declared `Route<array<string, string|int>>`.
- A constant pattern that is not one (`Route::get('/files/{name}.json')`) is reported where it is
  written (`turnout.routePattern`), with the reason the framework would throw.

## Development

```sh
composer install                   # the two extensions, the library and the framework, from beside this folder until published
vendor/bin/phpunit                 # pipelines and routes typed with the three extensions; route misuse reported
```

## License

MIT, see `LICENSE`.
