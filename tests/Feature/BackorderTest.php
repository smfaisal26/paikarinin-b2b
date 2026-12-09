<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class BackorderTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'S', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    public function test_zero_stock_product_can_be_ordered_by_default_and_stock_goes_negative(): void
    {
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 0, 'track_stock' => true]);
        $customer = User::factory()->create();

        $this->actingAs($customer)->post(route('cart.add', $product), ['qty' => 3])->assertSessionHasNoErrors();
        $this->get('/products/'.$product->slug)->assertSee('স্টক শেষ, তবে অর্ডার করা যাবে');

        app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => 3]], $this->ship, PaymentMethod::Cod);
        $this->assertEquals(-3, $product->fresh()->stock_qty);
        $this->getJson('/api/v1/products/'.$product->slug)->assertJsonPath('data.orderable', true);
    }

    public function test_admin_can_turn_backorders_off(): void
    {
        Settings::set('allow_backorder', false);
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 0, 'track_stock' => true]);

        $this->expectException(ValidationException::class);
        app(OrderService::class)->place(User::factory()->create(), [['product_id' => $product->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
    }

    public function test_stock_out_switch_blocks_orders_even_with_stock(): void
    {
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 100, 'track_stock' => true, 'is_stock_out' => true]);
        $customer = User::factory()->create();

        $this->actingAs($customer)->get('/products/'.$product->slug)->assertSee('স্টক আউট');
        $this->post(route('cart.add', $product), ['qty' => 1]);
        $this->get('/cart')->assertSee('স্টক আউট');
        $this->getJson('/api/v1/products/'.$product->slug)->assertJsonPath('data.orderable', false)->assertJsonPath('data.in_stock', false);

        try {
            app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
            $this->fail('stock-out product must not be ordered');
        } catch (ValidationException) {
        }
        $this->assertEquals(100, $product->fresh()->stock_qty);
    }

    public function test_admin_toggles_stock_out_from_product_list(): void
    {
        $product = Product::factory()->create();
        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ListProducts::class)
            ->call('updateTableColumnState', 'is_stock_out', (string) $product->getKey(), true);
        $this->assertTrue($product->fresh()->is_stock_out);
    }
}
