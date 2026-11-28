<?php

namespace App\Filament\Resources\DataSources\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class DataSourceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('名前')->required()->placeholder('X-Direct の受注・商品'),
                Select::make('driver')->label('種類')->options(['sqlite' => 'SQLite'])->default('sqlite')->required(),
                TextInput::make('database')->label('データベースのファイルの場所')->required()->columnSpanFull()
                    ->helperText('サーバーの上の SQLite のファイル。読むだけで開くので、書き換えられることはありません。'),
                TagsInput::make('allowed_tables')->label('見てよい表')->columnSpanFull()
                    ->helperText('ここに入れた表だけを集計に使えます。入れていない表は、AI からも画面からも見えません。'),
                TagsInput::make('denied_columns')->label('見せない列（個人情報など）')->columnSpanFull()
                    ->helperText('「表.列」の形で入れます（例: orders.email）。列の名前だけを入れると、すべての表のその列を隠します。'),
                Textarea::make('note')->label('メモ')->columnSpanFull(),
                Toggle::make('enabled')->label('使う')->default(true),
            ]);
    }
}
