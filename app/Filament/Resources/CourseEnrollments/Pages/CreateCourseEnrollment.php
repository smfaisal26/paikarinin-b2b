<?php

namespace App\Filament\Resources\CourseEnrollments\Pages;

use App\Enums\Role;
use App\Filament\Resources\CourseEnrollments\CourseEnrollmentResource;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\User;
use App\Services\CourseService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/** Admin enrolls a customer directly (paid in cash/office or free); course opens immediately. */
class CreateCourseEnrollment extends CreateRecord
{
    protected static string $resource = CourseEnrollmentResource::class;

    protected static ?string $title = 'শিক্ষার্থী ভর্তি করুন';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('user_id')->label('কাস্টমার')->required()->searchable()
                ->getSearchResultsUsing(fn (string $search) => User::where('role', Role::Customer)
                    ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->limit(30)->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->phone})"]))
                ->getOptionLabelUsing(fn ($value) => ($u = User::find($value)) ? "{$u->name} ({$u->phone})" : null),
            Select::make('course_id')->label('কোর্স')->required()->options(CourseEnrollmentResource::courseOptions())->live()
                ->afterStateUpdated(fn (Set $set, $state) => $set('fee', (float) Course::find($state)?->fee)),
            TextInput::make('fee')->label('ফি (কমিশন এর উপর হিসাব হবে)')->prefix('৳')->numeric()->minValue(0)->required(),
            Select::make('payment_method')->label('পেমেন্ট')->options(CourseEnrollment::PAYMENT_METHODS)->default('cash')->required(),
            Textarea::make('admin_note')->label('নোট')->rows(2)->columnSpanFull(),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(CourseService::class)->adminEnroll(
            User::findOrFail($data['user_id']), Course::findOrFail($data['course_id']),
            (float) $data['fee'], $data['payment_method'], $data['admin_note'] ?? null,
        );
    }
}
