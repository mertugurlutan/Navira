<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CrmDocumentController extends Controller
{
    private const DOCUMENT_TYPES = [
        'identity',
        'passport',
        'driver_license',
        'src',
        'psychotechnical',
        'vehicle_registration',
        'insurance',
        'contract',
        'invoice',
        'other',
        'unclassified',
    ];

    private function admin(Request $request): void
    {
        abort_unless($request->user()->role === 'company_admin', 403);
    }

    private function entity(string $entity, int $id): void
    {
        abort_unless(in_array($entity, ['drivers', 'vehicles', 'crm_records'], true), 404);
        abort_unless(DB::table($entity)->where('id', $id)->exists(), 404);
    }

    public function index(Request $request)
    {
        $this->admin($request);
        $validated = $request->validate([
            'entity' => 'required|in:drivers,vehicles,crm_records',
            'entity_id' => 'required|integer',
        ]);
        $this->entity($validated['entity'], $validated['entity_id']);

        $documents = DB::table('crm_documents')
            ->where('entity', $validated['entity'])
            ->where('entity_id', $validated['entity_id'])
            ->orderByDesc('id')
            ->get([
                'id', 'title', 'filename', 'mime', 'size', 'expires_on', 'created_at',
                'document_type', 'purpose', 'legal_basis', 'retention_started_on',
                'retention_until', 'legal_hold', 'legal_hold_reason', 'retention_reviewed_at',
            ]);

        DB::table('personal_data_access_logs')->insert([
            'user_id' => $request->user()->id,
            'action' => 'crm_document_list',
            'detail' => 'entity:'.$validated['entity'].';entity_id:'.$validated['entity_id'],
            'record_count' => $documents->count(),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        $documents->each(function ($document): void {
            $document->legal_hold = $document->legal_hold === null ? null : (bool) $document->legal_hold;
        });

        return response()->json(['data' => $documents]);
    }

    public function store(Request $request)
    {
        $this->admin($request);
        $validated = $request->validate([
            'entity' => 'required|in:drivers,vehicles,crm_records',
            'entity_id' => 'required|integer',
            'title' => 'required|string|max:120',
            'expires_on' => 'nullable|date_format:Y-m-d',
            'document_type' => 'nullable|in:'.implode(',', self::DOCUMENT_TYPES),
            'purpose' => 'nullable|string|max:2000',
            'legal_basis' => 'nullable|string|max:160',
            'retention_started_on' => 'nullable|date_format:Y-m-d',
            'retention_until' => 'nullable|date_format:Y-m-d|after_or_equal:retention_started_on',
            'legal_hold' => 'nullable|boolean',
            'legal_hold_reason' => 'required_if:legal_hold,1|required_if:legal_hold,true|nullable|string|max:2000',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:8192',
        ]);
        $this->entity($validated['entity'], (int) $validated['entity_id']);

        $file = $request->file('file');
        $path = $file->store('crm/documents', 'local');
        abort_unless($path, 500, 'Dosya güvenli depolamaya kaydedilemedi.');

        try {
            $id = DB::table('crm_documents')->insertGetId([
                'entity' => $validated['entity'],
                'entity_id' => $validated['entity_id'],
                'title' => $validated['title'],
                'expires_on' => $validated['expires_on'] ?? null,
                'document_type' => $validated['document_type'] ?? 'unclassified',
                'purpose' => $validated['purpose'] ?? null,
                'legal_basis' => $validated['legal_basis'] ?? null,
                'retention_started_on' => $validated['retention_started_on'] ?? null,
                'retention_until' => $validated['retention_until'] ?? null,
                'legal_hold' => $validated['legal_hold'] ?? null,
                'legal_hold_reason' => $validated['legal_hold_reason'] ?? null,
                'retention_reviewed_at' => null,
                'path' => $path,
                'filename' => mb_substr(basename($file->getClientOriginalName()), 0, 240),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('personal_data_access_logs')->insert([
                'user_id' => $request->user()->id,
                'action' => 'crm_document_upload',
                'detail' => 'document_id:'.$id,
                'record_count' => 1,
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function updateRetention(Request $request, int $id)
    {
        $this->admin($request);
        $document = DB::table('crm_documents')->where('id', $id)->first();
        abort_unless($document, 404);

        $validated = $request->validate([
            'document_type' => 'sometimes|required|in:'.implode(',', self::DOCUMENT_TYPES),
            'purpose' => 'sometimes|nullable|string|max:2000',
            'legal_basis' => 'sometimes|nullable|string|max:160',
            'retention_started_on' => 'sometimes|nullable|date_format:Y-m-d',
            'retention_until' => 'sometimes|nullable|date_format:Y-m-d',
            'legal_hold' => 'sometimes|required|boolean',
            'legal_hold_reason' => 'sometimes|nullable|string|max:2000',
        ]);

        $holdRequested = in_array($validated['legal_hold'] ?? null, [true, 1, '1'], true);
        if ($holdRequested && empty($validated['legal_hold_reason'] ?? $document->legal_hold_reason)) {
            abort(422, 'Hukuki bekletme için gerekçe zorunludur.');
        }

        $retentionStart = $validated['retention_started_on'] ?? $document->retention_started_on;
        $retentionEnd = $validated['retention_until'] ?? $document->retention_until;
        if ($retentionStart && $retentionEnd && $retentionEnd < $retentionStart) {
            abort(422, 'Saklama bitiş tarihi başlangıç tarihinden önce olamaz.');
        }

        $updates = $validated;
        if (array_key_exists('legal_hold', $updates) && !$updates['legal_hold']) {
            $updates['legal_hold_reason'] = null;
        }
        $updates['retention_reviewed_at'] = now();
        $updates['updated_at'] = now();

        DB::transaction(function () use ($request, $id, $document, $updates): void {
            DB::table('crm_documents')->where('id', $id)->update($updates);
            DB::table('personal_data_access_logs')->insert([
                'user_id' => $request->user()->id,
                'action' => 'crm_document_retention_update',
                'detail' => 'document_id:'.$id.';document_type:'.($updates['document_type'] ?? $document->document_type).';legal_hold:'.(array_key_exists('legal_hold', $updates) ? (int) $updates['legal_hold'] : ($document->legal_hold === null ? 'unreviewed' : (int) $document->legal_hold)),
                'record_count' => 1,
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        $result = DB::table('crm_documents')->where('id', $id)->first([
            'id', 'document_type', 'purpose', 'legal_basis', 'retention_started_on',
            'retention_until', 'legal_hold', 'legal_hold_reason', 'retention_reviewed_at',
        ]);
        $result->legal_hold = $result->legal_hold === null ? null : (bool) $result->legal_hold;

        return response()->json(['data' => $result]);
    }

    public function download(Request $request, int $id)
    {
        $this->admin($request);
        $document = DB::table('crm_documents')->where('id', $id)->first();
        abort_unless($document, 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        DB::table('personal_data_access_logs')->insert([
            'user_id' => $request->user()->id,
            'action' => 'crm_document_download',
            'detail' => 'document_id:'.$id,
            'record_count' => 1,
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return Storage::disk('local')->download($document->path, $document->filename, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->admin($request);
        $document = DB::table('crm_documents')->where('id', $id)->first();
        abort_unless($document, 404);

        abort_unless($document->retention_reviewed_at !== null, 409, 'Belge saklama incelemesi tamamlanmadan silinemez.');
        abort_unless($document->document_type !== 'unclassified' && trim((string) $document->purpose) !== '' && trim((string) $document->legal_basis) !== '', 409, 'Belge türü, işleme amacı ve hukuki dayanak tamamlanmalıdır.');
        abort_unless($document->legal_hold !== null && (int) $document->legal_hold === 0, 409, 'Hukuki bekletme durumu açıkça gözden geçirilip onaylanmalıdır.');
        abort_if($document->retention_until && $document->retention_until > now()->toDateString(), 409, 'Belgenin belirlenen asgari saklama tarihi henüz dolmadı.');
        DB::transaction(function () use ($request, $document, $id): void {
            DB::table('crm_documents')->where('id', $id)->delete();
            DB::table('personal_data_access_logs')->insert([
                'user_id' => $request->user()->id,
                'action' => 'crm_document_delete',
                'detail' => 'document_id:'.$id,
                'record_count' => 1,
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        });
        Storage::disk('local')->delete($document->path);

        return response()->json(['ok' => true]);
    }

    public function alerts(Request $request)
    {
        $this->admin($request);
        \App\Services\CrmExpiry::sync();

        return response()->json([
            'data' => DB::table('crm_alerts')->whereNull('resolved_at')->orderBy('expires_on')->get(),
        ]);
    }
}
