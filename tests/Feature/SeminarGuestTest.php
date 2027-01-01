<?php

namespace Tests\Feature;

use App\Filament\Resources\SeminarAttendances\Pages\ListSeminarAttendances;
use App\Filament\Resources\SeminarGuests\Pages\ListSeminarGuests;
use App\Filament\Resources\Seminars\Pages\ManageSeminars;
use App\Models\Seminar;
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

    public function test_landing_page_has_the_form_and_returns_there_on_errors(): void
    {
        $start = 'http://digitalskill.localhost/start';
        $this->get($start)->assertOk()->assertSee('৯০ দিনে ডিজিটাল স্কিল')->assertSee('action="'.$this->url.'"', false);
        $this->from($start)->post($this->url, [])->assertRedirect($start);
        $this->get($start)->assertSee('এই ঘরটি পূরণ করুন।');
        $this->get('http://localhost/start?fbclid=x')->assertRedirect($start.'?fbclid=x');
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

    public function test_live_page_records_who_joined_and_opens_meet(): void
    {
        $live = 'http://digitalskill.localhost/live';
        $this->get($live)->assertOk()->assertSee('এখন কোনো সেমিনার নেই');

        $seminar = Seminar::create(['title' => 'ফ্রি ক্লাস', 'starts_at' => now()->addHour(), 'meet_url' => 'https://meet.google.com/abc-defg-hij']);
        $this->post($this->url, $this->guest());
        $this->get($live)->assertOk()->assertSee('সেমিনার এখনো শুরু হয়নি')->assertDontSee('meet.google.com');
        $this->post($live, ['phone' => '01712345678'])->assertRedirect($live);
        $this->assertDatabaseCount('seminar_attendances', 0);

        $this->travel(50)->minutes();
        $this->get($live)->assertSee('01712345678')->assertDontSee('meet.google.com');
        $this->get($this->url.'/thanks')->assertSee('এখনই জয়েন করুন');
        $this->post($live, ['phone' => '01999999999'])->assertRedirect($this->url)->assertSessionHasInput('phone', '01999999999');
        $this->post($live, ['phone' => '+88 01712-345678'])->assertRedirect($seminar->meet_url);
        $this->post($live, ['phone' => '01712345678'])->assertRedirect($seminar->meet_url);
        $this->assertDatabaseCount('seminar_attendances', 1);

        $this->travel(5)->hours();
        $this->get($live)->assertSee('এখন কোনো সেমিনার নেই');
    }

    public function test_admin_filters_guests_by_who_joined(): void
    {
        $joined = SeminarGuest::create($this->guest());
        $missed = SeminarGuest::create($this->guest(['name' => 'করিম', 'phone' => '01912345678']));

        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(ManageSeminars::class)
            ->callAction('create', ['title' => 'ক', 'starts_at' => now(), 'meet_url' => 'https://example.com/x'])->assertHasActionErrors(['meet_url']);
        Livewire::test(ManageSeminars::class)
            ->callAction('create', ['title' => 'ফ্রি ক্লাস', 'starts_at' => now(), 'meet_url' => 'https://meet.google.com/abc-defg-hij'])->assertHasNoActionErrors();
        $seminar = Seminar::sole();
        $seminar->attendances()->create(['seminar_guest_id' => $joined->id, 'joined_at' => now()]);

        Livewire::test(ListSeminarGuests::class)
            ->filterTable('attendance', ['seminar_id' => $seminar->id, 'status' => 'joined'])
            ->assertCanSeeTableRecords([$joined])->assertCanNotSeeTableRecords([$missed])
            ->assertSee('জয়েন করেছে: ফ্রি ক্লাস')
            ->callAction('export')->assertFileDownloaded()
            ->filterTable('attendance', ['seminar_id' => $seminar->id, 'status' => 'missed'])
            ->assertCanSeeTableRecords([$missed])->assertCanNotSeeTableRecords([$joined]);
    }

    public function test_attendance_is_listed_under_each_seminar(): void
    {
        $guest = SeminarGuest::create($this->guest(['name' => '=রহিম']));
        $other = SeminarGuest::create($this->guest(['name' => 'করিম', 'phone' => '01912345678']));
        $url = 'https://meet.google.com/abc-defg-hij';
        $first = Seminar::create(['title' => 'প্রথম ক্লাস', 'starts_at' => now()->subWeek(), 'meet_url' => $url]);
        $second = Seminar::create(['title' => 'দ্বিতীয় ক্লাস', 'starts_at' => now(), 'meet_url' => $url]);
        $inFirst = $first->attendances()->create(['seminar_guest_id' => $guest->id, 'joined_at' => now()->subWeek()]);
        $inSecond = $second->attendances()->create(['seminar_guest_id' => $guest->id, 'joined_at' => now()]);
        $otherInSecond = $second->attendances()->create(['seminar_guest_id' => $other->id, 'joined_at' => now()->addMinute()]);

        Livewire::actingAs(User::factory()->admin()->create());
        $list = Livewire::test(ListSeminarAttendances::class)
            ->assertCanSeeTableRecords([$inSecond, $otherInSecond, $inFirst], inOrder: true)
            ->assertSeeInOrder(['দ্বিতীয় ক্লাস', 'প্রথম ক্লাস'])
            ->filterTable('seminar_id', $second->id)
            ->assertCanSeeTableRecords([$inSecond, $otherInSecond])->assertCanNotSeeTableRecords([$inFirst]);

        ob_start();
        $list->instance()->exportCsv()->sendContent();
        $lines = explode("\n", trim(ob_get_clean()));
        $this->assertCount(3, $lines);
        $this->assertStringContainsString("'=রহিম", $lines[1]);
        $this->assertStringContainsString('01912345678', $lines[2]);
    }

    public function test_completing_a_seminar_ends_it_and_hides_the_link(): void
    {
        $live = 'http://digitalskill.localhost/live';
        SeminarGuest::create($this->guest());
        $seminar = Seminar::create(['title' => 'ফ্রি ক্লাস', 'starts_at' => now(), 'meet_url' => 'https://meet.google.com/abc-defg-hij']);
        Livewire::actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSeminars::class)->assertSee($seminar->meet_url)
            ->callTableAction('complete', $seminar)->assertHasNoTableActionErrors()
            ->assertDontSee($seminar->meet_url)
            ->assertTableActionHidden('complete', $seminar);
        $this->get($live)->assertSee('এখন কোনো সেমিনার নেই')->assertDontSee('ফ্রি ক্লাস');
        $this->get($this->url.'/thanks')->assertDontSee('এখনই জয়েন করুন');
        $this->post($live, ['phone' => '01712345678'])->assertRedirect($live);
        $this->assertDatabaseCount('seminar_attendances', 0);

        Livewire::test(ManageSeminars::class)->callTableAction('reopen', $seminar);
        $this->post($live, ['phone' => '01712345678'])->assertRedirect($seminar->meet_url);
    }
}
