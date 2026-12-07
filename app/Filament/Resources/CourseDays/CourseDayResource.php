<?php

namespace App\Filament\Resources\CourseDays;

use App\Filament\Concerns\ManagesCourses;
use App\Models\CourseDay;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** A course day's own page (lessons + quiz). Reached from the course's day list, not the menu. */
class CourseDayResource extends Resource
{
    use ManagesCourses;

    protected static ?string $model = CourseDay::class;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'ক্লাসের দিন';

    protected static ?string $pluralModelLabel = 'ক্লাসের দিন';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('দিনের তথ্য')->columns(2)->columnSpanFull()->schema([
                TextInput::make('day_number')->label('দিন নম্বর (Day)')->numeric()->integer()->minValue(1)->required()
                    ->unique(ignoreRecord: true, modifyRuleUsing: function (Unique $rule, $livewire) {
                        $courseId = method_exists($livewire, 'getOwnerRecord') ? $livewire->getOwnerRecord()->getKey() : $livewire->getRecord()?->course_id;

                        return $rule->where('course_id', $courseId);
                    })
                    ->validationMessages(['unique' => 'এই কোর্সে এই দিন নম্বর আগেই আছে।']),
                TextInput::make('title')->label('শিরোনাম')->required()->maxLength(255),
                Textarea::make('description')->label('বিবরণ')->rows(3)->columnSpanFull(),
                Toggle::make('quiz_required')->label('কুইজে পাস করলে তবেই পরের দিন খুলবে')
                    ->helperText('বন্ধ থাকলে শুধু ভিডিও দেখলেই পরের দিন খুলবে। সার্টিফিকেটের জন্য কুইজ পাস লাগবেই।'),
                TextInput::make('quiz_pass_percent')->label('কুইজ পাস মার্ক')->suffix('%')->numeric()->integer()->minValue(1)->maxValue(100)->default(60)->required(),
            ]),
            Section::make('অ্যাসাইনমেন্ট (ঐচ্ছিক)')->columnSpanFull()->schema([
                TextInput::make('assignment_title')->label('অ্যাসাইনমেন্টের শিরোনাম (খালি = নেই)')->maxLength(255),
                Textarea::make('assignment_instructions')->label('নির্দেশনা')->rows(3),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\LessonsRelationManager::class, RelationManagers\QuestionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['edit' => Pages\EditCourseDay::route('/{record}/edit')];
    }
}
