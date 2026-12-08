<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkillSiteRegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_on_academy_keeps_the_referrer(): void
    {
        $ref = User::factory()->create(['phone' => '01711111111']);
        $this->get('http://digitalskill.localhost/register?ref=01711111111')->assertOk()->assertSee('reference_phone', false);
        $this->post('http://digitalskill.localhost/register', [
            'name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01822222222', 'reference_phone' => '01711111111',
            'password' => 'secret1234', 'password_confirmation' => 'secret1234',
        ])->assertRedirect();
        $this->assertSame($ref->id, User::where('email', 'rahim@example.com')->value('referred_by'));
    }
}
