<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Resources\CourseDays\CourseDayResource;
use App\Models\CourseDay;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Day 01, Day 02 ... of a course. Lessons, quiz and files are edited on the day's own page. */
class DaysRelationManager extends RelationManager
{
    protected static string $relationship = 'days';

    protected static ?string $title = 'দিনভিত্তিক ক্লাস';

    public function form(Schema $schema): Schema
    {
        return CourseDayResource::form($schema);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('day_number')
            ->description('প্রতিটি দিনের "ভিডিও/কুইজ" বাটনে গিয়ে ইউটিউব ভিডিও, কুইজ ও ফাইল যোগ করুন।')
            ->columns([
                TextColumn::make('day_number')->label('দিন')->formatStateUsing(fn (CourseDay $r) => $r->label()),
                TextColumn::make('title')->label('শিরোনাম'),
                TextColumn::make('lessons_count')->counts('lessons')->label('ভিডিও'),
                TextColumn::make('questions_count')->counts('questions')->label('কুইজ প্রশ্ন'),
                TextColumn::make('assignment_title')->label('অ্যাসাইনমেন্ট')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label('নতুন দিন যোগ')
                    ->fillForm(fn () => ['day_number' => ((int) $this->getOwnerRecord()->days()->max('day_number')) + 1, 'quiz_pass_percent' => 60]),
            ])
            ->recordActions([
                Action::make('manage')->label('ভিডিও/কুইজ')->icon(Heroicon::OutlinedPlayCircle)
                    ->url(fn (CourseDay $r) => CourseDayResource::getUrl('edit', ['record' => $r])),
                DeleteAction::make(),
            ]);
    }
}
