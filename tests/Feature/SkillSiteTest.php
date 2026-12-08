<?php

namespace Tests\Feature;

use App\Support\SkillSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
