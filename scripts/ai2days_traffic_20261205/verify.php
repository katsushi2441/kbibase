<?php
// 2日シリーズのページの流入元・アクセス数（Q32〜36）を確認済みにする
// （2026-12-05 ユーザー「kbibase に2日でつくるシリーズのページへの流入元とかアクセス数を分析して表示してほしい」→「全部確認済にして」・Claude が代わりに記録）
require getenv('HOME').'/kbibase_app/vendor/autoload.php'; $app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Question;
foreach ([32, 33, 34, 35, 36] as $id) {
    $q = Question::findOrFail($id);
    $q->fill(['status' => 'verified', 'verified_by' => '小嶋（12/5「全部確認済にして」・Claude が代わりに記録）', 'verified_at' => now(), 'on_dashboard' => true])->save();
    $q = $q->fresh();
    echo "{$q->id} {$q->status} dash=" . (int)$q->on_dashboard . " sort={$q->dashboard_sort} {$q->title}\n";
}
