<?php

namespace App\Filament\Resources\SeminarGuests\Pages;

use App\Filament\Resources\SeminarGuests\SeminarGuestResource;
use App\Models\SeminarGuest;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListSeminarGuests extends ListRecords
{
    protected static string $resource = SeminarGuestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('form')->label('ফর্ম দেখুন')->icon(Heroicon::OutlinedLink)->color('gray')
                ->url(route('seminar.create'), shouldOpenInNewTab: true),
            Action::make('export')->label('Excel (CSV)')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => $this->exportCsv()),
        ];
    }

    /** The current filtered list, for Excel. */
    public function exportCsv(): StreamedResponse
    {
        $rows = $this->getFilteredSortedTableQuery()->with('attendances.seminar')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['নাম', 'মোবাইল', 'WhatsApp', 'ঠিকানা', 'পেশা', 'রেজিস্ট্রেশন', 'কোন সেমিনারে কখন জয়েন করেছে']);
            foreach ($rows as $guest) {
                /** @var SeminarGuest $guest */
                // ="..." keeps the leading zero in Excel; phones are validated digits.
                fputcsv($out, [
                    self::text($guest->name), '="'.$guest->phone.'"', '="'.$guest->whatsapp.'"',
                    self::text($guest->address), self::text($guest->occupation), $guest->created_at?->format('Y-m-d H:i'),
                    self::text($guest->attendances->sortBy('joined_at')->map(fn ($a) => $a->seminar->title.' ('.$a->joined_at->format('Y-m-d h:i A').')')->implode('; ')),
                ]);
            }
            fclose($out);
        }, 'seminar-guests-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The form is public: stop typed text from running as an Excel formula. */
    private static function text(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
