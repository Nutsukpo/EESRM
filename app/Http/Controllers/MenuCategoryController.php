<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesActiveBusiness;

use App\Models\MenuCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class MenuCategoryController extends Controller
{
    use ResolvesActiveBusiness;

    /**
     * Restrict menu management to the restaurant owner.
     */
    private function requireOwner(): void
    {
        abort_unless(
            auth()->check() && auth()->user()->businessRole($this->activeBusinessId()) === 'owner',
            403,
            'Only the owner can manage menu items and categories.'
        );
    }


    public function index(): View
    {
        $this->requireOwner();
        $categories = MenuCategory::query()
            ->where('business_id', $this->activeBusinessId())
            ->withCount('menuItems')
            ->orderBy('name')
            ->paginate(10);

        return view('categories.index', compact('categories'));
    }

    public function create(): View
    {
        $this->requireOwner();
        return view('categories.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requireOwner();
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('menu_categories', 'name')
                    ->where('business_id', $this->activeBusinessId()),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $validated['is_active'] = true;

        MenuCategory::create([
            ...$validated,
            'business_id' => $this->activeBusinessId(),
        ]);

        return redirect()
            ->route('categories.index')
            ->with('status', 'Menu category created successfully.');
    }

    public function edit(MenuCategory $category): View
    {
        $this->requireOwner();
        $this->assertSameBusiness($category);

        return view('categories.edit', compact('category'));
    }

    public function update(Request $request, MenuCategory $category): RedirectResponse
    {
        $this->requireOwner();
        $this->assertSameBusiness($category);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('menu_categories', 'name')
                    ->where('business_id', $this->activeBusinessId())
                    ->ignore($category->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $category->update($validated);

        return redirect()
            ->route('categories.index')
            ->with('status', 'Menu category updated successfully.');
    }

    public function toggleStatus(MenuCategory $category): RedirectResponse
    {
        $this->requireOwner();
        $this->assertSameBusiness($category);

        $category->update([
            'is_active' => ! $category->is_active,
        ]);

        return redirect()
            ->route('categories.index')
            ->with('status', 'Category status updated successfully.');
    }
}
