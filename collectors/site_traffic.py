#!/usr/bin/env python3
"""exdirect.net（X-Direct）と kappstore に「本当に来た人」と、その経路を数えて SQLite にためる。
Search Console の数字（検索・画像のクリック、商品の表示、検索語句）も同じファイルに入れる。

  /usr/bin/python3 collectors/site_traffic.py [--days 14] [--no-upload]

読むだけ。
  - アクセスの記録: heteml の simpletrack の記録（access-YYYY-MM.log）を FTP で取る。
    前回の続きから取り足す（curl -C -）ので、毎回まるごとは取らない。
    1行 = 「日時 | 訪問者ID | URL | 参照元 | UA | 題名」。訪問者IDは simpletrack が作るハッシュで、個人は分からない。
  - Search Console: googleads/gsc_oauth.py のトークンで searchAnalytics を読む（2〜3日遅れで確定する）。
直近 --days 日（既定 14 日）を消して入れ直す。初回は --days 90 で。
ためたファイルは outputs/site_traffic.sqlite。heteml の ~/kbibase_data/site_traffic.sqlite へ .new で送ってから名前を付け替える。

「人」の数え方（巡回を除く決まり。kappstore の scripts/access_report.py と media mesh に合わせた）:
  1. UA にボット・巡回の語があるもの、UA が空のものを除く
  2. その日1回だけ来て、参照元が検索エンジンで、着地URLに ?ref= が付いているか UA が「X11; Linux x86_64」のもの
     （検索を名乗る巡回）を除く
  （この記録は、参照元が分からないとき開いたページ自身の URL を参照元の欄に入れる。参照元＝そのページ自身は「参照元なし」と読む）
  3. その日1回だけ来て、参照元が同じサイトの別のページのものを除く
  3'. kappstore で、その日1回だけ・参照元なしで ref 付きの URL に着くもの（店の巡回。約7分おきに来る）を除く
  4. http:// の ref 付きURLにサイトのトップを参照元として着くもの（誘導枠のリンクをたどる巡回）を除く
  5. 参照元なしの開き方だけを、3時間以上にわたって繰り返すもの（開き直しを繰り返す巡回）を除く
  6. 参照元なしで、注文・カートの画面にいきなり着くものを除く
  7. パソコンの Chrome を名乗るのに、版番号が「133.0.6943.141」のように省略されていないものを除く
     （本物のパソコンの Chrome は 2022年の v101 から「Chrome/158.0.0.0」としか名乗らない。exdirect.net 11/16〜29 で、
     検索・広告から来た 2622人のうち2人だけ・カートまで進んだ人は0人。直接に206人・自社サイトからに257人いた）
  8. 経路が「直接（参照元なし）」で、トップ以外のページに着き、パソコンの Chrome 148〜150 を名乗るものを除く
     （exdirect.net 11/16〜29 の「直接」1803人のうち908人。検索・広告から来た人では2622人のうち16人・カートは0人。
     11/17 は1日465人で、夜中も1時間に20人前後が1ページずつ、旧スマホ用の /phone/ の一覧や関係のない商品を開いた）
  7・8 はカート・注文の画面まで進んだ人には当てない。
  9. exdirect.net で、経路が「直接（参照元なし）」で1ページだけの人を除く（2026-12-08。見分けられない巡回が混じるため。
     ブックマークでトップだけ見て帰った人も一緒に除く。カート・注文まで進んだ人は2ページ以上なので除かれない）
  除いた人数は excluded_daily に理由ごとに残す。
経路は、その日の最初のページ（着地）の参照元と URL の印で決める:
  gclid 等 → Google 広告 / srsltid → Google 商品の無料掲載（参照元が Yahoo・Bing・楽天などの検索・サイトの中ならそちら） / 参照元 google → Google 検索 / yahoo・bing・その他の検索 /
  ChatGPT など → AI / t.co・x.com → X / ref=mail-… → メール / 自社サイト → 自社サイトから / それ以外の参照元 → その他のサイト /
  参照元なしで ref 付き → ref 付きリンク / 何もなし → 直接（ブックマーク・メールアプリ・入力）
"""
import argparse, collections, datetime as dt, json, os, re, sqlite3, subprocess, sys, urllib.error, urllib.parse, urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
OUT = os.path.join(ROOT, "outputs", "site_traffic.sqlite")
LOGDIR = os.path.join(ROOT, "outputs", "logs")
ENV_FILE = os.environ.get("HETEML_ENV", "/home/kojima/work/aixec/.env")
GSC_DIR = os.environ.get("GSC_OAUTH_DIR", "/home/kojima/work/googleads")
JST = dt.timezone(dt.timedelta(hours=9))

SITES = {
    "exdirect.net": {"remote": "/web/exbridge_jp/exdirect", "gsc": "https://www.exdirect.net/",
                     "hosts": ("exdirect.net", "www.exdirect.net")},
    "kappstore": {"remote": "/web/kappstore_exbridge_jp", "gsc": "https://kappstore.exbridge.jp/",
                  "hosts": ("kappstore.exbridge.jp",)},
}
OWN = {"exbridge.jp", "www.exbridge.jp", "kurage.exbridge.jp", "kappstore.exbridge.jp", "xb4g.com", "www.xb4g.com",
       "proto.exbridge.jp", "exdirect.net", "www.exdirect.net", "katsushi2441.github.io", "xdirect.ocnk.net"}
AI = {"chatgpt.com", "chat.openai.com", "perplexity.ai", "www.perplexity.ai", "gemini.google.com", "copilot.microsoft.com",
      "copilot.com", "claude.ai", "duck.ai"}
X = {"t.co", "x.com", "twitter.com", "mobile.twitter.com"}
BOT = re.compile(r"bot|crawl|spider|slurp|mediapartners|curl|wget|python|httpclient|scrapy|headless|phantom|selenium|"
                 r"playwright|puppeteer|http_request|facebookexternalhit|ahrefs|semrush|mj12|dataforseo|kgrowth|monitoring|"
                 r"uptime|pingdom|zabbix|simpletrackverify|GoogleOther|Google-|Storebot|AdsBot|AIxEC|OGP Preview|Go-http|"
                 r"okhttp|libwww|Java/|exbridge-site-check|gptbot|oai-searchbot|chatgpt-user|claude|anthropic|perplexity|"
                 r"ccbot|bytespider|meta-externalagent|amazonbot|applebot|petalbot|yandex|baiduspider|naver|diffbot|"
                 r"cohere|youbot|timpibot|omgili|duckduckbot|bingpreview", re.I)
DESKTOP_CHROME = re.compile(r"Chrome/(\d+)\.(\d+\.\d+\.\d+)")
MOBILE_UA = re.compile(r"Android|iPhone|iPad|Mobile", re.I)
SEARCH_REF = re.compile(r"^https?://(www\.)?(google\.|bing\.com|search\.yahoo\.|duckduckgo\.com)", re.I)

SCHEMA = """
CREATE TABLE IF NOT EXISTS visitors_daily (
  date TEXT, site TEXT, visitor TEXT, first_at TEXT, channel TEXT, detail TEXT, landing TEXT,
  pages INTEGER, device TEXT, reached_cart INTEGER, reached_order INTEGER, PRIMARY KEY (date, site, visitor));
CREATE INDEX IF NOT EXISTS ix_vis ON visitors_daily(site, date, channel);
CREATE TABLE IF NOT EXISTS excluded_daily (
  date TEXT, site TEXT, reason TEXT, visitors INTEGER, PRIMARY KEY (date, site, reason));
CREATE TABLE IF NOT EXISTS gsc_daily (
  date TEXT, site TEXT, search_type TEXT, clicks INTEGER, impressions INTEGER, position REAL,
  PRIMARY KEY (date, site, search_type));
CREATE TABLE IF NOT EXISTS gsc_appearance_daily (
  date TEXT, site TEXT, appearance TEXT, clicks INTEGER, impressions INTEGER, PRIMARY KEY (date, site, appearance));
CREATE TABLE IF NOT EXISTS gsc_queries_daily (
  date TEXT, site TEXT, query TEXT, page TEXT, clicks INTEGER, impressions INTEGER, position REAL);
CREATE INDEX IF NOT EXISTS ix_gq ON gsc_queries_daily(site, date);
CREATE TABLE IF NOT EXISTS ai_fetch_daily (
  date TEXT, site TEXT, service TEXT, kind TEXT, agent TEXT, path TEXT, hits INTEGER, first_at TEXT, last_at TEXT,
  PRIMARY KEY (date, site, agent, path));
CREATE INDEX IF NOT EXISTS ix_ai ON ai_fetch_daily(site, date, kind);
CREATE TABLE IF NOT EXISTS updates (updated_at TEXT, from_date TEXT, to_date TEXT, note TEXT);
CREATE TABLE IF NOT EXISTS gsc_hourly (
  hour TEXT, site TEXT, search_type TEXT, clicks INTEGER, impressions INTEGER, PRIMARY KEY (hour, site, search_type));
CREATE TABLE IF NOT EXISTS gsc_hourly_cover (
  site TEXT, search_type TEXT, first_hour TEXT, last_hour TEXT, PRIMARY KEY (site, search_type));
CREATE TABLE IF NOT EXISTS gsc_daily_jst (
  date TEXT, site TEXT, search_type TEXT, clicks INTEGER, impressions INTEGER, hours INTEGER, complete INTEGER,
  PRIMARY KEY (date, site, search_type));
"""


def env():
    e = {}
    for line in open(ENV_FILE, encoding="utf-8"):
        m = re.match(r"^([A-Z0-9_]+)=(.*)$", line.strip())
        if m:
            e[m.group(1)] = m.group(2).strip('"\'')
    return e


# ---------- アクセスの記録 ----------
KAPP_SPAM = set()   # kappstore の注文のうち、スパム判定が付いた注文の番号（注文に数えない）


def fetch_kapp_spam(e):
    """kappstore の注文の台帳（kapp_data/orders.json）から、スパム判定の注文の番号だけを読む（台帳は保存しない）。"""
    r = subprocess.run(["curl", "-sS", "--retry", "2", "-u", f"{e['FTP_USER']}:{e['FTP_PASS']}",
                        f"ftp://{e['FTP_HOST']}{SITES['kappstore']['remote']}/kapp_data/orders.json"], capture_output=True, text=True)
    try:
        o = json.loads(r.stdout).get("orders", [])
        o = o.values() if isinstance(o, dict) else o
        return {str(x.get("id")) for x in o if x.get("spam")}
    except Exception:
        return set()


def kapp_ordered(urls):
    """kappstore で注文を終えたか。注文を受け付けた画面（order.php?order=…&placed=1。銀行振込・PayPal の入金待ちも含む）か
    支払いの完了（paid=1）を開いた人。スパム判定の注文は数えない（2026-12-04 ユーザー「未入金でも注文にいれないと、銀行振込だと注文にならない」）。"""
    for u in urls:
        if "placed=1" in u or "paid=1" in u:
            m = re.search(r"[?&]order=([0-9a-f]+)", u)
            if not (m and m.group(1) in KAPP_SPAM):
                return 1
    return 0


def fetch_logs(site, months, e):
    d = os.path.join(LOGDIR, site)
    os.makedirs(d, exist_ok=True)
    paths = []
    for m in months:
        p = os.path.join(d, f"access-{m}.log")
        url = f"ftp://{e['FTP_HOST']}{SITES[site]['remote']}/access-{m}.log"
        cmd = ["curl", "-sS", "--retry", "2", "-u", f"{e['FTP_USER']}:{e['FTP_PASS']}", url, "-o", p]
        if os.path.exists(p) and os.path.getsize(p) > 0:
            cmd[1:1] = ["-C", "-"]   # 続きから取り足す
        r = subprocess.run(cmd, capture_output=True, text=True)
        if r.returncode not in (0, 33):   # 33 = 取り足す分がない
            r2 = subprocess.run([c for c in cmd if c not in ("-C", "-")], capture_output=True, text=True)  # まるごと取り直す
            if r2.returncode != 0 and not os.path.exists(p):
                continue
        if os.path.exists(p):
            paths.append(p)
    return paths


def path_of(url):
    u = re.sub(r"^https?://[^/]+", "", url).split("#")[0]
    m = re.search(r"app\.php\?id=([0-9a-f]{8,})", u)
    if m:
        return "/app.php?id=" + m.group(1)
    u = u.split("?")[0]
    return (u or "/")[:200]


def device(ua):
    u = ua.lower()
    if "ipad" in u or "tablet" in u:
        return "タブレット"
    if "iphone" in u or "android" in u or "mobile" in u:
        return "スマートフォン"
    return "パソコン"


def channel(url, ref, site_hosts):
    q = url.lower()
    h = urllib.parse.urlparse(ref).netloc.lower()
    refp = re.search(r"[?&#]ref=([^&#]*)", url)
    refv = urllib.parse.unquote(refp.group(1)) if refp else ""
    if re.search(r"[?&](gclid|gbraid|wbraid|gad_source)=", q):
        return "Google 広告", ""
    # 参照元が Google 以外の検索・サイトの中なら、srsltid の印より参照元で決める（2026-12-01）。
    # Yahoo! JAPAN・楽天の検索も Google と同じ結果を出し、商品のリンクに srsltid が付く。12/1 は srsltid の人の
    # 約2割が search.yahoo.co.jp から来ていて、Search Console に入らない人まで「Google 商品の無料掲載」に数えていた。
    if "srsltid=" in q:
        if "yahoo" in h:
            return "Yahoo 検索", ""
        if "bing.com" in h:
            return "Bing 検索", ""
        if h in site_hosts:
            return "サイトの中（続き）", ""
        if h and not re.search(r"(^|\.)google\.", h) and re.search(r"search|duckduckgo|ecosia|nifty|biglobe|docomo|goo\.ne\.jp|naver|baidu|rakuten", h):
            return "その他の検索", h
        return "Google 商品の無料掲載", ""
    if h in AI or "utm_source=chatgpt.com" in q or "utm_source=openai" in q:
        return "AI（ChatGPT など）", h or "utm_source"
    if re.search(r"(^|\.)google\.", h):
        return "Google 検索", ""
    if "yahoo" in h:
        return "Yahoo 検索", ""
    if "bing.com" in h:
        return "Bing 検索", ""
    if h in X:
        return "X", refv
    if refv.startswith("mail-"):
        return "メール", refv
    if h in site_hosts:
        return "サイトの中（続き）", ""
    if h in OWN:
        return "自社サイトから", h + (" ref=" + refv if refv else "")
    if h and re.search(r"search|duckduckgo|ecosia|nifty|biglobe|docomo|goo\.ne\.jp|naver|baidu", h):
        return "その他の検索", h
    if h:
        return "その他のサイト", h
    if refv:
        return "ref 付きリンク", refv
    return "直接（参照元なし）", ""


def visitors(site, paths, day_from, day_to):
    hits = collections.defaultdict(list)
    bots = collections.Counter()
    for p in paths:
        for line in open(p, encoding="utf-8", errors="replace"):
            f = [x.strip() for x in line.rstrip("\n").split("|")]
            if len(f) < 5:
                continue
            ts, vid, url, ref, ua = f[:5]
            d = ts[:10]
            if not (day_from <= d <= day_to) or not vid:
                continue
            if not ua or BOT.search(ua):
                bots[(d, "ボット・巡回の UA")] += 0  # 人数は下で数える
                hits[(d, vid)].append(None)
                continue
            hits[(d, vid)].append((ts, url, ref, ua))
    hosts = SITES[site]["hosts"]
    rows, excl = [], collections.Counter()

    def noref(u, r):
        # この記録は、参照元が分からないとき開いたページ自身の URL を参照元の欄に入れる（2026-11-29 確認：
        # ChatGPT・メールから来た人も参照元＝そのページになる）。なので「参照元がそのページ自身」は「参照元なし」と読む
        return (not r) or r.split("#")[0] == u.split("#")[0]

    for (d, vid), hs in hits.items():
        if any(h is None for h in hs):
            excl[(d, "ボット・巡回の UA")] += 1
            continue
        hs.sort()
        ts, url, ref, ua = hs[0]
        if noref(url, ref):
            ref = ""
        rh = urllib.parse.urlparse(ref).netloc.lower()
        if len(hs) == 1:
            if SEARCH_REF.search(ref or "") and (re.search(r"[?&#]ref=", url) or "X11; Linux x86_64" in ua):
                excl[(d, "検索を名乗る巡回")] += 1
                continue
            if rh in hosts:
                excl[(d, "1ページだけ・参照元が同じサイトの別のページ（巡回）")] += 1
                continue
            if site == "kappstore" and not ref and re.search(r"[?&#]ref=", url):
                excl[(d, "1ページだけ・ref 付きの URL に参照元なしで着く（店の巡回）")] += 1
                continue
        if not ref and path_of(url).startswith(("/order.php", "/cart", "/phone/cart")):
            # 人は商品のページを見てから注文の画面に進む。参照元なしでいきなり注文・カートの画面に着くのは巡回
            # （kappstore で 11/25 に約13分おきに order.php?app=… を開いた27件。2026-11-29 確認）
            excl[(d, "参照元なしで注文・カートの画面にいきなり着く巡回")] += 1
            continue
        if all(noref(u, r) for _, u, r, _ in hs) and len({t[11:13] for t, _, _, _ in hs}) >= 3:
            # 外からもサイトの中からも来ず、参照元なしの開き方を3時間以上にわたって繰り返す
            # （exdirect.net でトップ・メールの印・問い合わせを夜中も1〜2時間おきに同じ秒で開き直すもの）
            excl[(d, "参照元なしの開き方を何時間も繰り返す巡回")] += 1
            continue
        if url.startswith("http://") and re.search(r"[?&#]ref=", url) and rh in hosts and \
                urllib.parse.urlparse(ref).path in ("", "/"):
            excl[(d, "ref 付きリンクをたどる巡回")] += 1
            continue
        paths_ = [path_of(u) for _, u, _, _ in hs]
        if site == "exdirect.net":
            cart = int(any(x.startswith(("/cart", "/phone/cart")) for x in paths_))
            order = int(any(x.startswith(("/cart/complete", "/phone/cart/complete")) for x in paths_))
        else:
            cart = int(any(x.startswith("/order.php") for x in paths_))
            order = kapp_ordered([u for _, u, _, _ in hs])
        ch, det = channel(url, ref, hosts)
        cm = DESKTOP_CHROME.search(ua) if not MOBILE_UA.search(ua) else None
        if cm and not cart and not order:
            if cm.group(2) != "0.0.0":
                # 本物のパソコンの Chrome は v101（2022年）から版番号の後ろを 0.0.0 にして名乗る（UA の簡略化）。
                # 「Chrome/133.0.6943.141」「Chrome/99.0.4844.51」と全部名乗るのは、決まった UA を使い回す巡回（2026-11-30 確認）
                excl[(d, "パソコンの Chrome なのに版番号が省略されていない巡回")] += 1
                continue
            if ch == "直接（参照元なし）" and 148 <= int(cm.group(1)) <= 150 and path_of(url) != "/" and \
                    all(noref(u, r) for _, u, r, _ in hs):
                # exdirect.net で 11/16 に139人・11/17 に465人・11/18 に106人、ほかの日も数人〜数十人。夜中も同じ調子で
                # 1ページずつ、旧スマホ用の /phone/ の一覧や関係のない商品を開く。検索・広告から来た人ではこの版は0.6%（2026-11-30 確認）
                excl[(d, "参照元なしでトップ以外に着く Chrome 148〜150 の巡回")] += 1
                continue
        if site == "exdirect.net" and ch == "直接（参照元なし）" and len(hs) == 1:
            # 12/5 に136人（5・6・9時台にメーカー・分類の一覧を1ページずつ）、12/7 に139人など、UA や版番号では
            # 見分けられない巡回が「直接」に混じる。直接で1ページだけの人は 11/16〜12/8 に1169人いて、
            # カート・注文まで進んだ人は0人（カートまで進めば2ページ以上になる）。
            # ブックマークでトップだけ見て帰った人も一緒に除く（2026-12-08 ユーザー「直接で１ページだけの人を除外したら？」）
            excl[(d, "直接（参照元なし）で1ページだけ")] += 1
            continue
        rows.append((d, site, vid, ts, ch, det[:120], path_of(url), len(hs), device(ua), cart, order))
    return rows, [(d, site, r, n) for (d, r), n in excl.items()]


# ---------- AI からのアクセス ----------
# UA の名乗り → (サービス, 種類)。種類は「利用者の依頼で開いた」（ChatGPT などで人が頼んだその場で開く。いちばん買う人に近い）、
# 「AI検索の収集」（回答に引用するために集める）、「学習の収集」（モデルの学習用に集める）。2026-12-01 ユーザー「足して」
# （11/30 のマルチベーカーPRO 2台のお問い合わせは、直前に ChatGPT-User がお問い合わせ・サンテック・利用規約を開いていた）
AI_AGENTS = [
    ("ChatGPT-User", "ChatGPT", "利用者の依頼で開いた"), ("OAI-SearchBot", "ChatGPT", "AI検索の収集"), ("GPTBot", "ChatGPT", "学習の収集"),
    ("Claude-User", "Claude", "利用者の依頼で開いた"), ("Claude-SearchBot", "Claude", "AI検索の収集"), ("ClaudeBot", "Claude", "学習の収集"),
    ("Perplexity-User", "Perplexity", "利用者の依頼で開いた"), ("PerplexityBot", "Perplexity", "AI検索の収集"),
    ("MistralAI-User", "Mistral", "利用者の依頼で開いた"), ("DuckAssistBot", "DuckDuckGo", "AI検索の収集"),
    ("meta-externalfetcher", "Meta AI", "利用者の依頼で開いた"), ("meta-externalagent", "Meta AI", "学習の収集"),
    ("Applebot-Extended", "Apple", "学習の収集"), ("Bytespider", "ByteDance", "学習の収集"), ("CCBot", "Common Crawl", "学習の収集"),
    ("Google-NotebookLM", "Google", "利用者の依頼で開いた"), ("Gemini-Deep-Research", "Google", "利用者の依頼で開いた"),
]
PROBE = re.compile(r"(^|/)\.[\w.-]|\.(ya?ml|json|env|vars|ini|sql|bak|config|php~)$|Jenkinsfile|^/(admin|wp-|vendor|cgi-bin)", re.I)
AI_RE = [(re.compile(re.escape(a), re.I), a, s_, k) for a, s_, k in AI_AGENTS]


def ai_fetches(site, paths, day_from, day_to):
    agg = {}
    for p in paths:
        for line in open(p, encoding="utf-8", errors="replace"):
            f = [x.strip() for x in line.rstrip("\n").split("|")]
            if len(f) < 5:
                continue
            ts, _, url, _, ua = f[:5]
            d = ts[:10]
            if not (day_from <= d <= day_to):
                continue
            pth0 = path_of(url)
            if PROBE.search(pth0):
                continue   # AI を名乗って設定ファイル・認証情報を探す攻撃（11/17 12:04〜12:29 に ChatGPT・Claude・Perplexity の名乗りで .git/config など）
            for rx, a, s_, k in AI_RE:
                if rx.search(ua):
                    pth = pth0
                    if re.search(r"\.(jpe?g|png|gif|webp|css|js|ico|svg|txt|xml)$", pth, re.I) and k != "利用者の依頼で開いた":
                        pth = "（画像・robots・サイトマップなど）"
                    elif k != "利用者の依頼で開いた":
                        # 巡回は商品ページなどを数万回開くので、種類ごとにまとめる（依頼で開いたページは1ページずつ残す）
                        m = re.match(r"^/(phone/|product-list/|product/|contact/product/)", pth)
                        if m:
                            pth = "/" + m.group(1) + "（まとめ）"
                    key = (d, site, a, pth)
                    r = agg.get(key)
                    agg[key] = [s_, k, (r[2] + 1) if r else 1, min(r[3], ts) if r else ts, max(r[4], ts) if r else ts]
                    break
    return [(d, st, s_, k, a, pth, n, f0, f1) for (d, st, a, pth), (s_, k, n, f0, f1) in agg.items()]


# ---------- Search Console ----------
def gsc_rows(site, day_from, day_to):
    sys.path.insert(0, GSC_DIR)
    from gsc_oauth import access_token
    tok = access_token()
    prop = SITES[site]["gsc"]

    def q(body):
        out, start = [], 0
        while True:
            req = urllib.request.Request(
                f"https://www.googleapis.com/webmasters/v3/sites/{urllib.parse.quote(prop, safe='')}/searchAnalytics/query",
                data=json.dumps({**body, "rowLimit": 25000, "startRow": start}).encode(),
                headers={"Authorization": f"Bearer {tok}", "Content-Type": "application/json"})
            try:
                r = json.loads(urllib.request.urlopen(req, timeout=120).read()).get("rows", [])
            except urllib.error.HTTPError as e:
                raise SystemExit(f"Search Console {e.code} {prop}: {e.read()[:300]}")
            out += r
            if len(r) < 25000:
                return out
            start += 25000

    base = {"startDate": day_from, "endDate": day_to}
    daily = []
    for t in ("web", "image"):
        # dataState=all: 確定前の直近の日も入れる（ダッシュボードで来た人と並べるため・2026-12-01）。直近14日は毎回入れ直すので、確定すれば置き換わる
        for r in q({**base, "type": t, "dimensions": ["date"], "dataState": "all"}):
            daily.append((r["keys"][0], site, {"web": "検索", "image": "画像検索"}[t], int(r["clicks"]), int(r["impressions"]),
                          round(r["position"], 1)))
    # 見え方（商品の表示など）は他の次元と一緒に分けられないので、1日ずつ取る
    appear = []
    d0, d1 = dt.date.fromisoformat(day_from), dt.date.fromisoformat(day_to)
    while d0 <= d1:
        ds = d0.isoformat()
        appear += [(ds, site, r["keys"][0], int(r["clicks"]), int(r["impressions"]))
                   for r in q({"startDate": ds, "endDate": ds, "dimensions": ["searchAppearance"]})]
        d0 += dt.timedelta(days=1)
    queries = [(r["keys"][0], site, r["keys"][1], re.sub(r"^https?://[^/]+", "", r["keys"][2]) or "/",
                int(r["clicks"]), int(r["impressions"]), round(r["position"], 1))
               for r in q({**base, "dimensions": ["date", "query", "page"]})
               if r["clicks"] > 0 or r["impressions"] >= 10]
    if site == "kappstore":
        # 2日シリーズ（/ai-2days…）は始めたばかりで表示が少ないので、表示1回の語句も確定前の日も全部残す（2026-12-07）
        seen = {(x[0], x[2], x[3]): i for i, x in enumerate(queries)}
        for r in q({**base, "dataState": "all", "dimensions": ["date", "query", "page"], "dimensionFilterGroups": [
                {"filters": [{"dimension": "page", "operator": "contains", "expression": "/ai-2days"}]}]}):
            row = (r["keys"][0], site, r["keys"][1], re.sub(r"^https?://[^/]+", "", r["keys"][2]) or "/",
                   int(r["clicks"]), int(r["impressions"]), round(r["position"], 1))
            k = (row[0], row[2], row[3])
            if k in seen:
                queries[seen[k]] = row
            else:
                seen[k] = len(queries); queries.append(row)
    return daily, appear, queries


def gsc_hourly(site):
    """Search Console の1時間ごとのクリック（2026-12-02 ユーザー「時間ごとに集計して、日本時間で日付ごとに出せないの？」）。
    Search Console の日付は米国太平洋時間なので、日本時間の来た人・受注と同じ日付で並べられない。API は直近の約10日だけ
    1時間ごとの数字（dataState=hourly_all）を返すので、毎日取ってためていき、日本時間の時刻に直して gsc_hourly に置く。
    戻り値: 行 [(時刻 'YYYY-MM-DD HH'（日本時間）, site, 検索/画像検索, clicks, impressions)] と、取れた範囲 {search_type: (最初, 最後)}"""
    sys.path.insert(0, GSC_DIR)
    from gsc_oauth import access_token
    tok = access_token()
    prop = SITES[site]["gsc"]
    now = dt.datetime.now(JST)
    rows, cover = [], {}
    for t, name in (("web", "検索"), ("image", "画像検索")):
        body = {"startDate": (now - dt.timedelta(days=12)).strftime("%Y-%m-%d"), "endDate": now.strftime("%Y-%m-%d"),
                "type": t, "dimensions": ["hour"], "dataState": "hourly_all", "rowLimit": 25000}
        req = urllib.request.Request(
            f"https://www.googleapis.com/webmasters/v3/sites/{urllib.parse.quote(prop, safe='')}/searchAnalytics/query",
            data=json.dumps(body).encode(), headers={"Authorization": f"Bearer {tok}", "Content-Type": "application/json"})
        try:
            got = json.loads(urllib.request.urlopen(req, timeout=120).read()).get("rows", [])
        except urllib.error.HTTPError as e:
            raise SystemExit(f"Search Console（1時間ごと）{e.code} {prop}: {e.read()[:300]}")
        hs = []
        for r in got:
            h = dt.datetime.fromisoformat(r["keys"][0]).astimezone(JST).strftime("%Y-%m-%d %H")
            hs.append(h)
            rows.append((h, site, name, int(r["clicks"]), int(r["impressions"])))
        if hs:
            cover[name] = (min(hs), max(hs))
    if cover:   # 取れた範囲は検索と画像検索で同じ（数字の無い時刻は行が返らないだけ）なので、両方の広いほうにそろえる
        h0, h1 = min(v[0] for v in cover.values()), max(v[1] for v in cover.values())
        cover = {name: (h0, h1) for name in ("検索", "画像検索")}
    return rows, cover


def rebuild_gsc_daily_jst(db):
    """gsc_hourly を日本時間の日付ごとに足して gsc_daily_jst を作り直す。0時〜23時がそろって取れている日だけ complete=1"""
    db.execute("DELETE FROM gsc_daily_jst")
    db.execute("""INSERT INTO gsc_daily_jst
        SELECT substr(h.hour, 1, 10), h.site, h.search_type, SUM(h.clicks), SUM(h.impressions), COUNT(*),
               (substr(h.hour, 1, 10) || ' 00' >= c.first_hour AND substr(h.hour, 1, 10) || ' 23' <= c.last_hour)
        FROM gsc_hourly h JOIN gsc_hourly_cover c ON c.site = h.site AND c.search_type = h.search_type
        GROUP BY substr(h.hour, 1, 10), h.site, h.search_type""")


# ---------- 保存と配置 ----------
def save(day_from, day_to, vis, excl, daily, appear, queries, ai=(), hourly=(), cover=None):
    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    db = sqlite3.connect(OUT)
    db.executescript(SCHEMA)
    w = (day_from, day_to)
    for t in ("visitors_daily", "excluded_daily", "gsc_daily", "gsc_appearance_daily", "gsc_queries_daily", "ai_fetch_daily"):
        db.execute(f"DELETE FROM {t} WHERE date BETWEEN ? AND ?", w)
    db.executemany("INSERT OR REPLACE INTO visitors_daily VALUES (?,?,?,?,?,?,?,?,?,?,?)", vis)
    db.executemany("INSERT OR REPLACE INTO excluded_daily VALUES (?,?,?,?)", excl)
    db.executemany("INSERT OR REPLACE INTO gsc_daily VALUES (?,?,?,?,?,?)", daily)
    db.executemany("INSERT OR REPLACE INTO gsc_appearance_daily VALUES (?,?,?,?,?)", appear)
    db.executemany("INSERT INTO gsc_queries_daily VALUES (?,?,?,?,?,?,?)", queries)
    db.executemany("INSERT OR REPLACE INTO ai_fetch_daily VALUES (?,?,?,?,?,?,?,?,?)", ai)
    for (site, name), (h0, h1) in (cover or {}).items():   # 取れた範囲だけ入れ直す（それより前の時刻はためたまま残す）
        db.execute("DELETE FROM gsc_hourly WHERE site = ? AND search_type = ? AND hour BETWEEN ? AND ?", (site, name, h0, h1))
        old = db.execute("SELECT first_hour, last_hour FROM gsc_hourly_cover WHERE site = ? AND search_type = ?", (site, name)).fetchone()
        db.execute("INSERT OR REPLACE INTO gsc_hourly_cover VALUES (?,?,?,?)",
                   (site, name, min(h0, old[0]) if old else h0, max(h1, old[1]) if old else h1))
    db.executemany("INSERT OR REPLACE INTO gsc_hourly VALUES (?,?,?,?,?)", hourly)
    rebuild_gsc_daily_jst(db)
    db.execute("INSERT INTO updates VALUES (?,?,?,?)", (dt.datetime.now(JST).strftime("%Y-%m-%d %H:%M:%S"), day_from, day_to,
               f"visitors {len(vis)} / ai_fetch {len(ai)} / gsc_daily {len(daily)} / gsc_queries {len(queries)}"))
    db.commit()
    ok = db.execute("PRAGMA integrity_check").fetchone()[0]
    db.execute("VACUUM")
    db.close()
    if ok != "ok":
        raise SystemExit(f"integrity_check: {ok}")


def upload(e):
    se = dict(os.environ, SSHPASS=e["HETEML_SSH_PASS"])
    port, dest = e.get("HETEML_SSH_PORT", "22"), f"{e['HETEML_SSH_USER']}@{e['HETEML_SSH_HOST']}"
    opt = ["-o", "StrictHostKeyChecking=no"]
    subprocess.run(["sshpass", "-e", "scp", *opt, "-P", port, OUT, f"{dest}:kbibase_data/site_traffic.sqlite.new"], env=se, check=True)
    subprocess.run(["sshpass", "-e", "ssh", *opt, "-p", port, dest,
                    "cd kbibase_data && chmod 600 site_traffic.sqlite.new && mv -f site_traffic.sqlite.new site_traffic.sqlite"],
                   env=se, check=True)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--days", type=int, default=14)
    ap.add_argument("--no-upload", action="store_true")
    a = ap.parse_args()
    now = dt.datetime.now(JST)
    day_to = now.strftime("%Y-%m-%d")                                   # アクセスの記録は今日の分まで
    day_from = (now - dt.timedelta(days=a.days)).strftime("%Y-%m-%d")
    months = sorted({(now - dt.timedelta(days=i)).strftime("%Y-%m") for i in range(a.days + 1)})
    e = env()
    vis, excl, daily, appear, queries, ai = [], [], [], [], [], []
    hourly, cover = [], {}
    summary = {"from": day_from, "to": day_to}
    for site in SITES:
        if site == "kappstore":
            KAPP_SPAM.update(fetch_kapp_spam(e))
        paths = fetch_logs(site, months, e)
        v, x = visitors(site, paths, day_from, day_to)
        vis += v; excl += x
        ai += ai_fetches(site, paths, day_from, day_to)
        dd, ap_, qq = gsc_rows(site, day_from, (now - dt.timedelta(days=1)).strftime("%Y-%m-%d"))
        daily += dd; appear += ap_; queries += qq
        hh, cv = gsc_hourly(site)
        hourly += hh; cover.update({(site, k): v for k, v in cv.items()})
        summary[site] = {"ai_fetch_rows": sum(1 for r in ai if r[1] == site), "visitors": len(v), "gsc_days": len(dd), "gsc_queries": len(qq)}
    save(day_from, day_to, vis, excl, daily, appear, queries, ai, hourly, cover)
    if not a.no_upload:
        upload(e)
        summary["uploaded"] = True
    print(json.dumps(summary, ensure_ascii=False))


if __name__ == "__main__":
    main()
