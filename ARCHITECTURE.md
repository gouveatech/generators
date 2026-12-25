# Architecture

## P1 boundaries

Generators is an application-side code-scaffolding library. Its only runtime
dependency is the stable GouveaTech Console contract. `MakeCommands` registers
the nine roadmap `make:*` commands in a caller-owned `CommandRegistry` and
receives the project root, source directory, and base namespace as explicit
configuration.

`CodeGenerator` validates inputs and returns a `GeneratedFile` containing a
portable relative path and deterministic PHP content. `MakeCommand` translates
Console input into that request. `ProjectWriter` confines the destination to
the configured root, creates only the known directory segments, and publishes
the complete file without replacing a pre-existing target.

The framework contracts used by templates are referenced as suggestions rather
than runtime dependencies. A project can install only Generators and Console
and use the command and test scaffolds; the corresponding MVC, Persistence,
DataLayer, Validator, Authorization, and Queues packages are needed only when
the user selects those generated templates.

## Namespace and path mapping

For a configured `baseNamespace` of `App` and `sourceDirectory` of `src`,
`make:controller Invoice --namespace Billing` creates
`src/Billing/Controller/InvoiceController.php` in
`App\Billing\Controller`. Test files use `tests/<suffix>/Unit` and
`App\Tests\<suffix>\Unit`. Migration files use
`database/migrations/YYYYMMDDHHMMSS_description.php` and return the anonymous
migration instance expected by Persistence's `MigrationDiscoverer`.

The configured root must exist at registration time. Output directories may
be created beneath it, but command-line values cannot supply a path. Directory
segments are checked for links and canonicalized under the root before use.

## Determinism

Template selection and path construction are explicit and ordered. No template
reads the clock or creates random content. The migration version is required
input. Temporary publication names are private filesystem details and never
appear in the generated output.

## Contracts not included

P1 does not provide CRUD generation, route registration, dependency-container
registration, inferred database schemas, inferred validation rules, or
business-specific policy and job logic. The generated stubs expose the stable
contracts and fail closed where an unimplemented operation could otherwise
appear successful.
