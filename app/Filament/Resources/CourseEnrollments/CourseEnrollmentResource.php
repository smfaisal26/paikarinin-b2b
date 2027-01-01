<?php

namespace App\Filament\Resources\CourseEnrollments;

use App\Enums\EnrollmentStatus;
use App\Filament\Concerns\ManagesCourses;
use App\Filament\Support\CopyContactsAction;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Services\CourseService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Enrollments = students. Payment approval, progress report and manual control. */
class CourseEnrollmentResource extends Resource
{
    use ManagesCourses;

    protected static ?string $model = CourseEnrollment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'শিক্ষার্থী/ভর্তি';

    protected static ?string $pluralModelLabel = 'শিক্ষার্থী ও ভর্তি';

    public static function getNavigationBadge(): ?string
    {
        if (! DbSchema::hasTable('course_enrollments')) {
            return null;
        }
        $n = CourseEnrollment::where('status', EnrollmentStatus::Pending)->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('ভর্তির তথ্য')->columns(3)->columnSpanFull()->schema([
                TextInput::make('student')->label('শিক্ষার্থী')->disabled()->dehydrated(false)
                    ->formatStateUsing(fn (?CourseEnrollment $record) => $record ? "{$record->user?->name} ({$record->user?->phone})" : null),
                TextInput::make('course_title')->label('কোর্স')->disabled()->dehydrated(false)
                    ->formatStateUsing(fn (?CourseEnrollment $record) => $record?->course?->title),
                TextInput::make('payment')->label('পেমেন্ট')->disabled()->dehydrated(false)
                    ->formatStateUsing(fn (?CourseEnrollment $record) => $record ? '৳'.number_format((float) $record->fee).' · '.$record->paymentMethodLabel().' · '.($record->sender_number ?? '—').' · TrxID '.($record->trx_id ?? '—') : null),
                DateTimePicker::make('expires_at')->label('মেয়াদ শেষ (খালি = আজীবন)')->seconds(false),
                TextInput::make('unlocked_day')->label('এই দিন পর্যন্ত হাতে খোলা (০ = নিয়ম অনুযায়ী)')->numeric()->integer()->minValue(0),
                Textarea::make('admin_note')->label('নোট')->rows(2),
            ]),
            Section::make('শেখার অগ্রগতি')->columnSpanFull()->schema([
                View::make('filament.course.enrollment-progress')
                    ->viewData(fn (?CourseEnrollment $record) => $record ? [
                        'states' => app(CourseService::class)->dayStates($record),
                        'summary' => app(CourseService::class)->summary($record),
                        'enrollment' => $record,
                    ] : ['states' => collect(), 'summary' => null, 'enrollment' => null]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'course']))
            ->columns([
                TextColumn::make('created_at')->label('তারিখ')->dateTime('d M Y')->sortable(),
                TextColumn::make('user.name')->label('শিক্ষার্থী')->searchable(),
                // disabledClick: a tap copies and the text can be marked with the mouse, instead of opening the enrollment.
                TextColumn::make('user.phone')->label('মোবাইল')->searchable()->copyable()->copyMessage('কপি হয়েছে')->disabledClick(),
                TextColumn::make('user.email')->label('ইমেইল')->searchable()->copyable()->copyMessage('কপি হয়েছে')->disabledClick()->toggleable(),
                TextColumn::make('course.title')->label('কোর্স')->searchable(),
                TextColumn::make('fee')->label('ফি')->money('BDT')
                    ->description(fn (CourseEnrollment $r) => trim($r->paymentMethodLabel().' '.($r->sender_number ?? ''))),
                TextColumn::make('trx_id')->label('TrxID')->searchable()->copyable()->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('স্ট্যাটাস')->badge()
                    ->formatStateUsing(fn (EnrollmentStatus $state, CourseEnrollment $r) => $r->isExpired() ? 'মেয়াদ শেষ' : $state->label())
                    ->color(fn (EnrollmentStatus $state, CourseEnrollment $r) => $r->isExpired() ? 'gray' : $state->color()),
                TextColumn::make('progress')->label('অগ্রগতি')
                    ->state(function (CourseEnrollment $r) {
                        $s = app(CourseService::class)->summary($r);

                        return "{$s['percent']}% ({$s['done']}/{$s['total']})";
                    }),
                TextColumn::make('completed_at')->label('শেষ করেছে')->date('d M Y')->placeholder('—')->sortable(),
                TextColumn::make('certificate_code')->label('সার্টিফিকেট')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('স্ট্যাটাস')->options(EnrollmentStatus::options()),
                SelectFilter::make('course_id')->label('কোর্স')->relationship('course', 'title'),
                TernaryFilter::make('completed_at')->label('কোর্স শেষ')->nullable(),
            ])
            ->recordActions([
                self::approveAction(), self::rejectAction(),
                EditAction::make()->label('অগ্রগতি/এডিট'),
            ])
            ->toolbarActions([
                CopyContactsAction::make(fn (CourseEnrollment $r) => ['name' => $r->user?->name, 'phone' => $r->user?->phone, 'email' => $r->user?->email]),
            ]);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->label('অনুমোদন')->color('success')->icon(Heroicon::OutlinedCheck)
            ->visible(fn (CourseEnrollment $record) => $record->status === EnrollmentStatus::Pending)
            ->modalHeading(fn (CourseEnrollment $record) => "অনুমোদন: {$record->user?->name}, {$record->course?->title}")
            ->modalDescription(fn (CourseEnrollment $record) => 'বিকাশ/নগদে ৳'.number_format((float) $record->fee)." এসেছে কিনা (TrxID {$record->trx_id}) মিলিয়ে নিন। অনুমোদন দিলে কোর্স চালু হবে, শিক্ষার্থী পার্টনার হবে এবং রেফারকারীরা কমিশন পাবে।")
            ->schema([Textarea::make('note')->label('নোট (ঐচ্ছিক)')->rows(2)])
            ->action(fn (CourseEnrollment $record, array $data, Action $action) => self::run($action, fn () => app(CourseService::class)->approve($record, $data['note'] ?? null)))
            ->successNotificationTitle('ভর্তি অনুমোদন হয়েছে');
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')->label('বাতিল')->color('danger')->icon(Heroicon::OutlinedXMark)
            ->visible(fn (CourseEnrollment $record) => $record->status === EnrollmentStatus::Pending)
            ->schema([Textarea::make('note')->label('কারণ (শিক্ষার্থী দেখবে)')->rows(2)->required()])
            ->action(fn (CourseEnrollment $record, array $data, Action $action) => self::run($action, fn () => app(CourseService::class)->reject($record, $data['note'])))
            ->successNotificationTitle('আবেদন বাতিল হয়েছে');
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')->label('ভর্তি বাতিল/রিফান্ড')->color('danger')->icon(Heroicon::OutlinedNoSymbol)
            ->visible(fn (CourseEnrollment $record) => $record->status === EnrollmentStatus::Active)
            ->requiresConfirmation()
            ->modalDescription('কোর্স বন্ধ হবে, রেফারকারীদের দেওয়া কমিশন ওয়ালেট থেকে কেটে নেওয়া হবে।')
            ->schema([Textarea::make('note')->label('কারণ')->rows(2)])
            ->action(fn (CourseEnrollment $record, array $data, Action $action) => self::run($action, fn () => app(CourseService::class)->cancel($record, $data['note'] ?? null)))
            ->successNotificationTitle('ভর্তি বাতিল হয়েছে');
    }

    /** Runs a service call and shows validation messages as a notification. */
    public static function run(Action $action, callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title('করা যায়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
            $action->halt();
        }
    }

    /** @return array<int, string> */
    public static function courseOptions(): array
    {
        return Course::orderBy('title')->pluck('title', 'id')->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCourseEnrollments::route('/'),
            'create' => Pages\CreateCourseEnrollment::route('/create'),
            'edit' => Pages\EditCourseEnrollment::route('/{record}/edit'),
        ];
    }
}
