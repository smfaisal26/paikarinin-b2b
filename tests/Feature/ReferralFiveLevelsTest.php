<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\WalletTransactions\Pages\ListWalletTransactions;
use App\Models\Course;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CourseService;
use App\Services\WalletService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReferralFiveLevelsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<int, User> level => upline, plus the student at 0 and one person above E at 6 */
    private function chain(): array
    {
        $people = [];
        $above = null;
        foreach (range(6, 0) as $level) {
            $people[$level] = $above = User::factory()->create(['referred_by' => $above?->id, 'partner_since' => $level ? now() : null]);
        }

        return $people;
    }

    public function test_course_fee_pays_five_levels_and_cancel_takes_them_back(): void
    {
        foreach ([1 => 10, 2 => 5, 3 => 4, 4 => 3, 5 => 2] as $l => $p) {
            Settings::set("course_referral_level_{$l}", $p);
        }
        $people = $this->chain();
        $people[4]->update(['partner_since' => null]); // D is not a partner: skipped, E still paid
        $e = app(CourseService::class)->adminEnroll($people[0], Course::create(['title' => 'Digital Skill', 'fee' => 1000]));

        foreach ([1 => 100, 2 => 50, 3 => 40, 4 => 0, 5 => 20, 6 => 0] as $l => $amount) {
            $this->assertEquals($amount, $people[$l]->fresh()->wallet_balance, "level {$l}");
        }

        app(CourseService::class)->cancel($e);
        $this->assertEquals(0, $people[5]->fresh()->wallet_balance);
    }

    public function test_new_levels_pay_nothing_until_set(): void
    {
        $this->assertSame([1, 2, 3], array_keys(app(WalletService::class)->percents()));
        $this->assertSame([1, 2, 3], array_keys(app(WalletService::class)->percents('course_referral_level_')));
    }

    public function test_settings_save_new_levels_but_not_more_than_hundred_percent(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ManageSettings::class)
            ->set('data.referral_level_4', 1)->set('data.course_referral_level_5', 3)->call('save')->assertHasNoErrors();
        $this->assertEquals(1, Settings::get('referral_level_4'));
        $this->assertEquals(3, Settings::get('course_referral_level_5'));

        // 10 + 5 + 5 + 0 + 3 + 78 = 101
        Livewire::test(ManageSettings::class)->set('data.club_commission_percent', 78)->call('save')->assertNotified('সেভ হয়নি');
        $this->assertEquals(0, Settings::get('club_commission_percent'));
        Livewire::test(ManageSettings::class)->set('data.referral_level_5', 99)->call('save')->assertNotified('সেভ হয়নি');

        WalletTransaction::create(['user_id' => User::factory()->create()->id, 'amount' => 5, 'type' => 'referral', 'level' => 5, 'note' => 'x']);
        Livewire::test(ListWalletTransactions::class)->assertOk()->assertSee('E');
    }
}
