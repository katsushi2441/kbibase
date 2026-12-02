<?php
// Q27（今の予算と入札）・Q28（予算・入札の変更）を確認済みにして、キャンペーン別の成果（Q9・230）の直後に並べる
// （2026-12-03 ユーザー「kbibaseに反映して」で作った・Claude が代わりに記録）
require getenv('HOME').'/kbibase_app/vendor/autoload.php'; $app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach ([27 => 231, 28 => 232] as $id => $sort) {
    $q = App\Models\Question::findOrFail($id);
    $q->fill(['status' => 'verified', 'verified_by' => '小嶋（12/3「kbibaseに反映して」で作った・Claude が代わりに記録）', 'verified_at' => now(),
              'on_dashboard' => true, 'dashboard_sort' => $sort])->save();
    $r = $q->fresh()->resultFor(null);
    echo $id, ' ', $q->fresh()->status, ' rows=', count($r['rows'] ?? []), ' err=', $r['error'] ?? '-', "\n";
}
