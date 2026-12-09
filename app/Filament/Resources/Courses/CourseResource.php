<?php

namespace App\Filament\Resources\Courses;

use App\Filament\Concerns\ManagesCourses;
use App\Models\Course;
use App\Support\Uploads;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CourseResource extends Resource
{
    use ManagesCourses;

    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'কোর্স';

    protected static ?string $pluralModelLabel = 'কোর্স';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('কোর্সের তথ্য')->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label('কোর্সের নাম')->required()->maxLength(255)->columnSpanFull(),
                TextInput::make('slug')->label('লিংকের নাম (ইংরেজি, খালি রাখলে অটো)')->maxLength(255)
                    ->alphaDash()->unique(ignoreRecord: true),
                TextInput::make('fee')->label('কোর্স ফি (০ = ফ্রি)')->prefix('৳')->numeric()->minValue(0)->default(0)->required(),
                TextInput::make('duration_days')->label('মেয়াদ (দিন, খালি = আজীবন)')->numeric()->integer()->minValue(1)
                    ->helperText('ভর্তি অনুমোদনের দিন থেকে গোনা হবে।'),
                TextInput::make('sort_order')->label('ক্রম')->numeric()->integer()->default(0),
                Textarea::make('short_description')->label('ছোট বিবরণ')->rows(2)->maxLength(500)->columnSpanFull(),
                Textarea::make('description')->label('বিস্তারিত বিবরণ')->rows(6)->columnSpanFull(),
                FileUpload::make('image')->label('কভার ছবি (16:9)')->image()->acceptedFileTypes(Uploads::IMAGE_TYPES)->disk('public')->directory('courses')->imageEditor()->columnSpanFull(),
                Toggle::make('makes_partner')->label('ভর্তি হলে পার্টনার হবে (৩ ধাপ কমিশন)')->default(true),
                Toggle::make('certificate_enabled')->label('শেষ করলে অটো সার্টিফিকেট')->default(true),
                Toggle::make('is_active')->label('চালু (ওয়েবসাইটে দেখাবে)')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public'),
                TextColumn::make('title')->label('কোর্স')->searchable()->description(fn (Course $c) => $c->durationLabel()),
                TextColumn::make('fee')->label('ফি')->money('BDT')->sortable(),
                TextColumn::make('days_count')->counts('days')->label('দিন'),
                TextColumn::make('active_count')->label('চালু শিক্ষার্থী')
                    ->state(fn (Course $c) => $c->enrollments()->active()->count()),
                TextColumn::make('completed_count')->label('শেষ করেছে')
                    ->state(fn (Course $c) => $c->enrollments()->whereNotNull('completed_at')->count()),
                IconColumn::make('is_active')->label('চালু')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\DaysRelationManager::class, RelationManagers\FilesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCourses::route('/'),
            'create' => Pages\CreateCourse::route('/create'),
            'edit' => Pages\EditCourse::route('/{record}/edit'),
        ];
    }
}
