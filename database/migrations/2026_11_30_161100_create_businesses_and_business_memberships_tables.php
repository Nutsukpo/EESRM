<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | 1. Businesses
        |--------------------------------------------------------------------------
        */

        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });

        /*
        |--------------------------------------------------------------------------
        | 2. Business memberships
        |--------------------------------------------------------------------------
        */

        Schema::create('business_user', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('role')->default('cashier');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(
                ['business_id', 'user_id'],
                'business_user_business_user_unique'
            );

            $table->index(['user_id', 'is_default']);
        });

        /*
        |--------------------------------------------------------------------------
        | 3. Add business ownership to existing records
        |--------------------------------------------------------------------------
        */

        $tables = [
            'menu_categories',
            'menu_items',
            'orders',
            'payments',
            'audit_logs',
        ];

        foreach ($tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('business_id')
                    ->nullable()
                    ->after('id')
                    ->constrained()
                    ->restrictOnDelete();
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 4. Migrate existing restaurant data when a legacy owner exists
        |--------------------------------------------------------------------------
        |
        | Production/development databases may already contain the owner.
        | Fresh test databases may not. Both situations must be supported.
        |
        */

        $owner = DB::table('users')
            ->where('id', 1)
            ->first();

        if ($owner) {
            $businessId = DB::table('businesses')->insertGetId([
                'name' => 'eeS Restaurant',
                'slug' => 'ees-restaurant',
                'status' => 'active',
                'created_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /*
            |--------------------------------------------------------------------------
            | 5. Attach existing records to the legacy business
            |--------------------------------------------------------------------------
            */

            foreach ($tables as $tableName) {
                DB::table($tableName)->update([
                    'business_id' => $businessId,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | 6. Assign existing users to the legacy business
            |--------------------------------------------------------------------------
            */

            $users = DB::table('users')->get();

            foreach ($users as $user) {
                DB::table('business_user')->insert([
                    'business_id' => $businessId,
                    'user_id' => $user->id,
                    'role' => $user->role,
                    'is_default' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | 6. Make menu category names unique per business
        |--------------------------------------------------------------------------
        */

        Schema::table('menu_categories', function (Blueprint $table) {
            $table->dropUnique('menu_categories_name_unique');

            $table->unique(
                ['business_id', 'name'],
                'menu_categories_business_name_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('menu_categories', function (Blueprint $table) {
            $table->dropUnique(
                'menu_categories_business_name_unique'
            );

            $table->unique('name', 'menu_categories_name_unique');
        });

        foreach ([
            'audit_logs',
            'payments',
            'orders',
            'menu_items',
            'menu_categories',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('business_id');
            });
        }

        Schema::dropIfExists('business_user');
        Schema::dropIfExists('businesses');
    }
};
