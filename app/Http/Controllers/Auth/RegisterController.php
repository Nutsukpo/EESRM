<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'business_name' => ['required', 'string', 'max:255'],
            'business_email' => ['nullable', 'email', 'max:255'],
            'business_phone' => ['nullable', 'string', 'max:50'],
            'business_address' => ['nullable', 'string', 'max:2000'],
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => Str::lower($validated['email']),
                'password' => $validated['password'],
                'role' => 'owner',
            ]);

            $business = Business::create([
                'name' => $validated['business_name'],
                'slug' => Str::slug($validated['business_name'])
                    . '-' . Str::lower(Str::random(8)),
                'email' => $validated['business_email'] ?? null,
                'phone' => $validated['business_phone'] ?? null,
                'address' => $validated['business_address'] ?? null,
                'status' => 'active',
                'created_by' => $user->id,
            ]);

            $user->businesses()->attach($business->id, [
                'role' => 'owner',
                'is_default' => true,
            ]);

            return $user;
        });

        Auth::login($user);

        $request->session()->regenerate();
        $request->session()->put('active_business_id', $user->businesses()->firstOrFail()->id);

        return redirect()
            ->route('dashboard')
            ->with('status', 'Your restaurant account has been created successfully.');
    }
}
