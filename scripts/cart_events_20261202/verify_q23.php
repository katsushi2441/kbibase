<?php
require getenv('HOME').'/kbibase_app/vendor/autoload.php'; $app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$q = App\Models\Question::findOrFail(23);
$q->fill(['status' => 'verified', 'verified_by' => '小嶋（12/2「kbibaseにカートに入れた商品だせない？」で作った・Claude が代わりに記録）', 'verified_at' => now()])->save();
echo $q->fresh()->status, ' ', $q->fresh()->on_dashboard ? 'dashboard' : '', "\n";
