<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * データのつなぎ先（読むだけ）。2026-11-28
 * 見てよい表（allowed_tables）と、見せない列（denied_columns：個人情報など）を持つ。
 * 実際の読み込みは App\Services\ReadOnlyQuery が行い、見てよい表・列だけの「見せ方（ビュー）」を通して読む。
 */
class DataSource extends Model
{
    protected $fillable = ['name', 'driver', 'database', 'allowed_tables', 'denied_columns', 'note', 'enabled'];

    protected function casts(): array
    {
        return [
            'allowed_tables' => 'array',
            'denied_columns' => 'array',
            'enabled' => 'boolean',
        ];
    }
}
