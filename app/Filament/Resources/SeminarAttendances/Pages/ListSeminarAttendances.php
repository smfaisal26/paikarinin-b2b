<?php

namespace App\Filament\Resources\SeminarAttendances\Pages;

use App\Filament\Resources\SeminarAttendances\SeminarAttendanceResource;
use App\Models\SeminarAttendance;
use App\Support\Csv;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListSeminarAttendances extends ListRecords
{
    protected static string $resource = SeminarAttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Excel (CSV)')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => $this->exportCsv()),
        ];
    }

    /** The current filtered list, seminar by seminar, for Excel. */
    public function exportCsv(): StreamedResponse
    {
        $rows = $this->getFilteredTableQuery()->with(['seminar', 'guest'])->get()
            ->sortBy([fn (SeminarAttendance $a, SeminarAttendance $b) => [$b->seminar->starts_at, $b->seminar_id, $a->joined_at] <=> [$a->seminar->starts_at, $a->seminar_id, $b->joined_at]]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['সেমিনার', 'সেমিনারের সময়', 'নাম', 'মোবাইল', 'WhatsApp', 'ঠিকানা', 'পেশা', 'জয়েনের সময়']);
            foreach ($rows as $row) {
                /** @var SeminarAttendance $row */
                fputcsv($out, [
                    Csv::text($row->seminar->title), $row->seminar->starts_at->format('Y-m-d H:i'),
                    Csv::text($row->guest->name), Csv::phone($row->guest->phone), Csv::phone($row->guest->whatsapp),
                    Csv::text($row->guest->address), Csv::text($row->guest->occupation), $row->joined_at->format('Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, 'seminar-attendance-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
