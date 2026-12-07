#!/usr/bin/env python3
"""2日シリーズ（kappstore /ai-2days…・exbridge.jp の 2days 記事）に、Search Console でどんな検索語句が付いているかを直接見る。"""
import sys, json, re, urllib.request, urllib.parse, urllib.error
sys.path.insert(0, "collectors"); import site_traffic as st
sys.path.insert(0, st.GSC_DIR)
from gsc_oauth import access_token
tok = access_token()
def q(prop, body):
    req = urllib.request.Request(
        f"https://www.googleapis.com/webmasters/v3/sites/{urllib.parse.quote(prop, safe='')}/searchAnalytics/query",
        data=json.dumps({**body, "rowLimit": 25000}).encode(),
        headers={"Authorization": f"Bearer {tok}", "Content-Type": "application/json"})
    try:
        return json.loads(urllib.request.urlopen(req, timeout=120).read()).get("rows", [])
    except urllib.error.HTTPError as e:
        print("ERR", prop, e.code, e.read()[:200]); return []
flt = lambda expr: [{"filters": [{"dimension": "page", "operator": "includingRegex", "expression": expr}]}]
for prop, expr in (("https://kappstore.exbridge.jp/", "ai-2days"), ("sc-domain:exbridge.jp", "2days"), ("https://exbridge.jp/", "2days")):
    base = {"startDate": "2026-11-25", "endDate": "2026-12-07", "dataState": "all", "dimensionFilterGroups": flt(expr)}
    pages = q(prop, {**base, "dimensions": ["page"]})
    qs = q(prop, {**base, "dimensions": ["query", "page"]})
    print(f"\n=== {prop}  ページ {len(pages)}  語句の行 {len(qs)}")
    for r in sorted(pages, key=lambda r: -r["impressions"]):
        print(f"  P click={int(r['clicks'])} imp={int(r['impressions'])} pos={r['position']:.1f} {re.sub(r'^https?://[^/]+','',r['keys'][0])}")
    for r in sorted(qs, key=lambda r: (-r["clicks"], -r["impressions"])):
        print(f"  Q click={int(r['clicks'])} imp={int(r['impressions'])} pos={r['position']:.1f} 「{r['keys'][0]}」 {re.sub(r'^https?://[^/]+','',r['keys'][1])}")
