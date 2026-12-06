<?php

namespace Tests\Feature;

use App\Enums\ClaimStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\RewardClaims\Pages\ListRewardClaims;
use App\Models\Product;
use App\Models\Reward;
use App\Models\RewardClaim;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PointService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PointsAndExtrasTest extends TestCase
{
    use RefreshDatabase;

    private array $ship = ['shipping_name' => 'Shop', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'];

    private function deliveredOrder(User $customer, float $price, int $qty)
    {
        $product = Product::factory()->create(['base_price' => $price, 'moq' => 1, 'stock_qty' => 10000]);
        $orders = app(OrderService::class);
        $order = $orders->place($customer, [['product_id' => $product->id, 'quantity' => $qty]], $this->ship, PaymentMethod::Cod);
        foreach ([OrderStatus::Confirmed, OrderStatus::Shipped, OrderStatus::Delivered] as $s) {
            $orders->changeStatus($order->fresh(), $s);
        }

        return $order->fresh();
    }

    public function test_base_price_is_used_when_no_group_or_tier_price(): void
    {
        $customer = User::factory()->create(['customer_group_id' => null]);
        $order = $this->deliveredOrder($customer, 125.50, 4);
        $this->assertEquals(125.50, $order->items[0]->unit_price);
        $this->assertEquals(502, $order->subtotal);
    }

    public function test_delivered_order_earns_one_point_per_100_taka_once(): void
    {
        Settings::set('shipping_inside_dhaka', 80); // shipping does not earn points
        $customer = User::factory()->create();
        $order = $this->deliveredOrder($customer, 100, 25); // 2500 -> 25 points

        $this->assertSame(25, $customer->fresh()->points_balance);
        app(PointService::class)->awardForOrder($order); // idempotent
        $this->assertSame(25, $customer->fresh()->points_balance);
        $this->assertDatabaseHas('point_transactions', ['user_id' => $customer->id, 'order_id' => $order->id, 'points' => 25, 'type' => 'earned']);
    }

    public function test_claim_reserves_then_admin_approval_deducts_points_and_stock(): void
    {
        $customer = User::factory()->create();
        $this->deliveredOrder($customer, 100, 50); // 50 points
        $reward = Reward::create(['title' => 'মগ', 'points_required' => 30, 'stock' => 2]);

        $this->actingAs($customer)->post(route('rewards.claim', $reward))->assertSessionHasNoErrors();
        $claim = RewardClaim::first();
        $this->assertSame(ClaimStatus::Pending, $claim->status);
        $this->assertSame(50, $customer->fresh()->points_balance);
        $this->assertSame(20, app(PointService::class)->available($customer->fresh()));

        // Can't double-spend reserved points
        $this->actingAs($customer)->post(route('rewards.claim', $reward))->assertSessionHasErrors('reward');

        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(ListRewardClaims::class)
            ->callTableAction('approve', $claim, ['note' => 'দোকানে নিয়ে যান'])->assertHasNoTableActionErrors();

        $this->assertSame(ClaimStatus::Approved, $claim->fresh()->status);
        $this->assertSame(20, $customer->fresh()->points_balance);
        $this->assertSame(1, $reward->fresh()->stock);
        $this->assertDatabaseHas('point_transactions', ['user_id' => $customer->id, 'points' => -30, 'type' => 'redeemed']);
    }

    public function test_rejected_claim_keeps_points_and_rewards_page_renders(): void
    {
        $customer = User::factory()->create();
        app(PointService::class)->adjust($customer, 40, 'test');
        $reward = Reward::create(['title' => 'টি-শার্ট', 'points_required' => 40]);
        $claim = app(PointService::class)->claim($customer, $reward);
        app(PointService::class)->reject($claim, 'স্টক নেই');

        $this->assertSame(40, $customer->fresh()->points_balance);
        $this->actingAs($customer)->get(route('rewards.index'))->assertOk()->assertSee('টি-শার্ট')->assertSee('স্টক নেই');
        $this->expectException(ValidationException::class);
        app(PointService::class)->approve($claim->fresh());
    }

    public function test_unverified_customer_cannot_claim(): void
    {
        $customer = User::factory()->unverified()->create(['points_balance' => 100]);
        $reward = Reward::create(['title' => 'x', 'points_required' => 10]);
        $this->actingAs($customer)->post(route('rewards.claim', $reward))->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('reward_claims', 0);
    }

    public function test_points_api(): void
    {
        $customer = User::factory()->create(['points_balance' => 0]);
        app(PointService::class)->adjust($customer, 15, 'bonus');
        $reward = Reward::create(['title' => 'Cap', 'points_required' => 10]);
        $token = $customer->createToken('app')->plainTextToken;
        $h = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->getJson('/api/v1/points', $h)->assertOk()->assertJsonPath('data.balance', 15);
        $this->getJson('/api/v1/rewards', $h)->assertOk()->assertJsonPath('data.0.title', 'Cap');
        $this->postJson("/api/v1/rewards/{$reward->id}/claim", [], $h)->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->getJson('/api/v1/points', $h)->assertJsonPath('data.available', 5);
    }

    public function test_admin_can_open_points_pages_and_system_update(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['/admin/rewards', '/admin/rewards/create', '/admin/reward-claims', '/admin/point-transactions', '/admin/system-update'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        $staff = User::factory()->create(['role' => \App\Enums\Role::Staff]);
        $this->actingAs($staff)->get('/admin/reward-claims')->assertForbidden();
    }

    public function test_facebook_pixel_and_conversions_api(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $product = Product::factory()->create();
        $this->get(route('products.show', $product))->assertOk()->assertDontSee('fbevents.js');

        Settings::set('fb_pixel_id', '123456789012345');
        Settings::set('fb_capi_token', 'secret-token');
        $this->get(route('products.show', $product))->assertOk()->assertSee('fbevents.js')->assertSee("'ViewContent'", false);

        $customer = User::factory()->create(['phone' => '01712345678']);
        $this->actingAs($customer)->post(route('cart.add', $product), ['qty' => $product->moq]);
        $this->actingAs($customer)->get(route('cart.index'))->assertSee('AddToCart');
        $this->actingAs($customer)->post(route('checkout.place'), $this->ship + ['payment_method' => 'cod'])->assertRedirect();

        Http::assertSent(function ($req) {
            $event = $req['data'][0];

            return str_contains($req->url(), 'v26.0/123456789012345/events') && $req['access_token'] === 'secret-token'
                && $event['event_name'] === 'Purchase' && str_starts_with($event['event_id'], 'order-PK')
                && $event['user_data']['ph'][0] === hash('sha256', '8801712345678');
        });
        $this->assertNotSame('secret-token', \App\Models\Setting::where('key', 'fb_capi_token')->value('value')); // encrypted
    }

    public function test_logged_in_user_downloads_all_images_and_sees_copy_button(): void
    {
        Storage::fake('public');
        $a = UploadedFile::fake()->image('a.jpg')->store('products', 'public');
        $b = UploadedFile::fake()->image('b.png')->store('products', 'public');
        $product = Product::factory()->create(['image' => $a, 'gallery' => [$b], 'description' => "লাইন ১\nলাইন ২"]);

        $this->get(route('products.show', $product))->assertDontSee('সব ছবি ডাউনলোড')->assertDontSee('data-copy-target', false);
        $this->get(route('products.images', $product))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('products.show', $product))->assertSee('সব ছবি ডাউনলোড (2টি)')->assertSee('data-copy-target', false);
        $res = $this->actingAs($user)->get(route('products.images', $product))->assertOk();
        $this->assertStringContainsString('.zip', $res->headers->get('content-disposition'));

        $single = Product::factory()->create(['image' => $a, 'gallery' => []]);
        $this->assertStringContainsString('.jpg', $this->actingAs($user)->get(route('products.images', $single))->headers->get('content-disposition'));
    }
}
