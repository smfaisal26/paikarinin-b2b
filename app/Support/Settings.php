<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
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
        'points_enabled' => true,
        'allow_backorder' => true,
        'points_per_amount' => 100,
        'referral_enabled' => true,
        'referral_level_1' => 0.5,
        'referral_level_2' => 0.25,
        'referral_level_3' => 0.25,
        // Account verification: 'email' (link) or 'sms' (mobile OTP via the admin's own SMS gateway)
        'verification_method' => 'email',
        'sms_api_url' => '',
        'sms_method' => 'GET',
        'sms_api_key' => '',
        'sms_sender_id' => '',
        'sms_number_format' => '880',
        'sms_success_text' => '',
        'sms_otp_message' => 'আপনার Paikarinin ভেরিফিকেশন কোড: {code}। কোডটি ১০ মিনিট কার্যকর থাকবে, কাউকে বলবেন না।',
        // Courses: share of the course fee paid to the student's upline (only partners get B and C)
        'courses_enabled' => true,
        'course_referral_level_1' => 10,
        'course_referral_level_2' => 5,
        'course_referral_level_3' => 5,
        'course_complete_percent' => 90,
        'course_payment_numbers' => "বিকাশ (পার্সোনাল): 01XXXXXXXXX\nনগদ (পার্সোনাল): 01XXXXXXXXX",
        'course_payment_instructions' => 'উপরের যেকোনো নম্বরে কোর্স ফি "সেন্ড মানি" করুন, তারপর যে নম্বর থেকে পাঠিয়েছেন ও ট্রানজেকশন আইডি (TrxID) নিচে লিখুন। অ্যাডমিন যাচাই করলেই কোর্স চালু হবে।',
        'vendor_commission_default' => 10, // % kept by Paikarinin from vendor sales
        'invoice_shipping_note' => 'ডেলিভারি চার্জ পণ্যের ওজনের উপর পরিবর্তন হতে পারে।',
        'fb_pixel_id' => '',
        'fb_test_event_code' => '',
        'fb_graph_version' => 'v26.0',
        'product_units' => ['পিস', 'লিটার', 'গ্রাম', 'কেজি'],
        'customer_approval_required' => false,
        'guest_price_message' => 'পাইকারি দাম দেখতে লগইন করুন',
        'unverified_price_message' => 'দাম দেখতে আপনার অ্যাকাউন্ট ভেরিফাই করুন',
        'pending_approval_message' => 'আপনার অ্যাকাউন্ট অনুমোদনের অপেক্ষায় আছে',
        // Orders
        'payment_methods' => ['cod'],
        'shipping_inside_dhaka' => 0,
        'shipping_outside_dhaka' => 0,
        'min_order_amount' => 0,
        'low_stock_threshold' => 10,
        'invoice_note' => 'পাইকারিনিন থেকে কেনাকাটার জন্য ধন্যবাদ।',
        // Courier: Steadfast
        'steadfast_enabled' => false,
        'steadfast_base_url' => 'https://portal.packzy.com/api/v1',
        'steadfast_api_key' => '',
        'steadfast_secret_key' => '',
        'steadfast_webhook_token' => '',
        'steadfast_auto_cod_payment' => true,
        // AI product descriptions (Claude API, key entered by the admin)
        'ai_enabled' => false,
        'ai_api_key' => '',
        'ai_model' => 'claude-opus-5-5',
        // SEO (Google search). Templates: {name}, {category}, {site}
        'seo_home_title' => 'Paikarinin.com | বাংলাদেশের পাইকারি মার্কেটপ্লেস',
        'seo_home_description' => 'দোকানদার ও ব্যবসায়ীদের জন্য পাইকারি দামে পণ্য কিনুন। যত বেশি অর্ডার, দাম তত কম।',
        'seo_product_title_template' => '{name} পাইকারি দামে | {site}',
        'seo_schema_mrp' => false,
        'seo_blog_title' => 'ব্লগ: পাইকারি ব্যবসার গাইড ও টিপস | Paikarinin.com',
        'seo_blog_description' => 'পাইকারি পণ্য কোথায় পাবেন, কীভাবে দোকান বা অনলাইন ব্যবসা শুরু করবেন, লাভ বাড়ানোর উপায়: দোকানদার ও ব্যবসায়ীদের জন্য সহজ বাংলা গাইড।',
        'google_site_verification' => '',
        // Daily auto blog post (AI research + article + photo). blog_auto_last_* are bookkeeping.
        'blog_auto_enabled' => false,
        'blog_auto_time' => '10:00',
        'blog_auto_status' => 'published',
        'blog_auto_category_id' => null,
        'blog_auto_topics' => "পাইকারি পণ্য কোথায় পাওয়া যায় (ঢাকা ও সারা দেশের পাইকারি বাজার)\nকম পুঁজিতে ব্যবসা শুরুর আইডিয়া\nদোকান চালানো ও লাভ বাড়ানোর টিপস\nফেসবুক পেজ ও অনলাইনে পণ্য বিক্রির কৌশল\nমৌসুমি ও উৎসবের ব্যবসা (ঈদ, পূজা, শীত, বৈশাখ)\nস্টক, হিসাব আর বাকি ব্যবস্থাপনা\nব্যবসার লাইসেন্স, ট্রেড লাইসেন্স ও কাগজপত্র\nপাইকারি কেনার সময় যাচাই ও দরদাম",
        'blog_auto_last_date' => '',
        'blog_auto_last_attempt' => '',
        'blog_auto_attempts' => '',
        'blog_auto_last_result' => '',
        'pexels_api_key' => '',
        // Facebook Conversions API (server-side events)
        'fb_capi_token' => '',
    ];

    /** Stored encrypted at rest and never written to the activity log. */
    public const SECRETS = ['steadfast_api_key', 'steadfast_secret_key', 'steadfast_webhook_token', 'fb_capi_token', 'sms_api_key', 'ai_api_key', 'pexels_api_key'];

    public static function all(): array
    {
        // Memoised per request/container: product lists call this once per product.
        if (app()->bound('settings.resolved')) {
            return app('settings.resolved');
        }

        $stored = Cache::rememberForever(self::CACHE_KEY, function () {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            return Setting::query()->pluck('value', 'key')->all();
        });

        foreach (self::SECRETS as $secret) {
            if (filled($stored[$secret] ?? null)) {
                try {
                    $stored[$secret] = Crypt::decryptString($stored[$secret]);
                } catch (DecryptException) {
                    $stored[$secret] = '';
                }
            }
        }

        $all = array_merge(self::DEFAULTS, $stored);
        app()->instance('settings.resolved', $all);

        return $all;
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        app()->forgetInstance('settings.resolved');
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(string $key, mixed $value, string $group = 'general'): void
    {
        $old = self::all()[$key] ?? null;
        $isSecret = in_array($key, self::SECRETS, true);
        $stored = $isSecret && filled($value) ? Crypt::encryptString((string) $value) : $value;
        Setting::updateOrCreate(['key' => $key], ['value' => $stored, 'group' => $group]);
        self::flush();
        if ($old !== $value && auth()->check()) {
            Activity::log('setting.updated', "সেটিং পরিবর্তন: {$key}", null, $isSecret ? [] : ['old' => $old, 'new' => $value]);
        }
    }
}
