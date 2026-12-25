<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoicePreviousDueTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('shipping_inside_dhaka', 0);
        $this->orders = app(OrderService::class);
        $this->actingAs(User::factory()->admin()->create());
    }

    private function order(User $c, float $amount): Order
    {
        $product = Product::factory()->create(['base_price' => $amount, 'moq' => 1]);

        return $this->orders->place($c, [['product_id' => $product->id, 'quantity' => 1]], [
            'shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka',
        ], PaymentMethod::Cod);
    }

    public function test_new_invoice_shows_previous_due_and_total_due(): void
    {
        $c = User::factory()->create();
        $first = $this->order($c, 1000);
        $this->orders->recordPayment($first, 300, 'cash');
        $this->order(User::factory()->create(), 7777); // someone else's due must not leak in
        $second = $this->order($c, 500);

        $this->assertSame(700.0, $second->previousDue());
        $this->get(route('orders.invoice', $second))->assertOk()
            ->assertSeeInOrder(['এই ইনভয়েসের বাকি', '৳500.00', 'আগের বাকি', '৳700.00', 'মোট বাকি', '৳1,200.00']);
        // The older invoice does not pick up the newer order's due.
        $this->get(route('orders.invoice', $first))->assertOk()->assertDontSee('আগের বাকি');
        // The customer sees the same on their own invoice.
        $this->actingAs($c)->get(route('orders.invoice', $second))->assertOk()->assertSee('৳1,200.00');
    }

    public function test_paid_cancelled_and_deleted_orders_are_not_previous_due(): void
    {
        $c = User::factory()->create();
        $paid = $this->order($c, 1000);
        $cancelled = $this->order($c, 2000);
        $deleted = $this->order($c, 3000);
        $new = $this->order($c, 500);
        $this->assertSame(6000.0, $new->previousDue());

        $this->orders->recordPayment($paid, 1000, 'cash');
        $this->orders->changeStatus($cancelled, OrderStatus::Cancelled);
        $this->orders->delete($deleted, 'test');

        $this->assertSame(0.0, $new->previousDue());
        $this->get(route('orders.invoice', $new))->assertOk()->assertDontSee('আগের বাকি')->assertSee('৳500.00');
    }

    public function test_cancelled_invoice_does_not_show_previous_due(): void
    {
        $c = User::factory()->create();
        $this->order($c, 1000);
        $new = $this->order($c, 500);
        $this->orders->changeStatus($new, OrderStatus::Cancelled);

        $this->get(route('orders.invoice', $new->fresh()))->assertOk()->assertDontSee('আগের বাকি');
    }
}
