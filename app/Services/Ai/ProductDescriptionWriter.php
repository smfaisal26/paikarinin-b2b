<?php

namespace App\Services\Ai;

use App\Support\Settings;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Writes a detailed Bengali product description with Claude from the name, category and short
 * description. Calls the Messages API over HTTP: the cPanel server has no Composer, so the
 * Anthropic PHP SDK can't be installed there.
 */
class ProductDescriptionWriter
{
    public const MODELS = [
        'claude-opus-5-5' => 'Claude Opus 5.5 (সেরা লেখা)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (কম খরচ)',
        'claude-haiku-5-5' => 'Claude Haiku 5.5 (সবচেয়ে কম খরচ)',
    ];

    private const SYSTEM = <<<'TXT'
তুমি Paikarinin.com-এর প্রোডাক্ট পেজের লেখক। Paikarinin বাংলাদেশের একটি পাইকারি (B2B) সাইট, ক্রেতারা মূলত দোকানদার আর ব্যবসায়ী, যারা পণ্য কিনে আবার বিক্রি করেন।

দেওয়া তথ্য থেকে পণ্যের বিস্তারিত বিবরণ লেখো:
- সহজ, স্বাভাবিক বাংলায় লেখো, যেন একজন অভিজ্ঞ বিক্রেতা নিজের হাতে লিখেছেন। বইয়ের ভাষা, অতিরঞ্জন আর "অসাধারণ", "সেরা মানের" জাতীয় ফাঁপা শব্দ এড়িয়ে চলো। পণ্যের নাম বা প্রচলিত ইংরেজি শব্দ ইংরেজিতেই রাখা যায়।
- শুরুতে ২-৩ লাইনে পণ্যটা কী আর কার কাজে লাগে। তারপর "• " দিয়ে শুরু করে ৪-৬টা পয়েন্টে মূল বৈশিষ্ট্য ও ব্যবহার। শেষে এক-দুই লাইনে দোকানদার/ব্যবসায়ীর জন্য কেন ভালো (যেমন চাহিদা, কোথায় বিক্রি হয়)।
- শুধু দেওয়া তথ্য আর পণ্যের ধরন থেকে যা স্বাভাবিকভাবে বোঝা যায় সেটুকুই লেখো। মাপ, ওজন, উপাদান, দাম, ওয়ারেন্টি, সার্টিফিকেট বা দেশের নাম বানিয়ে লিখবে না।
- স্বাস্থ্য বা রোগ সারানোর দাবি করবে না। "রিসেলার" শব্দটা কখনো লিখবে না।
- সাধারণ টেক্সট লেখো: মার্কডাউন, **, # বা হেডিং চিহ্ন নয়। অনুচ্ছেদের মাঝে একটা ফাঁকা লাইন রাখো।
- মোট ১২০ থেকে ২৫০ শব্দ। শুধু বিবরণটাই লেখো, আগে-পরে কোনো মন্তব্য নয়।
TXT;

    public function isEnabled(): bool
    {
        return (bool) Settings::get('ai_enabled') && filled(Settings::get('ai_api_key'));
    }

    public function write(string $name, ?string $category, string $short): string
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('AI লেখা চালু নেই (সাইট সেটিংস › AI প্রোডাক্ট বিবরণ)।');
        }
        $prompt = "পণ্যের নাম: {$name}\n"
            .($category ? "ক্যাটাগরি: {$category}\n" : '')
            ."সংক্ষিপ্ত বিবরণ: {$short}";

        $response = self::request([
            'max_tokens' => 8000,
            'output_config' => ['effort' => 'low'],
            'system' => self::SYSTEM,
            'messages' => [['role' => 'user', 'content' => $prompt]],
        ], 'AI description');

        if ($response->json('stop_reason') === 'refusal') {
            throw new RuntimeException('এই পণ্যের বিবরণ AI লিখতে পারেনি। নিজে লিখে দিন।');
        }

        $text = collect($response->json('content', []))
            ->where('type', 'text')->pluck('text')->implode("\n");
        $text = trim(str_replace(['**', '##'], '', $text));
        if ($text === '') {
            throw new RuntimeException('AI কোনো লেখা ফেরত দেয়নি, আবার চেষ্টা করুন।');
        }

        return $text;
    }

    /**
     * POST to the Claude Messages API with the admin's key and model. Shared by the
     * description and SEO writers. Throws RuntimeException with a Bengali message on failure.
     */
    public static function request(array $body, string $logLabel, int $timeout = 90): Response
    {
        $model = (string) Settings::get('ai_model', 'claude-opus-5-5');
        if (! array_key_exists($model, self::MODELS)) {
            $model = 'claude-opus-5-5';
        }

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-api-key' => (string) Settings::get('ai_api_key'),
                    'anthropic-version' => '2026-10-21',
                    // A refused request is re-run on a fallback model inside the same call.
                    'anthropic-beta' => 'server-side-fallback-2026-07-01',
                ])
                ->post('https://api.anthropic.com/v1/messages', ['model' => $model, 'fallbacks' => 'default'] + $body);
        } catch (\Throwable $e) {
            Log::warning($logLabel.' request failed: '.$e->getMessage());
            throw new RuntimeException('AI সার্ভারে কানেক্ট করা যায়নি, একটু পরে আবার চেষ্টা করুন।');
        }

        if ($response->failed()) {
            Log::warning($logLabel.' rejected', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'API Key ঠিক নেই। সাইট সেটিংসে সঠিক Claude API Key দিন।',
                429 => 'এখন অনেক রিকোয়েস্ট, এক মিনিট পর আবার চেষ্টা করুন।',
                400 => 'AI রিকোয়েস্ট গ্রহণ হয়নি: '.mb_substr((string) $response->json('error.message'), 0, 200),
                default => 'AI সার্ভারে সমস্যা ('.$response->status().'), একটু পরে আবার চেষ্টা করুন।',
            });
        }

        return $response;
    }
}
