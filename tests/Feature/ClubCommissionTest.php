<?php

namespace Tests\Feature;

use App\Filament\Pages\ClubCommission;
use App\Filament\Pages\ManageSettings;
use App\Models\ClubDistribution;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\User;
use App\Services\ClubService;
use App\Services\CourseService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ClubCommissionTest extends TestCase
{
    use RefreshDatabase;

    private function course(): Course
    {
        return Course::firstOrCreate(['title' => 'Digital Skill'], ['fee' => 1000]);
    }

    private function sell(?User $referrer, float $fee = 1000): CourseEnrollment
    {
        return app(CourseService::class)->adminEnroll(User::factory()->create(['referred_by' => $referrer?->id]), $this->course(), $fee);
    }

    public function test_fund_collects_from_sales_and_is_shared_equally_once_a_month(): void
    {
        $this->travelTo('2027-01-10 12:00:00');
        Settings::set('club_commission_percent', 5);
        Settings::set('club_referral_target', 2);
        $club = app(ClubService::class);
        [$a, $b, $c, $almost] = User::factory()->count(4)->create()->all();
        foreach ([$a, $b, $c] as $u) {
            $this->sell($u);
            $this->sell($u);
        }
        $this->sell($almost);
        $this->sell($almost, 0);                                  // free: does not count
        User::factory()->create(['referred_by' => $almost->id]);  // never enrolled: does not count

        $this->assertEquals(350.00, $club->balance()); // 7 sales x 50
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], $club->members()->pluck('id')->all());
        $this->assertFalse($club->isMember($almost));
        $before = (float) $a->fresh()->wallet_balance;

        $d = $club->distribute();
        $this->assertEquals(116.66, $d->share);
        $this->assertEquals(round($before + 116.66, 2), $a->fresh()->wallet_balance);
        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $b->id, 'type' => 'club_commission', 'amount' => 116.66]);
        $this->assertDatabaseMissing('wallet_transactions', ['user_id' => $almost->id, 'type' => 'club_commission']);
        $this->assertEquals(0.02, $club->balance());

        $this->sell(null);
        try {
            $club->distribute();
            $this->fail('second payout in one month');
        } catch (ValidationException) {
        }
        $this->assertSame(1, ClubDistribution::count());

        $this->travelTo('2027-02-01 09:00:00');
        $this->assertEquals(16.67, $club->distribute()->share); // 50.02 / 3
    }

    public function test_cancelled_sale_leaves_the_fund_and_the_count(): void
    {
        Settings::set('club_commission_percent', 5);
        Settings::set('club_referral_target', 1);
        $u = User::factory()->create();
        $e = $this->sell($u);
        $club = app(ClubService::class);
        $this->assertTrue($club->isMember($u));

        app(CourseService::class)->cancel($e);
        $this->assertEquals(0, $club->balance());
        $this->assertFalse($club->isMember($u));
        $this->expectException(ValidationException::class);
        $club->distribute();
    }

    public function test_nothing_collects_until_the_admin_sets_a_percent(): void
    {
        $this->sell(null);
        $this->assertEquals(0, app(ClubService::class)->balance());
        $this->assertSame(50, app(ClubService::class)->target());
    }

    public function test_admin_page_settings_and_partner_page(): void
    {
        $u = User::factory()->create();
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ManageSettings::class)->assertSee('ক্লাব কমিশন')
            ->set('data.club_commission_percent', 10)->set('data.club_referral_target', 1)->call('save')->assertHasNoErrors();
        $this->sell($u);

        Livewire::test(ClubCommission::class)->assertSee('৳100.00')->assertCanSeeTableRecords([$u])
            ->filterTable('members')->assertCanSeeTableRecords([$u])
            ->callAction('distribute')->assertNotified()->assertActionDisabled('distribute');
        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $u->id, 'type' => 'club_commission', 'amount' => 100]);

        $this->actingAs($u)->get(route('partner.index'))->assertOk()->assertSee('আপনি ক্লাব মেম্বার');
        $this->assertFalse(ClubCommission::canAccess());
    }
}
