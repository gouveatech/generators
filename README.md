# GouveaTech Generators

Deterministic PHP scaffolding commands integrated with `gouveatech/console`.
Current version: **0.1.0**. The package registers nine commands: `make:migration`, `make:controller`,
`make:repository`, `make:validator`, `make:policy`, `make:component`,
`make:job`, `make:command`, and `make:test`.

## Requirements and installation

- PHP `>=8.1 <8.6`.
- `gouveatech/console:^0.1.1` is the only required framework package.
- Development tests install the stable public MVC, Persistence, DataLayer,
  Validator, Authorization, Queues, and Testing packages from Composer.
- Source-available license ([LICENSE](LICENSE)).
- The other framework packages are suggestions because each is used only by
  the generated file type that targets it.

Install it from Packagist, usually as a development dependency of the
application:

```sh
composer require --dev gouveatech/generators:^0.2
```

## Register the commands

```php
use GouveaTech\Console\Application;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Generators\Console\MakeCommands;

$commands = MakeCommands::register(
    new CommandRegistry(),
    projectRoot: getcwd() ?: throw new RuntimeException('A project directory is required.'),
    baseNamespace: 'App',
    sourceDirectory: 'src',
);

exit((new Application($commands, '0.1.0'))->run($argv));
```

`projectRoot` must already exist. It is fixed when the commands are registered;
CLI arguments cannot select arbitrary output paths. `sourceDirectory` is a
project-relative directory that maps to `baseNamespace` through the project's
own PSR-4 configuration.

## Examples

```sh
php bin/console make:controller Orders --namespace Billing
php bin/console make:repository Orders --dry-run
php bin/console make:validator Orders
php bin/console make:policy Orders
php bin/console make:component SummaryCard --namespace Billing
php bin/console make:job SendInvoice
php bin/console make:command RebuildSearch
php bin/console make:test OrdersService --namespace Billing
php bin/console make:migration CreateOrders --migration-version 20260102030405
```

All names are PascalCase class identifiers. `--namespace` adds validated
namespace segments below the configured base namespace; its matching directory
segments are added to the generated path. Every command accepts `--dry-run`,
which prints the exact path and content without creating a directory or file.
A preview fails, with the same message and exit code 1, wherever the real run
would be refused: an existing target, a linked or occupied path segment.
Migrations require an explicit valid UTC version because deriving one from the
clock would make repeated generation non-deterministic.

## Generated scaffolds

Templates target the current public contracts:

| Command | Contract and output |
|---|---|
| `make:migration` | Returns an anonymous `MigrationInterface` instance in the filename format required by Persistence. `up()` and `down()` throw until implemented. |
| `make:controller` | Controller action using MVC `ControllerResponder`; the stub returns HTTP 501 until implemented. |
| `make:repository` | Constructor-injected DataLayer `Connection` (`protected readonly` in a final class, so the empty stub is PHPStan max clean); query methods remain application-specific. |
| `make:validator` | Validator `Schema` and `ValidationResult`; the schema starts empty so no business rules are assumed. |
| `make:policy` | Authorization policy that does not support requests and abstains. It never grants access by default. Its `name()` follows the Authorization rule-name contract, so names whose snake case plus `_policy` exceeds 64 characters are refused. |
| `make:component` | MVC component with a string `title` property escaped through `RenderContext::text()`. |
| `make:job` | Queues `JobHandlerInterface` stub that throws until implemented. |
| `make:command` | Console `CommandInterface` stub that throws until implemented. |
| `make:test` | PHPUnit test class that checks the named subject class is autoloadable; replace or extend it with behavior assertions. |

The generator does not infer schemas, SQL, authorization rules, job payloads,
controller routes, or application behavior. Automatic CRUD and project
scaffolding are later roadmap work, not part of this package.

## Safe writes and determinism

- Namespaces, identifiers, source-directory configuration, and generated path
  segments are validated before rendering.
- Generated paths are relative to the fixed project root. Traversal, absolute
  paths, Windows device names, symlinked path segments, and target files that
  already exist are rejected.
- A complete temporary file is flushed and verified, then published with an
  atomic same-directory hard link. On a filesystem without hard links (FAT,
  exFAT, some network or virtual machine shares) the file is created with an
  exclusive create instead, which also fails on any existing path, symbolic
  links included. The content is verified and a partial file is removed.
- A failed write removes the directories it created, and only those, when they
  are still empty. No temporary file is left behind.
- The command never overwrites a target. `--dry-run` performs no writes.
- Lowercasing is ASCII-only, so the output does not depend on the C locale
  (PHP 8.1 follows it in `strtolower()`).
- Templates contain no clock, random data, absolute machine path, or unstable
  ordering. The migration version is explicit input.
- The generated contents are identical for the same command, options, and
  package version.
- With Composer's authoritative classmap enabled, refresh the application's
  autoloader after creating new classes (`composer dump-autoload -o`).

## Limitations

- **Filesystem races.** A second local process with write access to the
  project can swap a directory for a link between the checks and the
  publication (TOCTOU). PHP's portable filesystem API has no
  directory-handle operations, so this remains a residual risk; the writer
  rechecks the canonical parent just before publishing.
- **Filesystems.** Hard-link publication was tested on NTFS, ext4 and the
  exclusive-create fallback on FAT. exFAT, SMB/CIFS, NFS and virtual machine
  shares (vboxsf, virtiofs) were not tested physically.
- **Case sensitivity.** On a case-insensitive filesystem, `--namespace billing`
  writes into an existing `src/Billing` with namespace `App\billing`, which
  then breaks PSR-4 autoloading on Linux. Use the exact case of existing
  namespaces; the generator does not normalise it.
- **Windows junctions.** Junctions are refused, but PHP reports
  `is_link() === false` for them, so the error says the path segment is
  occupied by a non-directory instead of naming the junction.
- `make:test` asserts that `App\<suffix>\<Name>` exists, so it fails until that
  class is written. Generated code is a starting point and must be reviewed.

See [architecture](ARCHITECTURE.md), [security](SECURITY.md),
[threat model](THREAT-MODEL.md), [API reference](docs/API.md), the
[release notes](docs/RELEASE-NOTES-v0.1.0.md), the
[P1 mission report](docs/mission/GT-FRAMEWORK-073-GENERATORS-P1.md) and the
[P2 audit](docs/mission/GT-FRAMEWORK-074-GENERATORS-AUDIT.md).

## Development

```sh
composer install
composer check
```

## License

Starting with `v0.2.0`, this package is source-available under the MIT License, Commons Clause 1.0 and
GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, modification and
integration into commercial software and SaaS, and restricts selling or hosting the package itself or a
substantially equivalent derivative. Earlier releases (`v0.1.0`) remain under their original MIT terms. This is not an
OSI-approved open source license. See [LICENSE](LICENSE).
