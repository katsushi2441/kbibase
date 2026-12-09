<?php
// つなぎ先 2 で「楽天より高くて広告から外した商品」（ads_price_excluded）を読めるようにする（2026-12-09 ユーザー「外した30点、kbibaseのダッシュボードで見れるようにして」）。
// 入れるのは kvcart-sales/ads_price_guard/ads_price_guard.py（kdeck ゴール kvcart-ads-price-guard・1日1回）。
require getenv('HOME').'/kbibase_app/vendor/autoload.php';
$app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$s = App\Models\DataSource::findOrFail(2);
$t = $s->allowed_tables;
if (!in_array('ads_price_excluded', $t, true)) $t[] = 'ads_price_excluded';
$add = '楽天より高くて広告から外した商品: ads_price_excluded は、ショッピング広告でクリックされた商品のうち、楽天の送料込みの最安（税込）より当店の税込が高かったので広告から外したもの（1商品1行。date＝外した日・clicks＝外す前の2日間の広告クリック・our_price_tax＝当店の税込・rakuten_price_tax＝楽天の最安・diff_yen／diff_pct＝差・rakuten_shop／rakuten_title／rakuten_url＝比べた出品・product_url＝当店の商品ページ）。無料の掲載には残っている。1日1回 kvcart-ads-price-guard が足す。外すだけで戻さないので、広告に戻した商品があっても行は残る。';
$note = (string)$s->note; if (strpos($note, 'ads_price_excluded') === false) $note .= $add;
$s->fill(['allowed_tables' => $t, 'note' => $note])->save();
echo json_encode(App\Models\DataSource::find(2)->allowed_tables), "\n";
