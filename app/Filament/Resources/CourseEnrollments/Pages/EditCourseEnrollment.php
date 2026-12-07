<?php

namespace App\Filament\Resources\CourseEnrollments\Pages;

use App\Filament\Resources\CourseEnrollments\CourseEnrollmentResource;
use App\Models\CourseDay;
use App\Models\CourseEnrollment;
use App\Services\CourseService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

/** Progress view + manual control: unlock days, mark watched, reset, certificate. */
class EditCourseEnrollment extends EditRecord
{
    protected static string $resource = CourseEnrollmentResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->user?->name.' · '.$this->getRecord()->course?->title;
    }

    protected function getHeaderActions(): array
    {
        $courses = app(CourseService::class);
        $dayOptions = fn () => $this->getRecord()->course->days()->get()->mapWithKeys(fn (CourseDay $d) => [$d->day_number => $d->label().': '.$d->title])->all();

        return [
            CourseEnrollmentResource::approveAction()->after(fn () => $this->refreshFormData(['expires_at'])),
            CourseEnrollmentResource::rejectAction(),
            ActionGroup::make([
                Action::make('unlock')->label('পরের ক্লাস আনলক')->icon(Heroicon::OutlinedLockOpen)
                    ->schema([Select::make('day')->label('এই দিন পর্যন্ত খুলে দিন')->options($dayOptions)->required()])
                    ->action(function (array $data) use ($courses) {
                        $courses->unlockThrough($this->getRecord(), (int) $data['day']);
                        $this->refreshFormData(['unlocked_day']);
                    })->successNotificationTitle('আনলক হয়েছে'),
                Action::make('markDay')->label('দিনের ভিডিও সম্পন্ন করে দিন')->icon(Heroicon::OutlinedCheckCircle)
                    ->schema([Select::make('day')->label('দিন')->options($dayOptions)->required()])
                    ->action(function (array $data) use ($courses) {
                        $record = $this->getRecord();
                        $day = $record->course->days()->where('day_number', $data['day'])->firstOrFail();
                        $courses->markComplete($record, $day);
                    })->successNotificationTitle('সম্পন্ন হিসেবে চিহ্নিত হয়েছে'),
                Action::make('reset')->label('প্রগ্রেস রিসেট')->icon(Heroicon::OutlinedArrowPath)->color('danger')
                    ->requiresConfirmation()->modalDescription('সব ভিডিও, কুইজের হিসাব ও হাতে আনলক মুছে যাবে।')
                    ->action(function () use ($courses) {
                        $courses->resetProgress($this->getRecord());
                        $this->refreshFormData(['unlocked_day']);
                    })->successNotificationTitle('রিসেট হয়েছে'),
                Action::make('issueCertificate')->label('সার্টিফিকেট দিন')->icon(Heroicon::OutlinedTrophy)
                    ->visible(fn () => ! $this->getRecord()->certificate_code)
                    ->requiresConfirmation()
                    ->action(fn () => $courses->issueCertificate($this->getRecord()))->successNotificationTitle('সার্টিফিকেট তৈরি হয়েছে'),
                Action::make('revokeCertificate')->label('সার্টিফিকেট বাতিল')->icon(Heroicon::OutlinedTrophy)->color('danger')
                    ->visible(fn () => (bool) $this->getRecord()->certificate_code)
                    ->requiresConfirmation()
                    ->action(fn () => $courses->revokeCertificate($this->getRecord()))->successNotificationTitle('সার্টিফিকেট বাতিল হয়েছে'),
                Action::make('openCertificate')->label('সার্টিফিকেট দেখুন')->icon(Heroicon::OutlinedEye)
                    ->visible(fn () => (bool) $this->getRecord()->certificate_code)
                    ->url(fn () => route('certificates.show', $this->getRecord()->certificate_code), true),
                CourseEnrollmentResource::cancelAction(),
            ])->label('ম্যানুয়াল কন্ট্রোল')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->button(),
        ];
    }

    public function getRecord(): CourseEnrollment
    {
        return parent::getRecord();
    }
}
