<?php
/**
 * exdirect.net・kappstore の「来た人と経路」と Search Console のつなぎ先と、数字の定義を本番に入れる（何度流しても同じになる）。
 *   ホームに kbibase_setup_site_traffic.php の名前で置いて: cd ~ && php kbibase_setup_site_traffic.php
 * データは collectors/site_traffic.py が ~/kbibase_data/site_traffic.sqlite に置く。
 */
require __DIR__.'/kbibase_app/vendor/autoload.php';
$app = require __DIR__.'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\DataSource;
use App\Models\Metric;

$src = DataSource::updateOrCreate(['name' => '来た人と経路（exdirect.net・kappstore）'], [
    'driver' => 'sqlite',
    'database' => getenv('HOME').'/kbibase_data/site_traffic.sqlite',
    'allowed_tables' => ['visitors_daily', 'excluded_daily', 'gsc_daily', 'gsc_appearance_daily', 'gsc_queries_daily', 'ai_fetch_daily', 'gsc_daily_jst', 'gsc_hourly', 'updates'],
    'denied_columns' => [],
    'note' => 'exdirect.net と kappstore のアクセスの記録（simpletrack）から、巡回を除いた人を1日1人1行で数えたもの（visitors_daily）と、Search Console の数字。site は exdirect.net か kappstore。日付: visitors_daily・excluded_daily・ai_fetch_daily・updates は日本時間。gsc_daily・gsc_appearance_daily・gsc_queries_daily は Search Console の区切りで米国太平洋時間（日本時間の17時に切り替わる。夏は16時）。Search Console の数字を日本時間の表（来た人・受注・広告）と同じ日付で並べて比べない。日本時間の日付で比べるときは gsc_daily_jst（Search Console の1時間ごとの数字を日本時間の日付で足したもの。2026-11-22 から。complete = 1 が0時〜23時そろった日）を使う。gsc_hourly は1時間ごと（hour は日本時間の「YYYY-MM-DD HH」）。Search Console の直近2〜3日は確定前の速報値で、あとから増える。期間は date >= date({{from}}) AND date < date({{to}}) で区切る。経路（channel）はその日の最初のページの参照元と URL の印（gclid・srsltid・ref=mail-…）で決める。除いた巡回は excluded_daily に理由ごと。ai_fetch_daily は ChatGPT・Claude・Perplexity などの AI がページを開いた回数（日・名乗り・ページごと。kind が「利用者の依頼で開いた」「AI検索の収集」「学習の収集」）。Search Console にはショッピングタブの無料の掲載と広告は入らない。毎時取り込み、直近14日はそのたびに入れ直す。',
    'enabled' => true,
]);

$by = '小嶋（AIが下書き）';
$defs = [
    ['来た人', '人', 'その日にサイトを開いた人の数（visitors_daily の行数）。1日1人1行。ボット・巡回の UA、検索を名乗る巡回、参照元なしの開き方を何時間も繰り返す巡回、参照元なしでいきなり注文の画面に着く巡回、パソコンの Chrome なのに版番号が省略されていない UA（本物は v101 から「Chrome/158.0.0.0」としか名乗らない。「Chrome/133.0.6943.141」「Chrome/99.0.4844.51」など）、経路が直接でトップ以外のページに着く Chrome 148〜150 の UA（11/16〜18 に1日100〜465人来た巡回。検索・広告から来た人では0.6%）などを除く。後ろの2つはカート・注文の画面まで進んだ人には当てない（除いた数は excluded_daily）。exdirect.net は、経路が直接（参照元なし）で1ページだけの人も除く（2026-12-08 から。見分けられない巡回が混じるため。ブックマークでトップだけ見て帰った人も一緒に除く）。同じ人でも、別の日・別の端末・別のブラウザなら別に数える。開いた日で数える。',
        'visitors_daily.date', 'SELECT COUNT(*) AS people FROM visitors_daily'],
    ['2ページ以上見た人', '人', '来た人のうち、その日に2ページ以上開いた人（pages >= 2）。1ページだけで帰った人や、見分けきれない巡回が混じりにくい。',
        'visitors_daily.date', 'SELECT COUNT(*) AS people FROM visitors_daily WHERE pages >= 2'],
    ['経路', '—', 'その日の最初のページ（着地）の参照元と URL の印で決めた入口（channel）。Google 広告＝gclid・gad_source 等、Google 商品の無料掲載＝srsltid の印が付いて Google から来た人（ショッピングタブの無料の掲載だけでなく、ふつうの検索結果の商品のリンクにも同じ印が付くので、Search Console の検索のクリックの大半もここに入る。参照元が Yahoo・Bing・楽天などの検索やサイトの中なら、印があってもそちらに入れる）、Google 検索＝参照元 google で印なし、メール＝ref=mail-…、直接（参照元なし）＝ブックマーク・メールアプリ・入力など、サイトの中（続き）＝その日の最初の記録が中のページから（前の日から続けて見ている人）。',
        'visitors_daily.date', 'SELECT channel, COUNT(*) AS people FROM visitors_daily GROUP BY channel'],
    ['カートまで進んだ人', '人', 'exdirect.net はカート（/cart）を開いた人、kappstore は注文の画面（order.php）を開いた人（reached_cart = 1）。',
        'visitors_daily.date', 'SELECT COUNT(*) AS people FROM visitors_daily WHERE reached_cart = 1'],
    ['注文を終えた人', '人', 'exdirect.net は注文完了の画面（/cart/complete）まで進んだ人（reached_order = 1）。kappstore は注文を受け付けた画面（order.php?…placed=1。銀行振込・PayPal の入金待ちも含む）か支払いの完了（paid=1）を開いた人で、スパム判定が付いた注文は数えない。11/16〜29 の exdirect.net は12人で、同じ期間の受注13件とほぼ合う（1人が2件注文した日がある）。',
        'visitors_daily.date', 'SELECT COUNT(*) AS people FROM visitors_daily WHERE reached_order = 1'],
    ['Search Console のクリック', '回', 'Google のふつうの検索（search_type=検索）と画像検索（画像検索）で、結果からサイトへのクリック（gsc_daily.clicks）。ショッピングタブの無料の掲載とショッピング広告は入らない。日付は Search Console の区切り（アメリカ太平洋時間）で、日本時間より17時間遅れて切り替わる。直近の日は確定前の速報値で、2〜3日で確定する。',
        'gsc_daily.date', "SELECT SUM(clicks) AS clicks FROM gsc_daily WHERE search_type = '検索'"],
    ['AIが利用者の依頼で開いた回数', '回', 'ChatGPT・Claude・Perplexity などで、人が頼んだその場で AI がページを開いた回数（ai_fetch_daily の kind=利用者の依頼で開いた・hits の合計）。名乗りは ChatGPT-User・Claude-User・Perplexity-User など。AI に「この商品を買える店を探して」「見積もりを頼んで」と頼んだ人の手前の動きで、11/30 のマルチベーカーPRO 2台のお問い合わせは、直前に ChatGPT-User がお問い合わせ・サンテック・利用規約を開いていた。Claude-User には当社の作業（Claude Code のページ確認）も混じる。巡回を除いた「来た人」には入らない。',
        'ai_fetch_daily.date', "SELECT SUM(hits) AS hits FROM ai_fetch_daily WHERE kind = '利用者の依頼で開いた'"],
    ['AIが依頼で開いたページ', '—', '利用者の依頼で AI が開いたページ（path）ごとの回数。どの商品・メーカー・お問い合わせが AI に読まれているか。',
        'ai_fetch_daily.date', "SELECT path, service, SUM(hits) AS hits FROM ai_fetch_daily WHERE kind = '利用者の依頼で開いた' GROUP BY path, service ORDER BY hits DESC"],
    ['AIの収集の回数', '回', 'AI 検索の回答に使うための収集（OAI-SearchBot・Claude-SearchBot・PerplexityBot など）と、学習用の収集（GPTBot・ClaudeBot・CCBot など）の回数（kind ごとの hits の合計）。巡回の商品ページは「/product/（まとめ）」のようにまとめて数える。',
        'ai_fetch_daily.date', "SELECT kind, service, SUM(hits) AS hits FROM ai_fetch_daily WHERE kind <> '利用者の依頼で開いた' GROUP BY kind, service ORDER BY hits DESC"],
    ['Search Console のクリック（日本時間の日付）', '回', 'Search Console の1時間ごとのクリック（gsc_hourly）を日本時間の日付で足したもの（gsc_daily_jst.clicks）。来た人・受注・広告と同じ日付で比べられる。Search Console の API が1時間ごとの数字を直近の約10日しか返さないので、毎日取ってためている（2026-11-22 から）。complete = 1 の日だけ使う（0時〜23時がそろった日）。直近2〜3日は速報値で、あとから増える。',
        'gsc_daily_jst.date', "SELECT SUM(clicks) AS clicks FROM gsc_daily_jst WHERE search_type = '検索' AND complete = 1"],
];
foreach ($defs as [$name, $unit, $def, $col, $sql]) {
    Metric::updateOrCreate(['data_source_id' => $src->id, 'name' => $name],
        ['unit' => $unit, 'definition' => $def, 'date_column' => $col, 'sql' => $sql, 'updated_by' => $by]);
}
echo json_encode(['source_id' => $src->id, 'metrics' => Metric::where('data_source_id', $src->id)->pluck('id', 'name')], JSON_UNESCAPED_UNICODE), PHP_EOL;
