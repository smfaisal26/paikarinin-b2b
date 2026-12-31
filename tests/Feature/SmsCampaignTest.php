<?php

namespace Tests\Feature;

use App\Filament\Resources\SmsCampaigns\Pages\ManageSmsCampaigns;
use App\Filament\Resources\SmsMessages\Pages\ListSmsMessages;
use App\Models\CustomerGroup;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Sms\SmsCampaignSender;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SmsCampaignTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> number => message */
    private array $sent = [];

    private int $calls = 0;

    private bool $gatewayDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('sms_api_url', 'https://sms.example.test/send?number={number}&message={message}');
        Http::fake(function (Request $request) {
            $this->calls++;
            if ($this->gatewayDown) {
                return Http::response('{"response_code":1007,"error_message":"Balance Insufficient"}');
            }
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            $this->sent[$q['number']] = $q['message'];

            return Http::response('{"response_code":202,"error_message":""}');
        });
    }

    private function campaign(array $data = []): SmsCampaign
    {
        return SmsCampaign::create($data + ['message' => 'অফার', 'audience' => 'all', 'scheduled_at' => now()]);
    }

    private function send(): int
    {
        return app(SmsCampaignSender::class)->run();
    }

    public function test_admin_sends_to_every_active_customer_once(): void
    {
        User::factory()->create(['name' => 'রহিম', 'phone' => '01711111111']);
        User::factory()->create(['name' => 'করিম', 'phone' => '+8801722222222']);
        User::factory()->create(['phone' => '01711111111']); // same number twice
        User::factory()->create(['phone' => '12345']);
        User::factory()->create(['phone' => '01733333333', 'is_active' => false]);
        $admin = User::factory()->admin()->create(['phone' => '01744444444']);

        Livewire::actingAs($admin);
        Livewire::test(ManageSmsCampaigns::class)
            ->callAction('create', ['audience' => 'all', 'message' => 'প্রিয় {name}, নতুন অফার'])->assertHasNoActionErrors();
        $campaign = SmsCampaign::sole();
        $this->assertSame(2, $campaign->recipientCount());

        $this->assertSame(2, $this->send());
        ksort($this->sent);
        $this->assertSame(['8801711111111' => 'প্রিয় রহিম, নতুন অফার', '8801722222222' => 'প্রিয় করিম, নতুন অফার'], $this->sent);
        $this->assertSame('done', $campaign->fresh()->status);
        $this->assertSame(0, $this->send());
        $this->assertSame(2, $this->calls);

        Livewire::test(ManageSmsCampaigns::class)->assertCanSeeTableRecords([$campaign])->assertSee('2 / 2');
        Livewire::test(ListSmsMessages::class)->assertCanSeeTableRecords(SmsMessage::all());
    }

    public function test_scheduled_sms_waits_and_then_goes_out_after_a_page_view(): void
    {
        $this->campaign(['scheduled_at' => now()->addHours(2)]);
        User::factory()->create(['phone' => '01711111111']);
        $this->get('/login')->assertOk();
        $this->assertSame([], $this->sent);

        $this->travel(121)->minutes();
        $this->get('/login')->assertOk();
        $this->assertSame(['8801711111111'], array_map('strval', array_keys($this->sent)));
        $this->assertFalse(SmsCampaign::anyDue());
    }

    public function test_group_due_and_selected_audiences(): void
    {
        $group = CustomerGroup::create(['name' => 'VIP', 'slug' => 'vip']);
        $vip = User::factory()->create(['customer_group_id' => $group->id]);
        $debtor = User::factory()->create(['phone' => '01755555555']);
        foreach ([['pending', 1500], ['cancelled', 900]] as $i => [$status, $due]) {
            $debtor->orders()->create(['order_number' => 'PK'.$i, 'status' => $status, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
                'subtotal' => $due, 'total' => $due, 'due_amount' => $due, 'shipping_name' => 'x', 'shipping_phone' => '01755555555', 'shipping_address' => 'x', 'shipping_city' => 'Dhaka']);
        }

        $ids = fn (array $data) => (new SmsCampaign($data))->customers()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([$vip->id], $ids(['audience' => 'group', 'customer_group_id' => $group->id]));
        $this->assertSame([], $ids(['audience' => 'group']));
        $this->assertSame([$debtor->id], $ids(['audience' => 'due']));
        $this->assertSame([$vip->id], $ids(['audience' => 'selected', 'customer_ids' => [$vip->id]]));
        $this->assertSame([], $ids(['audience' => 'selected']));

        $this->campaign(['audience' => 'due', 'message' => 'বাকি {due} টাকা']);
        $this->send();
        $this->assertSame(['8801755555555' => 'বাকি 1,500 টাকা'], $this->sent);
    }

    public function test_failing_gateway_pauses_and_resume_continues(): void
    {
        User::factory()->count(8)->sequence(fn ($s) => ['phone' => '0171000000'.$s->index])->create();
        $campaign = $this->campaign();
        $this->gatewayDown = true;
        $this->send();
        $this->assertSame(5, $this->calls);
        $this->assertSame('paused', $campaign->fresh()->status);
        $this->assertStringContainsString('Balance Insufficient', $campaign->fresh()->error);
        $this->send();
        $this->assertSame(5, $this->calls);

        $this->gatewayDown = false;
        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(ManageSmsCampaigns::class)->callTableAction('resume', $campaign);
        $this->send();
        $this->assertCount(8, $this->sent);
        $this->assertSame('done', $campaign->fresh()->status);
    }

    public function test_stopped_or_interrupted_sms_are_not_sent_again(): void
    {
        $user = User::factory()->create(['phone' => '01711111111']);
        Livewire::actingAs(User::factory()->admin()->create());
        $campaign = $this->campaign(['scheduled_at' => now()->addMinute()]);
        Livewire::test(ManageSmsCampaigns::class)->callTableAction('stop', $campaign);
        $this->travel(2)->minutes();
        $this->send();

        $cut = $this->campaign(['status' => 'sending']);
        $message = $cut->messages()->create(['user_id' => $user->id, 'phone' => '01711111111', 'status' => 'sending']);
        $this->send();
        $this->assertSame('unknown', $message->fresh()->status);
        $this->assertSame('done', $cut->fresh()->status);
        $this->assertSame(0, $this->calls);
    }

    public function test_sending_again_schedules_a_copy(): void
    {
        Livewire::actingAs(User::factory()->admin()->create());
        $first = $this->campaign(['status' => 'done']);
        Livewire::test(ManageSmsCampaigns::class)
            ->callTableAction('again', $first, ['scheduled_at' => now()->addDay()->format('Y-m-d H:i:s')])->assertHasNoTableActionErrors();
        $this->assertSame(['অফার', 'scheduled'], [SmsCampaign::latest('id')->first()->message, SmsCampaign::latest('id')->first()->status]);
    }

    public function test_only_permitted_staff_can_open_it(): void
    {
        $this->actingAs(User::factory()->staff()->create())->get('/admin/sms')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create(['permissions' => ['sms.manage']]))->get('/admin/sms')->assertOk();
    }

    public function test_sms_parts(): void
    {
        $this->assertSame(1, SmsCampaign::parts(str_repeat('ক', 70)));
        $this->assertSame(2, SmsCampaign::parts(str_repeat('ক', 71)));
        $this->assertSame(1, SmsCampaign::parts(str_repeat('a', 160)));
        $this->assertSame(2, SmsCampaign::parts(str_repeat('a', 161)));
    }
}
