<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-editable key/value settings, cached. Every business rule that the owner may
 * want to change without code (approval required, default MOQ, payment/courier toggles)
 * should be read through here.
 */
class Settings
{
    public const CACHE_KEY = 'app.settings';

    /** Defaults used when nothing is stored yet. */
    public const DEFAULTS = [
        'site_name' => 'Paikarinin.com',
        'site_phone' => '',
        'site_email' => '',
        'site_address' => '',
        'currency_symbol' => '৳',
        'customer_approval_required' => false,
        'guest_price_message' => 'পাইকারি দাম দেখতে লগইন করুন',
        'unverified_price_message' => 'দাম দেখতে আপনার ইমেইল ভেরিফাই করুন',
        'pending_approval_message' => 'আপনার অ্যাকাউন্ট অনুমোদনের অপেক্ষায় আছে',
        // Orders
        'payment_methods' => ['cod', 'credit'],
        'shipping_inside_dhaka' => 0,
        'shipping_outside_dhaka' => 0,
        'min_order_amount' => 0,
        'low_stock_threshold' => 10,
        'invoice_note' => 'পাইকারিনিন থেকে কেনাকাটার জন্য ধন্যবাদ।',
    ];

    public static function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, function () {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            return Setting::query()->pluck('value', 'key')->all();
        });

        return array_merge(self::DEFAULTS, $stored);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(string $key, mixed $value, string $group = 'general'): void
    {
        $old = self::all()[$key] ?? null;
        Setting::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
        if ($old !== $value && auth()->check()) {
            Activity::log('setting.updated', "সেটিং পরিবর্তন: {$key}", null, ['old' => $old, 'new' => $value]);
        }
        Cache::forget(self::CACHE_KEY);
    }
}
