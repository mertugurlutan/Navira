<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Job;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class IntegrationController extends Controller
{
    private function requireCompanyAdmin(Request $request): void
    {
        if ($request->user()?->role !== 'company_admin') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Entegrasyon anahtarlarını yalnız firma yöneticisi yönetebilir.'], 403));
        }
    }

    public function tokens(Request $request)
    {
        $this->requireCompanyAdmin($request);
        $records = DB::connection(config('tenancy.database.central_connection'))->table('integration_api_tokens')
            ->where('tenant_id', tenant('id'))->orderByDesc('id')
            ->get(['id', 'label', 'is_active', 'last_used_at', 'created_at', 'expires_at'])
            ->map(function ($record) {
                $record->is_active = (bool) $record->is_active
                    && $record->expires_at !== null
                    && Carbon::parse($record->expires_at)->isFuture();
                return $record;
            });
        return response()->json(['data' => $records]);
    }

    public function createToken(Request $request)
    {
        $this->requireCompanyAdmin($request);
        $data = $request->validate([
            'label' => 'required|string|max:100',
            'expires_in_days' => 'sometimes|integer|min:30|max:365',
        ]);
        $expiresAt = now()->addDays((int) ($data['expires_in_days'] ?? 365));
        $plain = 'ati_'.Str::random(56);
        $signatureSecret = 'ats_'.Str::random(64);
        $id = DB::connection(config('tenancy.database.central_connection'))->table('integration_api_tokens')->insertGetId([
            'tenant_id' => tenant('id'), 'label' => $data['label'],
            'token_hash' => hash('sha256', $plain), 'signature_secret' => Crypt::encryptString($signatureSecret), 'created_by_user_id' => $request->user()->id,
            'is_active' => true, 'expires_at' => $expiresAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['data' => ['id' => $id, 'label' => $data['label'], 'token' => $plain, 'signature_secret' => $signatureSecret, 'expires_at' => $expiresAt->toIso8601String()]], 201);
    }

    public function revokeToken(Request $request, int $id)
    {
        $this->requireCompanyAdmin($request);
        $updated = DB::connection(config('tenancy.database.central_connection'))->table('integration_api_tokens')
            ->where('tenant_id', tenant('id'))->where('id', $id)->where('is_active', true)
            ->update(['is_active' => false, 'updated_at' => now()]);
        abort_if(!$updated, 404);
        return response()->json(['ok' => true]);
    }

    public function receiveJob(Request $request)
    {
        $data = $request->validate([
            'external_id' => 'nullable|string|max:128',
            'pickup_address' => 'required|string|max:255',
            'pickup_lat' => 'required|numeric|between:-90,90',
            'pickup_lng' => 'required|numeric|between:-180,180',
            'dropoff_address' => 'required|string|max:255',
            'dropoff_lat' => 'required|numeric|between:-90,90',
            'dropoff_lng' => 'required|numeric|between:-180,180',
            'pickup_at' => 'required|date', 'deadline_at' => 'required|date|after:pickup_at',
            'customer_name' => 'required|string|max:120', 'customer_phone' => 'nullable|string|max:40',
            'pax_count' => 'nullable|integer|min:1|max:60', 'luggage_count' => 'nullable|integer|min:0|max:60',
            'flight_no' => 'nullable|string|max:20', 'notes' => 'nullable|string|max:1000',
            'price' => 'nullable|numeric|min:0|max:99999999.99',
        ]);
        $key = $request->header('Idempotency-Key') ?: ($data['external_id'] ?? null);
        if (!$key || strlen($key) > 128) {
            return response()->json(['code' => 'idempotency_key_required', 'message' => 'Idempotency-Key başlığı veya external_id alanı zorunludur.'], 422);
        }
        $key = hash('sha256', $key);
        unset($data['external_id']);
        ksort($data);
        $requestHash = hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));

        $token = $request->attributes->get('integration_token');
        $actor = User::find($token->created_by_user_id);
        if (!$actor || !$actor->is_active || $actor->role !== 'company_admin') {
            return response()->json(['code' => 'integration_owner_unavailable', 'message' => 'Anahtarı oluşturan firma yöneticisi artık etkin değil.'], 403);
        }

        $existing = DB::table('integration_requests')
            ->where('integration_api_token_id', $token->id)
            ->where('idempotency_key', $key)
            ->first();
        if ($existing) {
            if ($existing->request_hash !== null && !hash_equals($existing->request_hash, $requestHash)) {
                return response()->json([
                    'code' => 'idempotency_key_conflict',
                    'message' => 'Bu Idempotency-Key daha önce farklı bir içerikle kullanılmış.',
                ], 409);
            }

            return response()->json(['data' => Job::findOrFail($existing->job_id), 'duplicate' => true]);
        }

        try {
            $job = DB::transaction(function () use ($data, $key, $requestHash, $actor, $token) {
                $job = Job::create([
                    ...$data,
                    'pickup_at' => \Carbon\Carbon::parse($data['pickup_at'])->utc(),
                    'deadline_at' => \Carbon\Carbon::parse($data['deadline_at'])->utc(),
                    'created_by' => $actor->id,
                    'code' => 'T-'.Str::upper(Str::random(8)),
                    'status' => 'created',
                ]);
                $job->events()->create(['status' => 'created', 'actor_id' => $actor->id, 'source' => 'integration']);
                DB::table('integration_requests')->insert([
                    'integration_api_token_id' => $token->id,
                    'idempotency_key' => $key, 'request_hash' => $requestHash, 'job_id' => $job->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                return $job->fresh(['events']);
            });
        } catch (QueryException $exception) {
            $existing = DB::table('integration_requests')
                ->where('integration_api_token_id', $token->id)
                ->where('idempotency_key', $key)
                ->first();
            if (!$existing) throw $exception;
            if ($existing->request_hash !== null && !hash_equals($existing->request_hash, $requestHash)) {
                return response()->json([
                    'code' => 'idempotency_key_conflict',
                    'message' => 'Bu Idempotency-Key daha önce farklı bir içerikle kullanılmış.',
                ], 409);
            }

            return response()->json(['data' => Job::findOrFail($existing->job_id), 'duplicate' => true]);
        }

        return response()->json(['data' => $job, 'duplicate' => false], 201);
    }
}
