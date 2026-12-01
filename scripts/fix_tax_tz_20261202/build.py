#!/usr/bin/env python3
"""kbibase（本番）の税込・税抜と日付の区切りをそろえる（2026-12-02 ユーザー「税込みだったり税別だったり、日付が日本時間だったりそうじゃなかったり、ばらばら？」→「進めて」）。
- ダッシュボードの金額は税込にそろえ、列名に（税込）（税抜）を書く。広告費は税込（×1.1）も出し、費用対効果は税込どうしで出す
- つなぎ先の説明（AI が SQL を書く前に読む）に、列ごとの税込・税抜と日付の区切りを書く
- Search Console は米国太平洋時間の日付なので、日本時間の来た人と同じ行に並べない（#15 から外す）。見出しに書く
before.json（直す前の写し）から after.json を作る。入れるのは apply.php。"""
import json, os
H = os.path.dirname(os.path.abspath(__file__))
d = json.load(open(os.environ.get('BEFORE', H + '/before.json')))
Q = {q['id']: q for q in d['q']}
new = {}
def setq(i, title=None, sql=None, desc=None, rep=()):
    q = dict(Q[i]); s = q['sql']
    for a, b in rep:
        assert a in s, (i, a); s = s.replace(a, b)
    q['sql'] = sql or s
    if title: q['title'] = title
    if desc: q['description'] = desc
    new[i] = q
T = '受注金額（税込）'
setq(1, title='日別の受注件数と受注金額（税込）', rep=[('AS 受注金額', 'AS ' + T)])
setq(2, title='メーカー別の受注（今月・税込）', rep=[('SUM(i.amount) AS 商品代金', 'SUM(i.amount + i.tax) AS 商品代金（税込）'), ('ORDER BY 商品代金 DESC', 'ORDER BY 商品代金（税込） DESC')],
     desc='今月どのメーカーの商品が売れているか。商品代金は明細の税抜の金額＋消費税（値引き前・送料は入らない）。')
setq(3, rep=[('AS 受注金額', 'AS ' + T)])
setq(4, title='支払い方法別の受注（今月・税込）', rep=[('AS 受注金額', 'AS ' + T)])
setq(5, title='受注件数と受注金額（日別・期間・税込）', rep=[('AS 受注金額', 'AS ' + T)])
setq(6, rep=[('AS 受注金額', 'AS ' + T)])
setq(7, title='日別の広告費（税込）とショッピングのクリック（無料・広告）',
     rep=[('(SELECT ROUND(SUM(cost_yen)) FROM ads_campaign_daily a WHERE a.date = d.date) AS 広告費', '(SELECT ROUND(SUM(cost_yen) * 1.1) FROM ads_campaign_daily a WHERE a.date = d.date) AS 広告費（税込）')],
     desc='毎日いくら広告費を使い、Google ショッピングで無料の掲載と広告がそれぞれ何回クリックされたか。広告費は Google 広告の税抜の費用に消費税10%を足した税込。日付は日本時間。')
setq(8, title='広告費（期間）', sql="SELECT ROUND(SUM(cost_yen) * 1.1) AS 広告費（税込）, ROUND(SUM(cost_yen)) AS 広告費（税抜） FROM ads_campaign_daily WHERE date >= date({{from}}) AND date < date({{to}})",
     desc='Google 広告の費用。請求は税抜（cost_yen）で、税込は消費税10%を足したもの。受注金額（税込）と比べるときは税込を使う。')
setq(9, sql="""SELECT campaign AS キャンペーン, CASE channel WHEN 'SHOPPING' THEN 'ショッピング' WHEN 'SEARCH' THEN '検索' ELSE channel END AS 種類,
  SUM(impressions) AS 表示, SUM(clicks) AS クリック, ROUND(SUM(cost_yen) * 1.1) AS 広告費（税込）,
  ROUND(SUM(cost_yen) * 1.1 / NULLIF(SUM(clicks), 0), 1) AS クリック単価（税込）,
  SUM(conversions) AS 注文, ROUND(SUM(conv_value_yen)) AS 売上（税込）,
  ROUND(SUM(conv_value_yen) / NULLIF(SUM(cost_yen) * 1.1, 0), 2) AS 売上÷広告費
FROM ads_campaign_daily WHERE date >= date({{from}}) AND date < date({{to}})
GROUP BY campaign_id ORDER BY 広告費（税込） DESC""",
     desc='キャンペーンごとの表示・クリック・費用・クリック単価・広告からの注文と売上。金額はすべて税込（広告費は税抜の費用に消費税10%を足したもの、売上は注文の計測タグが送る税込の受注金額）。売上÷広告費は税込どうしで割ったもの。')
setq(10, rep=[('ROUND(SUM(cost_yen)) AS 費用', 'ROUND(SUM(cost_yen) * 1.1) AS 費用（税込）'), ('ROUND(SUM(conv_value_yen)) AS 売上', 'ROUND(SUM(conv_value_yen)) AS 売上（税込）')],
     desc='Google ショッピングの無料の掲載と広告の、クリック・費用・注文・売上。費用は税抜の広告費に消費税10%を足した税込。売上は税込（広告は計測タグの受注金額、無料の掲載は Google が商品の価格（税込）で数えたもの）。')
setq(11, rep=[('ROUND(SUM(cost_yen)) AS 広告費', 'ROUND(SUM(cost_yen) * 1.1) AS 広告費（税込）'), ('広告費 DESC LIMIT 30', '広告費（税込） DESC LIMIT 30')])
setq(12, rep=[('ROUND(SUM(cost_yen)) AS 広告費', 'ROUND(SUM(cost_yen) * 1.1) AS 広告費（税込）'), ('ORDER BY 広告費 DESC', 'ORDER BY 広告費（税込） DESC')])
setq(15, sql="""WITH v AS (SELECT date, COUNT(*) AS n,
  SUM(channel = 'Google 検索') AS g, SUM(channel = 'Google 商品の無料掲載') AS s, SUM(channel = 'Google 広告') AS ad,
  SUM(channel IN ('Bing 検索', 'Yahoo 検索', 'その他の検索')) AS other, SUM(channel = 'メール') AS mail, SUM(channel = '直接（参照元なし）') AS direct
  FROM visitors_daily WHERE site = 'exdirect.net' AND date >= date({{from}}) AND date < date({{to}}) GROUP BY date)
SELECT v.date AS 日付, v.n AS 合計,
  v.g + v.s AS Googleから来た人,
  v.g AS うちGoogle検索, v.s AS うちGoogle無料の商品掲載,
  v.ad AS Google広告, v.other AS ほかの検索, v.mail AS メール, v.direct AS 直接,
  v.n - v.g - v.s - v.ad - v.other - v.mail - v.direct AS その他
FROM v ORDER BY v.date""",
     desc='exdirect.net に来た人を日ごとに経路で分ける（1日1人・日付は日本時間）。ふつうの検索結果の商品のリンクにも srsltid の印が付くため、Google 検索と無料掲載は分けきれず、合わせた数も出す。Search Console のクリックは日付の区切りが米国太平洋時間で日本時間と合わないため、ここには並べない（「Search Console の日別のクリック」を見る）。')
setq(19, title='Search Console の日別のクリック（米国太平洋時間の日付・直近は速報）',
     desc='Google のふつうの検索と画像検索からのクリック。ショッピングタブの無料の掲載と広告は入らない。日付は Search Console の区切りで米国太平洋時間（日本時間の17時に切り替わる。夏は16時）なので、日本時間の表（来た人・受注・広告）と同じ日付で比べない。直近2〜3日は確定前の速報値で、あとから増える。')
setq(20, title='Search Console の検索語句（期間・米国太平洋時間の日付）',
     desc='Google のふつうの検索で、クリックの多い語句と着地ページ。上位40。日付は米国太平洋時間（日本時間の17時に切り替わる）で、直近2〜3日は速報値。')
S = {
 1: 'kvcart（X-Direct）の本番のデータベース。読むだけで開く。受注の個人情報の列は隠す。日時（created_at など）は日本時間。'
    '税込・税抜: orders.total（受注金額・送料と値引きのあと）は税込、orders.tax はその消費税。orders.subtotal・orders.shipping・orders.discount・order_items.unit・order_items.amount・products.price は税抜。'
    'order_items.tax は明細ごとの消費税（値引き前）。受注金額は orders.total（税込）で数え、商品別・メーカー別の税込は order_items.amount + order_items.tax。列名や見出しに（税込）（税抜）を書く。',
 2: 'Google 広告（X-Direct 1347864429）と Merchant Center（8694054）から毎朝取り込む数字。日付（date）は日本時間の YYYY-MM-DD（どちらもアカウントの時間帯が Asia/Tokyo）。'
    '期間は date >= date({{from}}) AND date < date({{to}}) で区切る。'
    '税込・税抜: cost_yen（広告費）は税抜（Google 広告の請求の数字）。税込は cost_yen * 1.1。conv_value_yen（売上）は税込（広告は注文の計測タグが受注金額（税込）を送る。無料の掲載は Google が商品の価格（税込）で数える）。'
    '受注金額や売上と比べるときは広告費を税込（cost_yen * 1.1）にし、列名に（税込）（税抜）を書く。'
    '直近14日は毎朝取り直す（注文の計上が後から変わるため）。mc_status_daily・mc_issues_daily は取り込んだ日（日本時間）の写し。updates に取り込みの記録。',
 3: 'exdirect.net と kappstore のアクセスの記録（simpletrack）から、巡回を除いた人を1日1人1行で数えたもの（visitors_daily）と、Search Console の数字。site は exdirect.net か kappstore。'
    '日付: visitors_daily・excluded_daily・ai_fetch_daily・updates は日本時間。gsc_daily・gsc_appearance_daily・gsc_queries_daily は Search Console の区切りで米国太平洋時間（日本時間の17時に切り替わる。夏は16時）。'
    'Search Console の数字を日本時間の表（来た人・受注・広告）と同じ日付で並べて比べない。Search Console の直近2〜3日は確定前の速報値で、あとから増える。'
    '期間は date >= date({{from}}) AND date < date({{to}}) で区切る。経路（channel）はその日の最初のページの参照元と URL の印（gclid・srsltid・ref=mail-…）で決める。除いた巡回は excluded_daily に理由ごと。'
    'ai_fetch_daily は ChatGPT・Claude・Perplexity などの AI がページを開いた回数（日・名乗り・ページごと。kind が「利用者の依頼で開いた」「AI検索の収集」「学習の収集」）。'
    'Search Console にはショッピングタブの無料の掲載と広告は入らない。直近14日は毎回入れ直す。',
}
M = [  # [data_source_id, 名前, 単位, 定義, 日付の列, SQL]（名前で足すか直す）
 [2, '広告費（税込）', '円', 'Google 広告の費用（ads_campaign_daily.cost_yen・税抜）に消費税10%を足したもの。受注金額（税込）・広告からの売上（税込）と比べるときはこちらを使う。広告が出た日（日本時間）で数える。',
  'ads_campaign_daily.date', 'SELECT ROUND(SUM(cost_yen) * 1.1) AS cost_incl_tax FROM ads_campaign_daily'],
 [2, '広告の売上÷広告費（税込どうし）', '倍', '広告からの売上（税込）÷ 広告費（税込）。1 を超えれば広告費より売上が多い（利益ではない）。',
  'ads_campaign_daily.date', 'SELECT ROUND(SUM(conv_value_yen) / NULLIF(SUM(cost_yen) * 1.1, 0), 2) AS roas FROM ads_campaign_daily'],
]
R = {11: 'クリック単価（税抜）'}   # 名前だけ直す定義（id: 新しい名前）
json.dump({'q': list(new.values()), 's': S, 'm': M, 'rename': R}, open(H + '/after.json', 'w'), ensure_ascii=False, indent=1)
print('直す集計', sorted(new), '定義', len(M), '説明', sorted(S))
