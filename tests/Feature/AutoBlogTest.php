<?php

namespace Tests\Feature;

use App\Filament\Resources\BlogPosts\Pages\ListBlogPosts;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use App\Services\Blog\AutoBlogPublisher;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AutoBlogTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, Request> */
    private array $sent = [];

    private bool $searchFails = false;

    private bool $badKey = false;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Settings::set('ai_enabled', true);
        Settings::set('ai_api_key', 'sk-ant-test');
        Settings::set('blog_auto_enabled', true);
        Settings::set('blog_auto_time', '10:00');

        $photo = $this->jpeg(1600, 1000);
        Http::fake(function (Request $request) use ($photo) {
            $this->sent[] = $request;
            $url = $request->url();
            if (str_contains($url, 'api.anthropic.com')) {
                if ($this->badKey) {
                    return Http::response(['type' => 'error', 'error' => ['message' => 'bad key']], 401);
                }
                if (isset($request['tools'])) {
                    return $this->searchFails
                        ? Http::response(['type' => 'error', 'error' => ['message' => 'web search is not enabled']], 400)
                        : Http::response(['content' => [['type' => 'text', 'text' => "বিষয়: শীতের পোশাকের পাইকারি ব্যবসা\nগুরুত্বপূর্ণ তথ্য: ইসলামপুর https://example.com"]], 'stop_reason' => 'end_turn']);
                }

                return Http::response(['content' => [['type' => 'text', 'text' => json_encode($this->article())]], 'stop_reason' => 'end_turn']);
            }
            if (str_contains($url, 'api.openverse.org')) {
                return Http::response(['results' => [['url' => 'https://images.example.com/a.jpg', 'creator' => 'Rahim', 'foreign_landing_url' => 'https://example.com/a']]]);
            }
            if (str_contains($url, 'images.example.com')) {
                return Http::response($photo, 200, ['Content-Type' => 'image/jpeg']);
            }

            return Http::response('', 404);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function article(): array
    {
        return [
            'title' => 'শীতের পোশাকের পাইকারি ব্যবসা: কোথা থেকে কিনবেন',
            'hook' => 'শীত আসছে, আর দোকানে গরম কাপড় না থাকলে বিক্রি হারাবেন।',
            'excerpt' => 'শীতের পোশাক পাইকারি কোথায় পাবেন আর কীভাবে লাভ রাখবেন, সহজ গাইড।',
            'content_html' => '<h1>বাদ</h1><h2 class="x" onclick="alert(1)">কোথা থেকে কিনবেন</h2><p>'.str_repeat('ইসলামপুর আর কেরানীগঞ্জে রিসেলার আর দোকানদারদের জন্য অনেক পাইকারি দোকান আছে। ', 12).'</p><script>alert(1)</script><p><a href="javascript:alert(1)">খারাপ</a> <a href="https://paikarinin.com/products">পাইকারি পণ্য দেখুন</a></p>',
            'tags' => ['শীতের পোশাক', 'পাইকারি', 'পাইকারি'],
            'meta_title' => 'শীতের পোশাক পাইকারি | Paikarinin.com',
            'meta_description' => 'শীতের পোশাকের পাইকারি বাজার, দাম যাচাই আর লাভ রাখার সহজ উপায়।',
            'keywords' => ['শীতের পোশাক পাইকারি', 'winter clothes wholesale'],
            'slug' => 'Winter Clothes Wholesale!',
            'category' => 'পোশাক',
            'image_queries' => ['winter clothes shop'],
            'image_alt' => 'শীতের পোশাকের দোকান',
        ];
    }

    private function jpeg(int $w, int $h): string
    {
        $img = imagecreatetruecolor($w, $h);
        ob_start();
        imagejpeg($img);

        return ob_get_clean();
    }

    public function test_due_only_after_time_once_a_day(): void
    {
        $publisher = app(AutoBlogPublisher::class);

        Carbon::setTestNow(Carbon::parse('2026-12-20 09:30', 'Asia/Dhaka'));
        $this->assertFalse($publisher->isDue());

        Carbon::setTestNow(Carbon::parse('2026-12-20 10:05', 'Asia/Dhaka'));
        $this->assertTrue($publisher->isDue());

        $publisher->run();
        $this->assertFalse($publisher->isDue());

        Carbon::setTestNow(Carbon::parse('2026-12-21 11:00', 'Asia/Dhaka'));
        $this->assertTrue($publisher->isDue());

        Settings::set('blog_auto_enabled', false);
        $this->assertFalse($publisher->isDue());
    }

    public function test_run_publishes_researched_post_with_seo_tags_and_image(): void
    {
        $cat = BlogCategory::create(['name' => 'পোশাক']);
        BlogCategory::create(['name' => 'অন্যান্য']);
        BlogPost::factory()->create(['title' => 'পুরনো লেখা']);

        $post = app(AutoBlogPublisher::class)->run();

        $this->assertSame('published', $post->status);
        $this->assertTrue($post->isPublished());
        $this->assertSame($cat->id, $post->blog_category_id);
        $this->assertSame('winter-clothes-wholesale', $post->slug);
        $this->assertSame(['শীতের পোশাক', 'পাইকারি'], $post->tags);
        $this->assertSame('শীতের পোশাক পাইকারি, winter clothes wholesale', $post->meta_keywords);
        $this->assertStringStartsWith('<p>শীত আসছে', $post->content);
        $this->assertStringNotContainsString('<h1>', $post->content);
        $this->assertStringNotContainsString('<script', $post->content);
        $this->assertStringNotContainsString('onclick', $post->content);
        $this->assertStringNotContainsString('javascript:', $post->content);
        $this->assertStringNotContainsString('রিসেলার', $post->content);
        $this->assertStringContainsString('ছবি: <a href="https://example.com/a">Openverse / Rahim</a>', $post->content);

        Storage::disk('public')->assertExists($post->cover_image);
        $this->assertSame([1200, 630], array_slice(getimagesizefromstring(Storage::disk('public')->get($post->cover_image)), 0, 2));

        // Research used web search and was told the existing titles.
        $research = collect($this->sent)->first(fn ($r) => isset($r['tools']));
        $this->assertSame('web_search', $research['tools'][0]['name']);
        $this->assertStringContainsString('পুরনো লেখা', $research['messages'][0]['content']);

        $this->get(route('blog.show', $post))->assertOk()->assertSee('শীতের পোশাকের পাইকারি ব্যবসা');
        $this->assertStringContainsString('✔', Settings::get('blog_auto_last_result'));
    }

    public function test_writes_without_research_when_web_search_fails_and_can_save_draft(): void
    {
        $this->searchFails = true;
        Settings::set('blog_auto_status', 'draft');

        $post = app(AutoBlogPublisher::class)->run();

        $this->assertSame('draft', $post->status);
        $this->assertNotNull($post->blog_category_id); // a default category is created
        $writer = collect($this->sent)->last(fn ($r) => str_contains($r->url(), 'anthropic') && ! isset($r['tools']));
        $this->assertStringContainsString('ওয়েব রিসার্চ পাওয়া যায়নি', $writer['messages'][0]['content']);
    }

    public function test_failure_is_recorded_and_retried_later(): void
    {
        $this->badKey = true;
        $publisher = app(AutoBlogPublisher::class);
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:05', 'Asia/Dhaka'));

        $error = null;
        try {
            $publisher->run();
        } catch (\RuntimeException $e) {
            $error = $e->getMessage();
        }
        $this->assertStringContainsString('API Key', (string) $error);
        $this->assertSame(0, BlogPost::count());
        $this->assertStringContainsString('✘', Settings::get('blog_auto_last_result'));
        $this->assertFalse($publisher->isDue()); // wait an hour

        Carbon::setTestNow(Carbon::parse('2026-12-20 11:10', 'Asia/Dhaka'));
        $this->assertTrue($publisher->isDue());
    }

    public function test_admin_button_and_command(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ListBlogPosts::class)->callAction('autoPost')->assertHasNoActionErrors();
        $this->assertSame(1, BlogPost::count());

        $this->artisan('blog:auto-post')->expectsOutput('Not due.')->assertSuccessful();
        $this->artisan('blog:auto-post --force')->assertSuccessful();
        $this->assertSame(2, BlogPost::count());
    }
}
