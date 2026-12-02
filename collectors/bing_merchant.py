#!/usr/bin/env python3
"""Bing ショッピング（Microsoft Merchant Center・店 X-Direct 50178956）の数字を、広告のつなぎ先（xdirect_ads.sqlite）に足す。

  /usr/bin/python3 collectors/bing_merchant.py [--no-upload]

2026-12-02 ユーザー「落ちた194点なおして、kbibaseに分析データ反映して」。
Microsoft Advertising の API の鍵は無いので、ログイン済みの共有 Chrome（browser-agent-chrome・CDP 19222）で
Merchant Center の画面を読むだけ（押す・変えることはしない）。自分用のタブを開いて、終わったら閉じる。
  - bing_status_daily: 商品の状態（掲載中・審査待ち・期限切れ間近・不承認）。画面のグラフ（2時間ごと・30日分）の各日の最後の値
  - bing_issues_daily: 診断の「商品の問題」の種類ごとの点数（取り込んだ日の写し）
  - bing_policy_daily: 不承認の理由（ポリシー）ごとの点数（取り込んだ日の写し）
  - bing_performance: 無料掲載（Product listings）と広告（Product ads）のクリック・表示の、画面の期間（直近30日）の合計（取り込んだ日の写し）
Chrome が止まっていれば browser-agent-chrome.service（user unit）を起こす。
"""
import argparse, datetime as dt, json, os, re, sqlite3, subprocess, sys, time, urllib.request

import websocket

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import xdirect_ads  # noqa: E402  OUT と upload() を使う

PORT = 19222
Q = "aid=189413304&cid=255196714&uid=169228700&storeId=50178956"
BASE = "https://ui.ads.microsoft.com/campaign/vnext/merchantcenter"
JST = dt.timezone(dt.timedelta(hours=9))
MON = {m: i + 1 for i, m in enumerate("Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec".split())}
SCHEMA = """
CREATE TABLE IF NOT EXISTS bing_status_daily (
  date TEXT PRIMARY KEY, total INTEGER, active INTEGER, pending INTEGER, expiring INTEGER, rejected INTEGER);
CREATE TABLE IF NOT EXISTS bing_issues_daily (date TEXT, issue TEXT, products INTEGER, PRIMARY KEY (date, issue));
CREATE TABLE IF NOT EXISTS bing_policy_daily (date TEXT, policy TEXT, products INTEGER, PRIMARY KEY (date, policy));
CREATE TABLE IF NOT EXISTS bing_performance (
  date TEXT PRIMARY KEY, period TEXT, listings_clicks INTEGER, ads_clicks INTEGER, listings_impressions INTEGER, ads_impressions INTEGER);
"""


def cdp_up():
    try:
        urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/version", timeout=5)
        return
    except Exception:
        subprocess.run(["systemctl", "--user", "start", "browser-agent-chrome.service"], check=False)
    for _ in range(30):
        try:
            urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/version", timeout=5)
            return
        except Exception:
            time.sleep(2)
    raise SystemExit("共有 Chrome（CDP 19222）が起きない")


class Tab:
    def __init__(self):
        req = urllib.request.Request(f"http://127.0.0.1:{PORT}/json/new?about:blank", method="PUT")
        self.t = json.load(urllib.request.urlopen(req))
        self.ws = websocket.create_connection(self.t["webSocketDebuggerUrl"], timeout=90, suppress_origin=True)
        self.n = 0

    def send(self, m, p=None):
        self.n += 1
        self.ws.send(json.dumps({"id": self.n, "method": m, "params": p or {}}))
        while True:
            r = json.loads(self.ws.recv())
            if r.get("id") == self.n:
                return r.get("result", {})

    def js(self, e):
        return (self.send("Runtime.evaluate", {"expression": e, "returnByValue": True}).get("result") or {}).get("value")

    def open(self, url, ready, wait=60):
        self.send("Page.navigate", {"url": url})
        for _ in range(wait):
            time.sleep(1)
            if self.js(ready):
                time.sleep(2)
                return True
        return False

    def close(self):
        try:
            self.ws.close()
            urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/close/{self.t['id']}", timeout=10)
        except Exception:
            pass


def num(s):
    return int(re.sub(r"[^\d]", "", s) or 0)


def read_overview(tab):
    if not tab.open(f"{BASE}?{Q}", "document.querySelectorAll('[aria-label*=\"series 4 of 4\"]').length > 0"):
        raise SystemExit("Merchant Center の概要が開けない（ログインが切れた？）: " + str(tab.js("location.href")))
    labels = tab.js("[...document.querySelectorAll('[aria-label]')].map(e=>e.getAttribute('aria-label'))") or []
    day = {}
    for t in labels:   # 例「2 Nov 2026, 20:26. Rejected, 0.」
        m = re.match(r"^(\d+) (\w{3}) (20\d\d), (\d\d:\d\d)\. (Active|Pending|Expiring|Rejected), ([\d,]+)\.?$", t)
        if m:
            d = f"{m.group(3)}-{MON[m.group(2)]:02d}-{int(m.group(1)):02d}"
            day.setdefault(d, {})[m.group(5)] = (m.group(4), num(m.group(6)))
    status = []
    for d, s in sorted(day.items()):
        v = {k: x[1] for k, x in s.items()}
        a, p, e, r = v.get("Active", 0), v.get("Pending", 0), v.get("Expiring", 0), v.get("Rejected", 0)
        status.append((d, a + p + e + r, a, p, e, r))
    text = tab.js("document.body.innerText") or ""
    perf = {}
    m = re.search(r"Product performance(.*?)What's next", text, re.S)
    if m:
        for kind in ("Clicks", "Impressions"):
            k = re.search(kind + r"\s*\nProduct ads\s*\n([\d,]+)\s*\nProduct listings\s*\n([\d,]+)", m.group(1))
            if k:
                perf[kind] = (num(k.group(1)), num(k.group(2)))
    return status, perf


def read_table(tab, url, ready, pat):
    if not tab.open(url, ready):
        return {}
    text = tab.js("document.body.innerText") or ""
    return {k.strip(): num(v) for k, v in re.findall(pat, text)}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--no-upload", action="store_true")
    a = ap.parse_args()
    cdp_up()
    today = dt.datetime.now(JST).strftime("%Y-%m-%d")
    tab = Tab()
    try:
        status, perf = read_overview(tab)
        issues = read_table(tab, f"{BASE}/diagnostics/productissues?{Q}", "document.body.innerText.includes('Affected products')",
                            r"(?m)^([^\n]+)\nJapan\n([\d,]+)$")
        policy = read_table(tab, f"{BASE}/diagnostics/policyviolationdetails?{Q}&issueCode=EVRejectedErr",
                            "document.body.innerText.includes('total rejected products')",
                            r"(?m)^([^\n]+)\n([\d,]+)\nof [\d,]+ total rejected products$")
    finally:
        tab.close()
    if not status:
        raise SystemExit("商品の状態のグラフが読めない")
    db = sqlite3.connect(xdirect_ads.OUT)
    db.executescript(SCHEMA)
    db.executemany("INSERT OR REPLACE INTO bing_status_daily VALUES (?,?,?,?,?,?)", status)
    db.execute("DELETE FROM bing_issues_daily WHERE date = ?", (today,))
    db.executemany("INSERT INTO bing_issues_daily VALUES (?,?,?)", [(today, k, v) for k, v in issues.items()])
    db.execute("DELETE FROM bing_policy_daily WHERE date = ?", (today,))
    db.executemany("INSERT INTO bing_policy_daily VALUES (?,?,?)", [(today, k, v) for k, v in policy.items()])
    if perf:
        c, i = perf.get("Clicks", (None, None)), perf.get("Impressions", (None, None))
        db.execute("INSERT OR REPLACE INTO bing_performance VALUES (?,?,?,?,?,?)", (today, "直近30日（画面の既定）", c[1], c[0], i[1], i[0]))
    db.execute("INSERT INTO updates VALUES (?,?,?,?)", (dt.datetime.now(JST).strftime("%Y-%m-%d %H:%M:%S"), status[0][0], status[-1][0],
               f"bing status {len(status)} / issues {len(issues)} / policy {len(policy)} / perf {perf}"))
    db.commit()
    ok = db.execute("PRAGMA integrity_check").fetchone()[0]
    db.close()
    if ok != "ok":
        raise SystemExit(f"integrity_check: {ok}")
    out = {"status_days": len(status), "latest": status[-1], "issues": issues, "policy": policy, "perf": perf}
    if not a.no_upload:
        xdirect_ads.upload()
        out["uploaded"] = True
    print(json.dumps(out, ensure_ascii=False))


if __name__ == "__main__":
    main()
