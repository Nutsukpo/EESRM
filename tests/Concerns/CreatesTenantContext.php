<?php

namespace Tests\Concerns;

use App\Models\Business;
use App\Models\Subscription;
use App\Models\User;

trait CreatesTenantContext
{
    protected ?Business $testBusiness = null;

    protected function tenantUser(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);

        if (!$this->testBusiness) {
            $this->testBusiness = Business::create([
                'name' => 'Test Restaurant',
                'slug' => 'test-restaurant-' . $user->id,
                'status' => 'active',
                'created_by' => $user->id,
            ]);

            Subscription::create([
                'business_id' => $this->testBusiness->id,
                'status' => 'grandfathered',
                'grandfathered_at' => now(),
                'grandfathered_reason' => 'Legacy restaurant fixture for feature tests.',
            ]);
        }

        $user->businesses()->attach($this->testBusiness->id, [
            'role' => $role,
            'is_default' => true,
        ]);

        $this->activateTestBusiness();

        return $user;
    }

    protected function testBusinessId(): int
    {
        if (!$this->testBusiness) {
            throw new \RuntimeException(
                'Create a tenant user before creating tenant records.'
            );
        }

        return (int) $this->testBusiness->id;
    }

    protected function activateTestBusiness(): void
    {
        if ($this->testBusiness) {
            app()->instance('activeBusiness', $this->testBusiness);
        }
    }
}
