<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetActiveBusiness
{
    /**
     * Resolve the authenticated user's active business.
     *
     * A business is accessible only when the authenticated user
     * has a membership in that business and the business is active.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(401);
        }

        if ($user->role === 'platform_admin') {
            abort(403, 'Platform administrators must use the platform dashboard.');
        }

        $memberships = $user->businesses()
            ->where('businesses.status', 'active');

        $selectedBusinessId = $request->session()->get('active_business_id');

        $business = null;

        if ($selectedBusinessId) {
            $business = (clone $memberships)
                ->where('businesses.id', $selectedBusinessId)
                ->first();
        }

        // If the selected business is missing or no longer accessible,
        // use the user's default active business.
        if (!$business) {
            $business = (clone $memberships)
                ->orderByPivot('is_default', 'desc')
                ->orderBy('businesses.id')
                ->first();
        }

        if (!$business) {
            abort(403, 'You do not have access to an active business.');
        }

        $request->session()->put('active_business_id', $business->id);

        // Make the verified business available to controllers and services.
        $request->attributes->set('activeBusiness', $business);
        app()->instance('activeBusiness', $business);

        return $next($request);
    }
}
