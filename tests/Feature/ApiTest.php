<?php

namespace Tests\Feature;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_returns_token_and_sends_verification_email(): void
    {
        Notification::fake();
        $group = CustomerGroup::factory()->create(['is_default' => true]);

        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01712345678',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertCreated()->assertJsonPath('user.email_verified', false)->assertJsonPath('user.role', 'customer');

        $this->assertNotEmpty($res->json('token'));
        $user = User::where('email', 'rahim@example.com')->first();
        $this->assertSame($group->id, $user->customer_group_id);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_register_cannot_escalate_role(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'X', 'email' => 'x@example.com', 'phone' => '01712345678', 'role' => 'admin',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertCreated()->assertJsonPath('user.role', 'customer');
    }

    public function test_login_and_me(): void
    {
        $user = User::factory()->create(['password' => 'secret1234']);

        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'secret1234'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.can_view_prices', true);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create(['password' => 'secret1234', 'is_active' => false]);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'secret1234'])->assertUnprocessable();
    }

    public function test_products_hide_price_for_guests_and_show_for_verified(): void
    {
        $product = Product::factory()->create(['base_price' => 120]);

        $this->getJson('/api/v1/products')->assertOk()
            ->assertJsonPath('data.0.pricing.price_visible', false)
            ->assertJsonMissingPath('data.0.pricing.unit_price');

        $unverified = User::factory()->unverified()->create();
        $this->withToken($unverified->createToken('t')->plainTextToken)
            ->getJson("/api/v1/products/{$product->slug}")
            ->assertJsonPath('data.pricing.price_visible', false);

        $this->app['auth']->forgetGuards();
        $verified = User::factory()->create();
        $this->withToken($verified->createToken('t')->plainTextToken)
            ->getJson("/api/v1/products/{$product->slug}/quote?qty=3")
            ->assertJsonPath('data.unit_price', 120)
            ->assertJsonPath('data.total', 360);
    }

    public function test_inactive_products_are_hidden(): void
    {
        $product = Product::factory()->create(['is_active' => false]);
        $this->getJson("/api/v1/products/{$product->slug}")->assertNotFound();
        $this->getJson('/api/v1/products')->assertJsonCount(0, 'data');
    }
}
