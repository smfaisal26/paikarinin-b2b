<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListCategories extends ListRecords
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // "New products" is a home page section, not a category, so its switch sits above the list.
            Action::make('toggleLatest')
                ->label(fn () => Settings::get('home_latest_enabled') ? 'নতুন পণ্য: হোম পেইজে চালু' : 'নতুন পণ্য: হোম পেইজে বন্ধ')
                ->icon(fn () => Settings::get('home_latest_enabled') ? Heroicon::OutlinedEye : Heroicon::OutlinedEyeSlash)
                ->color(fn () => Settings::get('home_latest_enabled') ? 'success' : 'gray')
                ->tooltip('চাপলে হোম পেইজের "নতুন পণ্য" সেকশন চালু বা বন্ধ হবে')
                ->action(function () {
                    $on = ! Settings::get('home_latest_enabled');
                    Settings::set('home_latest_enabled', $on);
                    Notification::make()->title($on ? 'হোম পেইজে "নতুন পণ্য" চালু হয়েছে' : 'হোম পেইজে "নতুন পণ্য" বন্ধ হয়েছে')->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
