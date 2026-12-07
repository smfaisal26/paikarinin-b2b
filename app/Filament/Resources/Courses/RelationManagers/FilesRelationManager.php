<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Models\CourseFile;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Study files, private: only enrolled students can download them. */
class FilesRelationManager extends RelationManager
{
    protected static string $relationship = 'files';

    protected static ?string $title = 'প্রয়োজনীয় ফাইল';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('ফাইলের নাম')->required()->maxLength(255),
            Select::make('course_day_id')->label('কোন দিনের (খালি = পুরো কোর্সের)')
                ->options(fn () => $this->getOwnerRecord()->days()->get()->mapWithKeys(fn ($d) => [$d->id => $d->label().': '.$d->title])),
            FileUpload::make('path')->label('ফাইল')->disk('local')->directory('course-files')->required()->maxSize(51200)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('ফাইল'),
                TextColumn::make('day.day_number')->label('দিন')->formatStateUsing(fn (CourseFile $r) => $r->day?->label())->placeholder('পুরো কোর্স'),
                TextColumn::make('created_at')->label('যোগ')->date('d M Y'),
            ])
            ->headerActions([CreateAction::make()->label('ফাইল যোগ')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
