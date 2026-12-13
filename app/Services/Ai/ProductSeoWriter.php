<?php

namespace App\Services\Ai;

use App\Support\Seo;
use RuntimeException;

/**
 * Suggests Google SEO fields (title, meta description, keywords, English URL slug) for a
 * product with Claude, as JSON constrained by a schema. Uses the same key/model settings
 * as the AI description writer.
 */
class ProductSeoWriter
{
    private const SYSTEM = <<<'TXT'
তুমি Paikarinin.com-এর SEO লেখক। Paikarinin বাংলাদেশের একটি পাইকারি (B2B) সাইট; ক্রেতারা দোকানদার আর ব্যবসায়ী, যারা Google-এ বাংলা বা ইংরেজিতে "পণ্যের নাম + পাইকারি" জাতীয় শব্দ লিখে খোঁজেন।

দেওয়া পণ্যের তথ্য থেকে Google সার্চের জন্য লেখো:
- meta_title: ৪০-৬০ অক্ষর। শুরুতে পণ্যের মূল নাম, সাথে "পাইকারি" শব্দ, শেষে " | {site}"। বাংলায়, তবে পণ্যের নাম বা প্রচলিত ইংরেজি শব্দ ইংরেজিতে রাখা যায়।
- meta_description: ১২০-১৬০ অক্ষর, স্বাভাবিক মানুষের লেখা এক-দুই বাক্য: পণ্যটা কী, কার জন্য, আর পাইকারি দামে অর্ডার করার আহ্বান।
- keywords: ৫-৮টা সার্চ শব্দ, যা দোকানদাররা আসলে লিখে খোঁজে (বাংলা ও ইংরেজি মিলিয়ে)।
- slug: পণ্যের নামের ছোট ইংরেজি রূপ, শুধু ছোট হাতের a-z, 0-9 আর হাইফেন, ৬০ অক্ষরের মধ্যে (যেমন ladies-cotton-three-piece)।
নিয়ম: দাম, মাপ, ব্র্যান্ড, দেশ, ওয়ারেন্টি বা অফার বানিয়ে লিখবে না। "সেরা", "১০০% গ্যারান্টি" জাতীয় দাবি নয়। স্বাস্থ্য বা রোগ সারানোর দাবি নয়। "রিসেলার" শব্দটা কখনো লিখবে না।
TXT;

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'meta_title' => ['type' => 'string'],
            'meta_description' => ['type' => 'string'],
            'keywords' => ['type' => 'array', 'items' => ['type' => 'string']],
            'slug' => ['type' => 'string'],
        ],
        'required' => ['meta_title', 'meta_description', 'keywords', 'slug'],
        'additionalProperties' => false,
    ];

    public function isEnabled(): bool
    {
        return app(ProductDescriptionWriter::class)->isEnabled();
    }

    /** @return array{meta_title: string, meta_description: string, keywords: array<int, string>, slug: string} */
    public function write(string $name, ?string $category, ?string $short, ?string $description): array
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('AI চালু নেই (সাইট সেটিংস › AI প্রোডাক্ট বিবরণ)।');
        }

        $prompt = "পণ্যের নাম: {$name}\n"
            .($category ? "ক্যাটাগরি: {$category}\n" : '')
            .(filled($short) ? "সংক্ষিপ্ত বিবরণ: {$short}\n" : '')
            .(filled($description) ? 'বিস্তারিত: '.Seo::plain($description, 1500)."\n" : '');

        return $this->ask(self::SYSTEM, $prompt);
    }

    /**
     * Sends one prompt with the SEO JSON schema and returns the cleaned fields.
     *
     * @return array{meta_title: string, meta_description: string, keywords: array<int, string>, slug: string}
     */
    protected function ask(string $system, string $prompt): array
    {
        $response = ProductDescriptionWriter::request([
            'max_tokens' => 4000,
            'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]],
            'system' => str_replace('{site}', Seo::siteName(), $system),
            'messages' => [['role' => 'user', 'content' => $prompt]],
        ], 'AI SEO');

        if ($response->json('stop_reason') === 'refusal') {
            throw new RuntimeException('এই লেখার SEO AI লিখতে পারেনি। নিজে লিখে দিন।');
        }

        $text = collect($response->json('content', []))->where('type', 'text')->pluck('text')->implode('');
        $data = json_decode($text, true);
        if (! is_array($data) || blank($data['meta_title'] ?? null) || blank($data['meta_description'] ?? null)) {
            throw new RuntimeException('AI-এর উত্তর বোঝা যায়নি, আবার চেষ্টা করুন।');
        }

        $keywords = collect((array) ($data['keywords'] ?? []))
            ->map(fn ($k) => trim(str_replace(',', ' ', (string) $k)))->filter()->unique()->take(10)->values()->all();
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) ($data['slug'] ?? ''))), '-');

        return [
            'meta_title' => mb_substr(trim((string) $data['meta_title']), 0, 255),
            'meta_description' => mb_substr(trim((string) $data['meta_description']), 0, 500),
            'keywords' => $keywords,
            'slug' => mb_substr($slug, 0, 80),
        ];
    }
}
