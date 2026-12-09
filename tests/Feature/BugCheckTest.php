<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BugCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_copy_cannot_cancel_twice_and_restock_twice(): void
    {
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 50, 'track_stock' => true]);
        $order = app(OrderService::class)->place(User::factory()->create(), [['product_id' => $product->id, 'quantity' => 5]],
            ['shipping_name' => 'S', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'], PaymentMethod::Cod);
        $staleA = $order->fresh();
        $staleB = $order->fresh();

        app(OrderService::class)->changeStatus($staleA, OrderStatus::Cancelled);
        try {
            app(OrderService::class)->changeStatus($staleB, OrderStatus::Cancelled);
            $this->fail('second cancel should be rejected');
        } catch (ValidationException) {
        }
        $this->assertEquals(50, $product->fresh()->stock_qty);
    }

    public function test_changing_phone_on_account_page_clears_phone_verification(): void
    {
        $user = User::factory()->create(['phone' => '01711111111']);
        $user->forceFill(['phone_verified_at' => now()])->save();

        $this->actingAs($user)->put('/account', ['name' => $user->name, 'phone' => '01722222222'])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->phone_verified_at);
        $this->assertSame('01722222222', $user->fresh()->phone);
    }
}
