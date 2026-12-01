
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\MenuCategoryController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SalesReportController;
use App\Http\Controllers\ActivityLogController;

use App\Http\Middleware\LogUserActivity;
use App\Http\Middleware\SetActiveBusiness;
use App\Http\Controllers\BusinessSwitchController;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::redirect('/', '/login');

/*
|--------------------------------------------------------------------------
| EES Platform Administration
|--------------------------------------------------------------------------
*/

Route::prefix('platform')->name('platform.')->group(function () {
    Route::get('/login', [\App\Http\Controllers\Platform\AuthController::class, 'create'])
        ->name('login');

    Route::post('/login', [\App\Http\Controllers\Platform\AuthController::class, 'store'])
        ->name('login.store');

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [\App\Http\Controllers\Platform\AuthController::class, 'destroy'])
            ->name('logout');

        Route::middleware([
            \App\Http\Middleware\EnsureActiveUser::class,
            \App\Http\Middleware\EnsurePlatformAdmin::class,
            \App\Http\Middleware\LogUserActivity::class,
        ])->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\Platform\DashboardController::class, 'index'])
                ->name('dashboard');

            Route::get('/users', [\App\Http\Controllers\Platform\UserController::class, 'index'])
                ->name('users.index');

            Route::get('/users/{user}', [\App\Http\Controllers\Platform\UserController::class, 'show'])
                ->name('users.show');

            Route::patch('/users/{user}/status', [\App\Http\Controllers\Platform\UserController::class, 'updateStatus'])
                ->name('users.status');

            Route::get('/restaurants', [\App\Http\Controllers\Platform\RestaurantController::class, 'index'])
                ->name('restaurants.index');

            Route::get('/restaurants/{business}', [\App\Http\Controllers\Platform\RestaurantController::class, 'show'])
                ->name('restaurants.show');

            Route::patch('/restaurants/{business}/status', [\App\Http\Controllers\Platform\RestaurantController::class, 'updateStatus'])
                ->name('restaurants.status');

            Route::get('/restaurants/{business}/subscription', [\App\Http\Controllers\Platform\SubscriptionController::class, 'create'])
                ->name('subscriptions.assign');

            Route::post('/restaurants/{business}/subscription', [\App\Http\Controllers\Platform\SubscriptionController::class, 'store'])
                ->name('subscriptions.store');


            Route::get('/applications', [\App\Http\Controllers\Platform\RestaurantApplicationController::class, 'index'])
                ->name('applications.index');

            Route::get('/applications/{business}', [\App\Http\Controllers\Platform\RestaurantApplicationController::class, 'show'])
                ->name('applications.show');

            Route::patch('/applications/{business}/approve', [\App\Http\Controllers\Platform\RestaurantApplicationController::class, 'approve'])
                ->name('applications.approve');

            Route::patch('/applications/{business}/reject', [\App\Http\Controllers\Platform\RestaurantApplicationController::class, 'reject'])
                ->name('applications.reject');


            // Platform-wide payment transactions and revenue reporting.
            Route::get('/payments', [\App\Http\Controllers\Platform\PaymentController::class, 'index'])
                ->name('payments.index');

            // Keep static routes before the dynamic payment detail route.
            Route::get('/payments/export', [\App\Http\Controllers\Platform\PaymentController::class, 'export'])
                ->name('payments.export');

            Route::get('/payments/revenue', [\App\Http\Controllers\Platform\PaymentController::class, 'revenue'])
                ->name('payments.revenue');

            Route::get('/payments/{payment}', [\App\Http\Controllers\Platform\PaymentController::class, 'show'])
                ->whereNumber('payment')
                ->name('payments.show');


            // EES platform subscription payment verification (separate from POS payments).
            Route::get('/subscription-payments', [\App\Http\Controllers\Platform\SubscriptionPaymentController::class, 'index'])
                ->name('subscription-payments.index');

            Route::get('/subscription-payments/{payment}', [\App\Http\Controllers\Platform\SubscriptionPaymentController::class, 'show'])
                ->whereNumber('payment')
                ->name('subscription-payments.show');

            Route::get('/subscription-payments/{payment}/evidence', [\App\Http\Controllers\Platform\SubscriptionPaymentController::class, 'evidence'])
                ->whereNumber('payment')
                ->name('subscription-payments.evidence');

            Route::patch('/subscription-payments/{payment}/verify', [\App\Http\Controllers\Platform\SubscriptionPaymentController::class, 'verify'])
                ->whereNumber('payment')
                ->name('subscription-payments.verify');

            Route::patch('/subscription-payments/{payment}/reject', [\App\Http\Controllers\Platform\SubscriptionPaymentController::class, 'reject'])
                ->whereNumber('payment')
                ->name('subscription-payments.reject');

            Route::get('/subscription-plans', [\App\Http\Controllers\Platform\SubscriptionPlanController::class, 'index'])
                ->name('subscription-plans.index');

            Route::get('/subscription-plans/create', [\App\Http\Controllers\Platform\SubscriptionPlanController::class, 'create'])
                ->name('subscription-plans.create');

            Route::post('/subscription-plans', [\App\Http\Controllers\Platform\SubscriptionPlanController::class, 'store'])
                ->name('subscription-plans.store');

            Route::get('/subscription-plans/{subscriptionPlan}/edit', [\App\Http\Controllers\Platform\SubscriptionPlanController::class, 'edit'])
                ->name('subscription-plans.edit');

            Route::put('/subscription-plans/{subscriptionPlan}', [\App\Http\Controllers\Platform\SubscriptionPlanController::class, 'update'])
                ->name('subscription-plans.update');

            Route::patch('/subscription-plans/{subscriptionPlan}/status', [\App\Http\Controllers\Platform\SubscriptionPlanController::class, 'updateStatus'])
                ->name('subscription-plans.status');

            Route::get('/audit-logs', [\App\Http\Controllers\Platform\AuditLogController::class, 'index'])
                ->name('audit-logs.index');

            Route::get('/audit-logs/{log}', [\App\Http\Controllers\Platform\AuditLogController::class, 'show'])
                ->whereNumber('log')
                ->name('audit-logs.show');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Guest Routes
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])
        ->name('login');

    Route::post('/login', [LoginController::class, 'store'])
        ->name('login.store');

    Route::get('/register', [RegisterController::class, 'create'])
        ->name('register');

    Route::post('/register', [RegisterController::class, 'store'])
        ->name('register.store');
});

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/

// Logout must remain available even when no active business is selected.
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])
        ->name('logout');
});

/*
|--------------------------------------------------------------------------
| Authenticated Restaurant Routes
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth',
    \App\Http\Middleware\EnsureActiveUser::class,
    SetActiveBusiness::class,
    LogUserActivity::class,
])->group(function () {


    /*
    |--------------------------------------------------------------------------
    | Restaurant Owner Subscription Billing
    |--------------------------------------------------------------------------
    | These routes remain available regardless of subscription lifecycle status.
    | Owner authorization is enforced by BillingController.
    */

    Route::prefix('billing')->name('billing.')->group(function () {
        Route::get('/', [\App\Http\Controllers\BillingController::class, 'index'])
            ->name('index');

        Route::get('/invoices', [\App\Http\Controllers\BillingController::class, 'invoices'])
            ->name('invoices');

        Route::get('/invoices/{invoice}', [\App\Http\Controllers\BillingController::class, 'showInvoice'])
            ->whereNumber('invoice')
            ->name('invoices.show');

        Route::post('/invoices/{invoice}/payments', [\App\Http\Controllers\BillingController::class, 'submitPayment'])
            ->whereNumber('invoice')
            ->name('payments.store');

        Route::get('/payments/{payment}/evidence', [\App\Http\Controllers\BillingController::class, 'downloadEvidence'])
            ->whereNumber('payment')
            ->name('payments.evidence');

        Route::post('/subscription/cancel', [\App\Http\Controllers\BillingController::class, 'cancelSubscription'])
            ->name('subscription.cancel');
    });

    Route::post('/business/switch', [BusinessSwitchController::class, 'store'])
        ->name('business.switch');

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    */

    Route::middleware('subscription.active')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');
    });

    /*
    |--------------------------------------------------------------------------
    | User Management
    |--------------------------------------------------------------------------
    */

    Route::get('/users', [UserController::class, 'index'])
        ->name('users.index');

    Route::get('/users/create', [UserController::class, 'create'])
        ->name('users.create');

    Route::post('/users', [UserController::class, 'store'])
        ->name('users.store');

    /*
    |--------------------------------------------------------------------------
    | Menu Categories
    |--------------------------------------------------------------------------
    */

    Route::middleware('subscription.active')->group(function () {

    Route::resource('categories', MenuCategoryController::class)
        ->except(['show', 'destroy'])
        ->names('categories');

    Route::patch(
        '/categories/{category}/toggle-status',
        [MenuCategoryController::class, 'toggleStatus']
    )->name('categories.toggle-status');

    /*
    |--------------------------------------------------------------------------
    | Menu Items
    |--------------------------------------------------------------------------
    */

    Route::resource('menu-items', MenuItemController::class)
        ->except(['show', 'destroy'])
        ->names('menu-items');

    Route::patch(
        '/menu-items/{menu_item}/toggle-availability',
        [MenuItemController::class, 'toggleAvailability']
    )->name('menu-items.toggle-availability');

    /*
    |--------------------------------------------------------------------------
    | Point of Sale
    |--------------------------------------------------------------------------
    */

    Route::get('/pos', [PosController::class, 'index'])
        ->name('pos.index');

    Route::post('/pos/orders', [PosController::class, 'store'])
        ->name('pos.store');

    /*
    |--------------------------------------------------------------------------
    | Order Management
    |--------------------------------------------------------------------------
    */

    Route::get('/orders', [OrderController::class, 'index'])
        ->name('orders.index');

    Route::get('/orders/{order}', [OrderController::class, 'show'])
        ->name('orders.show');

    Route::get('/orders/{order}/edit', [OrderController::class, 'edit'])
        ->name('orders.edit');

    Route::put('/orders/{order}', [OrderController::class, 'update'])
        ->name('orders.update');

    /*
    |--------------------------------------------------------------------------
    | Payment Management
    |--------------------------------------------------------------------------
    */

    Route::get('/payments', [PaymentController::class, 'index'])
        ->name('payments.index');

    Route::get(
        '/orders/{order}/payments/create',
        [PaymentController::class, 'create']
    )->name('payments.create');

    Route::post(
        '/orders/{order}/payments',
        [PaymentController::class, 'store']
    )->name('payments.store');

    Route::get(
        '/payments/{payment}/receipt',
        [PaymentController::class, 'receipt']
    )->name('payments.receipt');

    /*
    |--------------------------------------------------------------------------
    | Sales Reports
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/reports/daily-sales',
        [SalesReportController::class, 'daily']
    )->name('reports.daily-sales');

    Route::get(
        '/reports/monthly-sales',
        [SalesReportController::class, 'monthly']
    )->name('reports.monthly-sales');

    /*
    |--------------------------------------------------------------------------
    | Activity Logs
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/activity-logs',
        [ActivityLogController::class, 'index']
    )->name('activity-logs.index');

    Route::get(
        '/activity-logs/{log}',
        [ActivityLogController::class, 'show']
    )->name('activity-logs.show');

    }); // End subscription-protected operational routes.
}); // End authenticated restaurant routes.
