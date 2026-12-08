<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Vendor\Resources\Products\Pages\CreateProduct as VendorCreateProduct;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AiDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('ai_enabled', true);
        Settings::set('ai_api_key', 'sk-ant-test');
        Http::fake(function (Request $request) {
            $this->sent[] = $request;
            if ($this->status !== 200) {
                return Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], $this->status);
            }

            return Http::response(['content' => [
                ['type' => 'thinking', 'thinking' => ''],
                ['type' => 'text', 'text' => "**সুতির শাড়ি** দোকানের জন্য।\n\n• নরম কাপড়"],
            ], 'stop_reason' => 'end_turn']);
        });
    }

    private function action(): TestAction
    {
        return TestAction::make('aiDescription')->schemaComponent('description');
    }

    public function test_admin_fills_description_from_name_and_short_description(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'সুতির শাড়ি', 'short_description' => 'নরম সুতি, ৫ রঙে'])
            ->callAction($this->action())
            ->assertSchemaStateSet(['description' => "সুতির শাড়ি দোকানের জন্য।\n\n• নরম কাপড়"]);

        $this->assertCount(1, $this->sent);
        $req = $this->sent[0];
        $this->assertSame('https://api.anthropic.com/v1/messages', $req->url());
        $this->assertSame('sk-ant-test', $req->header('x-api-key')[0]);
        $this->assertSame('claude-opus-5-5', $req['model']);
        $this->assertStringContainsString('নরম সুতি, ৫ রঙে', $req['messages'][0]['content']);
    }

    public function test_needs_name_and_short_description_first(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'সুতির শাড়ি'])
            ->callAction($this->action())
            ->assertSchemaStateSet(['description' => null]);

        $this->assertCount(0, $this->sent);
    }

    public function test_bad_key_shows_error_and_keeps_text(): void
    {
        $this->status = 401;
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'সুতির শাড়ি', 'short_description' => 'নরম সুতি'])
            ->callAction($this->action())
            ->assertSchemaStateSet(['description' => null])
            ->assertNotified('লেখা যায়নি');
    }

    public function test_button_hidden_when_off(): void
    {
        Settings::set('ai_enabled', false);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateProduct::class)->assertDontSee('AI দিয়ে লিখুন');
        Settings::set('ai_enabled', true);
        Livewire::test(CreateProduct::class)->assertSee('AI দিয়ে লিখুন');
    }

    public function test_vendor_form_has_the_button(): void
    {
        $vendor = Vendor::create(['name' => 'ভেন্ডর এ', 'status' => 'active']);
        $this->actingAs(User::factory()->create(['role' => Role::Vendor, 'vendor_id' => $vendor->id]));
        Filament::setCurrentPanel(Filament::getPanel('vendor'));

        Livewire::test(VendorCreateProduct::class)
            ->fillForm(['name' => 'লাল শাড়ি', 'short_description' => 'জর্জেট'])
            ->callAction($this->action())
            ->assertSchemaStateSet(['description' => "সুতির শাড়ি দোকানের জন্য।\n\n• নরম কাপড়"]);
    }
}
