<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyAndDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_are_public(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('প্রাইভেসি পলিসি')->assertSee('Steadfast');
        $this->get('/account/delete')->assertOk()->assertSee('যা রেখে দেওয়া হবে')->assertSee('লগইন করুন');
    }

    public function test_customer_deletes_account_on_web_and_orders_are_kept(): void
    {
        $user = User::factory()->create(['password' => 'secret1234', 'phone' => '01711111111']);
        $order = app(OrderService::class)->place($user, [['product_id' => Product::factory()->create(['moq' => 1])->id, 'quantity' => 1]],
            ['shipping_name' => 'S', 'shipping_phone' => '01711111111', 'shipping_address' => 'D', 'shipping_area' => 'inside_dhaka'], PaymentMethod::Cod);

        $this->actingAs($user)->get('/account/delete')->assertSee('অ্যাকাউন্ট মুছে ফেলুন');
        $this->actingAs($user)->delete('/account/delete', ['password' => 'wrong', 'confirm' => 1])->assertSessionHasErrors('password');
        $this->actingAs($user)->delete('/account/delete', ['password' => 'secret1234', 'confirm' => 1])->assertRedirect('/account/delete');

        $this->assertGuest();
        $user->refresh();
        $this->assertFalse($user->is_active);
        $this->assertNotNull($user->account_deleted_at);
        $this->assertNull($user->phone);
        $this->assertStringEndsWith('@deleted.invalid', $user->email);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'customer_id' => $user->id]);
        $this->post('/login', ['email' => 'x', 'password' => 'secret1234'])->assertSessionHasErrors();
    }

    public function test_api_delete_account_requires_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['password' => 'secret1234']);
        $token = $user->createToken('app')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/delete-account', ['password' => 'nope'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/auth/delete-account', ['password' => 'secret1234'])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_admin_cannot_delete_through_customer_page(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'secret1234']);
        $this->actingAs($admin)->delete('/account/delete', ['password' => 'secret1234', 'confirm' => 1])->assertSessionHasErrors('password');
        $this->assertTrue($admin->fresh()->is_active);
    }
}
