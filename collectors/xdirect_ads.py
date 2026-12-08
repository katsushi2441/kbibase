#!/usr/bin/env python3
"""X-Direct の広告と Google ショッピング（無料・広告）の数字を SQLite にためて、Kurage BI Base のつなぎ先に置く。

  /usr/bin/python3 collectors/xdirect_ads.py [--days 35] [--no-upload]

読むだけ（Google 広告 API・Merchant API とも、取得しかしない）。
  - Google 広告: キャンペーン別・日別、検索語句、ショッピング広告の商品別（費用つき）、
    検索広告の着地ページ別（費用つき。商品ページなら商品ID。2026-12-02 から）
  - Merchant Center: 商品別の無料リスティングのクリック（marketing_method=ORGANIC）、
    掲載の状態（承認・不承認の点数と理由。実行した日の写し）
直近 --days 日（既定 35 日。成果はクリックした日に計上され、クリックから30日後の注文まで数えるので、その幅を毎回取り直す。14日だった頃は 12/2 の成果が入らなかった）を消して入れ直す。初回は --days 90 で。
ためたファイルは outputs/xdirect_ads.sqlite。heteml の ~/kbibase_data/xdirect_ads.sqlite へ .new で送ってから名前を付け替える。

認証は手元のファイルだけを読む（このリポジトリには入れない）:
  GOOGLE_ADS_YAML（既定 /home/kojima/work/googleads/google-ads.yaml）
  MC_OAUTH_JSON（既定 ~/.config/kurage-mc-oauth.json）と googleads/client_secret_*.json
  heteml の SSH は aixec/.env の HETEML_SSH_*。
"""
import argparse, collections, re, datetime as dt, glob, json, os, sqlite3, subprocess, sys, urllib.error, urllib.parse, urllib.request
import warnings

warnings.filterwarnings("ignore")
HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
OUT = os.path.join(ROOT, "outputs", "xdirect_ads.sqlite")
ADS_CID = os.environ.get("XDIRECT_ADS_CID", "1347864429")
MC_ID = os.environ.get("XDIRECT_MC_ID", "8694054")
GOOGLE_ADS_YAML = os.environ.get("GOOGLE_ADS_YAML", "/home/kojima/work/googleads/google-ads.yaml")
MC_OAUTH_JSON = os.path.expanduser(os.environ.get("MC_OAUTH_JSON", "~/.config/kurage-mc-oauth.json"))
CLIENT_DIR = os.path.dirname(GOOGLE_ADS_YAML)
ENV_FILE = os.environ.get("HETEML_ENV", "/home/kojima/work/aixec/.env")
JST = dt.timezone(dt.timedelta(hours=9))

SCHEMA = """
CREATE TABLE IF NOT EXISTS ads_campaign_daily (
  date TEXT, campaign_id TEXT, campaign TEXT, channel TEXT, status TEXT,
  impressions INTEGER, clicks INTEGER, cost_yen REAL, conversions REAL, conv_value_yen REAL,
  PRIMARY KEY (date, campaign_id));
CREATE TABLE IF NOT EXISTS ads_search_terms_daily (
  date TEXT, campaign TEXT, search_term TEXT,
  impressions INTEGER, clicks INTEGER, cost_yen REAL, conversions REAL);
CREATE INDEX IF NOT EXISTS ix_terms_date ON ads_search_terms_daily(date);
CREATE TABLE IF NOT EXISTS shopping_products_daily (
  date TEXT, kind TEXT, offer_id TEXT, title TEXT,
  impressions INTEGER, clicks INTEGER, cost_yen REAL, conversions REAL, conv_value_yen REAL);
CREATE INDEX IF NOT EXISTS ix_shop_date ON shopping_products_daily(date, kind);
CREATE TABLE IF NOT EXISTS ads_landing_daily (
  date TEXT, campaign TEXT, channel TEXT, url TEXT, offer_id TEXT, title TEXT,
  impressions INTEGER, clicks INTEGER, cost_yen REAL, conversions REAL, conv_value_yen REAL);
CREATE INDEX IF NOT EXISTS ix_landing_date ON ads_landing_daily(date);
CREATE TABLE IF NOT EXISTS mc_status_daily (
  date TEXT PRIMARY KEY, total INTEGER, eligible INTEGER, disapproved INTEGER, pending INTEGER, account_issues INTEGER);
CREATE TABLE IF NOT EXISTS mc_issues_daily (
  date TEXT, issue_code TEXT, products INTEGER, PRIMARY KEY (date, issue_code));
CREATE TABLE IF NOT EXISTS ads_settings_daily (
  date TEXT, campaign_id TEXT, campaign TEXT, channel TEXT, status TEXT, budget_yen REAL, bids TEXT,
  PRIMARY KEY (date, campaign_id));
CREATE TABLE IF NOT EXISTS ads_changes (
  changed_at TEXT, campaign TEXT, kind TEXT, target TEXT, before TEXT, after TEXT, items INTEGER, client TEXT,
  PRIMARY KEY (changed_at, campaign, kind, target, before, after));
CREATE TABLE IF NOT EXISTS updates (
  updated_at TEXT, from_date TEXT, to_date TEXT, note TEXT);
"""


# ---------- Google 広告 ----------
def ads_rows(days_from, days_to):
    from google.ads.googleads.client import GoogleAdsClient
    ga = GoogleAdsClient.load_from_storage(GOOGLE_ADS_YAML).get_service("GoogleAdsService")
    rng = f"segments.date BETWEEN '{days_from}' AND '{days_to}'"
    camp = []
    for r in ga.search(customer_id=ADS_CID, query=f"""
        SELECT segments.date, campaign.id, campaign.name, campaign.advertising_channel_type, campaign.status,
               metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions, metrics.conversions_value
        FROM campaign WHERE {rng} AND metrics.impressions > 0"""):
        m = r.metrics
        camp.append((r.segments.date, str(r.campaign.id), r.campaign.name, r.campaign.advertising_channel_type.name,
                     r.campaign.status.name, m.impressions, m.clicks, round(m.cost_micros / 1e6, 2), m.conversions, m.conversions_value))
    terms = []
    for r in ga.search(customer_id=ADS_CID, query=f"""
        SELECT segments.date, campaign.name, search_term_view.search_term,
               metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions
        FROM search_term_view WHERE {rng} AND metrics.clicks > 0"""):
        m = r.metrics
        terms.append((r.segments.date, r.campaign.name, r.search_term_view.search_term,
                      m.impressions, m.clicks, round(m.cost_micros / 1e6, 2), m.conversions))
    prods = collections.defaultdict(lambda: [None, 0, 0, 0.0, 0.0, 0.0])
    for r in ga.search(customer_id=ADS_CID, query=f"""
        SELECT segments.date, segments.product_item_id, segments.product_title,
               metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions, metrics.conversions_value
        FROM shopping_performance_view WHERE {rng} AND metrics.impressions > 0"""):
        m = r.metrics
        k = (r.segments.date, r.segments.product_item_id)
        p = prods[k]
        p[0] = p[0] or r.segments.product_title
        p[1] += m.impressions; p[2] += m.clicks; p[3] += m.cost_micros / 1e6; p[4] += m.conversions; p[5] += m.conversions_value
    shop = [(d, "広告", oid, p[0], p[1], p[2], round(p[3], 2), p[4], p[5]) for (d, oid), p in prods.items()]
    # 検索広告（文字の広告）の着地ページ別。ショッピングの商品別の数字には入らないので別にためる（2026-12-02
    # ユーザー「キャンペーン別に広告単価57円があるのに、クリックの多い商品にはそんな広告費がない」）
    land = collections.defaultdict(lambda: [0, 0, 0.0, 0.0, 0.0])
    for r in ga.search(customer_id=ADS_CID, query=f"""
        SELECT segments.date, campaign.name, campaign.advertising_channel_type, landing_page_view.unexpanded_final_url,
               metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions, metrics.conversions_value
        FROM landing_page_view WHERE {rng} AND campaign.advertising_channel_type = 'SEARCH' AND metrics.impressions > 0"""):
        m = r.metrics
        l = land[(r.segments.date, r.campaign.name, r.campaign.advertising_channel_type.name, r.landing_page_view.unexpanded_final_url)]
        l[0] += m.impressions; l[1] += m.clicks; l[2] += m.cost_micros / 1e6; l[3] += m.conversions; l[4] += m.conversions_value
    landing = []
    for (d, c, ch, url), l in land.items():
        mm = re.search(r"/product/(\d+)", url or "")
        landing.append([d, c, ch, url, mm.group(1) if mm else None, None, l[0], l[1], round(l[2], 2), l[3], l[4]])
    return camp, terms, shop, landing


# ---------- 広告の設定（予算・入札）と変更の記録（2026-12-03 ユーザー「kbibaseに反映して」）----------
def _yen(m):
    return None if m is None else round(m / 1e6, 1)


def ads_settings(today):
    """今日の時点の、キャンペーンごとの状態・1日の予算・入札（広告グループ・商品グループの入札。同じ値はまとめる）。"""
    from google.ads.googleads.client import GoogleAdsClient
    ga = GoogleAdsClient.load_from_storage(GOOGLE_ADS_YAML).get_service("GoogleAdsService")
    camps = {}
    for r in ga.search(customer_id=ADS_CID, query="""SELECT campaign.id, campaign.name, campaign.advertising_channel_type, campaign.status,
            campaign_budget.amount_micros FROM campaign WHERE campaign.status != 'REMOVED'"""):
        camps[r.campaign.id] = [r.campaign.name, r.campaign.advertising_channel_type.name, r.campaign.status.name,
                                _yen(r.campaign_budget.amount_micros), collections.Counter()]
    for r in ga.search(customer_id=ADS_CID, query="""SELECT campaign.id, ad_group.status, ad_group.cpc_bid_micros FROM ad_group
            WHERE campaign.status != 'REMOVED' AND ad_group.status = 'ENABLED'"""):
        camps[r.campaign.id][4][f"広告グループ {_yen(r.ad_group.cpc_bid_micros):g}円"] += 1
    for r in ga.search(customer_id=ADS_CID, query="""SELECT campaign.id, ad_group_criterion.listing_group.case_value.product_custom_attribute.value,
            ad_group_criterion.cpc_bid_micros, ad_group_criterion.negative FROM ad_group_criterion
            WHERE campaign.status != 'REMOVED' AND ad_group.status = 'ENABLED' AND ad_group_criterion.type = 'LISTING_GROUP'
            AND ad_group_criterion.listing_group.type = 'UNIT' AND ad_group_criterion.status != 'REMOVED'"""):
        a = r.ad_group_criterion
        v = a.listing_group.case_value.product_custom_attribute.value or "それ以外"
        camps[r.campaign.id][4][f"商品 {v} " + ("除外" if a.negative else f"{_yen(a.cpc_bid_micros):g}円")] += 1
    rows = []
    for cid, (name, ch, st, bud, bids) in camps.items():
        txt = " / ".join(f"{k}" + (f" ×{n}" if n > 1 else "") for k, n in sorted(bids.items()))
        rows.append((today, str(cid), name, ch, st, bud, txt))
    return rows


def ads_changes():
    """Google 広告の変更の記録（API で取れるのは直近30日）。予算・入札・状態の変更を、同じ時刻・同じ中身はまとめて件数に。"""
    from google.ads.googleads.client import GoogleAdsClient
    ga = GoogleAdsClient.load_from_storage(GOOGLE_ADS_YAML).get_service("GoogleAdsService")
    names, by_budget = {}, {}
    for r in ga.search(customer_id=ADS_CID, query="SELECT campaign.id, campaign.name, campaign.campaign_budget FROM campaign"):
        names[f"customers/{ADS_CID}/campaigns/{r.campaign.id}"] = r.campaign.name
        by_budget[r.campaign.campaign_budget] = r.campaign.name
    now = dt.datetime.now(JST)
    lo, hi = (now - dt.timedelta(days=29)).strftime("%Y-%m-%d"), (now + dt.timedelta(days=1)).strftime("%Y-%m-%d")
    agg = collections.Counter()
    for r in ga.search(customer_id=ADS_CID, query=f"""SELECT change_event.change_date_time, change_event.change_resource_type,
            change_event.change_resource_name, change_event.changed_fields, change_event.old_resource, change_event.new_resource,
            change_event.campaign, change_event.client_type FROM change_event
            WHERE change_event.change_date_time >= '{lo}' AND change_event.change_date_time <= '{hi}'
            AND change_event.change_resource_type IN ('CAMPAIGN_BUDGET', 'CAMPAIGN', 'AD_GROUP', 'AD_GROUP_CRITERION')
            ORDER BY change_event.change_date_time LIMIT 10000"""):
        e = r.change_event
        t = e.change_date_time[:16]
        kind = e.change_resource_type.name
        paths = set(e.changed_fields.paths)
        camp = names.get(e.campaign) or by_budget.get(e.change_resource_name) or ""
        o, n = e.old_resource, e.new_resource
        if kind == "CAMPAIGN_BUDGET" and "amount_micros" in paths:
            item = ("1日の予算", "", _yen(o.campaign_budget.amount_micros) if o.campaign_budget.amount_micros else "（新規）", _yen(n.campaign_budget.amount_micros))
        elif kind == "CAMPAIGN" and "status" in paths:
            item = ("キャンペーンの状態", "", o.campaign.status.name if o.campaign.status else "（新規）", n.campaign.status.name)
        elif kind == "AD_GROUP" and "cpc_bid_micros" in paths:
            item = ("入札（広告グループ）", "", _yen(o.ad_group.cpc_bid_micros), _yen(n.ad_group.cpc_bid_micros))
        elif kind == "AD_GROUP" and "status" in paths:
            item = ("広告グループの状態", "", o.ad_group.status.name, n.ad_group.status.name)
        elif kind == "AD_GROUP_CRITERION" and "cpc_bid_micros" in paths and (o.ad_group_criterion.listing_group.type or n.ad_group_criterion.listing_group.type):
            v = n.ad_group_criterion.listing_group.case_value.product_custom_attribute.value or o.ad_group_criterion.listing_group.case_value.product_custom_attribute.value
            item = ("入札（商品グループ）", v or "それ以外", _yen(o.ad_group_criterion.cpc_bid_micros), _yen(n.ad_group_criterion.cpc_bid_micros))
        else:
            continue
        def f(v):
            return "（新規）" if v in (None, 0, 0.0) else (f"{v:g}円" if isinstance(v, float) else str(v))
        agg[(t, camp, item[0], item[1], f(item[2]), f(item[3]), e.client_type.name)] += 1
    return [(t, c, k, tg, b, a, n, cl) for (t, c, k, tg, b, a, cl), n in sorted(agg.items())]


# ---------- Merchant Center ----------
def mc_session():
    tok = json.load(open(MC_OAUTH_JSON))
    cs = sorted(glob.glob(os.path.join(CLIENT_DIR, "client_secret_*.json")))[0]
    cl = json.load(open(cs))["installed"]
    r = json.load(urllib.request.urlopen("https://oauth2.googleapis.com/token", urllib.parse.urlencode(
        {"client_id": cl["client_id"], "client_secret": cl["client_secret"], "refresh_token": tok["refresh_token"],
         "grant_type": "refresh_token"}).encode(), timeout=60))
    H = {"Authorization": "Bearer " + r["access_token"], "Content-Type": "application/json"}

    def call(u, body=None):
        req = urllib.request.Request(u, headers=H, data=json.dumps(body).encode() if body is not None else None)
        try:
            return json.load(urllib.request.urlopen(req, timeout=180))
        except urllib.error.HTTPError as e:
            raise SystemExit(f"Merchant API {e.code} {u}\n{e.read().decode()[:600]}")

    def report(query):
        page = None
        while True:
            d = call(f"https://merchantapi.googleapis.com/reports/v1/accounts/{MC_ID}/reports:search",
                     {"query": query, "pageSize": 1000, **({"pageToken": page} if page else {})})
            for row in d.get("results", []):
                yield next(iter(row.values()))
            page = d.get("nextPageToken")
            if not page:
                return
    return call, report


def mc_rows(days_from, days_to):
    call, report = mc_session()
    free = collections.defaultdict(lambda: [None, 0, 0, 0.0, 0.0])
    for p in report(f"""SELECT date, marketing_method, offer_id, title, clicks, impressions, conversions, conversion_value
                        FROM product_performance_view WHERE date BETWEEN '{days_from}' AND '{days_to}'"""):
        if p.get("marketingMethod") != "ORGANIC":
            continue  # 広告の分は Google 広告側（費用つき）を使う
        d = p["date"]; day = f"{d['year']:04d}-{d['month']:02d}-{d['day']:02d}"
        f = free[(day, p.get("offerId"))]
        f[0] = f[0] or p.get("title")
        f[1] += int(p.get("impressions", 0)); f[2] += int(p.get("clicks", 0)); f[3] += float(p.get("conversions", 0))
        f[4] += int((p.get("conversionValue") or {}).get("amountMicros", 0)) / 1e6
    shop = [(day, "無料", oid, f[0], f[1], f[2], 0.0, f[3], f[4]) for (day, oid), f in free.items()]

    st = collections.Counter(); iss = collections.Counter(); n = 0
    for p in report("SELECT id, aggregated_reporting_context_status, item_issues FROM product_view"):
        n += 1
        st[p.get("aggregatedReportingContextStatus")] += 1
        for i in p.get("itemIssues", []):
            ctx = (i.get("severity", {}).get("severityPerReportingContext") or [{}])
            if any(c.get("disapprovedCountries") for c in ctx):
                iss[i.get("type", {}).get("code")] += 1
    acc = call(f"https://merchantapi.googleapis.com/accounts/v1/accounts/{MC_ID}/issues?languageCode=ja&timeZone=Asia/Tokyo")
    status = (n, st.get("ELIGIBLE", 0) + st.get("ELIGIBLE_LIMITED", 0), st.get("NOT_ELIGIBLE_OR_DISAPPROVED", 0),
              st.get("PENDING", 0), len(acc.get("accountIssues", []) or []))
    return shop, status, iss


# ---------- 保存と配置 ----------
def fill_titles(landing, shop):
    """着地ページの商品の名前を、ショッピングの数字（今回分）と Merchant Center の商品から入れる"""
    t = {oid: title for _, _, oid, title, *_ in shop if title}
    need = sorted({l[4] for l in landing if l[4] and l[4] not in t})
    if need:
        _, report = mc_session()
        for i in range(0, len(need), 200):
            q = "SELECT id, offer_id, title FROM product_view WHERE offer_id IN (" + ",".join(f"'{x}'" for x in need[i:i + 200]) + ")"
            for p in report(q):
                t.setdefault(p.get("offerId"), p.get("title"))
    for l in landing:
        l[5] = t.get(l[4])
    return [tuple(l) for l in landing]


def save(days_from, days_to, camp, terms, shop, status, iss, today, landing=(), settings=(), changes=()):
    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    db = sqlite3.connect(OUT)
    db.executescript(SCHEMA)
    w = (days_from, days_to)
    db.execute("DELETE FROM ads_campaign_daily WHERE date BETWEEN ? AND ?", w)
    db.execute("DELETE FROM ads_search_terms_daily WHERE date BETWEEN ? AND ?", w)
    db.execute("DELETE FROM shopping_products_daily WHERE date BETWEEN ? AND ?", w)
    db.execute("DELETE FROM ads_landing_daily WHERE date BETWEEN ? AND ?", w)
    db.executemany("INSERT INTO ads_landing_daily VALUES (?,?,?,?,?,?,?,?,?,?,?)", landing)
    db.executemany("INSERT INTO ads_campaign_daily VALUES (?,?,?,?,?,?,?,?,?,?)", camp)
    db.executemany("INSERT INTO ads_search_terms_daily VALUES (?,?,?,?,?,?,?)", terms)
    db.executemany("INSERT INTO shopping_products_daily VALUES (?,?,?,?,?,?,?,?,?)", shop)
    db.execute("INSERT OR REPLACE INTO mc_status_daily VALUES (?,?,?,?,?,?)", (today, *status))
    db.execute("DELETE FROM ads_settings_daily WHERE date = ?", (today,))
    db.executemany("INSERT INTO ads_settings_daily VALUES (?,?,?,?,?,?,?)", settings)
    db.executemany("INSERT OR REPLACE INTO ads_changes VALUES (?,?,?,?,?,?,?,?)", changes)
    db.execute("DELETE FROM mc_issues_daily WHERE date = ?", (today,))
    db.executemany("INSERT INTO mc_issues_daily VALUES (?,?,?)", [(today, k, v) for k, v in iss.items()])
    db.execute("INSERT INTO updates VALUES (?,?,?,?)", (dt.datetime.now(JST).strftime("%Y-%m-%d %H:%M:%S"), days_from, days_to,
               f"campaign {len(camp)} / terms {len(terms)} / shopping {len(shop)} / landing {len(landing)} / settings {len(settings)} / changes {len(changes)}"))
    db.commit()
    ok = db.execute("PRAGMA integrity_check").fetchone()[0]
    db.execute("VACUUM")
    db.close()
    if ok != "ok":
        raise SystemExit(f"integrity_check: {ok}")


def upload():
    env = {}
    for line in open(ENV_FILE, encoding="utf-8"):
        if "=" in line and not line.lstrip().startswith("#"):
            k, v = line.rstrip("\n").split("=", 1)
            env[k.strip()] = v.strip().strip('"').strip("'")
    e = dict(os.environ, SSHPASS=env["HETEML_SSH_PASS"])
    port, dest = env.get("HETEML_SSH_PORT", "22"), f"{env['HETEML_SSH_USER']}@{env['HETEML_SSH_HOST']}"
    opt = ["-o", "StrictHostKeyChecking=no"]
    subprocess.run(["sshpass", "-e", "ssh", *opt, "-p", port, dest, "mkdir -p kbibase_data && chmod 700 kbibase_data"], env=e, check=True)
    subprocess.run(["sshpass", "-e", "scp", *opt, "-P", port, OUT, f"{dest}:kbibase_data/xdirect_ads.sqlite.new"], env=e, check=True)
    subprocess.run(["sshpass", "-e", "ssh", *opt, "-p", port, dest,
                    "cd kbibase_data && chmod 600 xdirect_ads.sqlite.new && mv -f xdirect_ads.sqlite.new xdirect_ads.sqlite && ls -l xdirect_ads.sqlite"],
                   env=e, check=True)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--days", type=int, default=35)
    ap.add_argument("--no-upload", action="store_true")
    a = ap.parse_args()
    now = dt.datetime.now(JST)
    today = now.strftime("%Y-%m-%d")
    # 今日の分も入れる（途中までの数字。取り込むたびに入れ直す）。2026-12-03 ユーザー「最新のデータになるのはいつ？」で、
    # 期間「今日」の広告が常に空だったため（それまでは昨日まで）。
    days_to = today
    days_from = (now - dt.timedelta(days=a.days)).strftime("%Y-%m-%d")
    camp, terms, ads_shop, landing = ads_rows(days_from, days_to)
    free_shop, status, iss = mc_rows(days_from, days_to)
    landing = fill_titles(landing, ads_shop + free_shop)
    settings, changes = ads_settings(today), ads_changes()
    save(days_from, days_to, camp, terms, ads_shop + free_shop, status, iss, today, landing, settings, changes)
    summary = {"from": days_from, "to": days_to, "campaign_rows": len(camp), "search_terms": len(terms),
               "shopping_ads_rows": len(ads_shop), "shopping_free_rows": len(free_shop), "search_landing_rows": len(landing), "settings": len(settings), "changes": len(changes),
               "mc": dict(zip(["total", "eligible", "disapproved", "pending", "account_issues"], status))}
    if not a.no_upload:
        upload()
        summary["uploaded"] = True
    print(json.dumps(summary, ensure_ascii=False))


if __name__ == "__main__":
    main()
