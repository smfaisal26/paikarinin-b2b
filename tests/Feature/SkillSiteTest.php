<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseDay;
use App\Models\User;
use App\Support\SkillSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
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
        $this->get($this->academy.'/start')->assertNotFound();
        $course = Course::create(['title' => 'Digital Guide', 'fee' => 3500, 'duration_days' => 120, 'certificate_enabled' => true]);
        CourseDay::create(['course_id' => $course->id, 'day_number' => 1, 'title' => 'Day 1']);
        $page = $this->academy.'/skill/'.$course->slug.'#enroll';

        $this->get($this->academy.'/start')->assertOk()->assertSee('৳৩,৫০০')
            ->assertSee('এখন ১ দিনের ক্লাস আছে')->assertSee($this->academy.'/start/enroll', false)->assertDontSee('সেমিনার')->assertDontSee('১২০ দিন');

        $this->get($this->academy.'/start/enroll?login=1')->assertRedirect(route('login'));
        $this->get($this->academy.'/start/enroll')->assertRedirect(route('register'));
        $this->post($this->academy.'/register', [
            'name' => 'Rahim', 'phone' => '01712345678', 'email' => 'rahim@example.com',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'rahim@example.com')->sole();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))
            ->assertRedirect($page);
        $this->get($this->academy.'/start/enroll')->assertRedirect($page);
        $this->get($this->academy.'/skill/'.$course->slug)->assertOk()->assertSee('name="trx_id"', false);
    }
}
