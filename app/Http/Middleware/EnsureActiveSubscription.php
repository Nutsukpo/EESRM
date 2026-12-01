<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $business = $request->attributes->get('activeBusiness');

        if (!$user || !$business) {
            abort(403, 'An active restaurant is required.');
        }

        $subscription = $business->latestSubscription;

        if (!$subscription) {
            return $this->deny(
                $request,
                $business,
                'This restaurant does not have a subscription yet.'
            );
        }

        $now = now();
        $status = $subscription->status;
        $allowed = false;

        if ($status === 'grandfathered') {
            $allowed = true;
        } elseif ($status === 'active') {
            $periodEnd = $subscription->current_period_end;

            if ($periodEnd && $periodEnd->isFuture()) {
                $allowed = true;
            } elseif (
                $periodEnd &&
                !$subscription->cancel_at_period_end &&
                $now->lt($periodEnd->copy()->addDays(7))
            ) {
                // Maintain grace access if the hourly lifecycle command
                // has not yet changed the status to grace_period.
                $allowed = true;
            }
        } elseif ($status === 'grace_period') {
            $graceEndsAt = $subscription->grace_ends_at;
            $allowed = $graceEndsAt && $graceEndsAt->isFuture();
        }

        if (!$allowed) {
            return $this->deny(
                $request,
                $business,
                'Your restaurant subscription is not active. Please review your billing details.'
            );
        }

        return $next($request);
    }

    private function deny(Request $request, $business, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'billing_url' => route('billing.index'),
            ], 403);
        }

        $membership = $business->users()
            ->whereKey($request->user()->getKey())
            ->first();

        if ($membership && $membership->pivot->role === 'owner') {
            return redirect()
                ->route('billing.index')
                ->with('warning', $message);
        }

        abort(403, $message);
    }
}
