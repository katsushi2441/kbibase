#!/usr/bin/env python3
"""経路の記録（2026-12-04 から kvcart が orders.channel に書く）より前の注文の経路を、simpletrack の記録から埋める。

注文の日時の直後（30秒以内）に /cart/complete を開いた来訪者（simpletrack の訪問者ID）を注文の人とし、
その人の注文より前（30日以内）の記録から、kvcart の kv_channel.php と同じ決まりで入口を決める:
最後に外から来たとき（参照元が外のサイト・広告やメールの印付きの URL）。外から来た記録が無ければ「直接（参照元なし）」。
経路の名前は collectors/site_traffic.py の channel() そのもの。見つからない注文は「（記録なし）」のまま。

  /usr/bin/python3 kbibase/scripts/order_channel_20261204/backfill.py            # 下見
  /usr/bin/python3 kbibase/scripts/order_channel_20261204/backfill.py --apply    # 本番の orders に書く
"""
import argparse, datetime as dt, json, os, re, subprocess, sys, urllib.parse
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, "..", "..", "collectors"))
import site_traffic as T  # noqa: E402
HRUN = "/home/kojima/work/kvcart-sales/gshop_improve_20261203/hrun.py"
SITE = T.SITES["exdirect.net"]["hosts"]
MARK = re.compile(r"[?&#](gclid|gbraid|wbraid|gad_source|srsltid|ref|utm_source)=", re.I)


def hrun(php, extra=()):
    sys.path.insert(0, os.path.dirname(HRUN))
    import hrun as H
    return H.run(php, (), tuple(extra))


def main():
    ap = argparse.ArgumentParser(); ap.add_argument("--apply", action="store_true"); a = ap.parse_args()
    orders = json.loads(hrun(os.path.join(HERE, "orders.php")))
    e = T.env() if hasattr(T, "env") else None
    months = sorted({o["created_at"][:7] for o in orders})
    paths = T.fetch_logs("exdirect.net", months + [m for m in ["2026-10"] if months and months[0] == "2026-11"], e)
    hits = []
    for p in paths:
        for line in open(p, encoding="utf-8", errors="replace"):
            f = [x.strip() for x in line.rstrip("\n").split("|")]
            if len(f) >= 5 and f[1]:
                hits.append((f[0], f[1], f[2], f[3], f[4]))
    hits.sort()
    byvid = {}
    for h in hits:
        byvid.setdefault(h[1], []).append(h)
    plan = []
    for o in orders:
        t0 = dt.datetime.strptime(o["created_at"], "%Y-%m-%d %H:%M:%S")
        cand = [h for h in hits if "/cart/complete" in h[2] and 0 <= (dt.datetime.strptime(h[0], "%Y-%m-%d %H:%M:%S") - t0).total_seconds() <= 30]
        if len(cand) != 1:
            print(o["code"], o["created_at"], "→ 完了ページの記録", len(cand), "件（埋めない）"); continue
        vid = cand[0][1]
        lo = (t0 - dt.timedelta(days=30)).strftime("%Y-%m-%d %H:%M:%S")
        mine = [h for h in byvid[vid] if lo <= h[0] <= o["created_at"]]
        ent = None
        for ts, _, url, ref, ua in mine:
            r = "" if (not ref or ref.split("#")[0] == url.split("#")[0]) else ref
            rh = urllib.parse.urlparse(r).netloc.lower()
            if (rh and rh not in SITE) or (MARK.search(url) and not rh):   # サイトの中のリンクの印（#ref=guide-… 等）は入口にしない
                ent = (ts, url, r)
        if ent is None:
            ent = (mine[0][0], mine[0][2], "") if mine else None
        if ent is None:
            print(o["code"], "→ その人の記録なし"); continue
        ch, det = T.channel(ent[1], ent[2], SITE)
        plan.append({"id": o["id"], "channel": ch, "detail": det})
        print(o["code"], o["created_at"], o["payment"], "→", ch, det, "| 入口", ent[0], ent[1][:90], "| 参照元", ent[2][:60])
    json.dump(plan, open(os.path.join(HERE, "plan.json"), "w"), ensure_ascii=False, indent=1)
    if a.apply and plan:
        import shutil
        tmp = os.path.join(HERE, "kv_tmp_plan.json"); shutil.copy(os.path.join(HERE, "plan.json"), tmp)
        print(hrun(os.path.join(HERE, "apply.php"), (tmp,))); os.remove(tmp)


if __name__ == "__main__":
    main()
