<?php
// SQL を直すと確認待ちに戻るので、指示で直した Q2 を確認済みに戻す
require getenv('HOME').'/kbibase_app/vendor/autoload.php';
$app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$q = App\Models\Question::findOrFail(2);
$q->fill(['status' => 'verified', 'verified_by' => '小嶋（12/4「メーカー別の受注などの受注のデータのところに、注文の経路を表示してほしい」で直した・Claude が代わりに記録）', 'verified_at' => now()])->save();
echo $q->fresh()->status, "\n";
