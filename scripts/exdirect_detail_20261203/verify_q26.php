<?php
// Q26「exdirect.net にどこから来たか」を確認済みにして、exdirect.net の表・グラフの直後に並べる
// （2026-12-03 ユーザー「kappstoreにあって、exdirectにないものがあるように見える」・Claude が代わりに記録）
require getenv('HOME').'/kbibase_app/vendor/autoload.php'; $app = require getenv('HOME').'/kbibase_app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Question;
foreach (Question::where('on_dashboard', true)->orderBy('dashboard_sort')->orderBy('id')->get() as $q) echo "before {$q->id} {$q->dashboard_sort}\n";
$q15 = Question::findOrFail(15);
$q = Question::findOrFail(26);
$q->fill(['status' => 'verified', 'verified_by' => '小嶋（12/3「kappstoreにあって、exdirectにないもの」で作った・Claude が代わりに記録）', 'verified_at' => now(),
          'on_dashboard' => true, 'dashboard_sort' => $q15->dashboard_sort])->save();
foreach (Question::where('on_dashboard', true)->orderBy('dashboard_sort')->orderBy('id')->get() as $q) echo "after {$q->id} {$q->dashboard_sort} {$q->status}\n";
