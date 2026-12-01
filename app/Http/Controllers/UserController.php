<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesActiveBusiness;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class UserController extends Controller
{
    use ResolvesActiveBusiness;

    private function requireOwner(): void
    {
        abort_unless(
            auth()->check()
                && auth()->user()->businessRole($this->activeBusinessId()) === 'owner',
            403,
            'Only the owner of this business can manage user accounts.'
        );
    }

    public function index(): View
    {
        $this->requireOwner();

        $users = User::whereHas('businesses', function ($query) {
            $query->where('businesses.id', $this->activeBusinessId());
        })
            ->orderBy('name')
            ->paginate(10);

        return view('users.index', compact('users'));
    }

    public function create(): View
    {
        $this->requireOwner();

        return view('users.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requireOwner();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
            ],
            'role' => [
                'required',
                Rule::in(['cashier', 'server']),
            ],
            'password' => [
                Rule::requiredIf(
                    fn () => ! User::where('email', $request->input('email'))->exists()
                ),
                'nullable',
                'confirmed',
                Password::min(8),
            ],
        ]);

        $business = $this->activeBusiness();

        DB::transaction(function () use ($validated, $business) {
            // Recheck inside the transaction to avoid relying only on
            // the validation-time existence check.
            $staff = User::where('email', $validated['email'])
                ->lockForUpdate()
                ->first();

            if ($staff) {
                $alreadyMember = $staff->businesses()
                    ->where('businesses.id', $business->id)
                    ->exists();

                if ($alreadyMember) {
                    throw ValidationException::withMessages([
                        'email' => 'This user already belongs to this restaurant.',
                    ]);
                }

                // Preserve the existing account, password and global role.
                $isDefault = ! $staff->businesses()->exists();
            } else {
                $staff = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'role' => $validated['role'],
                    'password' => Hash::make($validated['password']),
                ]);

                $isDefault = true;
            }

            $staff->businesses()->attach($business->id, [
                'role' => $validated['role'],
                'is_default' => $isDefault,
            ]);
        });

        return redirect()
            ->route('users.index')
            ->with('status', 'Staff membership created successfully.');
    }
}
