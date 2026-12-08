<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_date_and_customer_product_counts(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 10:00', 'Asia/Dhaka'));
        User::factory()->create();                                   // verified customer
        User::factory()->unverified()->create();                     // pending
        Product::factory()->count(3)->create(['category_id' => Category::factory()->create()->id]);

        $this->assertSame(1, User::pendingCustomers()->count());

        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(\App\Filament\Widgets\TodayDate::class)->assertSee('সোমবার')->assertSee('৭ ডিসেম্বর ২০২৬');
        Livewire::test(\App\Filament\Widgets\CustomerCatalogOverview::class)
            ->assertSee('মোট কাস্টমার')->assertSee('পেন্ডিং কাস্টমার')->assertSee('মোট পণ্য');
    }

    public function test_product_unit_must_come_from_settings_list(): void
    {
        \App\Support\Settings::set('product_units', ['পিস', 'গজ']);
        $this->assertSame(['পিস' => 'পিস', 'গজ' => 'গজ', 'ডজন' => 'ডজন'],
            \App\Filament\Resources\Products\ProductResource::unitOptions('ডজন'));
    }

    public function test_customer_cannot_access_admin_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_admin_can_open_every_admin_page(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);
        $customer = User::factory()->create(['customer_group_id' => CustomerGroup::factory()->create()->id]);

        foreach ([
            '/admin', '/admin/products', '/admin/products/create', "/admin/products/{$product->slug}/edit",
            '/admin/categories', '/admin/categories/create', '/admin/customer-groups', '/admin/customer-groups/create',
            '/admin/customers', '/admin/customers/create', "/admin/customers/{$customer->id}/edit",
            '/admin/staff', '/admin/staff/create', '/admin/manage-settings',
            '/admin/orders', '/admin/orders/create', '/admin/stock-movements', '/admin/activity-logs',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_staff_cannot_open_admin_only_pages(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->get('/admin/products')->assertOk();
        $this->actingAs($staff)->get('/admin/customers')->assertOk();
        $this->actingAs($staff)->get('/admin/staff')->assertForbidden();
        $this->actingAs($staff)->get('/admin/customer-groups')->assertForbidden();
        $this->actingAs($staff)->get('/admin/manage-settings')->assertForbidden();
        $this->actingAs($staff)->get('/admin/activity-logs')->assertForbidden();
        $this->actingAs($staff)->get('/admin/orders')->assertOk();
        $this->actingAs($staff)->get('/admin/orders/create')->assertOk();
    }

    public function test_admin_can_create_product_with_group_price_and_tiers(): void
    {
        $admin = User::factory()->admin()->create();
        $gold = CustomerGroup::factory()->create();
        $this->actingAs($admin);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'চালের বস্তা', 'sku' => 'RICE-25', 'unit' => 'কেজি', 'base_price' => 1500, 'moq' => 5,
                'order_step' => 1, 'track_stock' => true, 'stock_qty' => 100, 'is_active' => true,
                'groupPrices' => [['customer_group_id' => $gold->id, 'price' => 1400]],
                'priceTiers' => [['min_qty' => 20, 'price' => 1450, 'customer_group_id' => null]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('sku', 'RICE-25')->firstOrFail();
        $this->assertNotEmpty($product->slug);
        $this->assertEquals(1400, $product->groupPrices->first()->price);
        $this->assertSame(20, $product->priceTiers->first()->min_qty);
    }

    public function test_staff_creates_order_on_behalf_and_manages_it(): void
    {
        $staff = User::factory()->staff()->create();
        $customer = User::factory()->unverified()->create();
        $product = Product::factory()->create(['base_price' => 100, 'stock_qty' => 50]);
        $this->actingAs($staff);

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'customer_id' => $customer->id, 'shipping_name' => 'Shop', 'shipping_phone' => '01712345678',
                'shipping_address' => 'Chattogram', 'shipping_area' => 'outside_dhaka', 'payment_method' => 'cod',
                'discount' => 10, 'items' => [['product_id' => $product->id, 'quantity' => 5]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = Order::firstOrFail();
        $this->assertEquals(490, $order->total);
        $this->assertSame($staff->id, $order->created_by);

        $this->get("/admin/orders/{$order->order_number}")->assertOk()->assertSee($order->order_number);

        Livewire::test(ViewOrder::class, ['record' => $order->order_number])
            ->callAction('changeStatus', ['status' => 'confirmed'])
            ->callAction('recordPayment', ['amount' => 490, 'method' => 'bkash', 'reference' => 'TX9']);

        $order->refresh();
        $this->assertSame('confirmed', $order->status->value);
        $this->assertSame('paid', $order->payment_status->value);
    }

    public function test_stock_adjustment_and_activity_log(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock_qty' => 10]);
        $this->actingAs($admin);

        Livewire::test(ListProducts::class)
            ->callTableAction('adjustStock', $product, ['type' => 'purchase', 'quantity' => 25, 'note' => 'new lot']);

        $this->assertSame(35, $product->fresh()->stock_qty);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'quantity' => 25, 'balance_after' => 35]);

        $product->update(['base_price' => 999]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'product.updated']);
    }
}
