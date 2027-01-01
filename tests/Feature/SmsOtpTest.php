<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Models\User;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SmsOtpTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    private bool $gatewayDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('verification_method', 'sms');
        Settings::set('sms_api_url', 'https://sms.example.test/api/send?api_key={api_key}&senderid={sender_id}&number={number}&message={message}');
        Settings::set('sms_api_key', 'KEY123');
        Settings::set('sms_sender_id', 'PAIKARI');
        Http::fake(function (Request $request) {
            $this->sent[] = $request;
            if ($this->gatewayDown) {
                return Http::response('{"error_message":"Invalid API key"}');
            }

            return Http::response('{"response_code":202,"success_message":"SMS Submitted Successfully"}');
        });
    }

    private function codeFromLastSms(): string
    {
        $req = end($this->sent);
        parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);
        preg_match('/\d{6}/', $q['message'] ?? $req['message'] ?? '', $m);

        return $m[0];
    }

    private function register(): User
    {
        $this->post('/register', [
            'name' => 'Karim', 'email' => 'karim@example.com', 'phone' => '01812345678',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertRedirect(route('verification.notice'));

        return User::where('email', 'karim@example.com')->firstOrFail();
    }

    public function test_web_registration_sends_otp_instead_of_email_and_verifies(): void
    {
        Notification::fake();
        $user = $this->register();
        Notification::assertNotSentTo($user, VerifyEmail::class);
        $this->assertCount(1, $this->sent);
        $url = $this->sent[0]->url();
        $this->assertStringContainsString('number=8801812345678', $url);
        $this->assertStringContainsString('api_key=KEY123', $url);
        $this->assertStringContainsString('senderid=PAIKARI', $url);

        $this->get(route('verification.notice'))->assertOk()->assertSee('01812345678')->assertSee('ভেরিফিকেশন কোড');

        $this->post(route('verification.otp'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->post(route('verification.otp'), ['code' => $this->codeFromLastSms()])->assertRedirect(route('home'));
        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNotNull($user->phone_verified_at);
        $this->assertTrue($user->canViewPrices());
    }

    public function test_resend_cooldown_and_change_number(): void
    {
        $user = $this->register();
        $this->post(route('verification.send'))->assertSessionHasErrors('code'); // within 60s
        $this->assertCount(1, $this->sent);

        $this->travel(61)->seconds();
        $this->post(route('verification.send'))->assertSessionHasNoErrors();
        $this->assertCount(2, $this->sent);

        $this->travel(61)->seconds();
        $this->post(route('verification.phone'), ['phone' => '01998765432'])->assertSessionHasNoErrors();
        $this->assertSame('01998765432', $user->fresh()->phone);
        $this->assertStringContainsString('8801998765432', end($this->sent)->url());
        $this->post(route('verification.otp'), ['code' => $this->codeFromLastSms()])->assertRedirect(route('home'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_too_many_wrong_codes_expire_the_code(): void
    {
        $this->register();
        $code = $this->codeFromLastSms();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('verification.otp'), ['code' => $code === '111111' ? '222222' : '111111']);
        }
        $this->post(route('verification.otp'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_api_otp_flow(): void
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01712345678',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertCreated()->assertJsonPath('verification_method', 'sms')->assertJsonPath('user.email_verified', false);
        $token = $res->json('token');
        $this->getJson('/api/v1/settings')->assertJsonPath('data.verification_method', 'sms');

        $this->withToken($token)->getJson('/api/v1/orders')->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/auth/otp/verify', ['code' => '123'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/auth/otp/verify', ['code' => $this->codeFromLastSms()])
            ->assertOk()->assertJsonPath('user.email_verified', true)->assertJsonPath('user.phone_verified', true);
        $this->withToken($token)->getJson('/api/v1/orders')->assertOk();
    }

    public function test_post_method_and_gateway_failure(): void
    {
        Settings::set('sms_method', 'POST');
        Settings::set('sms_success_text', 'Successfully');
        $user = $this->register();
        $req = $this->sent[0];
        $this->assertSame('POST', $req->method());
        $this->assertSame('https://sms.example.test/api/send', $req->url());
        $this->assertSame('8801812345678', $req['number']);

        $this->gatewayDown = true;
        $this->travel(61)->seconds();
        $this->actingAs($user)->post(route('verification.send'))->assertSessionHasErrors('code');
    }

    public function test_email_mode_still_sends_link(): void
    {
        Settings::set('verification_method', 'email');
        Notification::fake();
        $user = $this->register();
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertCount(0, $this->sent);
        $this->get(route('verification.notice'))->assertOk()->assertSee('লিংক আবার পাঠান');
    }

    public function test_admin_settings_page_and_test_sms(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/manage-settings')->assertOk()->assertSee('অ্যাকাউন্ট ভেরিফিকেশন ও SMS');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ManageSettings::class)->callAction('testSms', ['phone' => '01711111111'])->assertNotified('SMS পাঠানো হয়েছে ✔');
        $this->assertStringContainsString('8801711111111', end($this->sent)->url());
    }

    public function test_settings_reject_url_without_placeholders(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ManageSettings::class)
            ->set('data.sms_api_url', 'https://sms.example.test/api?contacts=(CONTACT NUMBER)&msg=(MESSAGE)')
            ->call('save')->assertHasErrors(['data.sms_api_url']);
    }

    public function test_page_does_not_claim_a_code_was_sent_when_none_was(): void
    {
        $this->actingAs(User::factory()->unverified()->create(['phone' => '01812345678']));

        $this->get(route('verification.notice'))->assertOk()->assertDontSee('SMS করা হয়েছে')->assertDontSee('কোড আবার পাঠান');
        $this->post(route('verification.send'))->assertSessionHasNoErrors();
        $this->get(route('verification.notice'))->assertOk()->assertSee('SMS করা হয়েছে');
    }
}
