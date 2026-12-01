<?php

namespace Tests\Feature;

use App\Http\Middleware\SetActiveBusiness;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ActiveBusinessMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private function makeBusiness(User $owner, string $name): Business
    {
        return Business::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid(),
            'status' => 'active',
            'created_by' => $owner->id,
        ]);
    }

    private function addMembership(
        User $user,
        Business $business,
        string $role,
        bool $default = false
    ): void {
        $user->businesses()->attach($business->id, [
            'role' => $role,
            'is_default' => $default,
        ]);
    }

    private function runMiddleware(
        User $user,
        ?int $selectedBusinessId = null
    ): Request {
        $request = Request::create('/dashboard', 'GET');
        $request->setUserResolver(fn () => $user);

        $session = app('session')->driver();
        $session->start();

        if ($selectedBusinessId !== null) {
            $session->put('active_business_id', $selectedBusinessId);
        }

        $request->setLaravelSession($session);

        $middleware = app(SetActiveBusiness::class);

        $middleware->handle(
            $request,
            fn (Request $request) => new Response('OK', 200)
        );

        return $request;
    }

    public function test_user_gets_their_default_active_business(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $business = $this->makeBusiness($owner, 'Default Restaurant');

        $this->addMembership($owner, $business, 'owner', true);

        $request = $this->runMiddleware($owner);

        $this->assertSame(
            $business->id,
            (int) $request->attributes->get('activeBusiness')->id
        );

        $this->assertSame(
            $business->id,
            (int) $request->session()->get('active_business_id')
        );
    }

    public function test_user_can_select_another_business_they_belong_to(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $businessA = $this->makeBusiness($owner, 'Restaurant Alpha');
        $businessB = $this->makeBusiness($owner, 'Restaurant Beta');

        $this->addMembership($owner, $businessA, 'owner', true);
        $this->addMembership($owner, $businessB, 'owner', false);

        $request = $this->runMiddleware($owner, $businessB->id);

        $this->assertSame(
            $businessB->id,
            (int) $request->attributes->get('activeBusiness')->id
        );

        $this->assertSame(
            $businessB->id,
            (int) $request->session()->get('active_business_id')
        );
    }

    public function test_user_cannot_select_a_business_they_do_not_belong_to(): void
    {
        $ownerA = User::factory()->create(['role' => 'owner']);
        $ownerB = User::factory()->create(['role' => 'owner']);

        $businessA = $this->makeBusiness($ownerA, 'Restaurant Owner A');
        $businessB = $this->makeBusiness($ownerB, 'Restaurant Owner B');

        $this->addMembership($ownerA, $businessA, 'owner', true);
        $this->addMembership($ownerB, $businessB, 'owner', true);

        $request = Request::create('/dashboard', 'GET');
        $request->setUserResolver(fn () => $ownerA);

        $session = app('session')->driver();
        $session->start();
        $session->put('active_business_id', $businessB->id);
        $request->setLaravelSession($session);

        app(SetActiveBusiness::class)->handle(
            $request,
            fn (Request $request) => new Response('OK', 200)
        );

        // The unauthorized selection must never become active.
        // The middleware should fall back to the user's own default business.
        $this->assertSame(
            $businessA->id,
            (int) $request->attributes->get('activeBusiness')->id
        );

        $this->assertSame(
            $businessA->id,
            (int) $request->session()->get('active_business_id')
        );

        $this->assertNotSame(
            $businessB->id,
            (int) $request->attributes->get('activeBusiness')->id
        );
    }

    public function test_inactive_selected_business_falls_back_to_default(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $defaultBusiness = $this->makeBusiness($owner, 'Active Default Restaurant');
        $inactiveBusiness = $this->makeBusiness($owner, 'Inactive Restaurant');

        $inactiveBusiness->update(['status' => 'inactive']);

        $this->addMembership($owner, $defaultBusiness, 'owner', true);
        $this->addMembership($owner, $inactiveBusiness, 'owner', false);

        $request = $this->runMiddleware($owner, $inactiveBusiness->id);

        $this->assertSame(
            $defaultBusiness->id,
            (int) $request->attributes->get('activeBusiness')->id
        );

        $this->assertSame(
            $defaultBusiness->id,
            (int) $request->session()->get('active_business_id')
        );
    }

    public function test_user_without_an_active_business_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'owner']);

        $request = Request::create('/dashboard', 'GET');
        $request->setUserResolver(fn () => $user);

        $session = app('session')->driver();
        $session->start();
        $request->setLaravelSession($session);

        try {
            app(SetActiveBusiness::class)->handle(
                $request,
                fn (Request $request) => new Response('OK', 200)
            );

            $this->fail('A user without an active business should be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_middleware_rejects_unauthenticated_requests(): void
    {
        $request = Request::create('/dashboard', 'GET');
        $request->setUserResolver(fn () => null);

        $session = app('session')->driver();
        $session->start();
        $request->setLaravelSession($session);

        try {
            app(SetActiveBusiness::class)->handle(
                $request,
                fn (Request $request) => new Response('OK', 200)
            );

            $this->fail('An unauthenticated request should be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(401, $exception->getStatusCode());
        }
    }
}
