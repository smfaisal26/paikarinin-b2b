<?php

namespace Tests\Feature;

use App\Filament\Resources\SeminarGuests\Pages\ListSeminarGuests;
use App\Models\SeminarGuest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SeminarGuestTest extends TestCase
{
    use RefreshDatabase;

    private string $url = 'http://digitalskill.localhost/seminar';

    private function guest(array $data = []): array
    {
        return $data + ['name' => 'রহিম', 'phone' => '01712345678', 'whatsapp' => '01812345678', 'address' => 'মিরপুর, ঢাকা', 'occupation' => 'ছাত্র'];
    }

    public function test_visitor_registers_without_login_and_admin_sees_the_guest(): void
    {
        $this->get($this->url)->assertOk()->assertSee('WhatsApp নাম্বার');
        $this->post($this->url, $this->guest(['phone' => '+88০১৭১২-৩৪৫৬৭৮']))->assertRedirect($this->url.'/thanks');
        $this->get($this->url.'/thanks')->assertOk()->assertSee('রেজিস্ট্রেশন সম্পন্ন')
            ->assertSee('https://www.facebook.com/groups/digitalskill27/', false);

        $guest = SeminarGuest::sole();
        $this->assertSame('01712345678', $guest->phone);

        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(ListSeminarGuests::class)
            ->assertCanSeeTableRecords([$guest])
            ->callAction('export')->assertFileDownloaded();
    }

    public function test_every_field_and_a_valid_number_are_required(): void
    {
        $this->post($this->url, [])->assertSessionHasErrors(['name', 'phone', 'whatsapp', 'address', 'occupation']);
        $this->post($this->url, $this->guest(['phone' => '0171234567']))->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('seminar_guests', 0);
    }

    public function test_same_mobile_updates_the_guest_and_bots_are_ignored(): void
    {
        $this->post($this->url, $this->guest());
        $this->post($this->url, $this->guest(['address' => 'উত্তরা']));
        $this->post($this->url, $this->guest(['phone' => '01912345678', 'website' => 'spam']));

        $this->assertSame('উত্তরা', SeminarGuest::sole()->address);
    }

    public function test_shop_link_moves_to_the_academy_and_guest_list_is_private(): void
    {
        $this->get('/seminar?fbclid=x')->assertRedirect($this->url.'?fbclid=x');
        $this->get('/admin/seminar-guests')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/admin/seminar-guests')->assertForbidden();
    }
}
