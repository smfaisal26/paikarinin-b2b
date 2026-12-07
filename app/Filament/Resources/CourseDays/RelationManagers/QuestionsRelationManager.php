<?php

namespace App\Filament\Resources\CourseDays\RelationManagers;

use App\Models\CourseQuizQuestion;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Multiple-choice quiz for the day; graded automatically. */
class QuestionsRelationManager extends RelationManager
{
    protected static string $relationship = 'questions';

    protected static ?string $title = 'কুইজ (MCQ)';

    public function form(Schema $schema): Schema
    {
        $nth = ['১ম', '২য়', '৩য়', '৪র্থ', '৫ম', '৬ষ্ঠ'];

        return $schema->components([
            Textarea::make('question')->label('প্রশ্ন')->required()->rows(2)->columnSpanFull(),
            Repeater::make('options')->label('অপশন (ক্রম অনুযায়ী)')->simple(TextInput::make('text')->required()->maxLength(255))
                ->minItems(2)->maxItems(6)->defaultItems(4)->reorderable(false)->columnSpanFull(),
            Select::make('correct_option')->label('সঠিক উত্তর')->required()
                ->options(collect($nth)->mapWithKeys(fn ($l, $i) => [$i => "{$l} অপশন"])->all())
                ->rule(fn (Get $get) => function (string $attribute, $value, Closure $fail) use ($get) {
                    if ((int) $value >= count((array) $get('options'))) {
                        $fail('সঠিক উত্তর হিসেবে এমন অপশন বেছে নিন যেটা উপরে লেখা আছে।');
                    }
                }),
            TextInput::make('sort_order')->label('ক্রম')->numeric()->integer()->default(0),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('question')->label('প্রশ্ন')->limit(80),
                TextColumn::make('answer')->label('সঠিক উত্তর')
                    ->state(fn (CourseQuizQuestion $r) => $r->options[$r->correct_option] ?? '⚠ অপশন নেই'),
            ])
            ->headerActions([CreateAction::make()->label('প্রশ্ন যোগ')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
