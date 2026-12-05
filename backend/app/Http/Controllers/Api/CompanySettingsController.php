<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\Request;

class CompanySettingsController extends Controller
{
    private function adminOnly(Request $request): void
    {
        if ($request->user()->role !== 'company_admin') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Firma ayarlarını yalnız firma yöneticisi değiştirebilir.'], 403));
        }
    }

    private function payload(Tenant $tenant): array
    {
        return [
            'name' => $tenant->name,
            'timezone' => $tenant->timezone,
            'data_retention_months' => $tenant->data_retention_months,
            'warnings' => $tenant->data_retention_months ? [] : ['Kişisel veri saklama süresi tanımlı değil (KVKK). Varsayılan 12 ay uygulanmalıdır.'],
        ];
    }

    public function show(Request $request)
    {
        $this->adminOnly($request);
        return response()->json(['data' => $this->payload(tenant())]);
    }

    public function update(Request $request)
    {
        $this->adminOnly($request);
        // 12 months is the default operational passenger-data policy. A firm may
        // choose a longer period only where it documents a specific legal/business need.
        $data = $request->validate(['data_retention_months' => 'required|integer|min:1|max:240']);
        // tenant() is the central record; update it outside tenant DB context.
        $tenant = Tenant::findOrFail(tenant('id'));
        $tenant->update($data);
        return response()->json(['data' => $this->payload($tenant->fresh())]);
    }
}
