<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessSwitchTest extends TestCase
{
    use RefreshDatabase;

    private function createBusiness(User $owner, string $name): Business
    {
        return Business::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid(),
            'status' => 'active',
            'created_by' => $owner->id,
        ]);
    }

    public function test_user_can_switch_to_another_business_they_belong_to(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $businessA = $this->createBusiness($owner, 'Switch Restaurant A');
        $businessB = $this->createBusiness($owner, 'Switch Restaurant B');

        $owner->businesses()->attach($businessA->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        $owner->businesses()->attach($businessB->id, [
            'role' => 'owner',
            'is_default' => false,
        ]);

        $this->actingAs($owner)
            ->withSession(['active_business_id' => $businessA->id])
            ->post(route('business.switch'), [
                'business_id' => $businessB->id,
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('active_business_id', $businessB->id);
    }

    public function test_user_cannot_switch_to_a_business_they_do_not_belong_to(): void
    {
        $ownerA = User::factory()->create(['role' => 'owner']);
        $ownerB = User::factory()->create(['role' => 'owner']);

        $businessA = $this->createBusiness($ownerA, 'Authorized Restaurant');
        $businessB = $this->createBusiness($ownerB, 'Private Restaurant');

        $ownerA->businesses()->attach($businessA->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        $ownerB->businesses()->attach($businessB->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        $this->actingAs($ownerA)
            ->withSession(['active_business_id' => $businessA->id])
            ->post(route('business.switch'), [
                'business_id' => $businessB->id,
            ])
            ->assertNotFound()
            ->assertSessionHas('active_business_id', $businessA->id);
    }

    public function test_user_cannot_switch_to_an_inactive_business(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $businessA = $this->createBusiness($owner, 'Current Restaurant');
        $businessB = $this->createBusiness($owner, 'Inactive Restaurant');

        $businessB->update(['status' => 'inactive']);

        $owner->businesses()->attach($businessA->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        $owner->businesses()->attach($businessB->id, [
            'role' => 'owner',
            'is_default' => false,
        ]);

        $this->actingAs($owner)
            ->withSession(['active_business_id' => $businessA->id])
            ->post(route('business.switch'), [
                'business_id' => $businessB->id,
            ])
            ->assertNotFound()
            ->assertSessionHas('active_business_id', $businessA->id);
    }
}
