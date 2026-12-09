<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Products\Pages\ListProducts as AdminListProducts;
use App\Filament\Resources\VendorPickups\Pages\ListVendorPickups;
use App\Filament\Resources\Vendors\Pages\EditVendor;
use App\Filament\Vendor\Pages\VendorProfile;
use App\Filament\Vendor\Resources\Orders\Pages\ListVendorOrders;
use App\Filament\Vendor\Resources\Orders\Pages\ViewVendorOrder;
use App\Filament\Vendor\Resources\Products\Pages\CreateProduct as VendorCreateProduct;
use App\Filament\Vendor\Resources\Products\Pages\EditProduct as VendorEditProduct;
use App\Filament\Vendor\Resources\Products\Pages\ListProducts as VendorListProducts;
use App\Filament\Widgets\CustomerCatalogOverview;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOrder;
use App\Services\OrderService;
use App\Services\VendorService;
use App\Support\Permissions;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class VendorPanelTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'Secret Shop', 'shipping_phone' => '01799999999', 'shipping_address' => 'Hidden Road 7, Dhaka', 'shipping_area' => 'inside_dhaka'];

    private function vendor(array $attrs = []): array
    {
        $vendor = Vendor::create(['name' => 'ভেন্ডর '.uniqid(), 'status' => 'active'] + $attrs);
        $user = User::factory()->create(['role' => Role::Vendor, 'vendor_id' => $vendor->id]);

        return [$vendor, $user];
    }

    private function vendorProduct(Vendor $vendor, array $attrs = []): Product
    {
        return Product::factory()->create(['vendor_id' => $vendor->id, 'approval_status' => 'approved', 'base_price' => 100, 'moq' => 1, 'stock_qty' => 50] + $attrs);
    }

    private function inVendorPanel(User $user): void
    {
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('vendor'));
    }

    public function test_panel_access_rules(): void
    {
        [$vendor, $vu] = $this->vendor();
        $this->actingAs($vu)->get('/vendor')->assertOk();
        $this->actingAs($vu)->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/vendor')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/vendor')->assertForbidden();

        $vendor->update(['status' => 'suspended']);
        $this->actingAs($vu->fresh())->get('/vendor')->assertForbidden();
    }

    public function test_vendor_pages_open(): void
    {
        [$vendor, $vu] = $this->vendor();
        $p = $this->vendorProduct($vendor);
        foreach (['/vendor', '/vendor/products', '/vendor/products/create', "/vendor/products/{$p->slug}/edit", '/vendor/orders', '/vendor/account'] as $url) {
            $this->actingAs($vu)->get($url)->assertOk();
        }
        $admin = User::factory()->admin()->create();
        foreach (['/admin/vendors', '/admin/vendors/create', "/admin/vendors/{$vendor->id}/edit", '/admin/vendor-transactions', '/admin/products'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_staff_permissions(): void
    {
        $staff = User::factory()->staff()->create(['permissions' => []]);
        $this->actingAs($staff)->get('/admin/vendors')->assertForbidden();
        $this->actingAs($staff)->get('/admin/vendor-transactions')->assertForbidden();

        $staff->update(['permissions' => Permissions::keys()]);
        $this->actingAs($staff->fresh())->get('/admin/vendors')->assertOk();
        $this->assertTrue($staff->fresh()->hasPermission('products.approve'));
        $this->assertTrue(User::factory()->admin()->create()->hasPermission('anything'));
    }

    public function test_vendor_cannot_see_other_vendor_products_or_orders(): void
    {
        [$a, $au] = $this->vendor();
        [$b] = $this->vendor();
        $bp = $this->vendorProduct($b);
        $customer = User::factory()->create();
        $order = app(OrderService::class)->place($customer, [['product_id' => $bp->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
        $bOrder = VendorOrder::where('vendor_id', $b->id)->firstOrFail();

        $this->actingAs($au)->get("/vendor/products/{$bp->slug}/edit")->assertNotFound();
        $this->actingAs($au)->get("/vendor/orders/{$bOrder->id}")->assertNotFound();

        $this->inVendorPanel($au);
        Livewire::test(VendorListProducts::class)->assertCanNotSeeTableRecords([$bp]);
        Livewire::test(ListVendorOrders::class)->assertCanNotSeeTableRecords([$bOrder]);
    }

    public function test_vendor_cannot_upload_svg_as_product_image(): void
    {
        [, $vu] = $this->vendor();
        $this->inVendorPanel($vu);
        Storage::fake('public');
        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        Livewire::test(VendorCreateProduct::class)->fillForm([
            'name' => 'SVG', 'sku' => 'SVG-1', 'unit' => 'পিস', 'base_price' => 500, 'moq' => 1, 'order_step' => 1, 'image' => $svg,
        ])->call('create')->assertHasFormErrors(['image']);
        $this->assertFalse(Product::where('sku', 'SVG-1')->exists());
    }

    public function test_new_vendor_product_waits_for_approval_and_content_edit_resubmits(): void
    {
        [$vendor, $vu] = $this->vendor();
        $this->inVendorPanel($vu);

        Livewire::test(VendorCreateProduct::class)->fillForm([
            'name' => 'লাল শাড়ি', 'sku' => 'SAREE-1', 'unit' => 'পিস', 'base_price' => 500, 'moq' => 2, 'order_step' => 1,
            'track_stock' => true, 'is_active' => true,
            'variants' => [['name' => 'লাল', 'price' => null, 'stock_qty' => 10, 'is_active' => true], ['name' => 'নীল', 'price' => 550, 'stock_qty' => 5, 'is_active' => true]],
        ])->call('create')->assertHasNoFormErrors();

        $p = Product::where('sku', 'SAREE-1')->firstOrFail();
        $this->assertSame($vendor->id, $p->vendor_id);
        $this->assertSame('pending', $p->approval_status);
        $this->assertSame(15, $p->stock_qty);
        $this->assertFalse(Product::active()->whereKey($p->id)->exists());
        $this->get('/products/'.$p->slug)->assertNotFound();

        // Admin approves → visible
        $this->actingAs(User::factory()->admin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(AdminListProducts::class)->callTableAction('approve', $p);
        $this->assertSame('approved', $p->fresh()->approval_status);
        $this->assertTrue(Product::active()->whereKey($p->id)->exists());

        // Vendor changes price → pending again
        $this->inVendorPanel($vu);
        Livewire::test(VendorEditProduct::class, ['record' => $p->slug])
            ->fillForm(['base_price' => 600])->call('save')->assertHasNoFormErrors();
        $this->assertSame('pending', $p->fresh()->approval_status);

        // Stock change via action does not need approval
        app(VendorService::class)->approve($p->fresh());
        $red = $p->variants()->where('name', 'লাল')->first();
        Livewire::test(VendorListProducts::class)
            ->callTableAction('adjustStock', $p, ['variant_id' => $red->id, 'type' => 'purchase', 'quantity' => 4]);
        $this->assertSame(14, $red->fresh()->stock_qty);
        $this->assertSame(19, $p->fresh()->stock_qty);
        $this->assertSame('approved', $p->fresh()->approval_status);
    }

    public function test_suspended_vendor_products_hidden(): void
    {
        [$vendor] = $this->vendor();
        $p = $this->vendorProduct($vendor);
        $this->assertTrue(Product::active()->whereKey($p->id)->exists());
        $vendor->update(['status' => 'suspended']);
        $this->assertFalse(Product::active()->whereKey($p->id)->exists());
        $this->get('/products/'.$p->slug)->assertNotFound();
    }

    public function test_variant_order_price_stock_and_required_choice(): void
    {
        [$vendor] = $this->vendor(['commission_percent' => 10]);
        $p = $this->vendorProduct($vendor);
        $v1 = ProductVariant::create(['product_id' => $p->id, 'name' => 'XL', 'price' => 120, 'stock_qty' => 10]);
        $v2 = ProductVariant::create(['product_id' => $p->id, 'name' => 'M', 'stock_qty' => 5]);
        $this->assertSame(15, $p->fresh()->stock_qty);
        $customer = User::factory()->create();

        try {
            app(OrderService::class)->place($customer, [['product_id' => $p->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
            $this->fail('variant should be required');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('ভ্যারিয়েশন', collect($e->errors())->flatten()->implode(' '));
        }

        $order = app(OrderService::class)->place($customer, [
            ['product_id' => $p->id, 'variant_id' => $v1->id, 'quantity' => 2],
            ['product_id' => $p->id, 'variant_id' => $v2->id, 'quantity' => 3],
        ], $this->ship, PaymentMethod::Cod);

        $this->assertCount(2, $order->items);
        $this->assertEquals(240, $order->items->firstWhere('variant_id', $v1->id)->line_total);
        $this->assertEquals(300, $order->items->firstWhere('variant_id', $v2->id)->line_total);
        $this->assertSame('XL', $order->items->firstWhere('variant_id', $v1->id)->variant_name);
        $this->assertSame(8, $v1->fresh()->stock_qty);
        $this->assertSame(2, $v2->fresh()->stock_qty);
        $this->assertSame(10, $p->fresh()->stock_qty);
        $this->assertSame(1, VendorOrder::where('order_id', $order->id)->count());

        // Cancel returns variant stock
        app(OrderService::class)->changeStatus($order, OrderStatus::Cancelled);
        $this->assertSame(10, $v1->fresh()->stock_qty);
        $this->assertSame(15, $p->fresh()->stock_qty);
    }

    public function test_vendor_order_view_hides_customer_and_payment_data(): void
    {
        [$vendor, $vu] = $this->vendor();
        [$other] = $this->vendor();
        $mine = $this->vendorProduct($vendor, ['name' => 'আমার পণ্য']);
        $theirs = $this->vendorProduct($other, ['name' => 'অন্য ভেন্ডরের পণ্য']);
        $customer = User::factory()->create(['name' => 'Gopon Kaster', 'email' => 'gopon@example.com']);
        $order = app(OrderService::class)->place($customer, [
            ['product_id' => $mine->id, 'quantity' => 3], ['product_id' => $theirs->id, 'quantity' => 1],
        ], $this->ship, PaymentMethod::Cod);
        $order->update(['courier' => 'steadfast', 'courier_consignment_id' => 'CN-777', 'courier_tracking_code' => 'TRK777', 'courier_status' => 'in_review']);
        $vo = VendorOrder::where('vendor_id', $vendor->id)->firstOrFail();

        $html = $this->actingAs($vu)->get("/vendor/orders/{$vo->id}")->assertOk()->getContent();
        $this->assertStringContainsString($order->order_number, $html);
        $this->assertStringContainsString('আমার পণ্য', $html);
        $this->assertStringContainsString('TRK777', $html);
        $this->assertStringContainsString('CN-777', $html);
        foreach (['Gopon Kaster', 'gopon@example.com', 'Secret Shop', '01799999999', 'Hidden Road', 'অন্য ভেন্ডরের পণ্য', number_format((float) $order->total, 2), 'COD'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "leaked: {$secret}");
        }
        $list = $this->actingAs($vu)->get('/vendor/orders')->assertOk()->getContent();
        $this->assertStringNotContainsString('Gopon Kaster', $list);
        $this->assertStringNotContainsString('01799999999', $list);

        $this->actingAs(User::factory()->admin()->create())->get("/admin/orders/{$order->order_number}")->assertOk()->assertSee('ভেন্ডর প্যাকিং');
        $this->actingAs(User::factory()->admin()->create())->get("/admin/products/{$mine->slug}/edit")->assertOk();

        // vendor can't open customer invoice
        $this->actingAs($vu)->get(route('orders.invoice', $order))->assertNotFound();

        // status flow
        $this->inVendorPanel($vu);
        Livewire::test(ViewVendorOrder::class, ['record' => $vo->id])
            ->callAction('packing', ['status' => 'ready', 'packing_note' => '২ কার্টন']);
        $this->assertSame('ready', $vo->fresh()->status);
        $this->assertSame('২ কার্টন', $vo->fresh()->packing_note);
    }

    public function test_finance_credit_on_delivery_return_and_payout(): void
    {
        [$vendor, $vu] = $this->vendor(['commission_percent' => 10]);
        $p = $this->vendorProduct($vendor, ['base_price' => 200]);
        $own = Product::factory()->create(['base_price' => 50, 'moq' => 1, 'stock_qty' => 50]);
        $customer = User::factory()->create();
        $order = app(OrderService::class)->place($customer, [['product_id' => $p->id, 'quantity' => 5], ['product_id' => $own->id, 'quantity' => 2]], $this->ship, PaymentMethod::Cod);

        foreach ([OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered] as $s) {
            $order = app(OrderService::class)->changeStatus($order->fresh(), $s);
        }
        // vendor line total minus 10% commission; Paikarinin's own product not counted
        $gross = (float) $order->items->firstWhere('product_id', $p->id)->line_total;
        $net = round($gross * 0.9, 2);
        $this->assertEquals($net, $vendor->fresh()->balance);
        app(VendorService::class)->creditSales($order->fresh()); // idempotent
        $this->assertEquals($net, $vendor->fresh()->balance);

        $this->actingAs(User::factory()->admin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(EditVendor::class, ['record' => $vendor->id])
            ->callAction('payout', ['amount' => 100, 'reference' => 'BKASH-1']);
        $this->assertEquals($net - 100, $vendor->fresh()->balance);
        Livewire::test(EditVendor::class, ['record' => $vendor->id])
            ->callAction('adjust', ['amount' => -50, 'note' => 'ড্যামেজ']);
        $this->assertEquals($net - 150, $vendor->fresh()->balance);

        $this->assertDatabaseHas('vendor_transactions', ['vendor_id' => $vendor->id, 'type' => 'sale', 'gross' => $gross, 'commission' => round($gross * 0.1, 2)]);
        $this->actingAs($vu)->get('/vendor/account')->assertOk()->assertSee('BKASH-1');
    }

    public function test_returned_after_credit_is_reversed(): void
    {
        [$vendor] = $this->vendor(['commission_percent' => 20]);
        $p = $this->vendorProduct($vendor);
        $order = app(OrderService::class)->place(User::factory()->create(), [['product_id' => $p->id, 'quantity' => 10]], $this->ship, PaymentMethod::Cod);
        app(VendorService::class)->creditSales($order);
        $net = round((float) $order->items->first()->line_total * 0.8, 2);
        $this->assertEquals($net, $vendor->fresh()->balance);
        app(VendorService::class)->reverseSales($order);
        $this->assertEquals(0, $vendor->fresh()->balance);
        $this->assertDatabaseHas('vendor_transactions', ['vendor_id' => $vendor->id, 'type' => 'return', 'amount' => -$net]);
    }

    public function test_web_cart_with_variants(): void
    {
        [$vendor] = $this->vendor();
        $p = $this->vendorProduct($vendor);
        $v = ProductVariant::create(['product_id' => $p->id, 'name' => 'সবুজ', 'stock_qty' => 9]);
        $customer = User::factory()->create();

        $this->actingAs($customer)->get('/products/'.$p->slug)->assertOk()->assertSee('সবুজ');
        $this->actingAs($customer)->post(route('cart.add', $p), ['qty' => 2])->assertSessionHasErrors('variant_id');
        $this->actingAs($customer)->post(route('cart.add', $p), ['qty' => 2, 'variant_id' => $v->id])->assertRedirect(route('cart.index'));
        $this->actingAs($customer)->get(route('cart.index'))->assertOk()->assertSee('সবুজ');
        $this->actingAs($customer)->getJson(route('products.quote', [$p, $v->id]).'?qty=2')->assertOk()->assertJsonPath('unit_price', 100);

        $this->actingAs($customer)->post(route('checkout.place'), [
            'shipping_name' => 'X', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka', 'payment_method' => 'cod',
        ])->assertRedirect();
        $order = Order::latest('id')->first();
        $this->assertSame($v->id, $order->items->first()->variant_id);
        $this->assertSame(7, $v->fresh()->stock_qty);
    }

    public function test_public_vendor_registration_is_auto_approved(): void
    {
        $this->get('/')->assertSee('VENDOR REGISTRATION')->assertSee('VENDOR LOGIN');
        $this->get(route('vendor.register'))->assertOk();
        $this->post(route('vendor.register'), [
            'shop_name' => 'রহিম ট্রেডার্স', 'name' => 'Rahim', 'phone' => '01712345678', 'email' => 'Rahim@Example.com',
            'pickup_address' => 'চকবাজার, ঢাকা', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'terms' => '1',
        ])->assertRedirect('/vendor');

        $user = User::where('email', 'rahim@example.com')->firstOrFail();
        $this->assertTrue($user->isVendor());
        $this->assertSame('active', $user->vendor->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->get('/vendor')->assertOk();

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(CustomerCatalogOverview::class)->assertSee('মোট ভেন্ডর');
    }

    public function test_vendor_registration_validates(): void
    {
        $this->post(route('vendor.register'), ['shop_name' => 'X'])->assertSessionHasErrors(['name', 'phone', 'email', 'pickup_address', 'password', 'terms']);
        $this->assertSame(0, Vendor::count());
    }

    public function test_per_product_commission_and_profile_password_change(): void
    {
        [$vendor, $vu] = $this->vendor(['commission_percent' => 10]);
        $this->inVendorPanel($vu);
        Livewire::test(VendorCreateProduct::class)->fillForm([
            'name' => 'কমিশন পণ্য', 'sku' => 'COM-1', 'unit' => 'পিস', 'base_price' => 100, 'moq' => 1, 'order_step' => 1,
            'track_stock' => true, 'stock_qty' => 10, 'is_active' => true, 'commission_percent' => 5,
        ])->call('create')->assertHasNoFormErrors();
        $p = Product::where('sku', 'COM-1')->firstOrFail();
        $this->assertEquals(5, $p->commissionRate());
        $p->update(['approval_status' => 'approved']);

        $plain = $this->vendorProduct($vendor);
        $this->assertEquals(10, $plain->commissionRate());

        $order = app(OrderService::class)->place(User::factory()->create(), [['product_id' => $p->id, 'quantity' => 2]], $this->ship, PaymentMethod::Cod);
        $this->assertEquals(5, $order->items->first()->commission_percent);
        app(VendorService::class)->creditSales($order);
        $gross = (float) $order->items->first()->line_total;
        $this->assertEquals(round($gross * 0.95, 2), $vendor->fresh()->balance);

        // profile page shows default commission and changes password
        $this->get('/vendor/profile')->assertOk()->assertSee('10%')->assertSee('পাসওয়ার্ড পরিবর্তন');
        Livewire::test(VendorProfile::class)
            ->fillForm(['password' => 'newpass123', 'passwordConfirmation' => 'newpass123', 'currentPassword' => 'password'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('newpass123', $vu->fresh()->password));
    }

    public function test_order_status_menu_and_tabs(): void
    {
        [$vendor] = $this->vendor();
        $p = $this->vendorProduct($vendor);
        $o1 = app(OrderService::class)->place(User::factory()->create(), [['product_id' => $p->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
        $o2 = app(OrderService::class)->place(User::factory()->create(), [['product_id' => $p->id, 'quantity' => 1]], $this->ship, PaymentMethod::Cod);
        app(OrderService::class)->changeStatus($o2, OrderStatus::Cancelled);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/orders')->assertOk()->assertSee('1. অপেক্ষমাণ')->assertSee('7. রিটার্ন')->assertSee('tab=cancelled', false);
        $this->actingAs($admin)->get('/admin/orders?tab=cancelled')->assertOk();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListOrders::class)
            ->set('activeTab', 'cancelled')->assertCanSeeTableRecords([$o2])->assertCanNotSeeTableRecords([$o1])
            ->set('activeTab', 'pending')->assertCanSeeTableRecords([$o1])->assertCanNotSeeTableRecords([$o2]);
    }

    public function test_vendor_pickup_to_warehouse_flow(): void
    {
        [$v1, $vu1] = $this->vendor(['phone' => '01811111111', 'pickup_address' => 'Chawkbazar Lane 3']);
        [$v2] = $this->vendor(['pickup_address' => 'Islampur 9']);
        $p1 = $this->vendorProduct($v1, ['name' => 'পণ্য এক']);
        $p2 = $this->vendorProduct($v2, ['name' => 'পণ্য দুই']);
        $order = app(OrderService::class)->place(User::factory()->create(['name' => 'Gopon Kaster']), [
            ['product_id' => $p1->id, 'quantity' => 4], ['product_id' => $p2->id, 'quantity' => 2],
        ], $this->ship, PaymentMethod::Cod);
        app(OrderService::class)->changeStatus($order, OrderStatus::Confirmed);
        $vo1 = VendorOrder::where('vendor_id', $v1->id)->firstOrFail();
        $vo2 = VendorOrder::where('vendor_id', $v2->id)->firstOrFail();
        $this->assertSame('pending', $vo1->fresh()->pickup_status);
        $vo1->update(['status' => 'ready', 'ready_at' => now()]);
        $vo2->update(['status' => 'ready', 'ready_at' => now()]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/vendor-pickups')->assertOk()->assertSee('পিকআপ / ওয়্যারহাউজ')->assertSee('Chawkbazar Lane 3');
        $print = $this->actingAs($admin)->get(route('admin.pickup-list'))->assertOk()->getContent();
        foreach (['Chawkbazar Lane 3', 'Islampur 9', 'পণ্য এক', 'পণ্য দুই', $order->order_number, '01811111111'] as $want) {
            $this->assertStringContainsString($want, $print);
        }
        foreach (['Gopon Kaster', 'Secret Shop', '01799999999', 'Hidden Road'] as $secret) {
            $this->assertStringNotContainsString($secret, $print);
        }
        $one = $this->actingAs($admin)->get(route('admin.pickup-list', ['vendor' => $v1->id]))->getContent();
        $this->assertStringNotContainsString('Islampur 9', $one);

        // permission
        $staff = User::factory()->create(['role' => Role::Staff, 'permissions' => ['orders.courier']]);
        $this->actingAs($staff)->get(route('admin.pickup-list'))->assertForbidden();
        $this->actingAs($vu1)->get(route('admin.pickup-list'))->assertForbidden();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);
        Livewire::test(ListVendorPickups::class)
            ->assertCanSeeTableRecords([$vo1, $vo2])
            ->callTableAction('receive', $vo1, ['pickup_issue' => '১ পিস কম']);
        $vo1->refresh();
        $this->assertSame('received', $vo1->pickup_status);
        $this->assertSame($admin->id, $vo1->received_by);
        $this->assertSame('১ পিস কম', $vo1->pickup_issue);
        $this->assertSame(1, $order->fresh()->pendingPickupCount());
        $this->assertFalse(Order::warehouseReady()->whereKey($order->id)->exists());

        Livewire::test(ListVendorPickups::class)
            ->set('activeTab', 'waiting')->assertCanSeeTableRecords([$vo2])->assertCanNotSeeTableRecords([$vo1])
            ->callTableBulkAction('receiveMany', [$vo2]);
        $this->assertTrue(Order::warehouseReady()->whereKey($order->id)->exists());

        Livewire::test(ListOrders::class)->set('activeTab', 'warehouse_ready')->assertCanSeeTableRecords([$order]);
        $this->get('/admin/orders?tab=warehouse_ready')->assertOk()->assertSee('কুরিয়ারে পাঠানোর জন্য প্রস্তুত');

        // vendor sees pickup state + issue note, still no customer data
        $html = $this->actingAs($vu1)->get("/vendor/orders/{$vo1->id}")->assertOk()->getContent();
        $this->assertStringContainsString('ওয়্যারহাউজে পৌঁছেছে', $html);
        $this->assertStringContainsString('১ পিস কম', $html);
        $this->assertStringNotContainsString('Gopon Kaster', $html);
    }
}
