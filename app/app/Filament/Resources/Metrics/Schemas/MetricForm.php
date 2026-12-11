<?php

namespace App\Filament\Resources\Metrics\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class MetricForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('data_source_id')->label('データのつなぎ先')->relationship('dataSource', 'name')->required(),
                TextInput::make('name')->label('数字の名前')->required()->placeholder('受注件数'),
                TextInput::make('unit')->label('単位')->placeholder('件'),
                TextInput::make('date_column')->label('数える日付')->placeholder('orders.created_at'),
                Textarea::make('definition')->label('数え方')->required()->rows(4)->columnSpanFull()
                    ->helperText('人と AI が読む説明です。何を含め、何を除くか、どの日付で数えるかを書きます。AI は集計の前に必ずここを読みます。'),
                // 見本の SQL は画面のフォームに載せない（レンタルサーバーの WAF が SQL を含む送信を 403 で止め、どの欄も保存できなくなるため）
                TextEntry::make('sql_view')->label('見本の SQL（読むだけ）')->columnSpanFull()
                    ->state(fn ($record) => new HtmlString('<pre style="white-space:pre-wrap;font-size:12.5px;background:#111827;color:#d1fae5;border-radius:8px;padding:10px 12px;margin:0">'.e((string) $record?->sql ?: '—').'</pre>'))
                    ->helperText('この数え方で全体を数える SQL。AI は、これをもとに条件や区切りを足して集計します。変えるときは AI に頼みます。'),
                TextInput::make('updated_by')->label('最後に直した人'),
            ]);
    }
}
