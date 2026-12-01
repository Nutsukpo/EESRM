<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Subscription plans
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // 2. Prices by currency and billing interval
        Schema::create('subscription_plan_prices', function (Blueprint $table) {
            $table->id();

            $table->foreignId('plan_id')
                ->constrained('subscription_plans')
                ->restrictOnDelete();

            $table->char('currency', 3);
            $table->string('billing_interval', 20);
            $table->decimal('amount', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(
                ['plan_id', 'currency', 'billing_interval'],
                'subscription_plan_price_unique'
            );
        });

        // 3. Features available across plans
        Schema::create('subscription_features', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('value_type', 20)->default('boolean');
            $table->timestamps();
        });

        // 4. Plan-to-feature configuration
        Schema::create('subscription_plan_feature', function (Blueprint $table) {
            $table->id();

            $table->foreignId('plan_id')
                ->constrained('subscription_plans')
                ->cascadeOnDelete();

            $table->foreignId('feature_id')
                ->constrained('subscription_features')
                ->cascadeOnDelete();

            // Store feature configuration as a string.
            // Examples: "true", "50", "unlimited".
            $table->string('value')->nullable();
            $table->timestamps();

            $table->unique(
                ['plan_id', 'feature_id'],
                'subscription_plan_feature_unique'
            );
        });

        // 5. Restaurant subscriptions
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained('businesses')
                ->restrictOnDelete();

            $table->foreignId('plan_id')
                ->nullable()
                ->constrained('subscription_plans')
                ->nullOnDelete();

            $table->foreignId('plan_price_id')
                ->nullable()
                ->constrained('subscription_plan_prices')
                ->nullOnDelete();

            $table->string('status', 30)->default('pending_payment');

            // Price snapshot: future plan price changes must not
            // change an existing subscription's agreed price.
            $table->char('currency', 3)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('billing_interval', 20)->nullable();

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('grace_ends_at')->nullable();

            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamp('grandfathered_at')->nullable();
            $table->text('grandfathered_reason')->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['business_id', 'status']);
            $table->index(['status', 'current_period_end']);
        });

        // 6. Subscription invoices
        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained('businesses')
                ->restrictOnDelete();

            $table->foreignId('subscription_id')
                ->constrained('subscriptions')
                ->restrictOnDelete();

            $table->string('invoice_number')->unique();
            $table->char('currency', 3);

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);

            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->string('status', 30)->default('unpaid');
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['business_id', 'status']);
            $table->index(['currency', 'status']);
        });

        // 7. Invoice line items
        Schema::create('subscription_invoice_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('invoice_id')
                ->constrained('subscription_invoices')
                ->cascadeOnDelete();

            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_amount', 12, 2);
            $table->decimal('line_total', 12, 2);

            $table->timestamps();
        });

        // 8. Manual subscription payment submissions
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('invoice_id')
                ->constrained('subscription_invoices')
                ->restrictOnDelete();

            $table->foreignId('business_id')
                ->constrained('businesses')
                ->restrictOnDelete();

            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);

            $table->string('payment_method', 50);
            $table->string('payment_reference')->nullable();
            $table->string('evidence_path')->nullable();

            $table->string('status', 20)->default('submitted');
            $table->timestamp('submitted_at')->nullable();

            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();

            $table->index(['business_id', 'status']);
            $table->index(['invoice_id', 'status']);
        });

        // 9. Subscription audit/event history
        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('subscription_id')
                ->constrained('subscriptions')
                ->restrictOnDelete();

            $table->foreignId('business_id')
                ->constrained('businesses')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('action', 100);
            $table->text('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            $table->timestamps();

            $table->index(['business_id', 'created_at']);
            $table->index(['subscription_id', 'created_at']);
        });

        /*
         * Grandfather every restaurant that is already active
         * when subscription billing is introduced.
         *
         * These records have no plan or price because they retain
         * their existing access without subscription charges.
         */
        DB::table('businesses')
            ->where('status', 'active')
            ->orderBy('id')
            ->chunkById(100, function ($businesses) {
                foreach ($businesses as $business) {
                    DB::table('subscriptions')->insert([
                        'business_id' => $business->id,
                        'status' => 'grandfathered',
                        'grandfathered_at' => now(),
                        'grandfathered_reason' =>
                            'Existing active restaurant at subscription billing rollout.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscription_invoice_items');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plan_feature');
        Schema::dropIfExists('subscription_features');
        Schema::dropIfExists('subscription_plan_prices');
        Schema::dropIfExists('subscription_plans');
    }
};
