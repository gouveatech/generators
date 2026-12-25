# Public API

## Registering Console commands

```php
MakeCommands::register(
    CommandRegistry $registry,
    string $projectRoot,
    string $baseNamespace = 'App',
    string $sourceDirectory = 'src',
): CommandRegistry
```

This registers all nine `make:*` command definitions in the provided registry
and returns the same registry for chaining. The project root must be an
existing directory. `sourceDirectory` is relative to that root and maps to
`baseNamespace` in the application Composer autoload configuration.

## Rendering a deterministic file

```php
new CodeGenerator(string $baseNamespace = 'App', string $sourceDirectory = 'src');

$file = $generator->generate(
    GeneratorKind $kind,
    string $name,
    ?string $namespaceSuffix = null,
    ?string $migrationVersion = null,
): GeneratedFile;
```

`name` is a PascalCase PHP class identifier. `namespaceSuffix` contains
namespace segments below the configured base namespace. Migration generation
requires `migrationVersion` in valid `YYYYMMDDHHMMSS` UTC form. The result has
readonly `relativePath` and `contents` properties.

## Writing a generated file

```php
$writer = new ProjectWriter(string $existingProjectRoot);
$writer->write(GeneratedFile $file): void;
```

`write()` creates only the parent directories named by the generated file,
rejects symlinks and targets that already exist, and publishes a completed
temporary file with an atomic no-replace link. It throws `GenerationException`
when validation or filesystem operations fail. The Console command catches
this exception through Console's safe user-facing error handling.

## Supported command names

`GeneratorKind` is a backed enum whose values are `migration`, `controller`,
`repository`, `validator`, `policy`, `component`, `job`, `command`, and `test`.
Each maps to a command named `make:<value>`.
