<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $orders;

    private array $ship = ['shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = app(OrderService::class);
    }

    private function place(User $customer, array $lines, PaymentMethod $m = PaymentMethod::Cod, ?User $actor = null, ...$rest)
    {
        return $this->orders->place($customer, $lines, $this->ship, $m, $actor, ...$rest);
    }

    public function test_customer_places_order_with_tier_price_shipping_and_stock_movement(): void
    {
        Settings::set('shipping_inside_dhaka', 60);
        $customer = User::factory()->create();
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 10, 'stock_qty' => 500]);
        $product->priceTiers()->create(['min_qty' => 50, 'price' => 90]);

        $order = $this->place($customer, [['product_id' => $product->id, 'quantity' => 30], ['product_id' => $product->id, 'quantity' => 30]]);

        $this->assertSame(1, $order->items->count()); // duplicate lines merged
        $this->assertEquals(90, $order->items[0]->unit_price);
        $this->assertEquals(5400, $order->subtotal);
        $this->assertEquals(5460, $order->total);
        $this->assertEquals(5460, $order->due_amount);
        $this->assertStringStartsWith('PK', $order->order_number);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(440, $product->fresh()->stock_qty);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'quantity' => -60, 'balance_after' => 440, 'type' => 'order']);
    }

    public function test_moq_and_stock_are_enforced(): void
    {
        Settings::set('allow_backorder', false); // these checks need the stock limit on
        $customer = User::factory()->create();
        $product = Product::factory()->create(['moq' => 10, 'stock_qty' => 15]);

        foreach ([5, 20] as $qty) {
            try {
                $this->place($customer, [['product_id' => $product->id, 'quantity' => $qty]]);
                $this->fail("qty {$qty} should fail");
            } catch (ValidationException) {
            }
        }
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(15, $product->fresh()->stock_qty);
    }

    public function test_unverified_customer_cannot_order_but_staff_can_order_for_them(): void
    {
        $customer = User::factory()->unverified()->create();
        $staff = User::factory()->staff()->create();
        $product = Product::factory()->create(['base_price' => 100]);

        $this->expectException(ValidationException::class);
        try {
            $this->place($customer, [['product_id' => $product->id, 'quantity' => 1]]);
        } finally {
            $this->actingAs($staff);
            $order = $this->place($customer, [['product_id' => $product->id, 'quantity' => 2]], PaymentMethod::Cod, $staff, 'web', null, 50.0, 0.0);
            $this->assertSame('staff', $order->source);
            $this->assertSame($staff->id, $order->created_by);
            $this->assertEquals(150, $order->total); // 200 - 50 discount + 0 shipping
            $this->assertTrue(ActivityLog::where('user_id', $staff->id)->where('action', 'order.created')->exists());
        }
    }

    public function test_credit_limit_is_enforced(): void
    {
        Settings::set('payment_methods', ['cod', 'credit']);
        $customer = User::factory()->create(['credit_limit' => 1000]);
        $product = Product::factory()->create(['base_price' => 100]);

        $this->place($customer, [['product_id' => $product->id, 'quantity' => 8]], PaymentMethod::Credit); // 800 due
        $this->assertEquals(800, $customer->outstandingDue());

        $this->expectException(ValidationException::class);
        $this->place($customer, [['product_id' => $product->id, 'quantity' => 3]], PaymentMethod::Credit); // would be 1100
    }

    public function test_disabled_payment_method_is_rejected_for_customers(): void
    {
        Settings::set('payment_methods', ['cod']);
        $customer = User::factory()->create(['credit_limit' => 10000]);
        $product = Product::factory()->create();

        $this->expectException(ValidationException::class);
        $this->place($customer, [['product_id' => $product->id, 'quantity' => 1]], PaymentMethod::Credit);
    }

    public function test_payments_update_due_and_status(): void
    {
        $customer = User::factory()->create();
        $order = $this->place($customer, [['product_id' => Product::factory()->create(['base_price' => 100])->id, 'quantity' => 10]]);

        $this->actingAs(User::factory()->admin()->create());
        $this->orders->recordPayment($order, 400, 'bkash', 'TRX1');
        $this->assertSame(PaymentStatus::Partial, $order->fresh()->payment_status);
        $this->assertEquals(600, $order->fresh()->due_amount);

        $this->orders->recordPayment($order->fresh(), 600, 'cash');
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertEquals(0, $customer->outstandingDue());

        $this->expectException(ValidationException::class);
        $this->orders->recordPayment($order->fresh(), 1, 'cash'); // overpayment
    }

    public function test_status_flow_and_cancel_restores_stock(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['stock_qty' => 100]);
        $order = $this->place($customer, [['product_id' => $product->id, 'quantity' => 10]]);
        $this->actingAs(User::factory()->staff()->create());

        $this->orders->changeStatus($order, OrderStatus::Confirmed);
        $this->assertNotNull($order->fresh()->confirmed_at);

        try {
            $this->orders->changeStatus($order->fresh(), OrderStatus::Delivered); // can't skip shipping
            $this->fail('invalid transition allowed');
        } catch (ValidationException) {
        }

        $this->orders->changeStatus($order->fresh(), OrderStatus::Cancelled, 'customer asked');
        $order = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertEquals(0, $order->due_amount);
        $this->assertSame(100, $product->fresh()->stock_qty);
        $this->assertEquals(0, $customer->outstandingDue());
    }
}
