#!/usr/bin/env python3
"""
Audit index gate: audit/ is the plugin's long-term record, and audit/README.yaml says what is in it.

Answers two questions:
  1. Is audit/ tidy? Every top-level entry is listed in audit/README.yaml, every listed entry exists,
     and each one says what kind of record it is and when it must be refreshed. A stray snapshot
     (a dated report, a one-off baseline) fails here, so it is either indexed with a refresh rule
     or not committed.
  2. (--release) Is it current? Every entry whose refresh rule is `release` has been updated since
     the previous release tag whenever shipped code changed since that tag. This is the manifest's
     docs-truth rule applied to the readable reports (FEATURE_AUDIT.md, CODE_FLOWS.md, ROLE_MATRIX.md).

Index format (audit/README.yaml):

    version: 1
    plugin: <slug>
    entries:
      - path: manifest.json          # a file or a folder directly under audit/
        kind: map                    # map | ledger | gate-input | report | record | guide
        refresh: every-code-change   # every-code-change | release | when-it-changes | per-release-record
        read_by: bin/build-release.sh (docs-truth gate)
        what: The machine-readable map of hooks, routes, tables and files.

Refresh rules:
  every-code-change   kept current by another gate (the manifest's docs-truth gate); not re-checked here.
  release             must change during each release cycle that changes shipped code (checked with --release).
  when-it-changes     edited with the code or decision it records (ledgers, locks, allowlists, journeys).
  per-release-record  one file added per release (security/<version>.md); never edited afterwards.

Usage:
    python3 bin/check-audit-index.py            # structure only (local CI, pre-push)
    python3 bin/check-audit-index.py --release  # structure + freshness (build-release.sh)
    python3 bin/check-audit-index.py --release --since v2.4.0   # freshness against a given tag
Exit 1 on any problem, with one line per problem.

Process: refresh the `release` reports at each release with /wp-plugin-onboard --refresh (or by hand
from the current code and manifest), commit them, then build. Adding anything to audit/ means adding
an entry here in the same commit. Plans for future work live in plan/, never in audit/.
"""
import os
import re
import subprocess
import sys

KINDS = {'map', 'ledger', 'gate-input', 'report', 'record', 'guide'}
REFRESH = {'every-code-change', 'release', 'when-it-changes', 'per-release-record'}
SHIPPED = ['includes', 'src', 'templates', 'assets', 'blocks', 'build', 'languages']


def git(root, *args):
    return subprocess.run(['git', '-C', root, *args], capture_output=True, text=True).stdout.strip()


def load_index(path):
    """Read the small YAML subset the index uses: a list of flat key: value maps under `entries:`."""
    entries, cur, in_entries = [], None, False
    for raw in open(path, encoding='utf-8'):
        line = raw.split(' #', 1)[0].rstrip() if not raw.lstrip().startswith('#') else ''
        if not line.strip():
            continue
        if re.match(r'^entries:\s*$', line):
            in_entries = True
            continue
        if re.match(r'^[A-Za-z_]+:', line):
            in_entries = False
            continue
        if not in_entries:
            continue
        m = re.match(r'^\s*-\s+([a-z_]+):\s*(.*)$', line)
        if m:
            cur = {m.group(1): m.group(2).strip().strip('"\'')}
            entries.append(cur)
            continue
        m = re.match(r'^\s+([a-z_]+):\s*(.*)$', line)
        if m and cur is not None:
            cur[m.group(1)] = m.group(2).strip().strip('"\'')
    return entries


def previous_tag(root):
    """The newest vX.Y.Z tag reachable from HEAD that does not point at HEAD (the last release)."""
    head = git(root, 'rev-parse', 'HEAD')
    tags = git(root, 'tag', '--merged', 'HEAD', '-l', 'v*').split()
    tags = [t for t in tags if re.fullmatch(r'v\d+\.\d+\.\d+', t) and git(root, 'rev-list', '-n1', t) != head]
    tags.sort(key=lambda t: tuple(int(x) for x in t[1:].split('.')))
    return tags[-1] if tags else ''


def main():
    root = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
    release = '--release' in sys.argv
    audit = os.path.join(root, 'audit')
    index = os.path.join(audit, 'README.yaml')
    problems = []
    if not os.path.isfile(index):
        print('FAIL: audit/README.yaml is missing: every plugin keeps an index of its audit/ record')
        return 1

    entries = load_index(index)
    listed = {}
    for e in entries:
        p = e.get('path', '').rstrip('/')
        if not p:
            problems.append('an index entry has no path')
            continue
        listed[p] = e
        if e.get('kind') not in KINDS:
            problems.append(f'{p}: kind must be one of {sorted(KINDS)} (got {e.get("kind")!r})')
        if e.get('refresh') not in REFRESH:
            problems.append(f'{p}: refresh must be one of {sorted(REFRESH)} (got {e.get("refresh")!r})')
        if len(e.get('what', '')) < 8:
            problems.append(f'{p}: say in one line what it is (what:)')
        if not os.path.exists(os.path.join(audit, p)):
            problems.append(f'{p}: listed in audit/README.yaml but not in audit/')

    tracked = {f.split('/', 2)[1] for f in git(root, 'ls-files', 'audit').split('\n') if f.count('/') >= 1}
    for name in sorted(tracked - {'README.yaml'}):
        if name not in listed:
            problems.append(f'{name}: in audit/ but not in audit/README.yaml (index it with a refresh rule, or remove it)')

    if release:
        tag = sys.argv[sys.argv.index('--since') + 1] if '--since' in sys.argv else previous_tag(root)
        if tag:
            code_changed = git(root, 'diff', '--name-only', tag, 'HEAD', '--', *[d for d in SHIPPED if os.path.exists(os.path.join(root, d))])
            if code_changed:
                for p, e in sorted(listed.items()):
                    if e.get('refresh') != 'release':
                        continue
                    touched = git(root, 'log', '-1', '--format=%h', f'{tag}..HEAD', '--', f'audit/{p}')
                    if not touched:
                        problems.append(f'{p}: refresh is "release" and shipped code changed since {tag}, '
                                        f'but it was not updated since {tag}. Regenerate it (/wp-plugin-onboard --refresh) and commit.')
        else:
            print('    no previous release tag: freshness not checked')

    if problems:
        print(f'FAIL: audit index ({len(problems)} problem(s)):')
        for p in problems:
            print('  - ' + p)
        return 1
    print(f'    audit index OK: {len(listed)} entries{" , all release reports current" if release else ""}')
    return 0


if __name__ == '__main__':
    sys.exit(main())
