<?php

namespace App\Services\Ai;

use App\Support\Seo;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Writes one complete Bengali blog article for the daily auto-post: first Claude picks a fresh
 * topic and researches it with web search, then writes the article with SEO fields as JSON.
 * Uses the AI key/model from সাইট সেটিংস (same as the product writers).
 */
class AutoBlogWriter
{
    private const RESEARCH_SYSTEM = <<<'TXT'
তুমি Paikarinin.com-এর ব্লগের রিসার্চার। Paikarinin বাংলাদেশের একটি পাইকারি (B2B) সাইট। ব্লগ পড়েন দোকানদার, অনলাইন/ফেসবুক পেজের বিক্রেতা আর যারা নতুন ব্যবসা শুরু করতে চান। তারা Google-এ বাংলায় (কখনো ইংরেজিতে) প্রশ্ন লিখে খোঁজেন, যেমন "পাইকারি পণ্য কোথায় পাবো", "কম পুঁজিতে কী ব্যবসা করা যায়", "অনলাইনে কাপড়ের ব্যবসা কীভাবে শুরু করবো"।

তোমার কাজ:
1. আজকের জন্য একটা বিষয় বেছে নাও, যেটা মানুষ সত্যিই Google-এ খোঁজে এবং আগের লেখাগুলোর সাথে মেলে না। মৌসুম, সামনের উৎসব বা বাজারের এখনকার অবস্থা মাথায় রাখো।
2. ওয়েব সার্চ করে বিষয়টা ভালো করে জানো: বাংলাদেশের বাস্তব তথ্য, বাজারের নাম ও এলাকা, সাধারণ ভুল, কাজের ধাপ, মানুষ যে প্রশ্নগুলো করে। শুধু নির্ভরযোগ্য সূত্রের তথ্য নাও।
3. শেষে নিচের ফরম্যাটে সংক্ষেপে লেখো (মার্কডাউন ছাড়া):
বিষয়: ...
মূল সার্চ কীওয়ার্ড: ...
পাঠক কে আর কী জানতে চান: ...
গুরুত্বপূর্ণ তথ্য (প্রতিটার সাথে সূত্রের URL): ...
মানুষ যে প্রশ্নগুলো খোঁজে: ...
TXT;

    private const WRITER_SYSTEM = <<<'TXT'
তুমি Paikarinin.com-এর ব্লগ লেখক। Paikarinin বাংলাদেশের একটি পাইকারি (B2B) সাইট, যেখানে দোকানদার আর ব্যবসায়ীরা পাইকারি দামে পণ্য কেনেন। দেওয়া রিসার্চ থেকে একটা পূর্ণ ব্লগ লেখা লেখো।

লেখার ধরন:
- সহজ, স্বাভাবিক বাংলা, যেন অভিজ্ঞ একজন ব্যবসায়ী নিজের হাতে লিখছেন। বইয়ের ভাষা, AI-এর মতো একঘেয়ে বাক্য, অতিরঞ্জন আর "অসাধারণ", "সেরা", "বিপ্লব" জাতীয় ফাঁপা শব্দ নয়। প্রচলিত ইংরেজি শব্দ (অনলাইন, অর্ডার, ডেলিভারি) ইংরেজি উচ্চারণের বাংলায় বা ইংরেজিতে রাখা যায়।
- title: Google-এ ক্লিক পাওয়ার মতো শিরোনাম, ৪৫-৭০ অক্ষর, মূল সার্চ কীওয়ার্ড শুরুর দিকে। ক্লিকবেইট বা মিথ্যা প্রতিশ্রুতি নয়।
- hook: শুরুর ২-৩ বাক্য, যা পাঠকের সমস্যা বা প্রশ্ন ধরে আগ্রহ জাগায় এবং মূল কীওয়ার্ড স্বাভাবিকভাবে রাখে।
- excerpt: লেখার সারকথা, ১২০-১৮০ অক্ষর।
- content_html: hook-এর পরের মূল লেখা, ৯০০-১৪০০ শব্দ। শুধু এই HTML ট্যাগ: <h2>, <h3>, <p>, <ul>, <ol>, <li>, <strong>, <em>, <a href="...">, <blockquote>। <h1> নয়, স্টাইল/ক্লাস নয়। ৪-৭টা <h2> অংশ, যেখানে দরকার তালিকা আর ধাপ। শেষের আগে "সাধারণ প্রশ্ন" নামে একটা <h2> দিয়ে ৩-৪টা প্রশ্ন (<h3>) আর ছোট উত্তর। সবশেষে একটা ছোট অনুচ্ছেদে স্বাভাবিকভাবে Paikarinin.com-এর কথা বলো, সাথে লিংক <a href="https://paikarinin.com/products">পাইকারি পণ্য দেখুন</a>।
- রিসার্চের কোনো নির্দিষ্ট তথ্য, সংখ্যা বা নিয়ম ব্যবহার করলে পাশে সূত্রের লিংক দিতে পারো। রিসার্চে নেই এমন সংখ্যা, দাম, আইন, পরিসংখ্যান বা কারো উক্তি বানাবে না; নিশ্চিত না হলে সাধারণভাবে বলো।
- tags: ৫-৮টা ছোট ট্যাগ (১-৩ শব্দ), বাংলায়, যা পাঠক খোঁজেন।
- meta_title: ৪০-৬০ অক্ষর, মূল কীওয়ার্ড শুরুতে, শেষে " | {site}"।
- meta_description: ১২০-১৬০ অক্ষর, পাঠক কী জানবেন আর পড়ার আহ্বান।
- keywords: ৫-৮টা সার্চ শব্দ (বাংলা ও ইংরেজি মিলিয়ে)।
- slug: বিষয়ের ছোট ইংরেজি রূপ, শুধু a-z, 0-9 আর হাইফেন, ৬০ অক্ষরের মধ্যে।
- category: দেওয়া ক্যাটাগরির তালিকা থেকে সবচেয়ে মানানসই একটার নাম হুবহু।
- image_queries: লেখার সাথে মানানসই ছবি খুঁজতে ৩টা ছোট ইংরেজি সার্চ শব্দ (যেমন "wholesale market", "small shop owner", "clothing store shelves"), সবচেয়ে মানানসইটা আগে। মানুষের মুখের ক্লোজআপ নয়।
- image_alt: ছবির বাংলা বর্ণনা, মূল কীওয়ার্ডসহ, ১২৫ অক্ষরের মধ্যে।
নিয়ম: "রিসেলার" শব্দটা কোথাও লিখবে না (দরকার হলে "বিক্রেতা" বা "ব্যবসায়ী" লেখো)। স্বাস্থ্য বা রোগ সারানোর দাবি, রাজনীতি আর অন্য কোম্পানির নিন্দা নয়।
TXT;

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string'],
            'hook' => ['type' => 'string'],
            'excerpt' => ['type' => 'string'],
            'content_html' => ['type' => 'string'],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            'meta_title' => ['type' => 'string'],
            'meta_description' => ['type' => 'string'],
            'keywords' => ['type' => 'array', 'items' => ['type' => 'string']],
            'slug' => ['type' => 'string'],
            'category' => ['type' => 'string'],
            'image_queries' => ['type' => 'array', 'items' => ['type' => 'string']],
            'image_alt' => ['type' => 'string'],
        ],
        'required' => ['title', 'hook', 'excerpt', 'content_html', 'tags', 'meta_title', 'meta_description', 'keywords', 'slug', 'category', 'image_queries', 'image_alt'],
        'additionalProperties' => false,
    ];

    private const ALLOWED_TAGS = '<h2><h3><p><ul><ol><li><strong><em><a><blockquote><br>';

    public function isEnabled(): bool
    {
        return app(ProductDescriptionWriter::class)->isEnabled();
    }

    /**
     * @param  array<int, string>  $recentTitles  titles already on the blog (to avoid repeats)
     * @param  array<int, string>  $categories  active category names
     * @return array{title: string, hook: string, excerpt: string, content_html: string, tags: array<int, string>, meta_title: string, meta_description: string, keywords: array<int, string>, slug: string, category: string, image_queries: array<int, string>, image_alt: string, researched: bool}
     */
    public function write(array $recentTitles, array $categories, string $topicGuide = ''): array
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('AI চালু নেই (সাইট সেটিংস › AI প্রোডাক্ট বিবরণ)।');
        }

        $research = $this->research($recentTitles, $topicGuide);

        $prompt = 'আজকের তারিখ: '.now()->format('Y-m-d')."\n"
            .'ক্যাটাগরির তালিকা: '.implode(', ', $categories)."\n"
            .($research !== ''
                ? "\nরিসার্চ:\n".$research
                : "\nওয়েব রিসার্চ পাওয়া যায়নি। নিচের বিষয়-নির্দেশনা থেকে মানুষ Google-এ খোঁজে এমন একটা নতুন বিষয় বেছে নিজের জানা নিশ্চিত তথ্য দিয়ে লেখো:\n"
                    .($topicGuide ?: 'পাইকারি ব্যবসা, দোকান ও অনলাইন ব্যবসার টিপস')
                    ."\nআগের লেখা (এগুলোর সাথে মিলবে না):\n- ".implode("\n- ", $recentTitles ?: ['(কোনো লেখা নেই)']));

        $response = ProductDescriptionWriter::request([
            'max_tokens' => 16000,
            'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]],
            'system' => str_replace('{site}', Seo::siteName(), self::WRITER_SYSTEM),
            'messages' => [['role' => 'user', 'content' => $prompt]],
        ], 'AI auto blog', 300);

        if ($response->json('stop_reason') === 'refusal') {
            throw new RuntimeException('AI এই লেখাটা লিখতে পারেনি, পরে আবার চেষ্টা হবে।');
        }

        $text = collect($response->json('content', []))->where('type', 'text')->pluck('text')->implode('');
        $data = json_decode($text, true);
        if (! is_array($data) || blank($data['title'] ?? null) || mb_strlen(strip_tags((string) ($data['content_html'] ?? ''))) < 500) {
            Log::warning('AI auto blog: unusable answer', ['stop_reason' => $response->json('stop_reason'), 'text' => mb_substr($text, 0, 300)]);
            throw new RuntimeException('AI-এর লেখা অসম্পূর্ণ এসেছে, পরে আবার চেষ্টা হবে।');
        }

        return $this->clean($data) + ['researched' => $research !== ''];
    }

    /** Picks a topic and researches it with web search. Returns '' if research isn't possible. */
    private function research(array $recentTitles, string $topicGuide): string
    {
        $prompt = 'আজকের তারিখ: '.now()->format('Y-m-d')." (বাংলাদেশ)\n"
            .($topicGuide !== '' ? "বিষয়ের ধারণা (এর মধ্য থেকে বা কাছাকাছি বেছে নাও):\n{$topicGuide}\n" : '')
            ."\nব্লগে আগে যেসব লেখা আছে (এগুলোর সাথে মিলবে না এমন বিষয় নাও):\n- "
            .implode("\n- ", $recentTitles ?: ['(এখনো কোনো লেখা নেই)']);

        $messages = [['role' => 'user', 'content' => $prompt]];
        $notes = [];
        try {
            // Server-side web search can pause a long turn; send it back to let it finish.
            for ($i = 0; $i < 4; $i++) {
                $response = ProductDescriptionWriter::request([
                    'max_tokens' => 16000,
                    'output_config' => ['effort' => 'medium'],
                    'system' => self::RESEARCH_SYSTEM,
                    'messages' => $messages,
                    'tools' => [[
                        'type' => 'web_search_20260318', 'name' => 'web_search', 'max_uses' => 6,
                        'user_location' => ['type' => 'approximate', 'country' => 'BD', 'timezone' => 'Asia/Dhaka'],
                    ]],
                ], 'AI auto blog research', 300);

                $content = $response->json('content', []);
                $notes[] = collect($content)->where('type', 'text')->pluck('text')->implode('');
                if ($response->json('stop_reason') !== 'pause_turn') {
                    break;
                }
                $messages[] = ['role' => 'assistant', 'content' => $content];
            }
        } catch (RuntimeException $e) {
            Log::warning('AI auto blog research skipped: '.$e->getMessage());

            return '';
        }

        return trim(implode("\n", $notes));
    }

    private function clean(array $data): array
    {
        $fix = fn ($v) => trim(str_replace('রিসেলার', 'বিক্রেতা', (string) $v));
        $list = fn ($v, int $max) => collect((array) $v)
            ->map(fn ($t) => trim(str_replace([',', '#'], ' ', $fix($t))))->filter()->unique()->take($max)->values()->all();

        $html = strip_tags($fix($data['content_html']), self::ALLOWED_TAGS);
        // No inline handlers/styles; only http(s) links, opened safely.
        $html = preg_replace('/\s(on\w+|style|class|id)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = preg_replace('/<a\b[^>]*href\s*=\s*["\'](?!https?:\/\/)[^"\']*["\'][^>]*>(.*?)<\/a>/is', '$1', $html);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $data['slug'])), '-');

        return [
            'title' => mb_substr($fix($data['title']), 0, 255),
            'hook' => $fix($data['hook']),
            'excerpt' => mb_substr($fix($data['excerpt']), 0, 500),
            'content_html' => trim($html),
            'tags' => $list($data['tags'], 8),
            'meta_title' => mb_substr($fix($data['meta_title']), 0, 255),
            'meta_description' => mb_substr($fix($data['meta_description']), 0, 500),
            'keywords' => $list($data['keywords'], 10),
            'slug' => mb_substr($slug, 0, 80),
            'category' => $fix($data['category']),
            'image_queries' => collect((array) $data['image_queries'])->map(fn ($q) => trim((string) $q))->filter()->take(3)->values()->all(),
            'image_alt' => mb_substr($fix($data['image_alt']), 0, 255),
        ];
    }
}
