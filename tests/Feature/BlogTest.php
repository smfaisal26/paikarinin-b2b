<?php

namespace Tests\Feature;

use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\BlogPosts\Pages\ListBlogPosts;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    public function test_blog_list_shows_only_published_posts(): void
    {
        $cat = BlogCategory::create(['name' => 'ব্যবসার টিপস', 'slug' => 'business-tips']);
        $live = BlogPost::factory()->create(['title' => 'প্রকাশিত লেখা', 'blog_category_id' => $cat->id]);
        BlogPost::factory()->draft()->create(['title' => 'ড্রাফট লেখা']);
        BlogPost::factory()->create(['title' => 'ভবিষ্যতের লেখা', 'published_at' => now()->addDay()]);

        $this->get('/blog')->assertOk()
            ->assertSee('প্রকাশিত লেখা')->assertDontSee('ড্রাফট লেখা')->assertDontSee('ভবিষ্যতের লেখা')
            ->assertSee('<link rel="canonical" href="'.route('blog.index').'">', false)
            ->assertSee('"@type":"BreadcrumbList"', false);

        $this->get('/blog?category=business-tips')->assertOk()->assertSee('প্রকাশিত লেখা');
        $this->get('/blog?category=nope')->assertNotFound();
        $this->get('/blog?q=প্রকাশিত')->assertOk()->assertSee('প্রকাশিত লেখা')->assertSee('noindex, follow', false);
        $this->get('/')->assertSee(route('blog.index'), false)->assertSee('ব্লগ');
        // Tag links search the article text too.
        BlogPost::factory()->create(['title' => 'অন্য লেখা', 'content' => '<p>চকবাজার থেকে কিনুন</p>']);
        $this->get('/blog?q=চকবাজার')->assertOk()->assertSee('অন্য লেখা')->assertDontSee('প্রকাশিত লেখা');
    }

    public function test_post_page_has_article_seo_and_counts_views(): void
    {
        $cat = BlogCategory::create(['name' => 'পাইকারি বাজার']);
        $post = BlogPost::factory()->create([
            'title' => 'ঢাকায় পাইকারি পণ্য কোথায় পাবেন', 'slug' => 'where-to-buy-wholesale-dhaka',
            'blog_category_id' => $cat->id, 'tags' => ['পাইকারি', 'ঢাকা'],
            'content' => '<h2>চকবাজার</h2><p>এখানে <strong>সব</strong> পাওয়া যায়।</p><script>alert(1)</script>',
        ]);

        $html = $this->get('/blog/where-to-buy-wholesale-dhaka')->assertOk()->getContent();

        $this->assertStringContainsString('<title>ঢাকায় পাইকারি পণ্য কোথায় পাবেন | Paikarinin.com</title>', $html);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('"@type":"BlogPosting"', $html);
        $this->assertStringContainsString('"datePublished"', $html);
        $this->assertStringContainsString('<meta name="keywords" content="পাইকারি, ঢাকা">', $html);
        $this->assertStringContainsString('<strong>সব</strong>', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertSame(1, $post->fresh()->views);
    }

    public function test_drafts_are_hidden_except_for_admin_preview(): void
    {
        $post = BlogPost::factory()->draft()->create(['slug' => 'secret']);

        $this->get('/blog/secret')->assertNotFound();
        $this->getJson('/api/v1/blog/posts/secret')->assertNotFound();

        $this->actingAs(User::factory()->admin()->create());
        $this->get('/blog/secret')->assertOk()->assertSee('এটা প্রিভিউ')->assertSee('noindex, nofollow', false);
        $this->assertSame(0, $post->fresh()->views);
    }

    public function test_sitemap_lists_published_posts(): void
    {
        $live = BlogPost::factory()->create(['slug' => 'live-post']);
        BlogPost::factory()->draft()->create(['slug' => 'draft-post']);
        BlogPost::factory()->create(['slug' => 'hidden-post', 'noindex' => true]);
        Cache::forget('sitemap.xml');

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString(route('blog.index'), $xml);
        $this->assertStringContainsString(route('blog.show', $live), $xml);
        $this->assertStringNotContainsString('draft-post', $xml);
        $this->assertStringNotContainsString('hidden-post', $xml);

        // A newly published post shows up without waiting for the 30-minute cache.
        BlogPost::factory()->create(['slug' => 'fresh-post']);
        $this->assertStringContainsString('fresh-post', $this->get('/sitemap.xml')->getContent());
    }

    public function test_api_lists_and_shows_posts(): void
    {
        $cat = BlogCategory::create(['name' => 'টিপস', 'slug' => 'tips']);
        BlogPost::factory()->create(['title' => 'এক', 'slug' => 'one', 'blog_category_id' => $cat->id]);
        BlogPost::factory()->draft()->create(['title' => 'দুই']);

        $this->getJson('/api/v1/blog/posts')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'one')
            ->assertJsonPath('data.0.category.slug', 'tips')->assertJsonMissingPath('data.0.content_html');
        $this->getJson('/api/v1/blog/posts?category=tips')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/blog/categories')->assertOk()->assertJsonPath('data.0.posts_count', 1);
        $this->getJson('/api/v1/blog/posts/one')->assertOk()
            ->assertJsonPath('data.title', 'এক')->assertJsonPath('data.url', route('blog.show', 'one'));
        $this->assertStringContainsString('<h2>', $this->getJson('/api/v1/blog/posts/one')->json('data.content_html'));
    }

    public function test_admin_creates_post_with_auto_slug_and_publish_time(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(CreateBlogPost::class)
            ->fillForm([
                'title' => 'Wholesale Market Guide',
                'content' => '<p>গাইড</p>',
                'status' => 'published',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $post = BlogPost::firstOrFail();
        $this->assertSame('wholesale-market-guide', $post->slug);
        $this->assertSame($admin->id, $post->author_id);
        $this->assertNotNull($post->published_at);
        $this->assertTrue($post->isPublished());

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->assertSee('SEO (গুগল সার্চ)')
            ->callAction(TestAction::make('seoAutoFill')->schemaComponent('meta_title'))
            ->assertSchemaStateSet(['meta_title' => 'Wholesale Market Guide | Paikarinin.com'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('Wholesale Market Guide | Paikarinin.com', $post->fresh()->meta_title);
    }

    public function test_staff_needs_blog_permission(): void
    {
        $this->actingAs(User::factory()->staff()->create(['permissions' => []]));
        $this->get('/admin/blog-posts')->assertForbidden();

        $this->actingAs(User::factory()->staff()->create(['permissions' => ['blog.manage']]));
        $this->get('/admin/blog-posts')->assertOk();
        Livewire::test(ListBlogPosts::class)->assertOk();
    }

    public function test_ai_seo_for_post(): void
    {
        Settings::set('ai_enabled', true);
        Settings::set('ai_api_key', 'sk-ant-test');
        $sent = [];
        Http::fake(function (Request $request) use (&$sent) {
            $sent[] = $request;

            return Http::response(['content' => [['type' => 'text', 'text' => json_encode([
                'meta_title' => 'পাইকারি পণ্য কোথায় পাবেন | Paikarinin.com',
                'meta_description' => 'ঢাকার পাইকারি বাজার চেনার সহজ গাইড।',
                'keywords' => ['পাইকারি বাজার'],
                'slug' => 'wholesale-market-guide',
            ])]], 'stop_reason' => 'end_turn']);
        });
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateBlogPost::class)
            ->fillForm(['title' => 'পাইকারি পণ্য কোথায় পাবেন', 'excerpt' => 'বাজার চেনার গাইড'])
            ->callAction(TestAction::make('seoAi')->schemaComponent('meta_title'))
            ->assertSchemaStateSet(['meta_title' => 'পাইকারি পণ্য কোথায় পাবেন | Paikarinin.com', 'slug' => 'wholesale-market-guide']);

        $this->assertCount(1, $sent);
        $this->assertStringContainsString('বাজার চেনার গাইড', $sent[0]['messages'][0]['content']);
    }
}
