<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Courier\SteadfastService;
use App\Services\OrderService;
use App\Services\WalletService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReturnsReferralEditTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    private function order(User $customer, float $price, int $qty, ?Product $product = null): Order
    {
        $product ??= Product::factory()->create(['base_price' => $price, 'moq' => 1, 'stock_qty' => 1000]);

        return app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => $qty]], $this->ship, PaymentMethod::Cod);
    }

    private function advance(Order $order, OrderStatus ...$to): Order
    {
        foreach ($to as $s) {
            $order = app(OrderService::class)->changeStatus($order->fresh(), $s);
        }

        return $order->fresh();
    }

    private function register(array $extra = [])
    {
        Notification::fake();

        return $this->post('/register', array_merge([
            'name' => 'Karim', 'email' => 'karim@example.com', 'phone' => '01812345678',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ], $extra));
    }

    public function test_registration_with_reference_phone_links_referrer(): void
    {
        $referrer = User::factory()->create(['phone' => '01711111111']);
        $this->register(['reference_phone' => '+8801711111111'])->assertSessionHasNoErrors();
        $this->assertSame($referrer->id, User::where('email', 'karim@example.com')->first()->referred_by);
    }

    public function test_unknown_or_own_reference_phone_is_rejected(): void
    {
        $this->register(['reference_phone' => '01799999999'])->assertSessionHasErrors('reference_phone');
        $this->register(['reference_phone' => '01812345678'])->assertSessionHasErrors('reference_phone');
    }

    public function test_three_layer_commission_on_delivery_once(): void
    {
        Settings::set('shipping_inside_dhaka', 100); // shipping excluded
        $c = User::factory()->create(['partner_since' => now()]);
        $b = User::factory()->create(['referred_by' => $c->id, 'partner_since' => now()]);
        $a = User::factory()->create(['referred_by' => $b->id]);
        $customer = User::factory()->create(['referred_by' => $a->id]);

        $order = $this->advance($this->order($customer, 100, 20), OrderStatus::Confirmed, OrderStatus::Shipped, OrderStatus::Delivered); // 2000
        $this->assertEquals(10.00, $a->fresh()->wallet_balance); // 0.5%
        $this->assertEquals(5.00, $b->fresh()->wallet_balance);  // 0.25%
        $this->assertEquals(5.00, $c->fresh()->wallet_balance);  // 0.25%
        $this->assertEquals(0, $customer->fresh()->wallet_balance);

        app(WalletService::class)->creditReferral($order);
        $this->assertEquals(10.00, $a->fresh()->wallet_balance);
        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $c->id, 'order_id' => $order->id, 'level' => 3, 'note' => 'রেফারেল বোনাস']);
        $this->assertDatabaseCount('wallet_transactions', 3);
    }

    public function test_referral_loop_does_not_pay_twice_or_pay_buyer(): void
    {
        $a = User::factory()->create();
        $customer = User::factory()->create(['referred_by' => $a->id]);
        $a->update(['referred_by' => $customer->id]); // loop

        $this->advance($this->order($customer, 100, 20), OrderStatus::Confirmed, OrderStatus::Shipped, OrderStatus::Delivered);
        $this->assertEquals(10.00, $a->fresh()->wallet_balance);
        $this->assertEquals(0, $customer->fresh()->wallet_balance);
    }

    public function test_no_referral_credit_for_returned_order(): void
    {
        $referrer = User::factory()->create();
        $customer = User::factory()->create(['referred_by' => $referrer->id]);
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 50]);

        $order = $this->advance($this->order($customer, 100, 10, $product), OrderStatus::Confirmed, OrderStatus::Shipped, OrderStatus::Returned);

        $this->assertSame(OrderStatus::Returned, $order->status);
        $this->assertNotNull($order->returned_at);
        $this->assertEquals(0, $order->due_amount);
        $this->assertSame(50, $product->fresh()->stock_qty);
        $this->assertEquals(0, $referrer->fresh()->wallet_balance);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'type' => 'return', 'quantity' => 10]);
    }

    public function test_steadfast_cancelled_after_shipping_marks_returned(): void
    {
        Settings::set('steadfast_enabled', true);
        Settings::set('steadfast_api_key', 'k');
        Settings::set('steadfast_secret_key', 's');
        Http::fake([
            '*/create_order' => Http::response(['status' => 200, 'consignment' => ['consignment_id' => 1, 'tracking_code' => 'T', 'status' => 'in_review', 'cod_amount' => 500]]),
            '*/status_by_cid/*' => Http::response(['status' => 200, 'delivery_status' => 'cancelled']),
        ]);
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->advance($this->order(User::factory()->create(), 100, 5), OrderStatus::Confirmed);
        $order = app(SteadfastService::class)->send($order);
        $order = app(SteadfastService::class)->refresh($order->fresh());

        $this->assertSame(OrderStatus::Returned, $order->fresh()->status);
    }

    public function test_admin_edits_order_items_price_and_delivery_charge(): void
    {
        $a = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 100]);
        $b = Product::factory()->create(['base_price' => 50, 'moq' => 1, 'stock_qty' => 100]);
        $order = $this->advance($this->order(User::factory()->create(), 100, 10, $a), OrderStatus::Confirmed);
        $this->assertSame(90, $a->fresh()->stock_qty);

        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('editOrder', [
                'items' => [
                    ['product_id' => $a->id, 'quantity' => 4, 'unit_price' => 95],
                    ['product_id' => $b->id, 'quantity' => 2, 'unit_price' => 50],
                ],
                'discount' => 10, 'shipping_charge' => 150,
                'shipping_name' => 'New Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Chattogram',
                'shipping_area' => 'outside_dhaka',
            ])->assertHasNoActionErrors();

        $order->refresh();
        $this->assertEquals(480, $order->subtotal);
        $this->assertEquals(620, $order->total);
        $this->assertEquals(620, $order->due_amount);
        $this->assertSame('New Shop', $order->shipping_name);
        $this->assertCount(2, $order->items);
        $this->assertSame(96, $a->fresh()->stock_qty);
        $this->assertSame(98, $b->fresh()->stock_qty);
    }

    public function test_delivered_order_cannot_be_edited(): void
    {
        $order = $this->advance($this->order(User::factory()->create(), 100, 2), OrderStatus::Confirmed, OrderStatus::Shipped, OrderStatus::Delivered);
        $this->expectException(ValidationException::class);
        app(OrderService::class)->update($order, [['product_id' => $order->items[0]->product_id, 'quantity' => 1, 'unit_price' => 1]], []);
    }

    public function test_shipping_note_shows_on_invoice_and_wallet_api(): void
    {
        $customer = User::factory()->create();
        $order = $this->order($customer, 100, 2);
        $this->actingAs($customer)->get(route('orders.invoice', $order))->assertOk()->assertSee('ওজনের উপর');
        $this->actingAs($customer)->getJson('/api/v1/wallet')->assertOk()->assertJsonPath('data.referral_percent', 0.5);
    }
}
