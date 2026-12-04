#!/usr/bin/env python3
"""注文の経路を受注の集計に出す（2026-12-04 ユーザー指示「メーカー別の受注（期間・税込）などの受注のデータのところに、注文の経路を表示してほしい」）。
questions.json を作り、questions.php を heteml で動かして入れる。
  /usr/bin/python3 kbibase/scripts/order_channel_20261204/questions.py
"""
import json, subprocess, sys
from pathlib import Path
HERE = Path(__file__).resolve().parent
CH = "COALESCE(NULLIF(o.channel,''),'（記録なし）')"
VERIFY = "小嶋（12/4「受注のデータのところに、注文の経路を表示してほしい」の指示で作った・Claude が代わりに記録）"
NOTE = ("orders.channel・orders.channel_detail は注文の経路（12/4 から注文のときに記録。"
        "入口＝最後に外から来たときの参照元と URL の印。分け方は「来た人」の経路と同じ）。"
        "12/4 より前の注文は simpletrack のアクセスの記録から後で埋めた（channel_detail に「（アクセスの記録から後で埋めた）」）。"
        "記録が無い注文は空で、集計では「（記録なし）」と出す。店の管理画面で入れた注文は「店で入力」。")
data = {
  "verify": VERIFY, "note_source": 1, "note": NOTE,
  "update": [{"id": 2, "description": "期間の中で、どのメーカーの商品が売れたか。商品代金は明細の税抜の金額＋消費税（値引き前・送料は入らない）。注文の経路は、そのメーカーの商品が入った注文がどこから来たか（経路ごとの件数）。",
    "sql": f"""WITH x AS (
  SELECT m.name AS mk, o.id AS oid, {CH} AS ch, i.qty AS qty, i.amount + i.tax AS amt
  FROM orders o
  JOIN order_items i ON i.order_id = o.id
  JOIN products p ON p.id = i.product_id
  JOIN makers m ON m.id = p.maker_id
  WHERE o.cancelled = 0 AND o.hidden = 0
    AND o.created_at >= {{{{from}}}} AND o.created_at < {{{{to}}}}
)
SELECT mk AS メーカー, COUNT(DISTINCT oid) AS 受注件数, SUM(qty) AS 数量, SUM(amt) AS 商品代金（税込）,
  (SELECT GROUP_CONCAT(ch || ' ' || n || '件', '・') FROM (SELECT x2.ch AS ch, COUNT(DISTINCT x2.oid) AS n FROM x x2 WHERE x2.mk = x.mk GROUP BY x2.ch ORDER BY n DESC)) AS 注文の経路
FROM x GROUP BY mk ORDER BY 商品代金（税込） DESC"""}],
  "create": [
    {"title": "経路別の受注（期間・税込）", "chart": "table", "metric_ids": [1, 2],
     "description": "期間の中の受注を、注文の経路（お客様がどこから来て注文したか）で分ける。金額は orders.total（税込・送料込み）。12/4 より前は アクセスの記録から後で埋めたもの。",
     "sql": f"""SELECT {CH} AS 注文の経路, COUNT(*) AS 受注件数, SUM(o.total) AS 受注金額（税込）
FROM orders o
WHERE o.cancelled = 0 AND o.hidden = 0
  AND o.created_at >= {{{{from}}}} AND o.created_at < {{{{to}}}}
GROUP BY 1 ORDER BY 受注金額（税込） DESC"""},
    {"title": "受注の一覧（期間・経路つき・税込）", "chart": "table", "metric_ids": [1, 2],
     "description": "期間の中の注文を新しい順に1件ずつ。注文の経路と、そのくわしく（メールの ref・参照元のサイトなど）、買われた商品。金額は税込・送料込み。",
     "sql": f"""SELECT o.code AS 受注番号, substr(o.created_at, 1, 16) AS 日時,
  CASE o.payment WHEN 'bank' THEN '銀行振込' WHEN 'stripe' THEN 'カード' ELSE o.payment END AS 支払い,
  o.total AS 受注金額（税込）, {CH} AS 注文の経路, COALESCE(o.channel_detail, '') AS 経路のくわしく,
  (SELECT GROUP_CONCAT(i.name || ' ×' || i.qty, '・') FROM order_items i WHERE i.order_id = o.id) AS 商品
FROM orders o
WHERE o.cancelled = 0 AND o.hidden = 0
  AND o.created_at >= {{{{from}}}} AND o.created_at < {{{{to}}}}
ORDER BY o.created_at DESC"""},
  ]}
(HERE / "questions.json").write_text(json.dumps(data, ensure_ascii=False, indent=1))
sys.path.insert(0, "/home/kojima/work/kvcart-sales/gshop_improve_20261203")
import hrun  # noqa: E402
print(hrun.run(str(HERE / "questions.php"), extra=[str(HERE / "questions.json")]), end="")
