<?php

namespace Tests\Feature;

use App\Actions\LoginCustomer;
use App\Actions\RegisterCustomer;
use App\Enums\Role;
use App\Models\Course;
use App\Models\CourseDay;
use App\Models\CourseEnrollment;
use App\Models\User;
use App\Services\CourseService;
use App\Support\ExpiredForm;
use App\Support\SkillSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SkillSiteTest extends TestCase
{
    use RefreshDatabase;

    private string $academy = 'http://digitalskill.localhost';

    public function test_academy_home_lists_courses_with_its_own_design(): void
    {
        $this->get($this->academy.'/')->assertOk()
            ->assertSee('Digital Skill')->assertSee('ds-hero', false)
            ->assertDontSee('পণ্য বা SKU খুঁজুন');
    }

    public function test_shop_course_links_move_to_the_academy(): void
    {
        $this->get('/skill')->assertRedirect($this->academy.'/skill');
        $this->get('/courses/abc')->assertRedirect($this->academy.'/skill/abc');
        $this->get('/my-courses')->assertRedirect($this->academy.'/my-courses');
        $this->get('/partner')->assertRedirect($this->academy.'/partner');
        $this->get($this->academy.'/skill')->assertRedirect($this->academy);
    }

    public function test_shop_pages_on_the_academy_go_back_to_the_shop(): void
    {
        $this->get($this->academy.'/products?q=x')->assertRedirect(SkillSite::shopUrl('/products?q=x'));
        $this->get($this->academy.'/login')->assertOk()->assertSee('নতুন অ্যাকাউন্ট লাগবে না');
    }

    public function test_shop_keeps_only_a_small_link_to_the_academy(): void
    {
        $this->get('/')->assertOk()->assertSee('স্কিল শিখুন')->assertDontSee('রিসেলার')->assertSee($this->academy, false)
            ->assertDontSee('লার্নিং অ্যান্ড আর্নিং');
    }

    public function test_login_cookie_is_shared_with_the_subdomain_on_a_real_domain(): void
    {
        config(['app.url' => 'https://paikarinin.com']);
        $this->assertSame('digitalskill.paikarinin.com', SkillSite::host());
        $this->assertSame('.paikarinin.com', SkillSite::cookieDomain());

        config(['app.url' => 'http://localhost']);
        $this->assertNull(SkillSite::cookieDomain());
    }

    public function test_landing_page_sells_the_course_and_brings_new_visitors_back_to_pay(): void
    {
        Notification::fake();
        $this->get($this->academy.'/start')->assertNotFound();
        $course = Course::create(['title' => 'Digital Guide', 'fee' => 3500, 'duration_days' => 120, 'certificate_enabled' => true]);
        CourseDay::create(['course_id' => $course->id, 'day_number' => 1, 'title' => 'Day 1']);
        $page = $this->academy.'/skill/'.$course->slug.'#enroll';

        $this->get($this->academy.'/start')->assertOk()->assertSee('৳৩,৫০০')
            ->assertDontSee('দিনের ক্লাস আছে')->assertSee($this->academy.'/start/enroll', false)->assertDontSee('সেমিনার')->assertDontSee('১২০ দিন');

        $this->get($this->academy.'/start/enroll?login=1')->assertRedirect(route('login'));
        $this->get($this->academy.'/start/enroll')->assertRedirect(route('register'));
        $this->post($this->academy.'/register', [
            'name' => 'Rahim', 'phone' => '01712345678', 'email' => 'rahim@example.com',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertRedirect($page);
        Notification::assertNothingSent();

        $this->get($this->academy.'/start/enroll')->assertRedirect($page);
        $this->get($this->academy.'/skill/'.$course->slug)->assertOk()->assertSee('name="trx_id"', false);

        // No verification needed to enroll, but the shop still hides prices and the cart.
        $this->post($this->academy.'/skill/'.$course->slug.'/enroll', ['payment_method' => 'bkash', 'sender_number' => '01712345678', 'trx_id' => 'ABC123'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $user = User::where('email', 'rahim@example.com')->sole();
        $this->assertDatabaseHas('course_enrollments', ['user_id' => $user->id, 'trx_id' => 'ABC123', 'status' => 'pending']);
        $this->assertFalse($user->canViewPrices());
        $this->get('http://'.SkillSite::mainHost().'/cart')->assertRedirect(route('verification.notice'));
    }

    public function test_signup_from_a_course_page_comes_back_to_that_course(): void
    {
        Course::create(['title' => 'First', 'fee' => 100, 'sort_order' => 1]);
        $course = Course::create(['title' => 'Second', 'fee' => 200, 'sort_order' => 2]);

        $this->get($this->academy.'/skill/'.$course->slug)->assertOk();
        $this->get($this->academy.'/register')->assertOk()->assertDontSee('ইমেইলে একটি লিংক যাবে');
        $this->post($this->academy.'/register', [
            'name' => 'Rahim', 'phone' => '+৮৮০১৭১২-৩৪৫৬৭৮', 'email' => 'rahim@example.com',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertSessionHasNoErrors()->assertRedirect($this->academy.'/skill/'.$course->slug.'#enroll');
        $this->assertSame('01712345678', User::where('email', 'rahim@example.com')->value('phone'));
    }

    public function test_shop_customer_logs_in_on_the_academy_with_mobile_number(): void
    {
        $customer = User::factory()->create(['phone' => '01712345678', 'password' => 'secret1234']);
        $other = User::factory()->create(['phone' => '+8801712345678', 'password' => 'different99']);
        $admin = User::factory()->create(['phone' => '01812345678', 'password' => 'secret1234', 'role' => Role::Admin]);
        $login = fn (string $id, string $password) => $this->post($this->academy.'/login', ['email' => $id, 'password' => $password]);

        $this->get($this->academy.'/login')->assertOk()->assertSee('মোবাইল নম্বর বা ইমেইল');
        $login('01712345678', 'wrong-pass')->assertSessionHasErrors('email');
        $login('01712345678@example.com', 'secret1234')->assertSessionHasErrors('email');
        $login('01812345678', 'secret1234')->assertSessionHasErrors('email'); // staff: email only
        $login('017123', 'secret1234')->assertSessionHasErrors('email');
        $this->assertGuest();

        $login('০১৭১২-৩৪৫৬৭৮', 'secret1234')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertAuthenticatedAs($customer);
        $this->post($this->academy.'/logout');
        $login('+8801712345678', 'different99')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($other);
        $this->post($this->academy.'/logout');
        $customer->update(['email' => '01712345678@example.com']); // an email made of a number is still an email
        $login($customer->email, 'secret1234')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($customer);
        $this->post($this->academy.'/logout');

        $customer->update(['is_active' => false]);
        $login('01712345678', 'secret1234')->assertSessionHasErrors('email');
        foreach (range(1, 5) as $i) {
            $login('01712345678', 'wrong-pass');
        }
        $login('+88 01712345678', 'different99')->assertSessionHasErrors('email'); // too many tries
        $this->assertGuest();
    }

    public function test_signup_with_an_existing_account_logs_in_and_goes_to_pay(): void
    {
        $course = Course::create(['title' => 'Digital Guide', 'fee' => 3500]);
        $page = $this->academy.'/skill/'.$course->slug.'#enroll';
        $customer = User::factory()->create(['email' => 'karim@example.com', 'phone' => '01712345678', 'password' => 'secret1234']);
        $form = ['name' => 'Karim', 'phone' => '01712345678', 'email' => 'new@example.com', 'password' => 'secret1234', 'password_confirmation' => 'secret1234'];

        // Wrong password: told so, and the login form is filled in and leads to the course.
        $this->get($this->academy.'/start/enroll');
        $this->post($this->academy.'/register', ['password' => 'wrong-pass'] + $form)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get($this->academy.'/login')->assertSee('আগেই রেজিস্ট্রেশন করা আছে')->assertSee('value="01712345678"', false);
        $this->post($this->academy.'/login', ['email' => '01712345678', 'password' => 'secret1234'])->assertRedirect($page);
        $this->post($this->academy.'/logout');

        // Right password, by mobile number or by email.
        foreach ([$form, ['phone' => '01999999999', 'email' => 'Karim@example.com'] + $form] as $data) {
            $this->get($this->academy.'/start/enroll');
            $this->post($this->academy.'/register', $data)->assertRedirect($page);
            $this->assertAuthenticatedAs($customer);
            $this->post($this->academy.'/logout');
        }
        $this->assertSame(1, User::count());

        // Staff accounts are never opened from the signup form.
        User::factory()->create(['email' => 'boss@example.com', 'password' => 'secret1234', 'role' => Role::Admin]);
        $this->post($this->academy.'/register', ['phone' => '01999999999', 'email' => 'boss@example.com'] + $form)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_expired_form_is_recovered_instead_of_showing_page_expired(): void
    {
        // CSRF checks are off in tests, so raise the same error from a form route.
        $this->app->bind(RegisterCustomer::class, fn () => throw new TokenMismatchException);
        $this->app->bind(LoginCustomer::class, fn () => throw new TokenMismatchException);
        $course = Course::create(['title' => 'Digital Guide', 'fee' => 3500]);
        $customer = User::factory()->create(['phone' => '01712345678', 'password' => 'secret1234']);
        $form = ['name' => 'Karim', 'phone' => '01812345678', 'email' => 'new@example.com', 'password' => 'secret1234', 'password_confirmation' => 'secret1234'];

        $this->post($this->academy.'/register', $form)->assertRedirect($this->academy.'/register')->assertSessionHasErrors('password')
            ->assertSessionHasInput('phone', '01812345678')->assertSessionMissing('_old_input.password');
        $this->post($this->academy.'/login', ['email' => '01712345678', 'password' => 'x'])->assertRedirect($this->academy.'/login')->assertSessionHasErrors('password');
        $this->post($this->academy.'/register', ['phone' => '01712345678'] + $form)->assertRedirect(route('login'));
        $this->postJson($this->academy.'/register', $form)->assertStatus(419);

        // Back button after signup: already logged in, so straight on to the course.
        $this->actingAs($customer);
        $request = Request::create($this->academy.'/register', 'POST', $form);
        $request->setUserResolver(fn () => $customer);
        $this->assertSame($this->academy.'/start/enroll', str_replace('http://localhost', $this->academy, ExpiredForm::recover($request)->getTargetUrl()));
        $this->get($this->academy.'/register')->assertRedirect($this->academy.'/start/enroll');
    }

    public function test_every_way_into_signup_ends_at_the_payment_form_and_approval_opens_the_course(): void
    {
        $course = Course::create(['title' => 'Digital Guide', 'fee' => 3500]);
        CourseDay::create(['course_id' => $course->id, 'day_number' => 1, 'title' => 'Day 1']);
        $page = $this->academy.'/skill/'.$course->slug;

        // Landing page, course page, the menu's signup button, and a members-only page that asked for login.
        foreach (['/start/enroll', '/skill/'.$course->slug, '/register', '/my-courses'] as $i => $from) {
            $this->get($this->academy.$from);
            $this->get($this->academy.'/register')->assertOk();
            $this->followingRedirects()->post($this->academy.'/register', [
                'name' => 'New '.$i, 'phone' => '0171234567'.$i, 'email' => "new{$i}@example.com",
                'password' => 'secret1234', 'password_confirmation' => 'secret1234',
            ])->assertOk()->assertSee('name="trx_id"', false);
            $this->assertAuthenticated();

            $this->followingRedirects()->post($page.'/enroll', ['payment_method' => 'bkash', 'sender_number' => '01712345678', 'trx_id' => 'TRX'.$i])
                ->assertOk()->assertSee('আবেদন জমা হয়েছে');
            $enrollment = app(CourseService::class)->approve(CourseEnrollment::where('trx_id', 'TRX'.$i)->sole());
            $this->get($this->academy.'/my-courses/'.$enrollment->id)->assertOk()->assertSee('শুরু করুন');
            $this->post($this->academy.'/logout');
            $this->flushSession();
        }
    }
}
