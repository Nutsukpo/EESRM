<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SubscriptionFeature;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionPlanController extends Controller
{
    public function index(): View
    {
        $plans = SubscriptionPlan::query()
            ->with(['prices', 'features'])
            ->withCount('subscriptions')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('platform.subscription-plans.index', compact('plans'));
    }

    public function create(): View
    {
        $plan = new SubscriptionPlan();
        $features = SubscriptionFeature::orderBy('name')->get();

        return view('platform.subscription-plans.form', compact(
            'plan',
            'features'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePlan($request);

        $plan = DB::transaction(function () use ($validated) {
            $plan = SubscriptionPlan::create([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] ?? null,
                'is_active' => $validated['is_active'],
                'sort_order' => $validated['sort_order'] ?? 0,
            ]);

            $this->savePrices($plan, $validated);
            $this->saveFeatures($plan, $validated['features'] ?? []);

            $this->audit(
                'subscription_plan_created',
                "Created subscription plan {$plan->name}.",
                null,
                $this->snapshot($plan->fresh(['prices', 'features']))
            );

            return $plan;
        });

        return redirect()
            ->route('platform.subscription-plans.index')
            ->with('success', "Subscription plan {$plan->name} created successfully.");
    }

    public function edit(SubscriptionPlan $subscriptionPlan): View
    {
        $subscriptionPlan->load(['prices', 'features']);
        $features = SubscriptionFeature::orderBy('name')->get();

        return view('platform.subscription-plans.form', [
            'plan' => $subscriptionPlan,
            'features' => $features,
        ]);
    }

    public function update(
        Request $request,
        SubscriptionPlan $subscriptionPlan
    ): RedirectResponse {
        $validated = $this->validatePlan($request, $subscriptionPlan);

        DB::transaction(function () use ($subscriptionPlan, $validated) {
            $before = $this->snapshot(
                $subscriptionPlan->fresh(['prices', 'features'])
            );

            $subscriptionPlan->update([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] ?? null,
                'is_active' => $validated['is_active'],
                'sort_order' => $validated['sort_order'] ?? 0,
            ]);

            $this->savePrices($subscriptionPlan, $validated);
            $this->saveFeatures(
                $subscriptionPlan,
                $validated['features'] ?? []
            );

            $after = $this->snapshot(
                $subscriptionPlan->fresh(['prices', 'features'])
            );

            $this->audit(
                'subscription_plan_updated',
                "Updated subscription plan {$subscriptionPlan->name}.",
                $before,
                $after
            );
        });

        return redirect()
            ->route('platform.subscription-plans.index')
            ->with('success', 'Subscription plan updated successfully.');
    }

    public function updateStatus(
        Request $request,
        SubscriptionPlan $subscriptionPlan
    ): RedirectResponse {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $newStatus = (bool) $validated['is_active'];
        $oldStatus = (bool) $subscriptionPlan->is_active;

        if ($newStatus === $oldStatus) {
            return back()->with('success', 'The plan already has that status.');
        }

        DB::transaction(function () use (
            $subscriptionPlan,
            $newStatus,
            $oldStatus
        ) {
            $subscriptionPlan->update(['is_active' => $newStatus]);

            $this->audit(
                $newStatus
                    ? 'subscription_plan_activated'
                    : 'subscription_plan_deactivated',
                sprintf(
                    '%s subscription plan %s.',
                    $newStatus ? 'Activated' : 'Deactivated',
                    $subscriptionPlan->name
                ),
                ['is_active' => $oldStatus],
                ['is_active' => $newStatus]
            );
        });

        return back()->with('success', 'Subscription plan status updated.');
    }

    private function validatePlan(
        Request $request,
        ?SubscriptionPlan $plan = null
    ): array {
        $id = $plan?->id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required',
                'string',
                'max:150',
                'alpha_dash',
                Rule::unique('subscription_plans', 'slug')->ignore($id),
            ],
            'description' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],

            'prices' => ['required', 'array'],
            'prices.monthly' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'prices.annual' => ['required', 'numeric', 'gt:0', 'max:9999999999'],

            'features' => ['nullable', 'array'],
            'features.*' => [
                'nullable',
                'string',
                'max:255',
                'exists:subscription_features,slug',
            ],
        ]);

        $monthlyPrice = round((float) $validated['prices']['monthly'], 2);
        $annualPrice = round((float) $validated['prices']['annual'], 2);
        $expectedAnnualPrice = round($monthlyPrice * 10, 2);

        if ($annualPrice !== $expectedAnnualPrice) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'prices.annual' => sprintf(
                    'The annual price must equal 10 months of the monthly price (GHS %s). This gives the customer two months free.',
                    number_format($expectedAnnualPrice, 2)
                ),
            ]);
        }

        return $validated;
    }

    private function savePrices(
        SubscriptionPlan $plan,
        array $validated
    ): void {
        foreach (['monthly', 'annual'] as $interval) {
            $plan->prices()->updateOrCreate(
                [
                    'currency' => 'GHS',
                    'billing_interval' => $interval,
                ],
                [
                    'amount' => $validated['prices'][$interval],
                    'is_active' => true,
                ]
            );
        }
    }

    private function saveFeatures(
        SubscriptionPlan $plan,
        array $selected
    ): void {
        $sync = [];

        foreach ($selected as $slug) {
            $feature = SubscriptionFeature::where('slug', $slug)->first();

            if ($feature) {
                $sync[$feature->id] = ['value' => 'enabled'];
            }
        }

        $plan->features()->sync($sync);
    }

    private function snapshot(SubscriptionPlan $plan): array
    {
        return [
            'name' => $plan->name,
            'slug' => $plan->slug,
            'description' => $plan->description,
            'is_active' => (bool) $plan->is_active,
            'sort_order' => $plan->sort_order,
            'prices' => $plan->prices->map(fn ($price) => [
                'currency' => $price->currency,
                'billing_interval' => $price->billing_interval,
                'amount' => $price->amount,
                'is_active' => (bool) $price->is_active,
            ])->values()->all(),
            'features' => $plan->features->pluck('slug')->sort()->values()->all(),
        ];
    }

    private function audit(
        string $action,
        string $description,
        ?array $oldValues,
        ?array $newValues
    ): void {
        AuditLog::create([
            'business_id' => null,
            'user_id' => auth()->id(),
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 2000),
        ]);
    }
}
