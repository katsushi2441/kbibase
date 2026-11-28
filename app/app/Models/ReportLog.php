<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 定期のメールの送信記録（2026-11-28）。送れたか・何行だったか・失敗の理由。 */
class ReportLog extends Model
{
    protected $fillable = ['question_id', 'title', 'recipients', 'trigger', 'ok', 'row_count', 'message'];

    protected function casts(): array
    {
        return ['ok' => 'boolean'];
    }

    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
