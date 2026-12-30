<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WebTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_pages_render_and_hide_price_for_guests(): void
    {
        $cat = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $cat->id, 'base_price' => 777, 'is_featured' => true]);

        // With decimals: a bare '777' can turn up by chance in the random CSRF token.
        $this->get('/')->assertOk()->assertSee($product->name)->assertDontSee('777.00');
        $this->get('/products?category='.$cat->slug)->assertOk()->assertSee($product->name);
        $this->get('/products?q='.urlencode($product->sku))->assertOk()->assertSee($product->name);
        $this->get(route('products.show', $product))->assertOk()->assertDontSee('777.00')->assertSee('লগইন');
    }

    public function test_verified_customer_sees_price(): void
    {
        $product = Product::factory()->create(['base_price' => 777]);
        $this->actingAs(User::factory()->create())->get(route('products.show', $product))->assertOk()->assertSee('777.00');
    }

    public function test_registration_and_email_verification_flow(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Karim', 'email' => 'karim@example.com', 'phone' => '01812345678',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'karim@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($url)->assertRedirect(route('home'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_login_redirects_by_role_and_blocks_inactive(): void
    {
        $customer = User::factory()->create(['password' => 'secret1234']);
        $this->post('/login', ['email' => $customer->email, 'password' => 'secret1234'])->assertRedirect(route('home'));
        $this->post('/logout');

        $staff = User::factory()->staff()->create(['password' => 'secret1234']);
        $this->post('/login', ['email' => $staff->email, 'password' => 'secret1234'])->assertRedirect('/admin');
        $this->post('/logout');

        $blocked = User::factory()->create(['password' => 'secret1234', 'is_active' => false]);
        $this->post('/login', ['email' => $blocked->email, 'password' => 'secret1234'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_account_page_updates_profile(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/account')->assertOk();
        $this->actingAs($user)->put('/account', ['name' => 'New Name', 'phone' => '01912345678'])->assertSessionHasNoErrors();
        $this->assertSame('New Name', $user->fresh()->name);
    }
}
