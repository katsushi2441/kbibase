#!/usr/bin/env python3
"""exdirect.net の「直接（参照元なし）」の人を、記録の中身で見比べる（読むだけ。collectors/site_traffic.py の visitors() を使う）。
  /usr/bin/python3 scripts/inspect_direct.py 2026-11-16 2026-11-29
"""
import collections, os, sys
sys.path.insert(0, os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "collectors"))
import site_traffic as st

d0, d1 = sys.argv[1], sys.argv[2]
p = os.path.join(st.LOGDIR, "exdirect.net")
paths = sorted(os.path.join(p, f) for f in os.listdir(p) if f.startswith("access-"))
rows, excl = st.visitors("exdirect.net", paths, d0, d1)
by = collections.defaultdict(lambda: collections.Counter())
for r in rows:
    d = r[0]; c = by[d]
    c["来た人"] += 1; c["直接"] += r[4] == "直接（参照元なし）"; c["2p+"] += r[7] >= 2
    c["cart"] += r[9]; c["order"] += r[10]
print("date       来た人 直接 2p+ cart order")
for d in sorted(by):
    c = by[d]; print(d, c["来た人"], c["直接"], c["2p+"], c["cart"], c["order"])
t = collections.Counter()
for c in by.values(): t.update(c)
print("計", dict(t))
ex = collections.Counter()
for d, s, r, n in excl: ex[r] += n
for r, n in ex.most_common(): print(" 除外", r, n)
