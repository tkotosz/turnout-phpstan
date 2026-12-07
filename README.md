# PHPStan support for pipeline/pipeline

PHPStan works out which errors a pipeline can end with, whether every one is handled, and whether a
step that says it throws nothing really does not. Install it beside the library:

```sh
composer require pipeline/pipeline
composer require --dev pipeline/phpstan-extension
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) it is picked up
by itself, with the two general extensions it builds on; otherwise include all three:

```yaml
includes:
    - vendor/pipeline/phpstan-utility-types/extension.neon
    - vendor/pipeline/phpstan-no-throw/extension.neon
    - vendor/pipeline/phpstan-extension/extension.neon
```

The library's types are in its own PHPDoc, written with the two general extensions:

- `pipeline/phpstan-utility-types`: `Exclude`, `TemplateTypes`, `IntersectionOf`;
- `pipeline/phpstan-no-throw`: code declaring it throws nothing, checked; `DeclaredThrows`.

This package adds the library's own attribute, `#[NoThrow]`, to what declares code throws nothing
(beside `@throws void`). See the library's documentation, "PHPStan".

## Development

```sh
composer install                   # the two extensions and the library, from beside this folder until published
vendor/bin/phpunit                 # the library's pipelines typed with the three extensions
```

## License

MIT, see `LICENSE`.
