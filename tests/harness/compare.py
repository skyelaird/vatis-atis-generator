#!/usr/bin/env python3
"""Compare two harness outputs (vATIS internal vs vATIS consuming our endpoints).

    compare.py internal.jsonl external.jsonl

Text must match exactly, except that our text endpoint sends [brackets] as
(parentheses) on purpose (vATIS strips brackets from external replies).
Voice must match after collapsing runs of full stops: vATIS tidies '. . .'
runs (left by empty weather items) on its own voice but not on an external
reply, and we tidy them on ours. Exit code 1 on any difference.
"""
import json, re, sys

def load(path):
    s = open(path, encoding='utf-8').read(); dec = json.JSONDecoder(); i = 0; out = []
    while i < len(s):
        while i < len(s) and s[i].isspace(): i += 1
        if i >= len(s): break
        o, i = dec.raw_decode(s, i); out.append(o)
    return out

ws = lambda x: re.sub(r'\s+', ' ', x or '').strip()
tn = lambda x: ws((x or '').replace('[', '(').replace(']', ')'))
vn = lambda x: ws(re.sub(r'\.(\s*\.)+', '.', (x or '').replace('[', '').replace(']', '')))

a, b = load(sys.argv[1]), load(sys.argv[2])
if len(a) != len(b):
    print(f'different number of cases: {len(a)} vs {len(b)}'); sys.exit(1)
t = sum(tn(x['text']) == tn(y['text']) for x, y in zip(a, b))
v = sum(vn(x['voice']) == vn(y['voice']) for x, y in zip(a, b))
print(f'text {t}/{len(a)}  voice {v}/{len(a)}')
shown = 0
for x, y in zip(a, b):
    for k, n in (('text', tn), ('voice', vn)):
        if n(x[k]) != n(y[k]) and shown < 3:
            shown += 1
            print(f'METAR {x["metar"]}\n  vATIS {k}: {n(x[k])}\n  ours  {k}: {n(y[k])}')
sys.exit(0 if t == v == len(a) else 1)
