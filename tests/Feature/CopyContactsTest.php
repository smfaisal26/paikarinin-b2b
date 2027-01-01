<?php

namespace Tests\Feature;

use App\Filament\Resources\CourseEnrollments\Pages\ListCourseEnrollments;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\SeminarAttendances\Pages\ListSeminarAttendances;
use App\Filament\Resources\SeminarGuests\Pages\ListSeminarGuests;
use App\Filament\Support\CopyContactsAction;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Seminar;
use App\Models\SeminarGuest;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CopyContactsTest extends TestCase
{
    use RefreshDatabase;

    private function assertCopies(string $page, array $records, array $see, array $dontSee = []): void
    {
        $test = Livewire::test($page)->selectTableRecords($records)
            ->mountAction(TestAction::make('copyContacts')->table()->bulk());
        foreach ($see as $text) {
            $test->assertMountedActionModalSee($text);
        }
        foreach ($dontSee as $text) {
            $test->assertMountedActionModalDontSee($text);
        }
    }

    public function test_admin_copies_only_the_ticked_rows_on_every_list(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $one = User::factory()->create(['name' => 'Rahim', 'phone' => '01711111111', 'email' => 'rahim@example.test']);
        $two = User::factory()->create(['name' => 'Karim', 'phone' => '01722222222', 'email' => 'karim@example.test']);
        $this->assertCopies(ListCustomers::class, [$one->id], ["Rahim\t01711111111\trahim@example.test"], ['01722222222']);

        $course = Course::create(['title' => 'Digital Skill', 'slug' => 'digital-skill', 'price' => 1000]);
        $enrollment = CourseEnrollment::forceCreate(['user_id' => $two->id, 'course_id' => $course->id, 'fee' => 1000, 'status' => 'pending']);
        $this->assertCopies(ListCourseEnrollments::class, [$enrollment->id], ["Karim\t01722222222\tkarim@example.test"]);

        $guest = SeminarGuest::create(['name' => 'Salma', 'phone' => '01733333333', 'whatsapp' => '01733333333', 'address' => 'Dhaka', 'occupation' => 'x']);
        $this->assertCopies(ListSeminarGuests::class, [$guest->id], ["Salma\t01733333333"]);

        $seminar = Seminar::create(['title' => 'Class', 'starts_at' => now(), 'meet_url' => 'https://meet.google.com/abc-defg-hij']);
        $joined = $seminar->attendances()->create(['seminar_guest_id' => $guest->id, 'joined_at' => now()]);
        $this->assertCopies(ListSeminarAttendances::class, [$joined->id], ["Salma\t01733333333"]);
    }

    public function test_tapping_a_mobile_or_email_copies_it_instead_of_opening_the_row(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach ([ListCustomers::class => ['phone', 'email'], ListCourseEnrollments::class => ['user.phone', 'user.email'],
            ListSeminarGuests::class => ['phone'], ListSeminarAttendances::class => ['guest.phone']] as $page => $columns) {
            foreach ($columns as $name) {
                Livewire::test($page)->assertTableColumnExists($name, fn (TextColumn $column) => $column->isCopyable('x') && $column->isClickDisabled());
            }
        }
    }

    public function test_staff_do_not_get_the_button(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['courses.manage']]));
        Livewire::test(ListSeminarGuests::class)->assertActionHidden(TestAction::make('copyContacts')->table()->bulk());
    }

    public function test_text_is_safe_to_paste_into_a_spreadsheet(): void
    {
        $texts = CopyContactsAction::texts(collect([
            ['name' => "=HYPERLINK(1)\tx\ny", 'phone' => '01711111111', 'email' => null],
            ['name' => 'B', 'phone' => '01711111111', 'email' => 'b@example.test'],
        ]));

        $this->assertSame("HYPERLINK(1) x y\t01711111111\nB\t01711111111\tb@example.test", $texts['all']);
        $this->assertSame('01711111111', $texts['phones']);
    }
}
