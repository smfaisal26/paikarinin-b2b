<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Courier\SteadfastService;
use App\Services\OrderService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SteadfastTest extends TestCase
{
    use RefreshDatabase;

    private function configure(): void
    {
        Settings::set('steadfast_enabled', true);
        Settings::set('steadfast_api_key', 'test-api-key');
        Settings::set('steadfast_secret_key', 'test-secret');
        Settings::set('steadfast_webhook_token', 'hook-token');
    }

    private function confirmedOrder(): Order
    {
        $order = app(OrderService::class)->place(
            User::factory()->create(),
            [['product_id' => Product::factory()->create(['base_price' => 100])->id, 'quantity' => 5]],
            ['shipping_name' => 'Rahim Store', 'shipping_phone' => '+8801712345678', 'shipping_address' => 'Mirpur 10', 'shipping_city' => 'Dhaka', 'shipping_area' => 'inside_dhaka'],
            PaymentMethod::Cod,
        );
        $this->actingAs(User::factory()->admin()->create());

        return app(OrderService::class)->changeStatus($order, OrderStatus::Confirmed);
    }

    private function fakeCreate(): void
    {
        Http::fake([
            '*/create_order' => Http::response(['status' => 200, 'message' => 'Consignment has been created successfully.', 'consignment' => [
                'consignment_id' => 1424107, 'invoice' => 'X', 'tracking_code' => '15BAEB8A', 'status' => 'in_review', 'cod_amount' => 500,
            ]]),
            '*/status_by_cid/*' => Http::response(['status' => 200, 'delivery_status' => 'delivered']),
            '*/get_balance' => Http::response(['status' => 200, 'current_balance' => 4820]),
        ]);
    }

    public function test_secrets_are_encrypted_at_rest(): void
    {
        $this->configure();
        $raw = DB::table('settings')->where('key', 'steadfast_secret_key')->value('value');

        $this->assertStringNotContainsString('test-secret', $raw);
        $this->assertSame('test-secret', Settings::get('steadfast_secret_key'));
    }

    public function test_not_configured_means_no_sending(): void
    {
        $order = $this->confirmedOrder();
        $this->assertFalse(app(SteadfastService::class)->canSend($order));
    }

    public function test_send_order_to_steadfast(): void
    {
        $this->configure();
        $this->fakeCreate();
        $order = $this->confirmedOrder();

        $order = app(SteadfastService::class)->send($order);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/create_order')
            && $r->header('Api-Key')[0] === 'test-api-key'
            && $r->header('Secret-Key')[0] === 'test-secret'
            && $r['invoice'] === $order->order_number
            && $r['recipient_phone'] === '01712345678'
            && (float) $r['cod_amount'] === 500.0
            && $r['recipient_address'] === 'Mirpur 10, Dhaka');

        $this->assertSame('1424107', $order->courier_consignment_id);
        $this->assertSame('15BAEB8A', $order->courier_tracking_code);
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
        $this->assertSame('https://steadfast.com.bd/t/15BAEB8A', $order->trackingUrl());

        // Can't send twice
        $this->expectException(\RuntimeException::class);
        app(SteadfastService::class)->send($order->fresh());
    }

    public function test_refresh_delivered_marks_order_delivered_and_records_cod(): void
    {
        $this->configure();
        $this->fakeCreate();
        $order = app(SteadfastService::class)->send($this->confirmedOrder());

        $order = app(SteadfastService::class)->refresh($order);

        $this->assertSame('delivered', $order->courier_status);
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertEquals(0, $order->due_amount);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'method' => 'courier_cod', 'amount' => 500]);
    }

    public function test_webhook_requires_token_and_updates_order(): void
    {
        $this->configure();
        $this->fakeCreate();
        $order = app(SteadfastService::class)->send($this->confirmedOrder());
        $payload = ['notification_type' => 'delivery_status', 'consignment_id' => 1424107, 'invoice' => $order->order_number,
            'cod_amount' => 300, 'status' => 'partial_delivered', 'updated_at' => now()->toDateTimeString()];

        $this->postJson('/api/webhooks/steadfast', $payload)->assertUnauthorized();
        $this->postJson('/api/webhooks/steadfast', $payload, ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

        $this->postJson('/api/webhooks/steadfast', $payload, ['Authorization' => 'Bearer hook-token'])->assertOk();
        // Delivered twice: idempotent, payment recorded once
        $this->postJson('/api/webhooks/steadfast', $payload, ['Authorization' => 'Bearer hook-token'])->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertEquals(300, $order->paid_amount);
        $this->assertEquals(200, $order->due_amount);
        $this->assertSame(1, $order->payments()->count());

        $this->postJson('/api/webhooks/steadfast', ['notification_type' => 'payout', 'amount' => 10], ['Authorization' => 'Bearer hook-token'])
            ->assertOk()->assertJsonPath('message', 'ignored');
    }

    public function test_webhook_rejected_when_no_token_configured(): void
    {
        $this->postJson('/api/webhooks/steadfast', ['status' => 'delivered', 'consignment_id' => 1], ['Authorization' => 'Bearer '])
            ->assertUnauthorized();
    }

    public function test_wrong_keys_show_clear_error(): void
    {
        $this->configure();
        Http::fake(['*' => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->expectExceptionMessage('API কী বা সিক্রেট কী ভুল');
        app(SteadfastService::class)->balance();
    }

    public function test_admin_settings_page_saves_keys_without_exposing_them(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->configure();

        $page = Livewire::test(ManageSettings::class);
        $this->assertArrayNotHasKey('steadfast_secret_key', array_filter($page->get('data')));
        $page->assertDontSee('test-secret');

        // Blank secret = keep existing, new value = replace
        $page->set('data.steadfast_api_key', 'new-key')->call('save');
        $this->assertSame('new-key', Settings::get('steadfast_api_key'));
        $this->assertSame('test-secret', Settings::get('steadfast_secret_key'));

        Http::fake(['*/get_balance' => Http::response(['status' => 200, 'current_balance' => 4820])]);
        $page->callAction('testSteadfast')->assertNotified('Steadfast কানেক্টেড ✔');
    }

    public function test_admin_sends_order_from_order_page(): void
    {
        $this->configure();
        $this->fakeCreate();
        $order = $this->confirmedOrder();

        Livewire::test(ViewOrder::class, ['record' => $order->order_number])
            ->callAction('sendSteadfast', ['cod_amount' => 450, 'note' => 'Call before delivery']);

        $this->assertSame('steadfast', $order->fresh()->courier);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/create_order') && (float) $r['cod_amount'] === 450.0 && $r['note'] === 'Call before delivery');
    }
}
