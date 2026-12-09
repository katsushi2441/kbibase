<?php
// Q38（楽天より高くて広告から外した商品）を確認済みにする（2026-12-09 ユーザー「確認済みにして」・Claude が代わりに記録）
require getenv('HOME').'/kbibase_app/vendor/autoload.php'; $app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$q = App\Models\Question::findOrFail(38);
if ($q->title !== '楽天より高くて広告から外した商品') exit("中止: 別の集計\n");
$q->fill(['status' => 'verified', 'verified_by' => '小嶋（12/9「確認済みにして」・Claude が代わりに記録）', 'verified_at' => now(), 'on_dashboard' => true])->save();
$r = $q->fresh()->resultFor(null);
echo '38 ', $q->fresh()->status, ' sort=', $q->fresh()->dashboard_sort, ' rows=', count($r['rows'] ?? []), ' err=', $r['error'] ?? '-', "\n";
