<?php

namespace App\Filament\Resources\CourseEnrollments\Pages;

use App\Filament\Resources\CourseEnrollments\CourseEnrollmentResource;
use App\Models\CourseEnrollment;
use App\Services\CourseService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListCourseEnrollments extends ListRecords
{
    protected static string $resource = CourseEnrollmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('শিক্ষার্থী ভর্তি করুন'),
            Action::make('export')->label('প্রগ্রেস রিপোর্ট (CSV)')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => $this->exportCsv()),
        ];
    }

    /** Progress of every student in the current filtered list, for Excel. */
    public function exportCsv(): StreamedResponse
    {
        $rows = $this->getFilteredSortedTableQuery()->with(['user', 'course'])->get();
        $courses = app(CourseService::class);

        return response()->streamDownload(function () use ($rows, $courses) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'শিক্ষার্থী', 'মোবাইল', 'কোর্স', 'ফি', 'স্ট্যাটাস', 'ভর্তি', 'সম্পন্ন ভিডিও', 'মোট ভিডিও', 'অগ্রগতি %', 'বাকি ভিডিও', 'কোর্স শেষ', 'সার্টিফিকেট']);
            foreach ($rows as $e) {
                /** @var CourseEnrollment $e */
                $s = $courses->summary($e);
                fputcsv($out, [
                    $e->id, $e->user?->name, $e->user?->phone, $e->course?->title, $e->fee,
                    $e->isExpired() ? 'মেয়াদ শেষ' : $e->status->label(), $e->created_at?->format('Y-m-d'),
                    $s['done'], $s['total'], $s['percent'], max(0, $s['total'] - $s['done']),
                    $e->completed_at?->format('Y-m-d') ?? '', $e->certificate_code ?? '',
                ]);
            }
            fclose($out);
        }, 'course-progress-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
