<?php
// 集計29を確認済みにする（2026-12-03 ユーザー「確認済にして」・画面の「確認済みにする」と同じ書き方）。heteml ~/kbibase_app で php8.3。
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$q = App\Models\Question::findOrFail(29);
$q->forceFill(['status' => 'verified', 'verified_by' => '小嶋（12/3「確認済にして」・Claude が代わりに記録）', 'verified_at' => now()])->saveQuietly();
$q->runAndStore();
echo $q->fresh()->status, ' ', $q->fresh()->on_dashboard ? 'on' : 'off', "\n";
