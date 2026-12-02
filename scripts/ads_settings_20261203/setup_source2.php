<?php
// つなぎ先 2 で Google 広告の設定（予算・入札）と変更の記録を読めるようにする（2026-12-03 ユーザー「kbibaseに反映して」）。collectors/xdirect_ads.py が入れる。
require getenv('HOME').'/kbibase_app/vendor/autoload.php';
$app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$s = App\Models\DataSource::findOrFail(2);
$t = $s->allowed_tables;
foreach (['ads_settings_daily', 'ads_changes'] as $x) { if (!in_array($x, $t, true)) $t[] = $x; }
$add = 'Google 広告の設定: ads_settings_daily は取り込んだ日ごとの写しで、キャンペーンの状態（status）・1日の予算（budget_yen）・入札（bids。広告グループと商品グループの入札を「商品 sold 27円 / 商品 それ以外 15円」のようにまとめた文。sold＝売れた商品・noad＝広告に出さない商品）。'
     . 'ads_changes は Google 広告の変更の記録（予算・入札・状態。changed_at は日本時間・分まで。同じ時刻・同じ中身は items に件数。API で取れるのは直近30日なので、毎日取り込んでためる。反映は数時間遅れることがある）。';
$note = (string)$s->note; if (strpos($note, 'ads_settings_daily') === false) $note .= $add;
$s->fill(['allowed_tables' => $t, 'note' => $note])->save();
echo json_encode(App\Models\DataSource::find(2)->allowed_tables), "\n";
