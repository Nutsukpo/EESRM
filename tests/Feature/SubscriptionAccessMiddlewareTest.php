<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\Business;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SubscriptionAccessMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private function makeContext(string $role = 'owner'): array
    {
        $user = User::factory()->create(['role' => 'owner']);

        $business = Business::create([
            'name' => 'Subscription Test Restaurant',
            'slug' => 'subscription-test-' . uniqid(),
            'status' => 'active',
            'created_by' => $user->id,
        ]);

        $user->businesses()->attach($business->id, [
            'role' => $role,
            'is_default' => true,
        ]);

        $request = Request::create('/dashboard', 'GET');
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('activeBusiness', $business);

        return [$user, $business, $request];
    }

    private function addSubscription(
        Business $business,
        string $status,
        array $attributes = []
    ): Subscription {
        return Subscription::create(array_merge([
            'business_id' => $business->id,
            'status' => $status,
        ], $attributes));
    }

    private function runMiddleware(Request $request): Response
    {
        return app(EnsureActiveSubscription::class)->handle(
            $request,
            fn (Request $request) => new Response('Allowed', 200)
        );
    }

    public function test_grandfathered_restaurant_has_access(): void
    {
        [, $business, $request] = $this->makeContext();
        $this->addSubscription($business, 'grandfathered');

        $this->assertSame(200, $this->runMiddleware($request)->getStatusCode());
    }

    public function test_active_subscription_with_future_period_end_has_access(): void
    {
        [, $business, $request] = $this->makeContext();
        $this->addSubscription($business, 'active', [
            'current_period_start' => now()->subDay(),
            'current_period_end' => now()->addDays(20),
        ]);

        $this->assertSame(200, $this->runMiddleware($request)->getStatusCode());
    }

    public function test_grace_period_has_access_before_deadline(): void
    {
        [, $business, $request] = $this->makeContext();
        $this->addSubscription($business, 'grace_period', [
            'grace_ends_at' => now()->addDays(3),
        ]);

        $this->assertSame(200, $this->runMiddleware($request)->getStatusCode());
    }

    public function test_expired_grace_period_redirects_owner_to_billing(): void
    {
        [, $business, $request] = $this->makeContext();
        $this->addSubscription($business, 'grace_period', [
            'grace_ends_at' => now()->subMinute(),
        ]);

        $response = $this->runMiddleware($request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('billing.index'), $response->headers->get('Location'));
    }

    public function test_pending_payment_redirects_owner_to_billing(): void
    {
        [, $business, $request] = $this->makeContext();
        $this->addSubscription($business, 'pending_payment');

        $response = $this->runMiddleware($request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('billing.index'), $response->headers->get('Location'));
    }

    public function test_expired_suspended_and_cancelled_are_blocked(): void
    {
        foreach (['expired', 'suspended', 'cancelled'] as $status) {
            [, $business, $request] = $this->makeContext();
            $this->addSubscription($business, $status);

            $response = $this->runMiddleware($request);

            $this->assertSame(302, $response->getStatusCode(), $status);
        }
    }

    public function test_missing_subscription_redirects_owner_to_billing(): void
    {
        [, , $request] = $this->makeContext();

        $response = $this->runMiddleware($request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('billing.index'), $response->headers->get('Location'));
    }

    public function test_cancelled_at_period_end_does_not_receive_grace_access(): void
    {
        [, $business, $request] = $this->makeContext();
        $this->addSubscription($business, 'active', [
            'current_period_end' => now()->subDay(),
            'cancel_at_period_end' => true,
        ]);

        $this->assertSame(302, $this->runMiddleware($request)->getStatusCode());
    }

    public function test_staff_without_eligible_subscription_receives_forbidden(): void
    {
        [, $business, $request] = $this->makeContext('cashier');
        $this->addSubscription($business, 'expired');

        try {
            $this->runMiddleware($request);
            $this->fail('Staff must not be redirected to the owner billing portal.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_active_subscription_past_period_end_retains_access_during_grace_window(): void
    {
        [, $business, $request] = $this->makeContext();
        $this->addSubscription($business, 'active', [
            'current_period_end' => now()->subDays(2),
            'cancel_at_period_end' => false,
        ]);

        $this->assertSame(200, $this->runMiddleware($request)->getStatusCode());
    }
}
