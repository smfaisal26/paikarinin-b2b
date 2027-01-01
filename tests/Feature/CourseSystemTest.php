<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\CourseDays\Pages\EditCourseDay;
use App\Filament\Resources\CourseDays\RelationManagers\LessonsRelationManager;
use App\Filament\Resources\CourseDays\RelationManagers\QuestionsRelationManager;
use App\Filament\Resources\CourseEnrollments\Pages\CreateCourseEnrollment;
use App\Filament\Resources\CourseEnrollments\Pages\EditCourseEnrollment;
use App\Filament\Resources\CourseEnrollments\Pages\ListCourseEnrollments;
use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Models\Course;
use App\Models\CourseDay;
use App\Models\CourseEnrollment;
use App\Models\CourseLesson;
use App\Models\CourseLessonProgress;
use App\Models\Product;
use App\Models\User;
use App\Services\CourseService;
use App\Services\OrderService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

class CourseSystemTest extends TestCase
{
    use RefreshDatabase;

    private function course(array $attrs = [], int $days = 2): Course
    {
        $course = Course::create($attrs + ['title' => 'Wholesale Business', 'fee' => 1000, 'duration_days' => 90]);
        foreach (range(1, $days) as $n) {
            $day = CourseDay::create(['course_id' => $course->id, 'day_number' => $n, 'title' => "Day {$n} class"]);
            CourseLesson::create(['course_day_id' => $day->id, 'title' => "Video {$n}", 'youtube_id' => 'dQw4w9WgXcQ', 'duration_seconds' => 100]);
        }

        return $course->fresh();
    }

    private function chain(): array
    {
        $c = User::factory()->create();
        $b = User::factory()->create(['referred_by' => $c->id]);
        $a = User::factory()->create(['referred_by' => $b->id]);
        $student = User::factory()->create(['referred_by' => $a->id]);

        return [$a, $b, $c, $student];
    }

    private function enrollActive(User $student, Course $course): CourseEnrollment
    {
        $svc = app(CourseService::class);

        return $svc->approve($svc->enroll($student, $course, ['payment_method' => 'bkash', 'sender_number' => '01711111111', 'trx_id' => 'TRX'.uniqid()]));
    }

    private function watch(CourseEnrollment $e, CourseLesson $lesson, int $from, int $to): CourseLessonProgress
    {
        return app(CourseService::class)->recordProgress($e->fresh(), $lesson, range($from, $to), 100);
    }

    public function test_only_partners_get_order_commission_on_levels_b_and_c(): void
    {
        [$a, $b, $c, $customer] = $this->chain();
        $b->update(['partner_since' => now()]); // c stays a normal customer
        $product = Product::factory()->create(['base_price' => 100, 'moq' => 1, 'stock_qty' => 100]);
        $order = app(OrderService::class)->place($customer, [['product_id' => $product->id, 'quantity' => 20]],
            ['shipping_name' => 'S', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'shipping_area' => 'inside_dhaka'], PaymentMethod::Cod);
        foreach ([OrderStatus::Confirmed, OrderStatus::Shipped, OrderStatus::Delivered] as $s) {
            $order = app(OrderService::class)->changeStatus($order->fresh(), $s);
        }

        $this->assertEquals(10.00, $a->fresh()->wallet_balance); // level A: anyone
        $this->assertEquals(5.00, $b->fresh()->wallet_balance);  // level B: partner
        $this->assertEquals(0, $c->fresh()->wallet_balance);     // level C: not a partner
    }

    public function test_paid_enrollment_waits_for_approval_then_makes_partner_and_pays_upline(): void
    {
        [$a, $b, $c, $student] = $this->chain();
        $c->update(['partner_since' => now()]);
        $course = $this->course();
        $svc = app(CourseService::class);

        $e = $svc->enroll($student, $course, ['payment_method' => 'bkash', 'sender_number' => '01711111111', 'trx_id' => 'abc123']);
        $this->assertSame(EnrollmentStatus::Pending, $e->status);
        $this->assertSame('ABC123', $e->trx_id);
        $this->assertFalse($student->fresh()->isPartner());
        $this->assertEquals(0, $a->fresh()->wallet_balance);

        $e = $svc->approve($e);
        $this->assertSame(EnrollmentStatus::Active, $e->status);
        $this->assertTrue($student->fresh()->isPartner());
        $this->assertEquals(90, (int) round(now()->diffInDays($e->expires_at)));
        $this->assertEquals(100.00, $a->fresh()->wallet_balance); // 10% of 1000
        $this->assertEquals(0, $b->fresh()->wallet_balance);       // B not a partner: skipped
        $this->assertEquals(50.00, $c->fresh()->wallet_balance);   // C partner: 5%

        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $a->id, 'course_enrollment_id' => $e->id, 'type' => 'course_referral', 'level' => 1]);
        $this->assertSame([], app(WalletService::class)->creditCourseReferral($e)); // only once

        // Cancel: commission taken back, partner status removed
        $svc->cancel($e->fresh(), 'refund');
        $this->assertEquals(0, $a->fresh()->wallet_balance);
        $this->assertEquals(0, $c->fresh()->wallet_balance);
        $this->assertFalse($student->fresh()->isPartner());
    }

    public function test_enrollment_rules(): void
    {
        $student = User::factory()->create();
        $svc = app(CourseService::class);

        $free = $svc->enroll($student, $this->course(['title' => 'Free', 'fee' => 0]));
        $this->assertSame(EnrollmentStatus::Active, $free->status);

        $paid = $this->course(['title' => 'Paid']);
        $svc->enroll($student, $paid, ['payment_method' => 'nagad', 'sender_number' => '017', 'trx_id' => 'SAME1']);
        $this->expectException(ValidationException::class);
        $svc->enroll(User::factory()->create(), $paid, ['payment_method' => 'nagad', 'sender_number' => '018', 'trx_id' => 'same1']);
    }

    public function test_next_day_opens_only_after_ninety_percent_watched_and_skipping_does_not_count(): void
    {
        $course = $this->course();
        $student = User::factory()->create();
        $e = $this->enrollActive($student, $course);
        [$day1, $day2] = $course->days->all();
        $svc = app(CourseService::class);

        $this->assertTrue($svc->isDayUnlocked($e, $day1));
        $this->assertFalse($svc->isDayUnlocked($e, $day2));
        $this->actingAs($student)->get(route('learn.day', [$e, $day2]))->assertRedirect(route('learn.course', $e));

        // Faking the whole video in one request only counts ~15 seconds
        $p = $this->watch($e, $day1->lessons->first(), 0, 99);
        $this->assertLessThan(20, $p->watched_seconds);
        $this->assertNull($p->completed_at);

        Carbon::setTestNow(now()->addMinutes(2));
        $p = $this->watch($e, $day1->lessons->first(), 0, 89);
        $this->assertSame(90, $p->percent);
        $this->assertNotNull($p->completed_at);
        $this->assertTrue($svc->isDayUnlocked($e->fresh(), $day2));
        $this->actingAs($student)->get(route('learn.day', [$e, $day2]))->assertOk()->assertSee('Video 2');
    }

    public function test_required_quiz_blocks_next_day_and_completion_gives_certificate(): void
    {
        $course = $this->course();
        [$day1, $day2] = $course->days->all();
        $day1->update(['quiz_required' => true, 'quiz_pass_percent' => 50]);
        $q = $day1->questions()->create(['question' => '2+2?', 'options' => ['3', '4'], 'correct_option' => 1]);
        $student = User::factory()->create();
        $e = $this->enrollActive($student, $course);
        $svc = app(CourseService::class);

        $svc->markComplete($e, $day1);
        $this->assertFalse($svc->isDayUnlocked($e->fresh(), $day2));

        $this->actingAs($student)->post(route('learn.quiz', [$e, $day1]), ['answers' => [$q->id => 0]])->assertRedirect();
        $this->assertFalse($svc->isDayUnlocked($e->fresh(), $day2));
        $this->actingAs($student)->post(route('learn.quiz', [$e, $day1]), ['answers' => [$q->id => 1]])->assertRedirect();
        $this->assertTrue($svc->isDayUnlocked($e->fresh(), $day2));

        $svc->markComplete($e, $day2);
        $e->refresh();
        $this->assertNotNull($e->completed_at);
        $this->assertNotNull($e->certificate_code);
        $this->get(route('certificates.show', $e->certificate_code))->assertOk()->assertSee($student->name)->assertSee('Wholesale Business');
    }

    public function test_admin_manual_unlock_and_other_students_cannot_open(): void
    {
        $course = $this->course([], 3);
        $student = User::factory()->create();
        $e = $this->enrollActive($student, $course);
        $day3 = $course->days->last();
        $svc = app(CourseService::class);

        $svc->unlockThrough($e, 3);
        $this->assertTrue($svc->isDayUnlocked($e->fresh(), $day3));
        $this->actingAs(User::factory()->create())->get(route('learn.course', $e))->assertNotFound();
    }

    public function test_student_and_partner_pages_render(): void
    {
        $course = $this->course();
        $student = User::factory()->create(['partner_since' => now()]);
        User::factory()->create(['referred_by' => $student->id, 'name' => 'Team Rahim']);
        $e = $this->enrollActive($student, $course);
        $day1 = $course->days->first();
        $day1->update(['assignment_title' => 'Make a list']);

        $this->get(route('courses.index'))->assertOk()->assertSee('Wholesale Business');
        $course->update(['short_description' => 'Short sum', 'description' => 'Long details']);
        $this->get(route('courses.show', $course))->assertOk()->assertSee(['স্কিল সামারি', 'Short sum', 'বিস্তারিত', 'Long details'])
            ->assertDontSee('Day 1 class')->assertDontSee('ক্লাসের তালিকা'); // class list is hidden before enrolling
        $this->actingAs($student)->get(route('learn.index'))->assertOk()->assertSee('Wholesale Business');
        $this->actingAs($student)->get(route('learn.course', $e))->assertOk()->assertSee('Day 02');
        $this->actingAs($student)->get(route('learn.day', [$e, $day1]))->assertOk()->assertSee('Make a list');
        $this->actingAs($student)->post(route('learn.assignment', [$e, $day1]), ['body' => 'Done'])->assertRedirect();
        $this->assertDatabaseHas('course_assignment_submissions', ['body' => 'Done']);
        $this->actingAs($student)->get(route('partner.index'))->assertOk()->assertSee('Team Rahim');
        $this->actingAs($student)->postJson(route('learn.progress', [$e, $day1->lessons->first()]), ['seconds' => [0, 1, 2], 'duration' => 100])
            ->assertOk()->assertJsonPath('percent', 3);
    }

    public function test_web_enroll_form(): void
    {
        $course = $this->course();
        $student = User::factory()->create();
        $this->actingAs($student)->post(route('courses.enroll', $course), ['payment_method' => 'bkash', 'sender_number' => '01711111111', 'trx_id' => 'X1Y2Z3'])
            ->assertRedirect(route('learn.index'));
        $this->assertDatabaseHas('course_enrollments', ['user_id' => $student->id, 'trx_id' => 'X1Y2Z3', 'status' => 'pending']);
    }

    public function test_admin_pages_and_actions(): void
    {
        $admin = User::factory()->admin()->create();
        $course = $this->course();
        $day = $course->days->first();
        $student = User::factory()->create();
        $e = app(CourseService::class)->enroll($student, $course, ['payment_method' => 'bkash', 'sender_number' => '017', 'trx_id' => 'ADM1']);

        foreach ([
            '/admin/courses', '/admin/courses/create', "/admin/courses/{$course->slug}/edit", "/admin/course-days/{$day->id}/edit",
            '/admin/course-enrollments', '/admin/course-enrollments/create', "/admin/course-enrollments/{$e->id}/edit",
            '/admin/course-assignment-submissions', '/admin/course-notices', '/admin',
        ] as $url) {
            $this->assertSame(200, $this->actingAs($admin)->get($url)->status(), $url);
        }

        Livewire::actingAs($admin);
        Livewire::test(ListCourseEnrollments::class)->callTableAction('approve', $e, ['note' => 'ok'])->assertHasNoTableActionErrors();
        $this->assertSame(EnrollmentStatus::Active, $e->fresh()->status);

        Livewire::test(EditCourseEnrollment::class, ['record' => $e->id])->callAction('unlock', ['day' => 2]);
        $this->assertSame(2, $e->fresh()->unlocked_day);

        Livewire::test(CreateCourse::class)->fillForm(['title' => 'নতুন কোর্স', 'fee' => 500])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('courses', ['title' => 'নতুন কোর্স']);

        Livewire::test(LessonsRelationManager::class, ['ownerRecord' => $day, 'pageClass' => EditCourseDay::class])
            ->callTableAction('create', data: ['title' => 'Intro', 'youtube_id' => 'https://youtu.be/abcdefghijk?t=3'])->assertHasNoTableActionErrors();
        $this->assertDatabaseHas('course_lessons', ['title' => 'Intro', 'youtube_id' => 'abcdefghijk']);

        Livewire::test(QuestionsRelationManager::class, ['ownerRecord' => $day, 'pageClass' => EditCourseDay::class])
            ->callTableAction('create', data: ['question' => 'Q?', 'options' => [['text' => 'A'], ['text' => 'B'], ['text' => 'C']], 'correct_option' => 2])->assertHasNoTableActionErrors();
        $this->assertSame(['A', 'B', 'C'], $day->questions()->first()->options);

        $other = User::factory()->create();
        Livewire::test(CreateCourseEnrollment::class)
            ->fillForm(['user_id' => $other->id, 'course_id' => $course->id, 'fee' => 0, 'payment_method' => 'free'])->call('create')->assertHasNoFormErrors();
        $this->assertTrue(CourseEnrollment::where('user_id', $other->id)->active()->exists());

        $staff = User::factory()->staff()->create(['permissions' => []]);
        $this->actingAs($staff)->get('/admin/courses')->assertForbidden();
        $staff->update(['permissions' => ['courses.manage']]);
        $this->actingAs($staff->fresh())->get('/admin/courses')->assertOk();
    }

    public function test_api_endpoints(): void
    {
        $course = $this->course();
        $student = User::factory()->create();
        $this->getJson('/api/v1/courses')->assertOk()->assertJsonPath('data.0.title', 'Wholesale Business');
        $this->actingAs($student)->postJson("/api/v1/courses/{$course->slug}/enroll", ['payment_method' => 'bkash', 'sender_number' => '017', 'trx_id' => 'API1'])
            ->assertCreated()->assertJsonPath('data.status', 'pending');
        $e = CourseEnrollment::first();
        app(CourseService::class)->approve($e);
        $this->actingAs($student)->getJson('/api/v1/my-courses')->assertOk()->assertJsonPath('data.0.status', 'active');
        $this->actingAs($student)->getJson("/api/v1/my-courses/{$e->id}")->assertOk()->assertJsonPath('data.days.1.unlocked', false);
        $this->actingAs($student)->getJson("/api/v1/my-courses/{$e->id}/days/{$course->days->first()->id}")->assertOk()->assertJsonPath('data.lessons.0.youtube_id', 'dQw4w9WgXcQ');
        $this->actingAs($student)->getJson("/api/v1/my-courses/{$e->id}/days/{$course->days->last()->id}")->assertUnprocessable();
        $this->actingAs($student->fresh())->getJson('/api/v1/partner')->assertOk()->assertJsonPath('data.is_partner', true);
    }

    /** The live host's MySQL driver returns numbers as strings; class pages must still open. */
    public function test_class_pages_open_when_database_returns_ids_as_strings(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('course-files/a.pdf', 'x');
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        try {
            $course = $this->course();
            $student = User::factory()->create();
            $e = $this->enrollActive($student, $course);
            $day = $course->days->first();
            $file = $course->files()->create(['course_day_id' => $day->id, 'title' => 'Note', 'path' => 'course-files/a.pdf']);

            $this->actingAs($student)->get(route('learn.course', $e))->assertOk();
            $this->get(route('learn.day', [$e, $day]))->assertOk();
            $this->get(route('learn.file', [$e, $file]))->assertOk();
            $this->postJson(route('learn.progress', [$e, $day->lessons->first()]), ['seconds' => [1, 2], 'duration' => 100])->assertOk();
            $this->actingAs(User::factory()->create())->get(route('learn.course', $e))->assertNotFound();
        } finally {
            $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false); // the in-memory connection is shared by all tests
        }
    }

    public function test_file_with_a_slash_in_its_title_downloads(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('course-files/a.pdf', 'x');
        $course = $this->course();
        $student = User::factory()->create();
        $e = $this->enrollActive($student, $course);
        $file = $course->files()->create(['title' => 'দিন ১/২', 'path' => 'course-files/a.pdf']);

        $this->actingAs($student)->get(route('learn.file', [$e, $file]))->assertOk();
    }

    public function test_refunded_student_loses_the_certificate(): void
    {
        $student = User::factory()->create();
        $svc = app(CourseService::class);
        $e = $svc->issueCertificate($this->enrollActive($student, $this->course()));
        $this->get(route('certificates.show', $e->certificate_code))->assertOk();

        $svc->cancel($e);

        $this->get(route('certificates.show', $e->certificate_code))->assertNotFound();
        $this->actingAs($student)->get(route('learn.index'))->assertOk()->assertDontSee($e->certificate_code);
    }
}
