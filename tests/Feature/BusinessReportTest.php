<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Pages\BusinessReport;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Filament\Widgets\ProfitOverview;
use App\Filament\Widgets\SalesCandleChart;
use App\Filament\Widgets\TopCustomersChart;
use App\Filament\Widgets\TopProductsChart;
use App\Models\Expense;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Services\OrderService;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BusinessReportTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    private function order(User $customer, Product $product, int $qty, float $discount = 0, bool $deliver = true)
    {
        $order = app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => $qty]], $this->ship, PaymentMethod::Cod, User::factory()->admin()->create(), discount: $discount);
        if ($deliver) {
            $order->update(['status' => OrderStatus::Delivered, 'delivered_at' => now()]);
        }

        return $order;
    }

    public function test_purchase_price_is_frozen_on_order_and_profit_subtracts_cost_and_expenses(): void
    {
        $customer = User::factory()->create(['business_name' => 'রহিম স্টোর']);
        $a = Product::factory()->create(['name' => 'Shirt', 'base_price' => 100, 'purchase_price' => 70, 'moq' => 1, 'stock_qty' => 100]);
        $b = Product::factory()->create(['name' => 'Pant', 'base_price' => 200, 'moq' => 1, 'stock_qty' => 100]); // no cost entered

        $o1 = $this->order($customer, $a, 10, discount: 50);   // 1000 - 50, cost 700
        $this->assertEquals(70, $o1->items[0]->unit_cost);
        $this->order($customer, $b, 2);                           // 400, cost unknown
        $cancelled = $this->order($customer, $a, 5, deliver: false);
        app(OrderService::class)->changeStatus($cancelled, OrderStatus::Cancelled);
        $this->order($customer, $a, 7, deliver: false);            // not delivered yet: no profit
        $old = $this->order($customer, $a, 3, deliver: false);     // placed last month, delivered today
        $old->forceFill(['created_at' => now()->subMonths(2)])->save();
        $old->update(['status' => OrderStatus::Delivered, 'delivered_at' => now()]);

        $a->update(['purchase_price' => 90]);                     // later price change must not rewrite old profit
        Expense::create(['expense_date' => today(), 'category' => 'ভাড়া', 'title' => 'দোকান ভাড়া', 'amount' => 100]);
        Expense::create(['expense_date' => today()->subMonths(2), 'category' => 'ভাড়া', 'title' => 'পুরনো', 'amount' => 999]);

        $s = app(ReportService::class)->summary(today()->startOfMonth(), today());
        $this->assertSame(3, $s['orders']);
        $this->assertEquals(1650, $s['net_sales']);
        $this->assertEquals(910, $s['cost']);
        $this->assertEquals(740, $s['gross_profit']);
        $this->assertEquals(100, $s['expenses']);
        $this->assertEquals(640, $s['net_profit']);
        $this->assertEquals(['orders' => 1, 'sales' => 700.0], app(ReportService::class)->pendingDelivery());
        $this->assertSame(1, $s['missing_cost']);

        $top = app(ReportService::class)->products(today()->subDays(6), today(), 10);
        $this->assertSame('Shirt', $top[0]['name']);
        $this->assertEquals(390, $top[0]['profit']);
        $this->assertSame('Pant', $top[1]['name']);
        $this->assertSame('রহিম স্টোর', app(ReportService::class)->customers(today()->subDays(6), today(), 10)[0]['name']);
    }

    public function test_vendor_goods_cost_is_price_minus_commission(): void
    {
        $vendor = Vendor::create(['name' => 'V', 'phone' => '01700000000', 'commission_percent' => 10, 'status' => 'active']);
        $p = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 10, 'vendor_id' => $vendor->id, 'purchase_price' => 1]);
        $order = $this->order(User::factory()->create(), $p, 3);
        $this->assertEquals(90, $order->items[0]->unit_cost);
    }

    public function test_dashboard_widgets_and_every_report_render_for_admin(): void
    {
        $customer = User::factory()->create();
        $p = Product::factory()->create(['base_price' => 100, 'purchase_price' => 60, 'moq' => 1, 'stock_qty' => 50]);
        $this->order($customer, $p, 4);
        Expense::create(['expense_date' => today(), 'category' => 'বিদ্যুৎ বিল', 'title' => 'বিল', 'amount' => 50]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->get('/admin/expenses')->assertOk()->assertSee('বিদ্যুৎ বিল');
        $this->get('/admin/business-report')->assertOk()->assertSee('নিট লাভ');

        Livewire::actingAs($admin);
        Livewire::test(ProfitOverview::class)->assertSee('এই মাসের নিট লাভ')->assertSee('৳110');
        Livewire::test(SalesCandleChart::class)->assertSee('সেলস ক্যান্ডেল')->call('setPeriod', 'month')->assertSee('মাসিক');
        Livewire::test(TopProductsChart::class)->assertOk();
        Livewire::test(TopCustomersChart::class)->assertOk();

        $page = Livewire::test(BusinessReport::class);
        foreach (array_keys(BusinessReport::REPORTS) as $key) {
            $page->set('report', $key)->assertOk();
        }
        $page->set('report', 'products')->assertSee($p->name)->call('downloadCsv')->assertFileDownloaded();
        $page->call('setRange', 'last_month')->assertSet('from', today()->subMonthNoOverflow()->startOfMonth()->toDateString());
    }

    public function test_staff_needs_permission_for_expenses_reports_and_purchase_price(): void
    {
        $staff = User::factory()->staff()->create(['permissions' => []]);
        $this->actingAs($staff)->get('/admin/expenses')->assertForbidden();
        $this->get('/admin/business-report')->assertForbidden();
        $this->get('/admin/products/create')->assertOk()->assertDontSee('আমার ক্রয়মূল্য');
        $this->get('/admin')->assertOk()->assertDontSee('এই মাসের নিট লাভ');

        $staff->update(['permissions' => ['expenses.manage']]);
        $this->get('/admin/expenses')->assertOk();
        $this->get('/admin/business-report')->assertForbidden();

        $staff->update(['permissions' => ['reports.view']]);
        $this->get('/admin/business-report')->assertOk();
        $this->get('/admin/products/create')->assertOk()->assertSee('আমার ক্রয়মূল্য');
    }

    public function test_admin_creates_expense_from_panel(): void
    {
        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin);
        Livewire::test(ManageExpenses::class)
            ->callAction('create', ['expense_date' => today()->toDateString(), 'amount' => 500, 'category' => 'প্যাকেজিং', 'title' => 'পলি ব্যাগ', 'payment_method' => 'cash'])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('expenses', ['title' => 'পলি ব্যাগ', 'amount' => 500, 'created_by' => $admin->id]);
    }
}
