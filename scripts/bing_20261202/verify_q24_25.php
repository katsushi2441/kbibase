<?php
// Q24・Q25（Bing ショッピング）を確認済みにする（2026-12-02 ユーザー「kbibaseに分析データ反映して」で作った・Claude が代わりに記録）
require getenv('HOME').'/kbibase_app/vendor/autoload.php'; $app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach ([24, 25] as $id) {
    $q = App\Models\Question::findOrFail($id);
    $q->fill(['status' => 'verified', 'verified_by' => '小嶋（12/2「kbibaseに分析データ反映して」で作った・Claude が代わりに記録）', 'verified_at' => now()])->save();
    echo $id, ' ', $q->fresh()->status, ' ', $q->fresh()->on_dashboard ? 'dashboard' : '', "\n";
}
