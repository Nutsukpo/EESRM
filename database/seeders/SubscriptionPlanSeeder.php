<?php

namespace Database\Seeders;

use App\Models\SubscriptionFeature;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = [
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'Essential tools for small restaurants.',
                'sort_order' => 1,
                'prices' => ['monthly' => 100, 'annual' => 1000],
                'features' => [
                    'pos',
                    'menu-management',
                    'inventory-management',
                    'basic-reports',
                ],
            ],
            [
                'name' => 'Professional',
                'slug' => 'professional',
                'description' => 'Advanced management tools for growing restaurants.',
                'sort_order' => 2,
                'prices' => ['monthly' => 200, 'annual' => 2000],
                'features' => [
                    'pos',
                    'menu-management',
                    'inventory-management',
                    'basic-reports',
                    'advanced-reports',
                    'staff-management',
                    'activity-history',
                    'business-insights',
                ],
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'The complete plan for larger restaurant operations.',
                'sort_order' => 3,
                'prices' => ['monthly' => 300, 'annual' => 3000],
                'features' => [
                    'pos',
                    'menu-management',
                    'inventory-management',
                    'basic-reports',
                    'advanced-reports',
                    'staff-management',
                    'activity-history',
                    'business-insights',
                    'multi-branch-management',
                    'advanced-analytics',
                    'priority-support',
                ],
            ],
        ];

        $featureDefinitions = [
            'pos' => ['POS and sales management', 'Core point-of-sale operations.'],
            'menu-management' => ['Menu management', 'Manage restaurant menu categories and items.'],
            'inventory-management' => ['Inventory management', 'Manage restaurant inventory.'],
            'basic-reports' => ['Basic sales reports', 'Access standard sales reports.'],
            'advanced-reports' => ['Advanced reports', 'Access expanded reporting tools.'],
            'staff-management' => ['Staff management', 'Manage restaurant staff and memberships.'],
            'activity-history' => ['Activity history', 'Review restaurant activity history.'],
            'business-insights' => ['Business insights', 'Access business performance insights.'],
            'multi-branch-management' => ['Multi-branch management', 'Manage multiple restaurant branches.'],
            'advanced-analytics' => ['Advanced analytics', 'Access advanced analytics capabilities.'],
            'priority-support' => ['Priority support', 'Priority customer support entitlement.'],
        ];

        foreach ($featureDefinitions as $slug => [$name, $description]) {
            SubscriptionFeature::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'description' => $description,
                    'value_type' => 'boolean',
                ]
            );
        }

        foreach ($definitions as $definition) {
            $plan = SubscriptionPlan::firstOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'is_active' => true,
                    'sort_order' => $definition['sort_order'],
                ]
            );

            // firstOrCreate preserves any price subsequently changed by EES.
            foreach ($definition['prices'] as $interval => $amount) {
                $plan->prices()->firstOrCreate(
                    [
                        'currency' => 'GHS',
                        'billing_interval' => $interval,
                    ],
                    [
                        'amount' => $amount,
                        'is_active' => true,
                    ]
                );
            }

            foreach ($definition['features'] as $slug) {
                $feature = SubscriptionFeature::where('slug', $slug)->first();

                if ($feature) {
                    $plan->features()->syncWithoutDetaching([
                        $feature->id => ['value' => 'enabled'],
                    ]);
                }
            }
        }
    }
}
