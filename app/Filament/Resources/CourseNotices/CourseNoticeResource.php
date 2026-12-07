<?php

namespace App\Filament\Resources\CourseNotices;

use App\Filament\Concerns\ManagesCourses;
use App\Models\CourseNotice;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CourseNoticeResource extends Resource
{
    use ManagesCourses;

    protected static ?string $model = CourseNotice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'নোটিশ';

    protected static ?string $pluralModelLabel = 'নোটিশ';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('শিরোনাম')->required()->maxLength(255)->columnSpanFull(),
            Select::make('course_id')->label('কোন কোর্সের শিক্ষার্থীরা দেখবে')->relationship('course', 'title')->placeholder('সব শিক্ষার্থী'),
            Toggle::make('is_active')->label('দেখাবে')->default(true),
            Textarea::make('body')->label('বিস্তারিত')->rows(5)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('তারিখ')->date('d M Y'),
                TextColumn::make('title')->label('শিরোনাম')->searchable(),
                TextColumn::make('course.title')->label('কোর্স')->placeholder('সব শিক্ষার্থী'),
                IconColumn::make('is_active')->label('চালু')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCourseNotices::route('/')];
    }
}
