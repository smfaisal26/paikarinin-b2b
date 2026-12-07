<?php

namespace App\Filament\Resources\CourseAssignmentSubmissions;

use App\Filament\Concerns\ManagesCourses;
use App\Models\CourseAssignmentSubmission;
use App\Services\CourseService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

class CourseAssignmentSubmissionResource extends Resource
{
    use ManagesCourses;

    protected static ?string $model = CourseAssignmentSubmission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'অ্যাসাইনমেন্ট';

    protected static ?string $pluralModelLabel = 'অ্যাসাইনমেন্ট জমা';

    public static function getNavigationBadge(): ?string
    {
        if (! DbSchema::hasTable('course_assignment_submissions')) {
            return null;
        }
        $n = CourseAssignmentSubmission::where('status', 'submitted')->count();

        return $n ? (string) $n : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['enrollment.user', 'enrollment.course', 'day']))
            ->columns([
                TextColumn::make('created_at')->label('জমা')->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('enrollment.user.name')->label('শিক্ষার্থী')->searchable(),
                TextColumn::make('enrollment.course.title')->label('কোর্স'),
                TextColumn::make('day.assignment_title')->label('অ্যাসাইনমেন্ট')
                    ->description(fn (CourseAssignmentSubmission $r) => $r->day?->label()),
                TextColumn::make('body')->label('উত্তর')->limit(60)->wrap()->placeholder('—'),
                TextColumn::make('status')->label('স্ট্যাটাস')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'reviewed' ? 'দেখা হয়েছে' : 'রিভিউ বাকি')
                    ->color(fn (string $state) => $state === 'reviewed' ? 'success' : 'warning'),
                TextColumn::make('marks')->label('নম্বর')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('স্ট্যাটাস')->options(['submitted' => 'রিভিউ বাকি', 'reviewed' => 'দেখা হয়েছে']),
            ])
            ->recordActions([
                Action::make('download')->label('ফাইল')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->visible(fn (CourseAssignmentSubmission $r) => filled($r->file))
                    ->action(fn (CourseAssignmentSubmission $r) => Storage::disk('local')->download($r->file)),
                Action::make('review')->label('রিভিউ')->icon(Heroicon::OutlinedPencilSquare)
                    ->modalHeading(fn (CourseAssignmentSubmission $r) => 'রিভিউ: '.$r->enrollment?->user?->name)
                    ->modalDescription(fn (CourseAssignmentSubmission $r) => $r->body)
                    ->fillForm(fn (CourseAssignmentSubmission $r) => ['marks' => $r->marks, 'feedback' => $r->feedback])
                    ->schema([
                        TextInput::make('marks')->label('নম্বর (ঐচ্ছিক)')->numeric()->integer()->minValue(0),
                        Textarea::make('feedback')->label('মন্তব্য (শিক্ষার্থী দেখবে)')->rows(3),
                    ])
                    ->action(fn (CourseAssignmentSubmission $r, array $data) => app(CourseService::class)->reviewAssignment($r, isset($data['marks']) && $data['marks'] !== '' ? (int) $data['marks'] : null, $data['feedback'] ?? null))
                    ->successNotificationTitle('রিভিউ সেভ হয়েছে'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCourseAssignmentSubmissions::route('/')];
    }
}
