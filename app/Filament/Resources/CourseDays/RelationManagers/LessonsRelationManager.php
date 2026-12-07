<?php

namespace App\Filament\Resources\CourseDays\RelationManagers;

use App\Models\CourseLesson;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LessonsRelationManager extends RelationManager
{
    protected static string $relationship = 'lessons';

    protected static ?string $title = 'ভিডিও ক্লাস (ইউটিউব)';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('ভিডিওর শিরোনাম')->required()->maxLength(255),
            TextInput::make('youtube_id')->label('ইউটিউব লিংক')->required()->maxLength(255)
                ->helperText('ইউটিউব ভিডিওর লিংক পেস্ট করুন। Unlisted ভিডিও রাখা ভালো।')
                ->rule(fn () => function (string $attribute, $value, Closure $fail) {
                    if (! CourseLesson::parseYoutubeId($value)) {
                        $fail('সঠিক ইউটিউব লিংক দিন।');
                    }
                })
                ->dehydrateStateUsing(fn ($state) => CourseLesson::parseYoutubeId($state) ?? $state),
            TextInput::make('sort_order')->label('ক্রম')->numeric()->integer()->default(0),
            TextInput::make('duration_seconds')->label('দৈর্ঘ্য (সেকেন্ড, খালি রাখুন: প্রথমবার দেখলে অটো বসবে)')->numeric()->integer()->minValue(1),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('title')->label('ভিডিও'),
                TextColumn::make('youtube_id')->label('ইউটিউব')->url(fn (CourseLesson $r) => 'https://youtu.be/'.$r->youtube_id, true),
                TextColumn::make('duration_seconds')->label('দৈর্ঘ্য')->placeholder('অজানা')
                    ->formatStateUsing(fn ($state) => $state ? gmdate($state >= 3600 ? 'H:i:s' : 'i:s', (int) $state) : null),
            ])
            ->headerActions([CreateAction::make()->label('ভিডিও যোগ')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
