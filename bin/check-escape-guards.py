#!/usr/bin/env python3
"""Guards are never deleted: every audit/escapes.json row names a guard file that exists.

    python3 bin/check-escape-guards.py [--root DIR]

A row of the escape ledger is a bug that reached a customer and the guard written so it cannot come back. A guard
that is deleted, or renamed without the ledger, guards nothing while the ledger still reads as covered.

Each row's `guard` (and `also`) text must name at least one file under tests/, bin/ or audit/, and every named file
must exist. A path with no prefix belongs to the ledger's own plugin. A prefix names another checkout:
`Free <path>` is MediaShield (MS_FREE_DIR or ../mediashield), `Pro <path>` is MediaShield Pro (MS_PRO_DIR or
../mediashield-pro), `learnomy <path>` is Learnomy (LRN_FREE_DIR or ../learnomy). A missing checkout is a failure,
never a silent skip. The PHPUnit guards under tests/unit run in local CI stage 1.4, the journeys in stage 4.1.

Exit 0 clean, 1 refused (one "FAIL: ..." line per problem).
"""
import argparse
import json
import os
import re
import sys

LEDGER = 'audit/escapes.json'
PATH = re.compile(r'(?:\b(Free|Pro|learnomy)\s+)?((?:tests|bin|audit)/[\w./-]+?\.(?:php|sh|py|md|js|json))\b')
CHECKOUTS = {
    'free': ('MS_FREE_DIR', 'mediashield', 'mediashield.php'),
    'pro': ('MS_PRO_DIR', 'mediashield-pro', 'mediashield-pro.php'),
    'learnomy': ('LRN_FREE_DIR', 'learnomy', 'learnomy.php'),
}


def checkout(edition, root):
    env, sibling, main = CHECKOUTS[edition]
    if os.path.isfile(os.path.join(root, main)):
        return root
    for cand in (os.environ.get(env), os.path.join(os.path.dirname(root), sibling)):
        if cand and os.path.isfile(os.path.join(cand, main)):
            return os.path.abspath(cand)
    return ''


def problems(root):
    own = 'pro' if os.path.isfile(os.path.join(root, 'mediashield-pro.php')) else 'free'
    with open(os.path.join(root, LEDGER), encoding='utf-8') as fh:
        data = json.load(fh)
    out = []
    for i, row in enumerate(data['escapes'] if isinstance(data, dict) else data):
        card = row.get('card') or f'row {i}'
        found = PATH.findall(' '.join(str(row.get(k) or '') for k in ('guard', 'also')))
        if not found:
            out.append(f'escape {card} names no guard file ({str(row.get("guard"))[:90]!r})')
        for prefix, path in found:
            edition = prefix.lower() if prefix else own
            base = checkout(edition, root)
            if not base:
                out.append(f'escape {card} names {prefix} {path} and no {edition} checkout was found; '
                           f'set {CHECKOUTS[edition][0]}')
            elif not os.path.isfile(os.path.join(base, path)):
                out.append(f'escape {card}: guard {(prefix + " ") if prefix else ""}{path} does not exist')
    return sorted(set(out))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--root', default=os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    root = os.path.abspath(ap.parse_args().root)
    found = problems(root)
    for p in found:
        print('FAIL: ' + p)
    if found:
        return 1
    print(f'OK every guard named in {LEDGER} exists')
    return 0


if __name__ == '__main__':
    sys.exit(main())
