<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Mirpur, Dhaka', 'shipping_area' => 'inside_dhaka', 'payment_method' => 'cod'];

    public function test_web_cart_checkout_and_invoice(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['base_price' => 50, 'moq' => 5]);

        $this->actingAs($customer)->post(route('cart.add', $product), ['qty' => 6])->assertRedirect(route('cart.index'));
        $this->get('/cart')->assertOk()->assertSee($product->name);
        $this->get('/checkout')->assertOk();
        $this->post('/checkout', $this->ship)->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertEquals(300, $order->subtotal);
        $this->assertSame([], session('cart', []));
        $this->get(route('orders.show', $order))->assertOk()->assertSee($order->order_number);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('ইনভয়েস')->assertSee($product->name);
        $this->get('/my-orders')->assertOk()->assertSee($order->order_number);

        // Another customer can't see it
        $this->actingAs(User::factory()->create())->get(route('orders.invoice', $order))->assertNotFound();
    }

    public function test_unverified_user_cannot_use_cart(): void
    {
        $product = Product::factory()->create();
        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('cart.add', $product), ['qty' => 1])->assertRedirect(route('verification.notice'));
    }

    public function test_api_order_lifecycle(): void
    {
        Settings::set('allow_backorder', false); // these checks need the stock limit on
        Settings::set('payment_methods', ['cod', 'credit']);
        $customer = User::factory()->create(['credit_limit' => 5000]);
        $product = Product::factory()->create(['base_price' => 100]);
        $token = $customer->createToken('t')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/orders/options')->assertOk()->assertJsonPath('data.payment_methods.0.value', 'cod');

        $number = $this->withToken($token)->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payment_method' => 'credit',
        ] + $this->ship)->assertCreated()->assertJsonPath('data.total', 300)->json('data.order_number');

        $this->withToken($token)->getJson('/api/v1/orders')->assertOk()->assertJsonPath('meta.outstanding_due', 300)->assertJsonPath('meta.available_credit', 4700);
        $this->withToken($token)->getJson("/api/v1/orders/{$number}")->assertOk()->assertJsonCount(1, 'data.items');

        $this->postJson('/api/v1/orders', ['items' => [['product_id' => $product->id, 'quantity' => 999999]], 'payment_method' => 'cod'] + $this->ship)
            ->assertUnprocessable();
    }

    public function test_api_customer_cannot_see_other_customers_order(): void
    {
        $owner = User::factory()->create();
        $order = app(OrderService::class)->place(
            $owner, [['product_id' => Product::factory()->create()->id, 'quantity' => 1]],
            collect($this->ship)->except('payment_method')->all(), PaymentMethod::Cod,
        );

        $this->withToken(User::factory()->create()->createToken('t')->plainTextToken)
            ->getJson("/api/v1/orders/{$order->order_number}")->assertNotFound();
    }

    public function test_api_rejects_unverified_users(): void
    {
        $token = User::factory()->unverified()->create()->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/orders')->assertForbidden();
    }
}
