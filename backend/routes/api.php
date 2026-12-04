<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\CompanyUserController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\PlatformAuthController;
use App\Http\Controllers\Api\PlatformTenantController;
use App\Http\Middleware\PlatformAuthenticate;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\PlaceController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\VehicleExpenseController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // tenant.token: firma veritabanına geçer, sonra auth:sanctum oturumu doğrular
    Route::middleware(['tenant.token', 'auth:sanctum', \App\Http\Middleware\ActiveUser::class, \App\Http\Middleware\GreeterScope::class, \App\Http\Middleware\EnforceLoginIp::class, \App\Http\Middleware\RecordCrmActivity::class])->group(function () {
        Route::prefix('crm')->group(function () {
            Route::get('services', [\App\Http\Controllers\Api\CrmServiceController::class, 'show']);
            Route::put('services/{service}', [\App\Http\Controllers\Api\CrmServiceController::class, 'save']);
            Route::get('flight', [\App\Http\Controllers\Api\CrmServiceController::class, 'flight'])->middleware('throttle:6,1');
            Route::get('documents', [\App\Http\Controllers\Api\CrmDocumentController::class, 'index']);
            Route::post('documents', [\App\Http\Controllers\Api\CrmDocumentController::class, 'store']);
            Route::get('documents/{id}', [\App\Http\Controllers\Api\CrmDocumentController::class, 'download']);
            Route::delete('documents/{id}', [\App\Http\Controllers\Api\CrmDocumentController::class, 'destroy']);
            Route::get('alerts', [\App\Http\Controllers\Api\CrmDocumentController::class, 'alerts']);
            Route::post('import', [\App\Http\Controllers\Api\TransferImportController::class, 'store']);

            Route::get('commercial/jobs', [\App\Http\Controllers\Api\CommercialController::class, 'jobs']);
            Route::put('commercial/jobs/{id}', [\App\Http\Controllers\Api\CommercialController::class, 'updateJob']);
            Route::post('pricing/quote', [\App\Http\Controllers\Api\CommercialController::class, 'quote']);
            Route::get('ledger', [\App\Http\Controllers\Api\CommercialController::class, 'ledger']);
            Route::post('ledger', [\App\Http\Controllers\Api\CommercialController::class, 'entry']);
            Route::post('ledger/{id}/reverse', [\App\Http\Controllers\Api\CommercialController::class, 'reverse']);

            Route::get('announcements', [\App\Http\Controllers\Api\CrmAnnouncementController::class, 'index']);
            Route::post('announcements', [\App\Http\Controllers\Api\CrmAnnouncementController::class, 'store'])->middleware('throttle:3,1');
            Route::get('schema', [\App\Http\Controllers\Api\CrmController::class, 'schema']);
            Route::get('activity', [\App\Http\Controllers\Api\CrmController::class, 'activity']);
            Route::get('records/{kind}', [\App\Http\Controllers\Api\CrmController::class, 'index']);
            Route::post('records/{kind}', [\App\Http\Controllers\Api\CrmController::class, 'store']);
            Route::put('records/{kind}/{id}', [\App\Http\Controllers\Api\CrmController::class, 'update']);
            Route::delete('records/{kind}/{id}', [\App\Http\Controllers\Api\CrmController::class, 'destroy']);
            Route::get('profiles/{entity}/{id}', [\App\Http\Controllers\Api\CrmController::class, 'profile']);
            Route::put('profiles/{entity}/{id}', [\App\Http\Controllers\Api\CrmController::class, 'updateProfile']);
        });
        Route::get('workspace/export/{kind}', [\App\Http\Controllers\Api\WorkspaceExportController::class, 'export']);
        Route::get('workspace/plan', [\App\Http\Controllers\Api\PlanningController::class, 'show']);
        Route::put('workspace/plan', [\App\Http\Controllers\Api\PlanningController::class, 'save']);
        Route::get('workspace/jobs/{id}/partners', [\App\Http\Controllers\Api\PlanningController::class, 'partners']);
        Route::put('workspace/jobs/{id}/partners/{role}', [\App\Http\Controllers\Api\PlanningController::class, 'savePartner']);
        Route::delete('workspace/jobs/{id}/partners/{role}', [\App\Http\Controllers\Api\PlanningController::class, 'deletePartner']);
        Route::get('workspace/jobs', [\App\Http\Controllers\Api\OperationWorkspaceController::class, 'index']);
        Route::put('workspace/jobs/{id}', [\App\Http\Controllers\Api\OperationWorkspaceController::class, 'metadata']);
        Route::post('workspace/assign-group', [\App\Http\Controllers\Api\OperationWorkspaceController::class, 'assignGroup']);
        Route::get('workspace/accounting', [\App\Http\Controllers\Api\OperationWorkspaceController::class, 'accounting']);
        Route::get('greeter/jobs', [\App\Http\Controllers\Api\GreeterController::class, 'index']);
        Route::post('greeter/jobs/{id}/greet', [\App\Http\Controllers\Api\GreeterController::class, 'greet']);
        Route::get('workspace/greeters', [\App\Http\Controllers\Api\GreeterController::class, 'users']);
        Route::get('workspace/jobs/{id}/greeter', [\App\Http\Controllers\Api\GreeterController::class, 'show']);
        Route::put('workspace/jobs/{id}/greeter', [\App\Http\Controllers\Api\GreeterController::class, 'assign']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::put('me/password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');
        Route::post('device-tokens', [DeviceTokenController::class, 'store'])->middleware('throttle:10,1');
        Route::delete('device-tokens', [DeviceTokenController::class, 'destroy'])->middleware('throttle:10,1');

        Route::get('places/autocomplete', [PlaceController::class, 'autocomplete'])->middleware('throttle:60,1');
        Route::get('places/details/{placeId}', [PlaceController::class, 'details'])->middleware('throttle:60,1');
        Route::get('places', [PlaceController::class, 'index']);
        Route::post('places', [PlaceController::class, 'store']);
        Route::put('places/{id}', [PlaceController::class, 'update']);
        Route::delete('places/{id}', [PlaceController::class, 'destroy']);

        Route::post('driver/jobs/{id}/uetds-request', [\App\Http\Controllers\Api\DriverJobsController::class, 'requestUetds'])->middleware('throttle:10,1');
        Route::get('driver/jobs', [\App\Http\Controllers\Api\DriverJobsController::class, 'index']);
        Route::get('jobs', [JobController::class, 'index']);
        Route::post('jobs', [JobController::class, 'store']);
        Route::put('jobs/{id}', [JobController::class, 'update']);
        Route::put('jobs/{id}/uetds', [JobController::class, 'updateUetds']);
        Route::post('jobs/{id}/assign', [JobController::class, 'assign']);
        Route::post('jobs/{id}/remind-driver', [JobController::class, 'remindDriver'])->middleware('throttle:6,1');
        Route::post('jobs/{id}/status', [JobController::class, 'status']);
        Route::post('jobs/{id}/revert-status', [JobController::class, 'revertStatus']);
        Route::get('jobs/{id}/history', [JobController::class, 'history']);

        Route::get('drivers', [DriverController::class, 'index']);
        Route::post('driver/location', [DriverController::class, 'location'])->middleware('throttle:30,1');
        Route::post('drivers', [DriverController::class, 'store']);
        Route::put('drivers/{id}', [DriverController::class, 'update']);
        Route::delete('drivers/{id}', [DriverController::class, 'destroy']);

        Route::get('vehicles', [VehicleController::class, 'index']);
        Route::post('vehicles', [VehicleController::class, 'store']);
        Route::put('vehicles/{id}', [VehicleController::class, 'update']);
        Route::delete('vehicles/{id}', [VehicleController::class, 'destroy']);
        Route::get('vehicle-expenses', [VehicleExpenseController::class, 'index']);
        Route::post('vehicle-expenses', [VehicleExpenseController::class, 'store'])->middleware('throttle:20,1');
        Route::put('vehicle-expenses/{id}', [VehicleExpenseController::class, 'update']);
        Route::delete('vehicle-expenses/{id}', [VehicleExpenseController::class, 'destroy']);
        Route::get('vehicle-expenses/{id}/receipt', [VehicleExpenseController::class, 'receipt']);

        Route::get('reports/daily', [ReportController::class, 'daily']);
        Route::get('reports/period', [ReportController::class, 'period']);
        Route::post('reports/daily/email', [ReportController::class, 'emailDaily'])->middleware('throttle:5,1');
        Route::get('finance/jobs', [FinanceController::class, 'index']);
        Route::get('finance/jobs/{id}/history', [FinanceController::class, 'history']);
        Route::put('finance/jobs/{id}', [FinanceController::class, 'update']);
        Route::post('finance/jobs/{id}/route-estimate', [FinanceController::class, 'routeEstimate'])->middleware('throttle:10,1');

        Route::get('company/settings', [\App\Http\Controllers\Api\CompanySettingsController::class, 'show']);
        Route::put('company/settings', [\App\Http\Controllers\Api\CompanySettingsController::class, 'update']);
        Route::get('company/users', [CompanyUserController::class, 'index']);
        Route::post('company/users', [CompanyUserController::class, 'store']);
        Route::put('company/users/{id}', [CompanyUserController::class, 'update']);
        Route::delete('company/users/{id}', [CompanyUserController::class, 'destroy']);
        Route::get('company/users/{id}/login-ips', [CompanyUserController::class, 'loginIps']);
        Route::delete('company/users/{id}/login-ips', [CompanyUserController::class, 'resetLoginIps']);
        Route::get('company/integrations/tokens', [IntegrationController::class, 'tokens']);
        Route::post('company/integrations/tokens', [IntegrationController::class, 'createToken'])->middleware('throttle:5,1');
        Route::delete('company/integrations/tokens/{id}', [IntegrationController::class, 'revokeToken']);
    });

    Route::post('integrations/jobs', [IntegrationController::class, 'receiveJob'])
        ->middleware(['throttle:60,1', 'integration.token']);
});

Route::prefix('platform/v1')->group(function () {
    Route::post('auth/login', [PlatformAuthController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware(PlatformAuthenticate::class)->group(function () {
        Route::get('greeter/jobs', [\App\Http\Controllers\Api\GreeterController::class, 'index']);
        Route::post('greeter/jobs/{id}/greet', [\App\Http\Controllers\Api\GreeterController::class, 'greet']);
        Route::get('workspace/greeters', [\App\Http\Controllers\Api\GreeterController::class, 'users']);
        Route::get('workspace/jobs/{id}/greeter', [\App\Http\Controllers\Api\GreeterController::class, 'show']);
        Route::put('workspace/jobs/{id}/greeter', [\App\Http\Controllers\Api\GreeterController::class, 'assign']);
        Route::get('me', [PlatformAuthController::class, 'me']);
        Route::post('auth/logout', [PlatformAuthController::class, 'logout']);
        Route::get('tenants', [PlatformTenantController::class, 'index']);
        Route::post('tenants', [PlatformTenantController::class, 'store'])->middleware('throttle:3,1');
        Route::put('tenants/{id}', [PlatformTenantController::class, 'update']);
        Route::get('tenants/{id}/admins', [PlatformTenantController::class, 'admins']);
        Route::delete('tenants/{id}/users/{userId}/login-ips', [PlatformTenantController::class, 'resetLoginIps']);
    });
});
