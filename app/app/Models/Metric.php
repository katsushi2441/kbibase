<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 数字の定義集（2026-11-28）。「受注」「受注金額」などの数え方を決めておき、AI は集計の前に必ず読む。
 * 数え方があいまいだと、聞くたびに違う集計をして数字が合わなくなるため。
 */
class Metric extends Model
{
    protected $fillable = ['data_source_id', 'name', 'unit', 'definition', 'date_column', 'sql', 'updated_by'];

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }
}
