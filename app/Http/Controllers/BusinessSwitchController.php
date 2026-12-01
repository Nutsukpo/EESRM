<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class BusinessSwitchController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_id' => ['required', 'integer', 'min:1'],
        ]);

        // Only an active business belonging to the authenticated user
        // can become the selected business.
        $business = $request->user()
            ->businesses()
            ->where('businesses.id', $validated['business_id'])
            ->where('businesses.status', 'active')
            ->firstOrFail();

        $request->session()->put('active_business_id', $business->id);

        return redirect()
            ->route('dashboard')
            ->with('status', 'You are now working in ' . $business->name . '.');
    }
}
