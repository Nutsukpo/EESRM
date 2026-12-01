<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginRateLimitingTest extends TestCase
{
    use RefreshDatabase;

    private function clearLoginLimit(string $email): void
    {
        $key = Str::transliterate(
            Str::lower($email) . '|127.0.0.1'
        );

        RateLimiter::clear($key);
    }

    public function test_restaurant_login_is_limited_after_five_failed_attempts(): void
    {
        $user = User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
        ]);

        $this->clearLoginLimit($user->email);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'incorrect-password',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ]);

        $response->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'Too many login attempts. Please try again in ',
            session('errors')->first('email')
        );

        $this->assertGuest();
    }

    public function test_platform_login_is_limited_after_five_failed_attempts(): void
    {
        $admin = User::factory()->create([
            'role' => 'platform_admin',
            'is_active' => true,
        ]);

        $this->clearLoginLimit($admin->email);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('platform.login.store'), [
                'email' => $admin->email,
                'password' => 'incorrect-password',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post(route('platform.login.store'), [
            'email' => $admin->email,
            'password' => 'incorrect-password',
        ]);

        $response->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'Too many login attempts. Please try again in ',
            session('errors')->first('email')
        );

        $this->assertGuest();
    }

    public function test_inactive_platform_admin_cannot_sign_in(): void
    {
        $admin = User::factory()->create([
            'role' => 'platform_admin',
            'is_active' => false,
        ]);

        $this->clearLoginLimit($admin->email);

        $this->post(route('platform.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_active_platform_admin_can_still_sign_in(): void
    {
        $admin = User::factory()->create([
            'role' => 'platform_admin',
            'is_active' => true,
        ]);

        $this->clearLoginLimit($admin->email);

        $this->post(route('platform.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('platform.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_successful_restaurant_login_still_works(): void
    {
        $owner = User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
        ]);

        $this->clearLoginLimit($owner->email);

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($owner);
    }
}
