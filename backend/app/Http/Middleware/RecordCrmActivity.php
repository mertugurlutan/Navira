<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RecordCrmActivity
{
    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user();
        $response = $next($request);

        $access = null;
        if ($actor && $request->isMethod('GET') && $response->isSuccessful()) {
            $path = $request->path();

            if ($actor->isStaff() && preg_match('#^api/v1/crm/profiles/drivers/(\d+)$#', $path, $matches)) {
                $access = ['crm_driver_profile_view', 'driver_id:'.$matches[1], 1];
            } elseif ($actor->isStaff() && preg_match('#^api/v1/crm/profiles/vehicles/(\d+)$#', $path, $matches)) {
                $access = ['crm_vehicle_profile_view', 'vehicle_id:'.$matches[1], 1];
            } elseif ($actor->isStaff() && preg_match('#^api/v1/crm/profiles/([a-z_-]+)/(\d+)$#', $path, $matches)) {
                $access = ['crm_profile_view', 'entity:'.$matches[1].';entity_id:'.$matches[2], 1];
            } elseif ($actor->isStaff() && preg_match('#^api/v1/crm/records/([a-z0-9-]+)$#', $path, $matches)) {
                $kind = $matches[1];
                $payload = $this->jsonPayload($response);
                $count = is_array($payload['data'] ?? null) ? count($payload['data']) : 0;
                $access = [$kind === 'accounts' ? 'crm_account_list' : 'crm_record_list', 'scope:'.$kind, $count];
            } else {
                $routes = [
                    'api/v1/jobs' => 'transfer_job_list',
                    'api/v1/driver/jobs' => 'driver_assigned_job_list',
                    'api/v1/greeter/jobs' => 'greeter_assigned_job_list',
                    'api/v1/workspace/jobs' => 'workspace_job_list',
                    'api/v1/drivers' => 'driver_list',
                    'api/v1/company/users' => 'company_user_list',
                    'api/v1/reports/daily' => 'daily_report_view',
                    'api/v1/reports/period' => 'period_report_view',
                    'api/v1/finance/jobs' => 'finance_job_list',
                    'api/v1/vehicles' => 'vehicle_list',
                    'api/v1/places' => 'saved_place_list',
                    'api/v1/places/autocomplete' => 'google_places_autocomplete_lookup',
                    'api/v1/workspace/plan' => 'operation_plan_view',
                    'api/v1/workspace/accounting' => 'workspace_accounting_view',
                    'api/v1/workspace/greeters' => 'greeter_user_list',
                    'api/v1/crm/commercial/jobs' => 'crm_commercial_job_list',
                    'api/v1/crm/ledger' => 'crm_ledger_list',
                    'api/v1/crm/flight' => 'crm_flight_data_view',
                    'api/v1/crm/alerts' => 'crm_document_alert_list',
                    'api/v1/crm/announcements' => 'crm_announcement_list',
                    'api/v1/crm/activity' => 'crm_activity_list',
                    'api/v1/crm/schema' => 'crm_schema_view',
                    'api/v1/crm/services' => 'crm_service_settings_view',
                    'api/v1/company/integrations/tokens' => 'integration_token_list',
                    'api/v1/company/settings' => 'company_settings_view',
                    'api/v1/me' => 'own_profile_view',
                ];

                foreach ($routes as $route => $action) {
                    if ($path === $route) {
                        $payload = $this->jsonPayload($response);
                        $count = $this->recordCount($payload, $action);
                        $detail = $action === 'google_places_autocomplete_lookup'
                            ? 'provider:google_places'
                            : 'scope:'.$route;
                        $access = [$action, $detail, $count];
                        break;
                    }
                }

                if (!$access && preg_match('#^api/v1/finance/jobs/(\d+)/history$#', $path, $matches)) {
                    $payload = $this->jsonPayload($response);
                    $access = ['finance_job_history', 'job_id:'.$matches[1], $this->payloadCount($payload)];
                } elseif (!$access && preg_match('#^api/v1/workspace/jobs/(\d+)/partners$#', $path, $matches)) {
                    $payload = $this->jsonPayload($response);
                    $access = ['workspace_job_partner_list', 'job_id:'.$matches[1], $this->payloadCount($payload)];
                } elseif (!$access && preg_match('#^api/v1/company/users/(\d+)/login-ips$#', $path, $matches)) {
                    $payload = $this->jsonPayload($response);
                    $access = ['company_user_login_ip_list', 'user_id:'.$matches[1], $this->payloadCount($payload)];
                } elseif (!$access && preg_match('#^api/v1/places/details/[A-Za-z0-9_-]{5,200}$#', $path)) {
                    $payload = $this->jsonPayload($response);
                    $access = ['google_places_details_lookup', 'provider:google_places', $this->payloadCount($payload)];
                } elseif (!$access && preg_match('#^api/v1/jobs/(\d+)/history$#', $path, $matches)) {
                    $payload = $this->jsonPayload($response);
                    $count = is_array($payload['data'] ?? null) ? count($payload['data']) : 0;
                    $access = ['transfer_job_history', 'job_id:'.$matches[1], $count];
                } elseif (!$access && preg_match('#^api/v1/workspace/jobs/(\d+)/greeter$#', $path, $matches)) {
                    $access = ['workspace_greeter_detail', 'job_id:'.$matches[1], 1];
                }
            }
        }

        if ($access && Schema::hasTable('personal_data_access_logs')) {
            DB::table('personal_data_access_logs')->insert([
                'user_id' => $actor->id,
                'action' => $access[0],
                'detail' => $access[1],
                'record_count' => $access[2],
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        }

        // Never persist request bodies: they may contain passwords, tokens or personal details.
        if ($actor?->isStaff() && !$request->isMethodSafe() && $response->isSuccessful()
            && Schema::hasTable('crm_activity')) {
            DB::table('crm_activity')->insert([
                'actor_id' => $actor->id, 'actor_name' => mb_substr($actor->name, 0, 160),
                'method' => $request->method(), 'resource' => mb_substr($request->path(), 0, 255),
                'status' => $response->getStatusCode(), 'created_at' => now(),
            ]);
        }
        return $response;
    }

    private function recordCount(array $payload, string $action): int
    {
        $data = $payload['data'] ?? null;
        if (in_array($action, ['daily_report_view', 'period_report_view'], true)) {
            return max(0, (int) ($data['total_jobs'] ?? 0));
        }
        if ($action === 'finance_job_list') {
            return max(0, (int) ($data['jobs_meta']['total'] ?? 0));
        }
        return $this->payloadCount($payload);
    }

    private function payloadCount(array $payload): int
    {
        $data = $payload['data'] ?? null;
        if (!is_array($data)) return 0;
        if (array_is_list($data)) return count($data);
        if (isset($data['jobs']) && is_array($data['jobs'])) return count($data['jobs']);
        return 1;
    }

    private function jsonPayload($response): array
    {
        if (!method_exists($response, 'getData')) {
            return [];
        }

        $payload = $response->getData(true);
        return is_array($payload) ? $payload : [];
    }
}
