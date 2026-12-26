# Security policy

## Supported versions

| Version | Supported |
|---|---|
| 0.1.x | Yes |

## Scope

Generators writes source files only below the existing project root supplied
when `MakeCommands` is registered. Names, namespace suffixes, source-directory
configuration, migration versions, and derived filenames are validated before
use. CLI values cannot set an absolute output path.

Existing targets are never overwritten. Files are first written and checked in
the target directory, then published with a same-directory hard link, which
fails if the destination already exists. On a filesystem without hard links the
writer never falls back to a rename, which could replace a file: it creates the
target with an exclusive create, which fails on any existing path, symbolic
links included, verifies the content and removes the file if it is incomplete.
`--dry-run` renders the same content without filesystem writes and fails where
the real write would be refused.

Symbolic links and junctions in output directory segments are rejected, and
each resolved directory must remain below the canonical project root. The
generator is intended for a developer-controlled checkout. As with ordinary
PHP path operations, it cannot provide an OS-level directory-handle guarantee
against another local process with write access racing path replacement.

Generated code is application source. Review and complete every scaffold
before running migrations, registering policies, dispatching jobs, or exposing
commands. Stubs that could otherwise silently approve or succeed fail closed.

## Reporting

Please report security issues privately through the repository's GitHub
Security Advisories page. Do not include credentials or real customer data.
