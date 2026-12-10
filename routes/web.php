<?php

use App\Http\Controllers\AddOrderByBarcodeController;
use App\Http\Controllers\Admin\ChangePasswordController;
use App\Http\Controllers\Admin\CollectRequestController as AdminCollectRequestController;
use App\Http\Controllers\Admin\ConsentController;
use App\Http\Controllers\Admin\ConsentTermController;
use App\Http\Controllers\Admin\EditUserTestsListController;
use App\Http\Controllers\Admin\ExportExcelMaterialsController;
use App\Http\Controllers\Admin\InstructionController;
use App\Http\Controllers\Admin\ListCollectableOrdersController;
use App\Http\Controllers\Admin\ListCollectRequestProvidersController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\OrderFormController;
use App\Http\Controllers\Admin\OrderMaterialController as OrderMaterialAdminController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ReferrerController;
use App\Http\Controllers\Admin\ReferrerUserController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SampleTypeController;
use App\Http\Controllers\Admin\SyncReferrersController;
use App\Http\Controllers\Admin\TestController;
use App\Http\Controllers\Admin\UpdateUserTestsListController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserNotificationPreferenceController;
use App\Http\Controllers\Api\ListTestsByBarcodeController;
use App\Http\Controllers\Api\ListUserTestsController;
use App\Http\Controllers\Api\PatientListController;
use App\Http\Controllers\CollectRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DownloadOrderSummaryController;
use App\Http\Controllers\DownloadReportController;
use App\Http\Controllers\GetFileController;
use App\Http\Controllers\ListTestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderMaterialController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PreOrder\PreOrderActionController;
use App\Http\Controllers\PreOrder\PreOrderController;
use App\Http\Controllers\PreOrder\PreOrderDocumentController;
use App\Http\Controllers\SampleController;
use App\Http\Controllers\StoreCollectRequestController;
use App\Http\Controllers\StoreSampleCollectRequestController;
use App\Http\Controllers\StoreStandaloneCollectRequestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
});

Route::middleware('auth')->group(function () {

    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::patch('/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::patch('/mark-all-read', [NotificationController::class, 'markAllAsRead']);
        Route::delete('/{id}', [NotificationController::class, 'destroy']);
    });

    Route::get('/settings/notifications', [NotificationPreferenceController::class, 'edit'])->name('settings.notifications.edit');
    Route::put('/settings/notifications', [NotificationPreferenceController::class, 'update'])->name('settings.notifications.update');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::prefix('admin')->as('admin.')->group(function () {
        Route::post('/users/sync', SyncReferrersController::class)->name('users.sync');
        Route::post('/users/{user}/send-reset-password', [UserController::class, 'sendResetPassword'])->name('users.sendResetPassword');
        Route::get('/users/{user}/tests', EditUserTestsListController::class)->name('users.tests.edit');
        Route::get('/users/{user}/notifications', [UserNotificationPreferenceController::class, 'edit'])->name('users.notifications.edit');
        Route::put('/users/{user}/notifications', [UserNotificationPreferenceController::class, 'update'])->name('users.notifications.update');
        Route::put('/users/{user}/tests', UpdateUserTestsListController::class)->name('users.tests.update');
        Route::resource('/users', UserController::class);
        // Center teams: BION staff invite and manage each center's users.
        Route::get('/referrers', [ReferrerController::class, 'index'])->name('referrers.index');
        Route::get('/referrers/{referrer}', [ReferrerController::class, 'show'])->name('referrers.show');
        Route::put('/referrers/{referrer}/owner', [ReferrerController::class, 'setOwner'])->name('referrers.owner');
        Route::post('/referrers/{referrer}/users', [ReferrerUserController::class, 'store'])->name('referrers.users.store');
        Route::post('/referrers/{referrer}/users/{user}/resend', [ReferrerUserController::class, 'resend'])->name('referrers.users.resend');
        Route::put('/referrers/{referrer}/users/{user}/active', [ReferrerUserController::class, 'updateActive'])->name('referrers.users.active');
        Route::put('/change-password/{user}', ChangePasswordController::class)->name('users.updatePassword');
        Route::resource('/roles', RoleController::class);
        Route::resource('/permissions', PermissionController::class)->except(['create', 'edit']);
        Route::resource('/consentTerms', ConsentTermController::class)->except(['create', 'edit']);
        Route::resource('/consents', ConsentController::class)->except(['create', 'edit']);
        Route::resource('/instructions', InstructionController::class)->except(['create', 'edit']);
        Route::resource('orderForms', OrderFormController::class)->except('show');
        // Lookups for the admin "new collection request" form. Registered before
        // the resource so they are not swallowed by collectRequests/{collectRequest}.
        Route::get('collectRequests/providers', ListCollectRequestProvidersController::class)->name('collectRequests.providers');
        Route::get('collectRequests/collectable-orders', ListCollectableOrdersController::class)->name('collectRequests.collectableOrders');
        Route::post('collectRequests/{collectRequest}/send', [AdminCollectRequestController::class, 'send'])->name('collectRequests.send');
        Route::resource('collectRequests', AdminCollectRequestController::class)->except(['edit']);
        Route::resource('sampleTypes', SampleTypeController::class);
        Route::resource('tests', TestController::class)->except('show');
        Route::resource('orderMaterials', OrderMaterialAdminController::class)->only(['show', 'index', 'destroy']);
        Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::post('/orders/{order}/resend-notification', [AdminOrderController::class, 'resendNotification'])->name('orders.resendNotification');
        Route::post('/orders/{order}/fetch-status', [AdminOrderController::class, 'fetchStatus'])->name('orders.fetchStatus');
        Route::get('/materials', ExportExcelMaterialsController::class)->name('materials');
    });
    Route::get('patient-list', PatientListController::class)->name('api.patients.list');
    Route::get('patients', [PatientController::class, 'index'])->name('patients.index')->middleware('providerAccess:Patient.Index');
    Route::resource('patients', PatientController::class)->only(['show', 'edit', 'update', 'destroy'])->middleware('providerAccess:Patient.Index');
    Route::get('collectRequests', [CollectRequestController::class, 'index'])->name('collectRequests.index')->middleware('providerAccess:CollectRequest.Index');
    Route::post('collectRequests', StoreStandaloneCollectRequestController::class)->name('collectRequests.store')->middleware('providerAccess:CollectRequest.Index');
    Route::resource('collectRequests', CollectRequestController::class)->only(['show'])->names([
        'show' => 'collectRequests.show',
    ]);
    Route::get('/files/{type}/{id}/{filename?}', GetFileController::class)->name('file');
    Route::get('samples', [SampleController::class, 'index'])->name('samples.index')->middleware('providerAccess:Sample.Index');
    Route::post('samples/collect-request', StoreSampleCollectRequestController::class)->name('samples.collect-request');
    Route::post('orders/logistic', StoreCollectRequestController::class)->name('orders.logistic')->middleware('providerAccess:Order.Create');
    Route::post('orders/create-by-barcode', AddOrderByBarcodeController::class)->name('orders.create-by-barcode')->middleware('providerAccess:Order.Create');
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index')->middleware('providerAccess:Order.Index');
    Route::resource('orders', OrderController::class)->only(['create', 'store'])->middleware('providerAccess:Order.Create');
    Route::resource('orders', OrderController::class)->only(['show', 'destroy']);
    // Pre-orders: BION reviews the case before the center places the order(s).
    Route::prefix('pre-orders')->as('preOrders.')->group(function () {
        Route::get('/', [PreOrderController::class, 'index'])->name('index')->middleware('providerAccess:PreOrder.Index');
        Route::get('create', [PreOrderController::class, 'create'])->name('create')->middleware('providerAccess:PreOrder.Create');
        Route::post('/', [PreOrderController::class, 'store'])->name('store')->middleware('providerAccess:PreOrder.Create');
        Route::get('{preOrder}', [PreOrderController::class, 'show'])->name('show')->middleware('providerAccess:PreOrder.Index');
        Route::get('{preOrder}/documents/{hash}', [PreOrderDocumentController::class, 'show'])->whereUuid('hash')->name('documents.show')->middleware('providerAccess:PreOrder.Index');
        // The approver may not hold PreOrder.Create; the policy checks PreOrder.Approve Finance.
        Route::post('{preOrder}/finance', [PreOrderActionController::class, 'decideFinance'])->name('finance.decide')->middleware('providerAccess:PreOrder.Index');
        Route::middleware('providerAccess:PreOrder.Create')->group(function () {
            Route::post('{preOrder}/answer', [PreOrderActionController::class, 'answer'])->name('answer');
            Route::post('{preOrder}/messages', [PreOrderActionController::class, 'message'])->name('message');
            Route::post('{preOrder}/hold', [PreOrderActionController::class, 'hold'])->name('hold');
            Route::post('{preOrder}/resume', [PreOrderActionController::class, 'resume'])->name('resume');
            Route::post('{preOrder}/cancel', [PreOrderActionController::class, 'cancel'])->name('cancel');
            Route::post('{preOrder}/next-step', [PreOrderActionController::class, 'confirmNextStep'])->name('nextStep');
            Route::post('{preOrder}/batches', [PreOrderActionController::class, 'addBatch'])->name('batches.store');
            Route::post('{preOrder}/batches/close', [PreOrderActionController::class, 'closeBatches'])->name('batches.close');
            Route::post('{preOrder}/documents', [PreOrderDocumentController::class, 'store'])->name('documents.store');
        });
    });

    Route::get('orderMaterials', [OrderMaterialController::class, 'index'])->name('orderMaterials.index')->middleware('providerAccess:OrderMaterial.Index');
    Route::resource('orderMaterials', OrderMaterialController::class)->only(['store'])->middleware('providerAccess:OrderMaterial.Create');
    Route::resource('orderMaterials', OrderMaterialController::class)->only(['show']);
    Route::get('orders/{order}/report', DownloadReportController::class)->name('orders.report');
    Route::get('orders/{order}/edit/{step}', [OrderController::class, 'edit'])->name('orders.edit');
    Route::put('orders/{order}/edit/{step}', [OrderController::class, 'update'])->name('orders.update');
    Route::get('order-summary/{order}', DownloadOrderSummaryController::class)->name('order-summary');
    Route::get('/tests/list', ListUserTestsController::class)->name('api.user.tests.list');
    Route::get('/tests-by-barcode', ListTestsByBarcodeController::class)->name('tests-by-barcode');
    Route::get('tests', ListTestController::class)->name('tests.index');
});

Route::get('tester/', function () {});

require __DIR__.'/auth.php';
