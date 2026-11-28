<?php

namespace App\Console\Commands;

use App\Models\Question;
use App\Services\ReportMailer;
use Illuminate\Console\Command;

/**
 * 定期のメールを送る（2026-11-28）。heteml には crontab が無いので、当社の kdeck（定期の仕組み）が
 * 1時間に1回 SSH でこのコマンドを動かす。送る時刻を過ぎていて、まだ送っていない集計だけを送る。
 *   --question=ID … その集計だけ（--to と合わせて試しに送る）
 *   --to=a@b      … 送り先を差し替える（試し。送った印は付けない）
 *   --dry-run     … 送らずに、送る予定のものを出すだけ
 */
class SendReports extends Command
{
    protected $signature = 'kbibase:send-reports {--question=} {--to=} {--dry-run}';

    protected $description = '送る時刻になった保存した集計を、メールで送る';

    public function handle(ReportMailer $mailer): int
    {
        if ($id = $this->option('question')) {
            $q = Question::findOrFail($id);
            $to = $this->option('to') ? [$this->option('to')] : null;
            $log = $mailer->send($q, $to ? 'manual' : 'schedule', $to);
            $this->line(json_encode(['sent' => $log->ok ? 1 : 0, 'failed' => $log->ok ? 0 : 1, 'message' => $log->message], JSON_UNESCAPED_UNICODE));
            return $log->ok ? self::SUCCESS : self::FAILURE;
        }
        $due = Question::where('schedule', '!=', 'none')->get()->filter(fn (Question $q) => $q->isDue())->values();
        if ($this->option('dry-run')) {
            $this->line(json_encode(['due' => $due->map(fn ($q) => ['id' => $q->id, 'title' => $q->title, 'to' => $q->recipientList()])], JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }
        $sent = 0; $failed = 0; $errors = [];
        foreach ($due as $q) {
            $log = $mailer->send($q, 'schedule');
            $log->ok ? $sent++ : $failed++;
            if (! $log->ok) { $errors[] = $q->id.': '.$log->message; }
        }
        $this->line(json_encode(['sent' => $sent, 'failed' => $failed, 'errors' => array_values(array_unique($errors))], JSON_UNESCAPED_UNICODE));
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
