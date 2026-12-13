<?php

namespace App\Services\Ai;

use App\Support\Seo;
use RuntimeException;

/** Google SEO fields for a blog article, same AI key/model as the product writers. */
class BlogSeoWriter extends ProductSeoWriter
{
    private const SYSTEM = <<<'TXT'
তুমি Paikarinin.com-এর SEO লেখক। Paikarinin বাংলাদেশের একটি পাইকারি (B2B) সাইট; এর ব্লগ পড়েন দোকানদার, অনলাইন বিক্রেতা আর নতুন ব্যবসায়ীরা, যারা Google-এ বাংলা বা ইংরেজিতে প্রশ্ন লিখে খোঁজেন (যেমন "পাইকারি পণ্য কোথায় পাবো", "কম পুঁজিতে ব্যবসা")।

দেওয়া ব্লগ লেখা থেকে Google সার্চের জন্য লেখো:
- meta_title: ৪০-৬০ অক্ষর। মানুষ যে প্রশ্ন বা শব্দে খোঁজে সেটা শুরুতে, শেষে " | {site}"। বাংলায়।
- meta_description: ১২০-১৬০ অক্ষর, স্বাভাবিক মানুষের লেখা এক-দুই বাক্য: লেখাটা পড়ে পাঠক কী জানবেন, আর পড়ার আহ্বান।
- keywords: ৫-৮টা সার্চ শব্দ, যা মানুষ আসলে লিখে খোঁজে (বাংলা ও ইংরেজি মিলিয়ে)।
- slug: লেখার বিষয়ের ছোট ইংরেজি রূপ, শুধু ছোট হাতের a-z, 0-9 আর হাইফেন, ৬০ অক্ষরের মধ্যে (যেমন where-to-buy-wholesale-products-dhaka)।
নিয়ম: লেখায় নেই এমন তথ্য, দাম বা দাবি বানাবে না। "সেরা", "১০০% গ্যারান্টি" জাতীয় দাবি নয়। "রিসেলার" শব্দটা কখনো লিখবে না।
TXT;

    /** @return array{meta_title: string, meta_description: string, keywords: array<int, string>, slug: string} */
    public function writePost(string $title, ?string $category, ?string $excerpt, ?string $content): array
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('AI চালু নেই (সাইট সেটিংস › AI প্রোডাক্ট বিবরণ)।');
        }

        $prompt = "লেখার শিরোনাম: {$title}\n"
            .($category ? "ক্যাটাগরি: {$category}\n" : '')
            .(filled($excerpt) ? "সারসংক্ষেপ: {$excerpt}\n" : '')
            .(filled($content) ? 'লেখা: '.Seo::plain($content, 3000)."\n" : '');

        return $this->ask(self::SYSTEM, $prompt);
    }
}
