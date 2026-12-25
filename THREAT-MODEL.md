# Threat model

## Assets

- Files and directories in the configured application checkout.
- Generated PHP source and its namespace/path correspondence.
- Existing developer files that must not be replaced.
- Safe and predictable Console output.

## Inputs

- Class names and namespace suffixes from command-line input.
- Migration versions.
- Project root, source directory, and base namespace supplied by the host
  application when commands are registered.
- Existing filesystem entries and concurrent local filesystem changes.

## Controls

- Strict ASCII class and namespace-segment validation, PHP parser validation,
  portable path checks, and a maximum class-name/content size.
- Fixed command-specific output directories under a canonical existing root.
- Rejection of traversal, absolute paths, symlinks/junctions, reserved Windows
  names, non-directory path collisions, and existing target files.
- Full temporary-file write, flush, hash verification, and atomic no-replace
  publication in the target directory.
- A preview mode that does not create directories or files.
- Deterministic templates with no clock-derived or random output.
- Safe default policy behavior (`supports() === false`, vote `ABSTAIN`) and
  explicit exceptions from unimplemented migration, job, and command stubs.

## Trust boundary and limits

The generator does not execute generated files or shell commands. It assumes
the developer invoking it controls the project checkout. A second local
process with write access could race PHP's path checks by swapping a directory
after canonicalization; PHP's portable filesystem API does not expose the same
directory-handle primitives on Windows and Linux. The writer rechecks the
canonical parent immediately before atomic publication and never accepts a
user-provided destination path.

Generated application code still requires review. P1 does not infer domain
schemas, permissions, payloads, database operations, or route wiring.
