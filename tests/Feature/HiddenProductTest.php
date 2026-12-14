<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** "ওয়েবসাইটে দেখাবে" off: hidden from the storefront/app, but admin/staff can still sell it. */
class HiddenProductTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'S', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    private function hidden(): Product
    {
        return Product::factory()->create(['name' => 'Hidden Widget', 'base_price' => 100, 'moq' => 1, 'stock_qty' => 50, 'track_stock' => true, 'is_active' => false]);
    }

    public function test_hidden_product_is_not_shown_to_customers(): void
    {
        $product = $this->hidden();
        $customer = User::factory()->create();

        $this->actingAs($customer)->get('/products/'.$product->slug)->assertNotFound();
        $this->get('/products?q=Hidden')->assertDontSee('Hidden Widget');
        $this->get('/sitemap.xml')->assertDontSee($product->slug);
        $this->getJson('/api/v1/products/'.$product->slug)->assertNotFound();
        $this->getJson('/api/v1/products')->assertJsonMissing(['slug' => $product->slug]);
        $this->post(route('cart.add', $product), ['qty' => 1])->assertNotFound();

        $this->expectException(ValidationException::class);
        app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
    }

    public function test_admin_can_order_hidden_product(): void
    {
        $product = $this->hidden();
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $order = app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => 2]], $this->ship, PaymentMethod::Cod, $admin, 'staff');

        $this->assertSame('Hidden Widget', $order->items->first()->product_name);
        $this->assertEquals(48, $product->fresh()->stock_qty);
        $this->assertTrue(Product::sellableByStaff()->whereKey($product->id)->exists());
        $this->assertFalse(Product::active()->whereKey($product->id)->exists());
    }

    public function test_admin_toggles_website_visibility_from_product_list(): void
    {
        $product = Product::factory()->create();
        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ListProducts::class)
            ->call('updateTableColumnState', 'is_active', (string) $product->getKey(), false);
        $this->assertFalse($product->fresh()->is_active);
    }
}
