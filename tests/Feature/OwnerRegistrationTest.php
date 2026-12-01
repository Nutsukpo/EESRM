<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_register_as_a_restaurant_owner_pending_approval(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'New Restaurant Owner',
            'email' => 'newowner@example.com',
            'password' => 'SecurePassword123',
            'password_confirmation' => 'SecurePassword123',
            'business_name' => 'New Restaurant',
            'business_email' => 'restaurant@example.com',
            'business_phone' => '0240000000',
            'business_address' => 'Accra, Ghana',
        ]);

        $user = User::where('email', 'newowner@example.com')->first();

        $this->assertNotNull($user);
        $this->assertSame('owner', $user->role);
        $this->assertGuest();

        $business = Business::where('name', 'New Restaurant')->first();

        $this->assertNotNull($business);
        $this->assertSame($user->id, $business->created_by);
        $this->assertSame('pending', $business->status);

        $this->assertDatabaseHas('business_user', [
            'business_id' => $business->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'is_default' => 1,
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');
        $this->assertNull($business->approved_at);
        $this->assertNull($business->approved_by);
    }

    public function test_registration_rejects_an_existing_user_email(): void
    {
        $existing = User::factory()->create([
            'email' => 'existing@example.com',
            'role' => 'cashier',
        ]);

        $originalPassword = $existing->password;

        $this->from(route('register'))
            ->post(route('register.store'), [
                'name' => 'Another Owner',
                'email' => 'existing@example.com',
                'password' => 'SecurePassword123',
                'password_confirmation' => 'SecurePassword123',
                'business_name' => 'Unauthorized Restaurant',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('businesses', [
            'name' => 'Unauthorized Restaurant',
        ]);

        $this->assertSame($originalPassword, $existing->fresh()->password);
    }

    public function test_registration_requires_matching_password_confirmation(): void
    {
        $this->from(route('register'))
            ->post(route('register.store'), [
                'name' => 'Test Owner',
                'email' => 'testowner@example.com',
                'password' => 'SecurePassword123',
                'password_confirmation' => 'DifferentPassword123',
                'business_name' => 'Test Restaurant',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', [
            'email' => 'testowner@example.com',
        ]);
    }
}
