<?php

namespace Tests\Feature;

use App\Http\Middleware\PlatformAuthenticate;
use App\Http\Middleware\RecordCrmActivity;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PersonalDataRouteInventoryTest extends TestCase
{
    public function test_authenticated_get_routes_are_explicitly_kept_in_the_personal_data_audit_inventory(): void
    {
        $getRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => in_array('GET', $route->methods(), true));

        $tenantRoutes = $getRoutes
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/v1/'));

        $expectedTenantUris = [
            'api/v1/crm/services',
            'api/v1/crm/flight',
            'api/v1/crm/documents',
            'api/v1/crm/documents/{id}',
            'api/v1/crm/alerts',
            'api/v1/crm/commercial/jobs',
            'api/v1/crm/ledger',
            'api/v1/crm/announcements',
            'api/v1/crm/schema',
            'api/v1/crm/activity',
            'api/v1/crm/records/{kind}',
            'api/v1/crm/profiles/{entity}/{id}',
            'api/v1/workspace/export/{kind}',
            'api/v1/workspace/plan',
            'api/v1/workspace/jobs/{id}/partners',
            'api/v1/workspace/jobs',
            'api/v1/workspace/accounting',
            'api/v1/greeter/jobs',
            'api/v1/workspace/greeters',
            'api/v1/workspace/jobs/{id}/greeter',
            'api/v1/me',
            'api/v1/places/autocomplete',
            'api/v1/places/details/{placeId}',
            'api/v1/places',
            'api/v1/driver/jobs',
            'api/v1/jobs',
            'api/v1/jobs/{id}/history',
            'api/v1/drivers',
            'api/v1/vehicles',
            'api/v1/vehicle-expenses',
            'api/v1/vehicle-expenses/{id}/receipt',
            'api/v1/reports/daily',
            'api/v1/reports/period',
            'api/v1/finance/jobs',
            'api/v1/finance/jobs/{id}/history',
            'api/v1/company/settings',
            'api/v1/company/users',
            'api/v1/company/users/{id}/login-ips',
            'api/v1/company/integrations/tokens',
        ];

        $this->assertEqualsCanonicalizing(
            $expectedTenantUris,
            $tenantRoutes->map(fn ($route): string => $route->uri())->all(),
            'A tenant GET route changed or was added. Review its personal-data audit strategy and update this inventory.',
        );

        foreach ($tenantRoutes as $route) {
            $this->assertContains(
                RecordCrmActivity::class,
                $route->gatherMiddleware(),
                'Tenant GET route is not passing through RecordCrmActivity: '.$route->uri(),
            );
        }

        $platformRoutes = $getRoutes
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/platform/v1/'));

        $expectedPlatformUris = [
            'api/platform/v1/me',
            'api/platform/v1/tenants',
            'api/platform/v1/tenants/{id}/admins',
        ];

        $this->assertEqualsCanonicalizing(
            $expectedPlatformUris,
            $platformRoutes->map(fn ($route): string => $route->uri())->all(),
            'A platform GET route changed or was added. Review its central audit strategy and update this inventory.',
        );

        foreach ($platformRoutes as $route) {
            $this->assertContains(
                PlatformAuthenticate::class,
                $route->gatherMiddleware(),
                'Platform GET route is not passing through PlatformAuthenticate: '.$route->uri(),
            );
        }

        $controllerAuditActions = [
            'api/v1/crm/documents' => 'App\\Http\\Controllers\\Api\\CrmDocumentController@index',
            'api/v1/crm/documents/{id}' => 'App\\Http\\Controllers\\Api\\CrmDocumentController@download',
            'api/v1/workspace/export/{kind}' => 'App\\Http\\Controllers\\Api\\WorkspaceExportController@export',
            'api/v1/vehicle-expenses' => 'App\\Http\\Controllers\\Api\\VehicleExpenseController@index',
            'api/v1/vehicle-expenses/{id}/receipt' => 'App\\Http\\Controllers\\Api\\VehicleExpenseController@receipt',
        ];

        foreach ($controllerAuditActions as $uri => $action) {
            $route = $tenantRoutes->first(fn ($candidate): bool => $candidate->uri() === $uri);
            $this->assertNotNull($route, 'Controller-audited route is missing: '.$uri);
            $this->assertSame($action, $route->getActionName(), 'Controller audit action changed: '.$uri);
        }
    }
}
