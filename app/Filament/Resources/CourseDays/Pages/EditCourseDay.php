<?php

namespace App\Filament\Resources\CourseDays\Pages;

use App\Filament\Resources\CourseDays\CourseDayResource;
use App\Filament\Resources\Courses\CourseResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditCourseDay extends EditRecord
{
    protected static string $resource = CourseDayResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->course->title.' · '.$this->getRecord()->label();
    }

    public function getBreadcrumbs(): array
    {
        return [
            CourseResource::getUrl() => 'কোর্স',
            CourseResource::getUrl('edit', ['record' => $this->getRecord()->course]) => $this->getRecord()->course->title,
            $this->getRecord()->label(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('কোর্সে ফিরে যান')->icon(Heroicon::OutlinedArrowLeft)->color('gray')
                ->url(fn () => CourseResource::getUrl('edit', ['record' => $this->getRecord()->course])),
        ];
    }
}
