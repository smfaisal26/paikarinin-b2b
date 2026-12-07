<?php

namespace App\Filament\Resources\CourseNotices\Pages;

use App\Filament\Resources\CourseNotices\CourseNoticeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCourseNotices extends ManageRecords
{
    protected static string $resource = CourseNoticeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('নতুন নোটিশ')];
    }
}
