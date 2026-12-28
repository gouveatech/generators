# Changelog

## 0.2.0 — 2026-12-28

- The license is now source-available under MIT + Commons Clause 1.0 + GouveaTech Commercial Integration and
  Attribution Addendum 1.0. Earlier releases (`v0.1.0`) remain under their original MIT terms.
- Composer requirements now accept the source-available releases of: `gouveatech/console` ^0.1.1 || ^0.2.0.
- PHP code, APIs and behavior are unchanged.

## 0.1.0 — 2026-12-26

First stable release. It contains the P1 implementation (GT-FRAMEWORK-073) and the
corrections of the independent P2 audit (GT-FRAMEWORK-074).

### P2 audit (GT-FRAMEWORK-074)

- Fixed: the generated repository failed PHPStan at the maximum level
  (`property.onlyWritten`); the connection is now `protected readonly`.
- Fixed: `make:policy` accepted names whose rule name exceeded the 64-character
  Authorization contract, which `AuthorizationManager` rejects at runtime.
- Fixed: `--dry-run` reported success for a target the real run refuses.
- Fixed: on a filesystem without hard links every write failed with a
  misleading "existing path" message; publication now falls back to an
  exclusive create that keeps the no-replacement guarantee.
- Fixed: a failed write left the directories it had created.
- Fixed: snake case followed the C locale on PHP 8.1 (`tr_TR.ISO-8859-9`
  turned `I` into a non-ASCII byte in migration filenames and policy names).
- Added `ProjectWriter::assertWritable()`, platform-independent SHA-256 golden
  tests, process concurrency tests, Linux symbolic-link, FAT and permission
  tests, and disposable Composer consumers in CI.

### P1 (GT-FRAMEWORK-073)

- Added deterministic Console-integrated `make:*` scaffolds for migrations,
  controllers, repositories, validators, policies, components, jobs, commands,
  and PHPUnit tests.
- Added safe project-root confinement, preview mode, no-overwrite publication,
  Windows/Linux portable path checks, tests, and PHP 8.1–8.5 CI.
