<?php
// つなぎ先 1「X-Direct（受注・商品）」で cart_events（カートに入れた・注文した記録・kvcart 2128f30・2026-12-02 から）を読めるようにする
// （2026-12-02 ユーザー「kbibaseにカートに入れた商品だせない？」）。ホームに置いて php で動かす。
require getenv('HOME').'/kbibase_app/vendor/autoload.php';
$app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$s = App\Models\DataSource::findOrFail(1);
$t = $s->allowed_tables; if (!in_array('cart_events', $t, true)) $t[] = 'cart_events';
$add = 'cart_events はお客様がカートに商品を入れた記録（kind = add）と、その人が注文した記録（kind = order・order_id つき）。2026-12-02 12時台から。sid は人の見分け（セッションのハッシュ・個人は分からない）。カートに入れた人数は COUNT(DISTINCT sid)。注文したかは同じ sid・同じ product_id の order があるかで見る。店の者（管理画面にログイン中）は入らない。at は日本時間。';
$note = (string)$s->note; if (strpos($note, 'cart_events') === false) $note .= $add;
$s->fill(['allowed_tables' => $t, 'note' => $note])->save();
echo json_encode(App\Models\DataSource::find(1)->allowed_tables), "\n";
