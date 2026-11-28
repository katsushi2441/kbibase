<?php

namespace App\Filament\Resources\ReportLogs\Pages;

use App\Filament\Resources\ReportLogs\ReportLogResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReportLogs extends ListRecords
{
    protected static string $resource = ReportLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            
        ];
    }
}
