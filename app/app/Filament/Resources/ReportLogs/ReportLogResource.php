<?php

namespace App\Filament\Resources\ReportLogs;

use App\Filament\Resources\ReportLogs\Pages\ListReportLogs;
use App\Filament\Resources\ReportLogs\Tables\ReportLogsTable;
use App\Models\ReportLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ReportLogResource extends Resource
{
    protected static ?string $model = ReportLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $modelLabel = 'メールの送信記録';

    protected static ?string $pluralModelLabel = 'メールの送信記録';

    protected static ?string $navigationLabel = 'メールの送信記録';

    protected static string|\UnitEnum|null $navigationGroup = '管理';

    // 記録は見るだけ。作る・直す・消すはできない
    public static function canCreate(): bool { return false; }

    public static function canEdit($record): bool { return false; }

    public static function canDelete($record): bool { return false; }

    public static function table(Table $table): Table
    {
        return ReportLogsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReportLogs::route('/'),
        ];
    }
}
