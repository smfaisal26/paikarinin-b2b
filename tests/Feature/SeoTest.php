<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Vendor\Resources\Products\Pages\EditProduct as VendorEditProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_page_uses_auto_seo_when_fields_are_blank(): void
    {
        $cat = Category::factory()->create(['name' => 'শাড়ি']);
        $product = Product::factory()->create(['name' => 'সুতির শাড়ি', 'category_id' => $cat->id,
            'short_description' => 'নরম সুতি, ৫ রঙে পাওয়া যায়', 'base_price' => 777, 'mrp' => 1200]);

        $html = $this->get(route('products.show', $product))->assertOk()->getContent();

        $this->assertStringContainsString('<title>সুতির শাড়ি পাইকারি দামে | Paikarinin.com</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="নরম সুতি, ৫ রঙে পাওয়া যায়">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('products.show', $product).'">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="product">', $html);
        $this->assertStringContainsString('"@type":"Product"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        // Wholesale price never leaks into the page source for guests; MRP offers are off by default.
        $this->assertStringNotContainsString('777', $html);
        $this->assertStringNotContainsString('"offers"', $html);

        Settings::set('seo_schema_mrp', true);
        $html = $this->get(route('products.show', $product))->getContent();
        $this->assertStringContainsString('"price":"1200.00"', $html);
        $this->assertStringContainsString('"priceCurrency":"BDT"', $html);
    }

    public function test_product_page_uses_own_seo_fields_and_noindex(): void
    {
        $product = Product::factory()->create(['name' => 'লাল শাড়ি', 'meta_title' => 'লাল জর্জেট শাড়ি পাইকারি',
            'meta_description' => 'দোকানের জন্য লাল জর্জেট শাড়ি <b>পাইকারি</b>', 'meta_keywords' => 'লাল শাড়ি,জর্জেট', 'noindex' => true]);

        $html = $this->get(route('products.show', $product))->getContent();

        $this->assertStringContainsString('<title>লাল জর্জেট শাড়ি পাইকারি</title>', $html);
        $this->assertStringContainsString('content="দোকানের জন্য লাল জর্জেট শাড়ি পাইকারি"', $html);
        $this->assertStringContainsString('<meta name="keywords" content="লাল শাড়ি,জর্জেট">', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
    }

    public function test_json_ld_cannot_break_out_of_script_tag(): void
    {
        $product = Product::factory()->create(['name' => 'Test </script><script>alert(1)</script>']);

        $html = $this->get(route('products.show', $product))->getContent();

        $this->assertStringNotContainsString('</script><script>alert(1)', $html);
    }

    public function test_home_has_site_schema_and_search_pages_are_noindex(): void
    {
        Settings::set('google_site_verification', '<meta name="google-site-verification" content="abcDEF123_xyz-987" />');

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('"@type":"WebSite"', $html);
        $this->assertStringContainsString('<meta name="google-site-verification" content="abcDEF123_xyz-987">', $html);

        $this->get('/products?q=শাড়ি')->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertDontSee('rel="canonical"', false);
        $cat = Category::factory()->create();
        $this->get('/products?category='.$cat->slug)
            ->assertSee('<link rel="canonical" href="'.route('products.index', ['category' => $cat->slug]).'">', false);
    }

    public function test_sitemap_lists_visible_products_only(): void
    {
        $cat = Category::factory()->create();
        $visible = Product::factory()->create(['category_id' => $cat->id, 'image' => 'products/a.jpg']);
        $hidden = Product::factory()->create(['is_active' => false]);
        $noindex = Product::factory()->create(['noindex' => true]);

        $res = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = $res->getContent();

        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString(route('products.show', $visible), $xml);
        $this->assertStringContainsString('products/a.jpg', $xml);
        $this->assertStringContainsString(route('products.index', ['category' => $cat->slug]), $xml);
        $this->assertStringNotContainsString(route('products.show', $hidden), $xml);
        $this->assertStringNotContainsString(route('products.show', $noindex), $xml);
    }

    public function test_admin_saves_seo_fields_and_auto_fill_works(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $product = Product::factory()->create(['name' => 'কাচের গ্লাস']);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertSee('SEO (গুগল সার্চ)')
            ->callAction(TestAction::make('seoAutoFill')->schemaComponent('meta_title'))
            ->assertSchemaStateSet(['meta_title' => 'কাচের গ্লাস পাইকারি দামে | Paikarinin.com'])
            ->fillForm(['meta_description' => 'দোকানের জন্য কাচের গ্লাস', 'noindex' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('কাচের গ্লাস পাইকারি দামে | Paikarinin.com', $product->meta_title);
        $this->assertSame('দোকানের জন্য কাচের গ্লাস', $product->meta_description);
        $this->assertStringContainsString('কাচের গ্লাস পাইকারি', $product->meta_keywords);
        $this->assertTrue($product->noindex);
    }

    public function test_ai_seo_fills_fields_and_english_slug_for_new_product(): void
    {
        Settings::set('ai_enabled', true);
        Settings::set('ai_api_key', 'sk-ant-test');
        $sent = [];
        Http::fake(function (Request $request) use (&$sent) {
            $sent[] = $request;

            return Http::response(['content' => [['type' => 'text', 'text' => json_encode([
                'meta_title' => 'সুতির শাড়ি পাইকারি | Paikarinin.com',
                'meta_description' => 'দোকানের জন্য নরম সুতির শাড়ি পাইকারি দামে অর্ডার করুন।',
                'keywords' => ['সুতির শাড়ি পাইকারি', 'cotton saree wholesale'],
                'slug' => 'Cotton Saree!',
            ])]], 'stop_reason' => 'end_turn']);
        });
        Product::factory()->create(['slug' => 'cotton-saree']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'সুতির শাড়ি', 'short_description' => 'নরম সুতি'])
            ->callAction(TestAction::make('seoAi')->schemaComponent('meta_title'))
            ->assertSchemaStateSet([
                'meta_title' => 'সুতির শাড়ি পাইকারি | Paikarinin.com',
                'meta_keywords' => ['সুতির শাড়ি পাইকারি', 'cotton saree wholesale'],
                'slug' => 'cotton-saree-2',
            ]);

        $this->assertCount(1, $sent);
        $this->assertSame('json_schema', $sent[0]['output_config']['format']['type']);
        $this->assertSame('default', $sent[0]['fallbacks']);
        $this->assertStringContainsString('নরম সুতি', $sent[0]['messages'][0]['content']);
    }

    public function test_vendor_seo_change_goes_back_for_approval(): void
    {
        $vendor = Vendor::create(['name' => 'ভেন্ডর এ', 'status' => 'active']);
        $this->actingAs(User::factory()->create(['role' => Role::Vendor, 'vendor_id' => $vendor->id]));
        Filament::setCurrentPanel(Filament::getPanel('vendor'));
        $product = Product::factory()->create(['vendor_id' => $vendor->id, 'approval_status' => 'approved']);

        Livewire::test(VendorEditProduct::class, ['record' => $product->getRouteKey()])
            ->assertDontSee('গুগলে দেখাবে না')
            ->fillForm(['meta_title' => 'নতুন SEO টাইটেল'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('pending', $product->fresh()->approval_status);
    }
}
