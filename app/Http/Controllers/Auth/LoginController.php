<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');

        $rateLimitKey = Str::transliterate(
            Str::lower($credentials['email']) . '|' . $request->ip()
        );

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        // Only disclose application status after verifying the supplied password.
        $candidate = User::where('email', $credentials['email'])->first();

        if (
            $candidate &&
            $candidate->is_active &&
            Hash::check($credentials['password'], $candidate->password) &&
            $candidate->role === 'owner'
        ) {
            $businesses = $candidate->businesses()->get();
            $hasActiveBusiness = $businesses->contains(
                fn ($business) => $business->status === 'active'
            );

            if (! $hasActiveBusiness) {
                $pending = $businesses->firstWhere('status', 'pending');
                $rejected = $businesses->firstWhere('status', 'rejected');
                $suspended = $businesses->firstWhere('status', 'suspended');

                if ($pending) {
                    throw ValidationException::withMessages([
                        'email' => 'Your restaurant application is still pending EES review. You can sign in after it is approved.',
                    ]);
                }

                if ($rejected) {
                    $message = 'Your restaurant application was not approved.';
                    if ($rejected->rejection_reason) {
                        $message .= ' Reason: ' . $rejected->rejection_reason;
                    }

                    throw ValidationException::withMessages([
                        'email' => $message,
                    ]);
                }

                if ($suspended) {
                    throw ValidationException::withMessages([
                        'email' => 'Your restaurant account is currently suspended. Please contact EES Technologies Ghana.',
                    ]);
                }
            }
        }

        if (! Auth::attempt($credentials + ['is_active' => true], $remember)) {
            RateLimiter::hit($rateLimitKey, 60);

            throw ValidationException::withMessages([
                'email' => 'The email or password is incorrect.',
            ]);
        }

        RateLimiter::clear($rateLimitKey);

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('status', 'You have been logged out successfully.');
    }
}
