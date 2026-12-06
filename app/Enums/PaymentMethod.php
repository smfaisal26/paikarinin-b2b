<?php

namespace App\Enums;

use App\Support\Settings;

/** How the customer chose to pay for an order. Gateways get added in Phase 3. */
enum PaymentMethod: string
{
    case Cod = 'cod';
    case Credit = 'credit';
    case BankTransfer = 'bank_transfer';
    case Bkash = 'bkash';
    case Nagad = 'nagad';

    public function label(): string
    {
        return match ($this) {
            self::Cod => 'ক্যাশ অন ডেলিভারি',
            self::Credit => 'বাকিতে (ক্রেডিট)',
            self::BankTransfer => 'ব্যাংক ট্রান্সফার',
            self::Bkash => 'বিকাশ (ম্যানুয়াল)',
            self::Nagad => 'নগদ (ম্যানুয়াল)',
        };
    }

    /** Methods the admin has switched on in settings. */
    public static function enabled(): array
    {
        $on = (array) Settings::get('payment_methods', ['cod', 'credit']);

        return array_values(array_filter(self::cases(), fn (self $m) => in_array($m->value, $on, true)));
    }

    public static function options(?array $only = null): array
    {
        return collect($only ?? self::cases())->mapWithKeys(fn (self $m) => [$m->value => $m->label()])->all();
    }
}
