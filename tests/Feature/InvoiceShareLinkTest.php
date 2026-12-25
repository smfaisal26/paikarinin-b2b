<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceShareLinkTest extends TestCase
{
    use RefreshDatabase;

    private function order(User $customer): Order
    {
        $product = Product::factory()->create(['base_price' => 500, 'moq' => 1]);

        return app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => 1]], [
            'shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka',
        ], PaymentMethod::Cod);
    }

    public function test_guest_opens_invoice_with_share_link_only(): void
    {
        $customer = User::factory()->create();
        $order = $this->order($customer);
        $other = $this->order($customer);

        $this->get($order->invoiceUrl())->assertOk()->assertSee($order->order_number)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertGuest();

        // Order numbers are sequential, so the number alone, a wrong key or another order's key must not open it.
        $plain = route('orders.invoice', $order);
        foreach ([$plain, $plain.'?k=wrong', $plain.'?k[]=x', $plain.'?k='.$other->invoiceKey()] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_plain_link_sends_staff_and_owner_to_the_share_link(): void
    {
        $customer = User::factory()->create();
        $order = $this->order($customer);
        $plain = route('orders.invoice', $order);

        $this->actingAs($customer)->get($plain)->assertRedirect($order->invoiceUrl());
        $this->actingAs(User::factory()->admin()->create())->get($plain)->assertRedirect($order->invoiceUrl());
        $this->actingAs(User::factory()->create())->get($plain)->assertNotFound();
    }

    public function test_deleted_order_invoice_is_gone(): void
    {
        $order = $this->order(User::factory()->create());
        $url = $order->invoiceUrl();
        $order->delete();

        $this->get($url)->assertNotFound();
    }
}
