<?php
/**
 * X-Direct の広告・Google ショッピングのつなぎ先と、数字の定義を本番に入れる（何度流しても同じになる）。
 *   ホームに kbibase_setup_xdirect_ads.php の名前で置いて: cd ~ && php kbibase_setup_xdirect_ads.php
 * データは collectors/xdirect_ads.py が ~/kbibase_data/xdirect_ads.sqlite に置く。
 */
require __DIR__.'/kbibase_app/vendor/autoload.php';
$app = require __DIR__.'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\DataSource;
use App\Models\Metric;

$src = DataSource::updateOrCreate(['name' => 'X-Direct（広告・Googleショッピング）'], [
    'driver' => 'sqlite',
    'database' => getenv('HOME').'/kbibase_data/xdirect_ads.sqlite',
    'allowed_tables' => ['ads_campaign_daily', 'ads_search_terms_daily', 'shopping_products_daily', 'ads_landing_daily', 'mc_status_daily', 'mc_issues_daily', 'updates'],
    'denied_columns' => [],
    'note' => 'Google 広告（X-Direct 1347864429）と Merchant Center（8694054）から毎時取り込む数字（今日の分は途中までの数字で、取り込むたびに入れ直す）。日付（date）は日本時間の YYYY-MM-DD（どちらもアカウントの時間帯が Asia/Tokyo）。期間は date >= date({{from}}) AND date < date({{to}}) で区切る。税込・税抜: cost_yen（広告費）は税抜（Google 広告の請求の数字）。税込は cost_yen * 1.1。conv_value_yen（売上）は税込（広告は注文の計測タグが受注金額（税込）を送る。無料の掲載は Google が商品の価格（税込）で数える）。受注金額や売上と比べるときは広告費を税込（cost_yen * 1.1）にし、列名に（税込）（税抜）を書く。直近14日は取り込むたびに取り直す（注文の計上が後から変わるため）。shopping_products_daily はショッピング（無料の掲載とショッピング広告）の商品ごとの数字で、検索広告（文字の広告）は入らない。検索広告は ads_landing_daily に着地ページごと（url・商品ページなら offer_id と title）にある（2026-12-02 から）。商品ごとの広告費は、両方を足して見る。mc_status_daily・mc_issues_daily は取り込んだ日（日本時間）の写し。updates に取り込みの記録。',
    'enabled' => true,
]);

$by = '小嶋（AIが下書き）';
$defs = [
    ['広告費（税抜）', '円', 'Google 広告の費用の合計（ads_campaign_daily.cost_yen）。ショッピング広告・検索広告の全キャンペーン。消費税は含まない。広告が出た日で数える。',
        'ads_campaign_daily.date', 'SELECT ROUND(SUM(cost_yen)) AS cost_yen FROM ads_campaign_daily'],
    ['広告のクリック', '回', 'Google 広告のクリックの合計（ads_campaign_daily.clicks）。ショッピング広告と検索広告の両方。',
        'ads_campaign_daily.date', 'SELECT SUM(clicks) AS clicks FROM ads_campaign_daily'],
    ['広告からの注文', '件', 'Google 広告が数えた購入（ads_campaign_daily.conversions）。kvcart の注文完了ページの計測タグで、広告をクリックした人の注文。クリックした日で数える（注文の日ではない）。後から増えることがある。',
        'ads_campaign_daily.date', 'SELECT SUM(conversions) AS orders FROM ads_campaign_daily'],
    ['広告からの売上（税込）', '円', '広告からの注文の金額（ads_campaign_daily.conv_value_yen）。注文完了の計測タグが送る受注金額（税込）。クリックした日で数える。',
        'ads_campaign_daily.date', 'SELECT ROUND(SUM(conv_value_yen)) AS sales FROM ads_campaign_daily'],
    ['クリック単価（税抜）', '円', '広告費（税抜）÷ 広告のクリック。',
        'ads_campaign_daily.date', 'SELECT ROUND(SUM(cost_yen) / NULLIF(SUM(clicks), 0), 1) AS cpc FROM ads_campaign_daily'],
    ['ショッピングのクリック（無料）', '回', 'Google ショッピングの無料リスティング（広告でない掲載）のクリック。shopping_products_daily の kind = \'無料\'。Merchant Center の成果レポート（marketing_method = ORGANIC）。費用はかからない。表示回数は Merchant Center の値で、クリックより少ない日もあり参考。',
        'shopping_products_daily.date', "SELECT SUM(clicks) AS clicks FROM shopping_products_daily WHERE kind = '無料'"],
    ['ショッピングのクリック（広告）', '回', 'Google ショッピング広告のクリック。shopping_products_daily の kind = \'広告\'。Google 広告の商品別の数字（費用つき）。',
        'shopping_products_daily.date', "SELECT SUM(clicks) AS clicks FROM shopping_products_daily WHERE kind = '広告'"],
    ['Merchant Center の不承認の商品数', '点', 'Merchant Center で不承認（掲載されない）の商品の数。mc_status_daily.disapproved。取り込んだ日の写しなので、期間でなく最新の日を見る。',
        'mc_status_daily.date', 'SELECT disapproved FROM mc_status_daily ORDER BY date DESC LIMIT 1'],
    ['広告費（税込）', '円', 'Google 広告の費用（ads_campaign_daily.cost_yen・税抜）に消費税10%を足したもの。受注金額（税込）・広告からの売上（税込）と比べるときはこちらを使う。広告が出た日（日本時間）で数える。',
        'ads_campaign_daily.date', 'SELECT ROUND(SUM(cost_yen) * 1.1) AS cost_incl_tax FROM ads_campaign_daily'],
    ['広告の売上÷広告費（税込どうし）', '倍', '広告からの売上（税込）÷ 広告費（税込）。1 を超えれば広告費より売上が多い（利益ではない）。',
        'ads_campaign_daily.date', 'SELECT ROUND(SUM(conv_value_yen) / NULLIF(SUM(cost_yen) * 1.1, 0), 2) AS roas FROM ads_campaign_daily'],
];
foreach ($defs as [$name, $unit, $def, $col, $sql]) {
    Metric::updateOrCreate(['data_source_id' => $src->id, 'name' => $name],
        ['unit' => $unit, 'definition' => $def, 'date_column' => $col, 'sql' => $sql, 'updated_by' => $by]);
}
echo json_encode(['source_id' => $src->id, 'metrics' => Metric::where('data_source_id', $src->id)->pluck('id', 'name')], JSON_UNESCAPED_UNICODE), PHP_EOL;
