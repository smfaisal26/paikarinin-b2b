<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Models\BlogPost;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditBlogPost extends EditRecord
{
    protected static string $resource = BlogPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label('সাইটে দেখুন')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn (BlogPost $record) => route('blog.show', $record), shouldOpenInNewTab: true)
                ->visible(fn (BlogPost $record) => $record->isPublished()),
            DeleteAction::make(),
        ];
    }
}
