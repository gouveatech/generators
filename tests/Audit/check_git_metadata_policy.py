"""Run with Python 3.9+ and the gtaudit.py from the commit pinned in CI."""

import argparse
import json
import os
import subprocess
import sys
import tempfile
from pathlib import Path


POLICY = Path(__file__).resolve().parents[2] / ".github" / "gtaudit-policy.json"
OWNER = "256850759+angelogouvea-lab@users.noreply.github.com"
OUTSIDER = "outside@example.invalid"


def git(repo, *args, **kwargs):
    return subprocess.run(["git", "-C", str(repo), *args], check=True, text=True,
                          capture_output=True, **kwargs).stdout.strip()


def check(scanner, repo, tree, label, author, committer, trailer, expected):
    commit = git(repo, "commit-tree", tree, input="Synthetic policy fixture\n\n" + trailer + "\n",
                 env=dict(os.environ, GIT_AUTHOR_NAME="Synthetic author", GIT_AUTHOR_EMAIL=author,
                          GIT_COMMITTER_NAME="Synthetic committer", GIT_COMMITTER_EMAIL=committer))
    audit = subprocess.run(
        [sys.executable, "-B", str(scanner), "git-meta", str(repo), "--range", commit,
         "--config", str(POLICY), "--format", "json", "--reproducible", "--lang", "en", "--fail-on", "high"],
        capture_output=True, text=True,
    )
    result = json.loads(audit.stdout)
    observed = sorted((finding["kind"], finding["severity"]) for finding in result["findings"])
    expected_findings = sorted((kind, "high") for kind in expected)
    exit_code = int(bool(expected))
    if (observed != expected_findings or not result["policy_configured"] or result["commits_checked"] != 1
            or (audit.returncode, result["exit_code"]) != (exit_code, exit_code)):
        raise AssertionError(f"{label}: expected {expected_findings} and exit {exit_code}; "
                             f"got {observed} and exit {audit.returncode}")
    print(f"PASS {label}: exit {exit_code}")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("scanner", type=Path, help="path to gtaudit.py")
    scanner = parser.parse_args().scanner.resolve(strict=True)
    cases = [
        ("authorized author and committer", OWNER, OWNER, "", []),
        ("unexpected author", OUTSIDER, OWNER, "", ["unexpected_author"]),
        ("unexpected committer", OWNER, OUTSIDER, "", ["unexpected_committer"]),
        ("third-party co-author", OWNER, OWNER, f"Co-Authored-By: Outside <{OUTSIDER}>",
         ["unauthorized_coauthor"]),
        ("third-party sign-off", OWNER, OWNER, f"Signed-off-by: Outside <{OUTSIDER}>",
         ["unauthorized_signoff"]),
        ("own address in both trailers (scanner contract)", OWNER, OWNER,
         f"Co-Authored-By: Owner <{OWNER}>\nSigned-off-by: Owner <{OWNER}>", []),
    ]
    with tempfile.TemporaryDirectory(prefix="generators-git-policy-") as directory:
        repo = Path(directory)
        git(repo, "init", "--quiet")
        tree = git(repo, "mktree", input="")
        for case in cases:
            check(scanner, repo, tree, *case)


if __name__ == "__main__":
    main()
