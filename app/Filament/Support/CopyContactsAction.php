<?php

namespace App\Filament\Support;

use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Tick rows, then copy their name, mobile and email. The text is shown in a modal and copied by
 * a click there: phone browsers refuse clipboard writes that happen after a server request.
 */
class CopyContactsAction
{
    /** @param  callable(Model): array{name: ?string, phone: ?string, email?: ?string}  $contact */
    public static function make(callable $contact): BulkAction
    {
        return BulkAction::make('copyContacts')->label('তথ্য কপি')->icon(Heroicon::OutlinedClipboardDocument)->color('primary')
            ->visible(fn () => (bool) auth()->user()?->isAdmin())
            ->modalHeading(fn (Collection $records) => $records->count().' জনের তথ্য কপি')
            ->modalContent(fn (Collection $records) => view('filament.copy-contacts', self::texts($records->map($contact))))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('বন্ধ করুন');
    }

    /**
     * @param  Collection<int, array{name: ?string, phone: ?string, email?: ?string}>  $contacts
     * @return array{all: string, phones: string}
     */
    public static function texts(Collection $contacts): array
    {
        return [
            // Tab between fields, so a paste into Excel or Google Sheets lands in columns.
            'all' => $contacts->map(fn (array $c) => rtrim(implode("\t", [
                self::clean($c['name']), self::clean($c['phone']), self::clean($c['email'] ?? null),
            ])))->implode("\n"),
            'phones' => $contacts->map(fn (array $c) => self::clean($c['phone']))->filter()->unique()->implode("\n"),
        ];
    }

    /** One line, and no leading =, - or @: visitors type these, and a spreadsheet would run them as a formula. */
    private static function clean(?string $value): string
    {
        $value = (string) str((string) $value)->squish();

        return preg_match('/^\+?\d+$/', $value) ? $value : ltrim($value, '=+-@ ');
    }
}
