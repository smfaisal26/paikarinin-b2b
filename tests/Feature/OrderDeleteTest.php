<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrderDeleteTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    private function order(User $customer, Product $product, int $qty): Order
    {
        return app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => $qty]], $this->ship, PaymentMethod::Cod);
    }

    private function advance(Order $order, OrderStatus ...$to): Order
    {
        foreach ($to as $s) {
            $order = app(OrderService::class)->changeStatus($order->fresh(), $s);
        }

        return $order->fresh();
    }

    public function test_deleting_delivered_order_restocks_and_reverses_rewards(): void
    {
        Settings::set('points_enabled', true);
        Settings::set('points_per_amount', 100);
        $referrer = User::factory()->create();
        $customer = User::factory()->create(['referred_by' => $referrer->id]);
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 50, 'track_stock' => true]);

        $order = $this->advance($this->order($customer, $product, 20), OrderStatus::Confirmed, OrderStatus::Shipped, OrderStatus::Delivered);
        $this->assertEquals(30, $product->fresh()->stock_qty);
        $this->assertGreaterThan(0, $customer->fresh()->points_balance);
        $this->assertGreaterThan(0, (float) $referrer->fresh()->wallet_balance);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        app(OrderService::class)->delete($order, 'ভুল অর্ডার');
        app(OrderService::class)->delete($order, 'আবার'); // second call must not double-reverse

        $this->assertEquals(50, $product->fresh()->stock_qty);
        $this->assertEquals(0, $customer->fresh()->points_balance);
        $this->assertEquals(0.0, (float) $referrer->fresh()->wallet_balance);
        $this->assertNull(Order::find($order->id));
        $trashed = Order::withTrashed()->find($order->id);
        $this->assertSame($admin->id, $trashed->deleted_by);
        $this->assertSame('ভুল অর্ডার', $trashed->delete_reason);
        $this->assertTrue(ActivityLog::where('action', 'order.deleted')->exists());

        $this->actingAs($customer)->get('/my-orders')->assertOk()->assertDontSee($order->order_number);
    }

    public function test_cancelled_order_is_not_restocked_twice(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 50, 'track_stock' => true]);
        $order = $this->advance($this->order($customer, $product, 5), OrderStatus::Cancelled);
        $this->assertEquals(50, $product->fresh()->stock_qty);

        $this->actingAs(User::factory()->admin()->create());
        app(OrderService::class)->delete($order, 'cleanup');
        $this->assertEquals(50, $product->fresh()->stock_qty);
    }

    public function test_admin_deletes_from_view_page_and_staff_needs_permission(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 50]);
        $order = $this->order($customer, $product, 2);

        $staff = User::factory()->staff()->create(['permissions' => ['orders.courier']]);
        Livewire::actingAs($staff)->test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('deleteOrder');

        Livewire::actingAs(User::factory()->admin()->create())->test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionVisible('deleteOrder')
            ->callAction('deleteOrder', ['reason' => 'টেস্ট'])
            ->assertHasNoActionErrors();
        $this->assertSoftDeleted($order);
    }

    public function test_bulk_delete_requires_reason(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 50]);
        $orders = collect([$this->order($customer, $product, 1), $this->order($customer, $product, 1)]);

        Livewire::actingAs(User::factory()->admin()->create())->test(ListOrders::class)
            ->callTableBulkAction('deleteOrders', $orders, ['reason' => 'ডুপ্লিকেট'])
            ->assertHasNoTableBulkActionErrors();
        $orders->each(fn ($o) => $this->assertSoftDeleted($o));
    }
}
