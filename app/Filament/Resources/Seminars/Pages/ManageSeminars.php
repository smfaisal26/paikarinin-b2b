<?php

namespace App\Filament\Resources\Seminars\Pages;

use App\Filament\Resources\Seminars\SeminarResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageSeminars extends ManageRecords
{
    protected static string $resource = SeminarResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('live')->label('লাইভ পেজ দেখুন')->icon(Heroicon::OutlinedLink)->color('gray')
                ->url(route('seminar.live'), shouldOpenInNewTab: true),
            CreateAction::make()->label('নতুন সেমিনার'),
        ];
    }
}
