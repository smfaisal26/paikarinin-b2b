<?php

namespace App\Services\Sms;

use App\Support\Phone;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends SMS through the admin's own gateway. The gateway URL is a template with placeholders
 * {api_key} {sender_id} {number} {message}, so most Bangladeshi providers work without code changes.
 * GET sends the URL as is; POST sends the URL's query string as a form body instead.
 */
class SmsService
{
    public function isConfigured(): bool
    {
        return filled(Settings::get('sms_api_url'));
    }

    public function send(string $phone, string $message): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('SMS API সেট করা নেই (সাইট সেটিংস › SMS দেখুন)।');
        }
        $local = Phone::local($phone);
        if (! $local) {
            throw new RuntimeException('মোবাইল নাম্বার সঠিক নয়।');
        }
        $number = Settings::get('sms_number_format', '880') === '880' ? '88'.$local : $local;

        $values = [
            '{api_key}' => (string) Settings::get('sms_api_key'),
            '{sender_id}' => (string) Settings::get('sms_sender_id'),
            '{number}' => $number,
            '{message}' => $message,
        ];
        $template = trim((string) Settings::get('sms_api_url'));

        try {
            if (strtoupper((string) Settings::get('sms_method', 'GET')) === 'POST') {
                [$base, $query] = array_pad(explode('?', $template, 2), 2, '');
                parse_str($query, $params);
                $params = array_map(fn ($v) => strtr((string) $v, $values), $params);
                $response = Http::asForm()->timeout(20)->post($base, $params);
            } else {
                $url = strtr($template, array_map('rawurlencode', $values));
                $response = Http::timeout(20)->get($url);
            }
        } catch (\Throwable $e) {
            Log::warning('SMS send failed: '.$e->getMessage());
            throw new RuntimeException('SMS সার্ভারে কানেক্ট করা যায়নি।');
        }

        $body = mb_substr((string) $response->body(), 0, 500);
        Log::info('SMS gateway reply', ['status' => $response->status(), 'body' => $body]);
        $expect = trim((string) Settings::get('sms_success_text'));
        // Some gateways answer HTTP 200 with {"error_message": "..."} when they refuse an SMS.
        $refused = filled($response->json('error_message'));
        if ($response->failed() || $refused || ($expect !== '' && ! str_contains($body, $expect))) {
            Log::warning('SMS gateway rejected', ['status' => $response->status(), 'body' => $body]);
            throw new RuntimeException('SMS পাঠানো যায়নি। গেটওয়ের উত্তর: '.$body);
        }

        return $body;
    }
}
