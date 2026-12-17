<?php

namespace App\Services\Blog;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Setting;
use App\Services\Ai\AutoBlogWriter;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Daily auto blog: once a day, after the time set in সাইট সেটিংস › অটো ব্লগ, writes one
 * researched article with AI, adds a photo and publishes it (or saves a draft).
 * Runs from the scheduler (cron) or, without cron, after a site visit once it's due.
 */
class AutoBlogPublisher
{
    public const MAX_ATTEMPTS_PER_DAY = 3;

    public function __construct(private AutoBlogWriter $writer, private BlogImageFinder $images) {}

    public function isDue(): bool
    {
        if (! Settings::get('blog_auto_enabled') || ! $this->writer->isEnabled()) {
            return false;
        }
        $now = now('Asia/Dhaka');
        $today = $now->toDateString();
        if (Settings::get('blog_auto_last_date') === $today) {
            return false;
        }
        [$h, $m] = array_map('intval', explode(':', (string) Settings::get('blog_auto_time', '10:00')) + [0, 0]);
        if ($now->lt($now->copy()->setTime($h, $m))) {
            return false;
        }
        // A failed day retries a few times, an hour apart.
        [$day, $count] = explode('|', (string) Settings::get('blog_auto_attempts', '')) + ['', '0'];
        if ($day === $today && (int) $count >= self::MAX_ATTEMPTS_PER_DAY) {
            return false;
        }
        $last = Settings::get('blog_auto_last_attempt');

        return ! $last || now()->diffInMinutes(Carbon::parse($last), true) >= 60;
    }

    /** Called after a page response was sent: runs today's post if it's due. */
    public function runIfDueInBackground(): void
    {
        if (! $this->isDue()) {
            return;
        }
        ignore_user_abort(true);
        @set_time_limit(900);
        try {
            $this->run();
        } catch (\Throwable) {
            // Already logged and shown in সাইট সেটিংস; retried later.
        }
    }

    /**
     * Writes and saves one post. Counts as today's post. Throws RuntimeException with a
     * Bengali message on failure, or when another run is already in progress.
     */
    public function run(): BlogPost
    {
        $lock = Cache::lock('blog-auto-post', 900);
        if (! $lock->get()) {
            throw new RuntimeException('একটা অটো পোস্ট এখন লেখা হচ্ছে, কয়েক মিনিট পর দেখুন।');
        }

        try {
            $today = now('Asia/Dhaka')->toDateString();
            [$day, $count] = explode('|', (string) Settings::get('blog_auto_attempts', '')) + ['', '0'];
            $this->quietSet('blog_auto_attempts', $today.'|'.($day === $today ? (int) $count + 1 : 1));
            $this->quietSet('blog_auto_last_attempt', now()->toIso8601String());

            $post = $this->createPost();

            $this->quietSet('blog_auto_last_date', $today);
            $this->quietSet('blog_auto_last_result', now('Asia/Dhaka')->format('d M Y, h:i A').' ✔ '.$post->title);

            return $post;
        } catch (\Throwable $e) {
            Log::warning('Auto blog failed: '.$e->getMessage());
            $msg = $e instanceof RuntimeException ? $e->getMessage() : 'অজানা সমস্যা (লগ দেখুন)';
            $this->quietSet('blog_auto_last_result', now('Asia/Dhaka')->format('d M Y, h:i A').' ✘ '.$msg);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($msg, 0, $e);
        } finally {
            $lock->release();
        }
    }

    private function createPost(): BlogPost
    {
        $categories = BlogCategory::active()->orderBy('sort_order')->orderBy('name')->get();
        if ($categories->isEmpty()) {
            $categories = collect([BlogCategory::create(['name' => 'পাইকারি ব্যবসা গাইড'])]);
        }
        $fixed = $categories->firstWhere('id', (int) Settings::get('blog_auto_category_id'));

        $recent = BlogPost::query()->latest('id')->limit(80)->pluck('title')->all();
        $data = $this->writer->write($recent, $fixed ? [$fixed->name] : $categories->pluck('name')->all(), trim((string) Settings::get('blog_auto_topics')));

        $category = $fixed
            ?? $categories->first(fn ($c) => mb_strtolower(trim($c->name)) === mb_strtolower($data['category']))
            ?? $categories->first();

        $image = $this->images->find($data['image_queries'], $data['slug'] ?: $data['title']);

        $content = '<p>'.e($data['hook']).'</p>'.$data['content_html'];
        if ($image && $image['credit']) {
            $credit = e($image['credit']);
            $content .= '<p><em>ছবি: '.($image['credit_url'] ? '<a href="'.e($image['credit_url']).'">'.$credit.'</a>' : $credit).'</em></p>';
        }

        return BlogPost::create([
            'blog_category_id' => $category?->id,
            'title' => $data['title'],
            'slug' => $data['slug'] ?: null,
            'excerpt' => $data['excerpt'],
            'content' => $content,
            'cover_image' => $image['path'] ?? null,
            'tags' => $data['tags'],
            'status' => Settings::get('blog_auto_status', 'published') === 'draft' ? 'draft' : 'published',
            'published_at' => Settings::get('blog_auto_status', 'published') === 'draft' ? null : now(),
            'meta_title' => $data['meta_title'],
            'meta_description' => $data['meta_description'],
            'meta_keywords' => implode(', ', $data['keywords']) ?: null,
        ]);
    }

    /** Internal bookkeeping: no activity log entry, not shown as a user's change. */
    private function quietSet(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'blog_auto']);
        Settings::flush();
    }
}
