<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\AdvanceService;
use App\Services\OrderService;
use App\Services\ReportService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdvanceBalanceTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $orders;

    private array $ship = ['shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('shipping_inside_dhaka', 0);
        Settings::set('payment_methods', ['cod', 'credit']);
        $this->orders = app(OrderService::class);
        $this->actingAs(User::factory()->admin()->create());
    }

    private function order(User $c, float $price = 100, int $qty = 10, PaymentMethod $m = PaymentMethod::Cod)
    {
        return $this->orders->place($c, [['product_id' => Product::factory()->create(['base_price' => $price, 'moq' => 1])->id, 'quantity' => $qty]], $this->ship, $m);
    }

    public function test_overpayment_goes_to_advance_and_raises_available_credit(): void
    {
        $c = User::factory()->create(['credit_limit' => 2000]);
        $order = $this->order($c); // 1000

        $this->orders->recordPayment($order, 1500, 'bkash', 'TX1');

        $order->refresh();
        $this->assertEquals(1000, $order->paid_amount);
        $this->assertEquals(0, $order->due_amount);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertEquals(500, $c->fresh()->advance_balance);
        $this->assertEquals(2500, $c->fresh()->availableCredit());
        $this->assertDatabaseHas('advance_transactions', ['customer_id' => $c->id, 'type' => 'overpayment', 'amount' => 500, 'order_id' => $order->id]);

        // Cash report shows the real 1500 collected, not the internal move.
        $rows = app(ReportService::class)->payments(now()->subDay(), now());
        $this->assertEquals([['method' => 'bkash', 'count' => 1, 'amount' => 1500.0]], $rows->all());
    }

    public function test_advance_is_used_on_next_order(): void
    {
        $c = User::factory()->create();
        $this->orders->recordPayment($this->order($c), 1300, 'cash'); // 300 extra

        $next = $this->order($c, 50, 10); // 500
        $this->assertEquals(300, $next->fresh()->paid_amount);
        $this->assertEquals(200, $next->fresh()->due_amount);
        $this->assertSame(PaymentStatus::Partial, $next->fresh()->payment_status);
        $this->assertEquals(0, $c->fresh()->advance_balance);
    }

    public function test_credit_order_can_use_advance_on_top_of_limit(): void
    {
        $c = User::factory()->create(['credit_limit' => 500]);
        $this->orders->recordPayment($this->order($c, 10, 10), 600, 'cash'); // 100 order, 500 extra

        $order = $this->order($c, 100, 9, PaymentMethod::Credit); // 900 > limit 500, but 500 + 500 advance covers
        $this->assertEquals(400, $order->fresh()->due_amount);

        $this->expectException(ValidationException::class);
        $this->order($c, 100, 2, PaymentMethod::Credit); // only 100 credit left
    }

    public function test_cancelled_order_payment_returns_to_advance(): void
    {
        $c = User::factory()->create();
        $order = $this->order($c);
        $this->orders->recordPayment($order, 400, 'cash');

        $this->orders->changeStatus($order, OrderStatus::Cancelled);

        $this->assertEquals(0, $order->fresh()->paid_amount);
        $this->assertEquals(400, $c->fresh()->advance_balance);
    }

    public function test_edit_down_moves_extra_to_advance(): void
    {
        $c = User::factory()->create();
        $order = $this->order($c);
        $this->orders->recordPayment($order, 1000, 'cash');
        $item = $order->items()->first();

        $this->orders->update($order->fresh(), [['product_id' => $item->product_id, 'quantity' => 6, 'unit_price' => 100]], []);

        $this->assertEquals(600, $order->fresh()->paid_amount);
        $this->assertEquals(400, $c->fresh()->advance_balance);
    }

    public function test_admin_adjusts_advance_but_not_below_zero(): void
    {
        $c = User::factory()->create();
        app(AdvanceService::class)->adjust($c, 700, 'আগাম বিকাশ');
        app(AdvanceService::class)->adjust($c, -200, 'ফেরত');
        $this->assertEquals(500, $c->fresh()->advance_balance);

        $this->expectException(ValidationException::class);
        app(AdvanceService::class)->adjust($c, -600, 'বেশি');
    }

    public function test_edit_up_uses_existing_advance_balance(): void
    {
        $c = User::factory()->create();
        app(AdvanceService::class)->adjust($c, 300, 'আগাম');
        $order = $this->order($c, 100, 5); // 500, advance 300 used at placing
        $this->assertEquals(200, $order->fresh()->due_amount);
        $this->orders->recordPayment($order->fresh(), 200, 'cash');
        app(AdvanceService::class)->adjust($c, 250, 'আরও আগাম');
        $item = $order->items()->first();

        $this->orders->update($order->fresh(), [['product_id' => $item->product_id, 'quantity' => 7, 'unit_price' => 100]], []);

        $this->assertEquals(0, $order->fresh()->due_amount);
        $this->assertEquals(50, $c->fresh()->advance_balance);
    }

    public function test_cash_report_lists_manual_advance_deposits_and_refunds(): void
    {
        $c = User::factory()->create();
        app(AdvanceService::class)->adjust($c, 700, 'আগাম বিকাশ');
        app(AdvanceService::class)->adjust($c, -200, 'ফেরত');
        $order = $this->order($c, 100, 5); // paid fully from advance: not new money
        $this->orders->recordPayment($order->fresh(), 100, 'rocket');

        $rows = app(ReportService::class)->payments(today(), today())->keyBy('method');

        $this->assertEquals(700, $rows['advance_deposit']['amount']);
        $this->assertEquals(-200, $rows['advance_refund']['amount']);
        $this->assertEquals(100, $rows['rocket']['amount']);
        $this->assertFalse($rows->has('advance'));
        $this->assertSame('রকেট', Payment::methodLabel('rocket'));
        $this->assertSame('কুরিয়ার COD', Payment::methodLabel('courier_cod'));
    }

    public function test_backfill_moves_old_overpayments_to_advance(): void
    {
        $c = User::factory()->create();
        $order = $this->order($c); // 1000
        $cancelled = $this->order($c);
        // Old data: paid above total without the advance logic.
        foreach ([$order, $cancelled] as $o) {
            $o->payments()->create(['customer_id' => $c->id, 'amount' => 1200, 'method' => 'bank', 'paid_at' => now()]);
            $o->refreshPaymentTotals();
            $o->save();
        }
        $cancelled->forceFill(['status' => OrderStatus::Cancelled])->save();

        (require database_path('migrations/2026_12_19_100000_backfill_overpaid_orders_to_advance.php'))->up();
        (require database_path('migrations/2026_12_19_100000_backfill_overpaid_orders_to_advance.php'))->up(); // idempotent

        $this->assertEquals(200, $c->fresh()->advance_balance);
        $this->assertEquals(1000, $order->fresh()->paid_amount);
        $this->assertEquals(1200, $cancelled->fresh()->paid_amount);
    }
}
