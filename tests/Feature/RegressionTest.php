<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Product;
use App\Models\User;
use App\Services\Courier\SteadfastService;
use App\Services\OrderService;
use App\Services\WalletService;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Bugs found in the review on 2026-12-07. */
class RegressionTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'S', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    public function test_mixed_case_email_can_register_and_log_in(): void
    {
        Notification::fake();
        $this->post('/register', [
            'name' => 'Karim', 'email' => ' Karim@Example.COM ', 'phone' => '01812345678',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'karim@example.com']);
        $this->post('/logout');

        $this->post('/login', ['email' => 'KARIM@example.com', 'password' => 'secret1234'])->assertRedirect(route('home'));
    }

    public function test_validation_messages_are_in_bangla(): void
    {
        $this->post('/register', [])->assertSessionHasErrors(['email' => 'ইমেইল দিতে হবে।']);
    }

    public function test_settings_are_read_once_per_request(): void
    {
        Product::factory()->count(20)->create(['is_featured' => true]);
        $user = User::factory()->create();

        DB::enableQueryLog();
        $this->actingAs($user)->get('/products')->assertOk();
        $cacheQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'cache'))->count();

        $this->assertLessThanOrEqual(2, $cacheQueries);
    }

    public function test_settings_change_is_visible_immediately(): void
    {
        $this->assertSame(['cod'], Settings::get('payment_methods'));
        Settings::set('payment_methods', ['cod', 'credit']);
        $this->assertSame(['cod', 'credit'], Settings::get('payment_methods'));
    }

    public function test_staff_sees_error_when_order_breaks_rules(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $customer = User::factory()->create();
        $product = Product::factory()->create(['moq' => 10, 'stock_qty' => 100]);

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'customer_id' => $customer->id, 'shipping_name' => 'S', 'shipping_phone' => '01712345678',
                'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka', 'payment_method' => 'cod',
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
            ])
            ->call('create')
            ->assertNotified('অর্ডার তৈরি হয়নি');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_staff_sees_error_on_overpayment(): void
    {
        $order = app(OrderService::class)->place(User::factory()->create(), [['product_id' => Product::factory()->create(['base_price' => 100])->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ViewOrder::class, ['record' => $order->order_number])
            ->callAction('recordPayment', ['amount' => 100, 'method' => 'cash'])
            ->assertHasNoActionErrors();

        $this->assertEquals(0, $order->fresh()->due_amount);
    }

    public function test_customer_with_orders_cannot_be_deleted(): void
    {
        $customer = User::factory()->create();
        app(OrderService::class)->place($customer, [['product_id' => Product::factory()->create()->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
        $this->actingAs(User::factory()->admin()->create());

        $this->assertFalse(CustomerResource::canDelete($customer));
        $this->assertTrue(CustomerResource::canDelete(User::factory()->create()));
    }

    public function test_partial_delivery_from_manual_refresh_does_not_record_full_cod(): void
    {
        Settings::set('steadfast_enabled', true);
        Settings::set('steadfast_api_key', 'k');
        Settings::set('steadfast_secret_key', 's');
        Http::fake([
            '*/create_order' => Http::response(['status' => 200, 'consignment' => ['consignment_id' => 9, 'tracking_code' => 'T9', 'status' => 'in_review']]),
            '*/status_by_cid/*' => Http::response(['status' => 200, 'delivery_status' => 'partial_delivered']),
        ]);
        $order = app(OrderService::class)->place(User::factory()->create(), [['product_id' => Product::factory()->create(['base_price' => 100])->id, 'quantity' => 5]], $this->ship, PaymentMethod::Cod);
        $this->actingAs(User::factory()->admin()->create());
        app(OrderService::class)->changeStatus($order, OrderStatus::Confirmed);
        $order = app(SteadfastService::class)->send($order->fresh());

        $order = app(SteadfastService::class)->refresh($order);

        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(0, $order->payments()->count());
        $this->assertEquals(500, $order->due_amount);
    }

    public function test_admin_cannot_use_storefront_cart(): void
    {
        $product = Product::factory()->create();
        $this->actingAs(User::factory()->admin()->create())
            ->from(route('products.show', $product))
            ->post(route('cart.add', $product), ['qty' => 1])
            ->assertSessionHasErrors('qty');
        $this->assertSame([], session('cart', []));
    }

    public function test_unverified_customer_can_see_orders_staff_placed_for_them(): void
    {
        $customer = User::factory()->unverified()->create();
        $this->actingAs($staff = User::factory()->staff()->create());
        $order = app(OrderService::class)->place($customer, [['product_id' => Product::factory()->create()->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod, $staff);

        $this->actingAs($customer)->get('/my-orders')->assertOk()->assertSee($order->order_number);
        $this->actingAs($customer)->get(route('orders.show', $order))->assertOk();
    }

    public function test_admin_order_page_shows_real_amounts(): void
    {
        $order = app(OrderService::class)->place(User::factory()->create(), [['product_id' => Product::factory()->create(['base_price' => 123.5])->id, 'quantity' => 4]], $this->ship, PaymentMethod::Cod);
        $this->actingAs(User::factory()->admin()->create())
            ->get("/admin/orders/{$order->order_number}")
            ->assertOk()->assertSee('৳494.00')->assertSee('৳123.50');
    }

    public function test_admin_delete_customer_action(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $plain = User::factory()->create(['name' => 'Plain Karim']);
        $buyer = User::factory()->create(['name' => 'Buyer Rahim', 'phone' => '01755555555']);
        $order = app(OrderService::class)->place($buyer, [['product_id' => Product::factory()->create()->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);

        Livewire::test(ListCustomers::class)
            ->assertTableActionVisible('deleteCustomer', $plain)
            ->callTableAction('deleteCustomer', $plain)
            ->callTableAction('deleteCustomer', $buyer);

        $this->assertNull(User::find($plain->id));
        $buyer->refresh();
        $this->assertNotNull($buyer->account_deleted_at);
        $this->assertFalse($buyer->is_active);
        $this->assertNull($buyer->phone);
        $this->assertStringNotContainsString('Rahim', $buyer->name);
        $this->assertTrue($order->fresh()->exists);

        // wallet history keeps the record
        $earner = User::factory()->create(['name' => 'Wallet Jamal']);
        app(WalletService::class)->adjust($earner, 50, 'bonus');
        Livewire::test(ListCustomers::class)->callTableAction('deleteCustomer', $earner);
        $this->assertNotNull(User::find($earner->id)?->account_deleted_at);
        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $earner->id]);

        // staff cannot
        $this->actingAs(User::factory()->staff()->create());
        Livewire::test(ListCustomers::class)
            ->assertTableActionHidden('deleteCustomer', User::factory()->create());
    }
}
