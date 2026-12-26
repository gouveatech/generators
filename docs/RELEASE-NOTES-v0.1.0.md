# gouveatech/generators v0.1.0

First stable release of the GouveaTech Generators for PHP 8.1–8.5 (MIT). It registers nine deterministic
`make:*` commands in `gouveatech/console` and writes strict, PHPStan max clean scaffolds that fail closed until the
application implements them.

## Highlights

- Commands: `make:migration`, `make:controller`, `make:repository`, `make:validator`, `make:policy`,
  `make:component`, `make:job`, `make:command` and `make:test`, registered with `MakeCommands::register()`.
- Each template targets the stable public contract of its library (Persistence, MVC, DataLayer, Validator,
  Authorization, Queues, Console, PHPUnit). Those libraries are suggestions: the runtime needs only
  `gouveatech/console`.
- Safe initial behaviour:
  - the controller answers 501 and the policy abstains;
  - job, command and migration throw until they are implemented;
  - the validator assumes no rule and the repository assumes no SQL;
  - the component escapes its title.
- `--dry-run` prints the exact file without writing anything, and fails wherever the real write would be refused.

## Guarantees

- Output is deterministic: the same inputs give byte-identical files on every PHP version and on Windows and Linux.
  No clock, no randomness, no machine path; the migration version is explicit input. Case conversion is ASCII-only.
- Names, namespace suffixes, the source directory and every path segment are validated: traversal, absolute paths,
  control characters, adverse Unicode and reserved Windows device names are refused.
- An existing file is never overwritten. The file is written and verified next to its target, then published with
  a hard link that fails on any existing path. Where the filesystem has no hard links, an exclusive create keeps the
  same guarantee. Symbolic links and junctions in the path are refused.
- Concurrent writers of the same file produce exactly one file and no leftover temporary file.
- A failed write removes only the empty directories it created.

## Known limitations

- **TOCTOU.** A second local process with write access to the project can race the path checks by swapping a
  directory before publication. PHP's portable filesystem API has no directory-handle operations.
- **Filesystems.** Tested physically: NTFS, ext4 and FAT (exclusive-create fallback). Not tested physically: exFAT,
  SMB/CIFS, NFS, vboxsf and virtiofs.
- **Case sensitivity.** On case-insensitive filesystems a namespace suffix in a different case lands in the
  existing directory with a namespace that breaks PSR-4 on Linux. The generator does not normalise case.
- **Windows junctions.** They are refused, but reported as a path segment occupied by a non-directory, because PHP
  reports `is_link() === false` for them.
- `make:test` asserts that the named subject class exists, so it fails until that class is written.
- With an authoritative classmap, run `composer dump-autoload -o` after generating classes.

## Verification

- The independent audit GT-FRAMEWORK-074 approved functional commit `316759920471d081b08b5f07e4f90694cea6a0ce`
  after fixing six findings:
  - D1: the repository scaffold failed PHPStan max;
  - D2: policy names beyond the Authorization 64-character rule name;
  - D3: `--dry-run` approving refused targets;
  - D4: no publication on filesystems without hard links;
  - D5: empty directories left by a failed write;
  - D6: locale-dependent snake case on PHP 8.1.

  Each regression fails on the P1 source in public CI.
- CI: 37 tests and 292 assertions on PHP 8.1–8.5 × Ubuntu and Windows. Further jobs cover:
  - Linux symbolic links, FAT and permission tests;
  - the Turkish locale;
  - disposable Composer consumers, with PHPStan max on the generated files and an authoritative classmap;
  - Code Audit and git-meta.

## Requirements

- PHP `>=8.1 <8.6`.
- `gouveatech/console` `^0.1.1`.
- Optional, depending on the generated file: `gouveatech/authorization` `^0.1.0`, `gouveatech/datalayer` `^0.2.0`,
  `gouveatech/mvc` `^0.1.0`, `gouveatech/persistence` `^0.2.0`, `gouveatech/queues` `^0.1.0`,
  `gouveatech/validator` `^0.1.0`, and PHPUnit for `make:test`.
