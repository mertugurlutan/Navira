<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class TenantDocumentIsolationTest extends TenantTestCase
{
    public function test_crm_documents_and_private_files_are_isolated_between_tenants(): void
    {
        $tenantA = $this->tenant;
        $adminA = $this->makeUser('company_admin');
        $path = 'crm/documents/private-proof.pdf';

        $documentId = $this->inTenant(function () use ($path): int {
            Storage::disk('local')->put($path, 'tenant-a-private-document');

            return DB::table('crm_documents')->insertGetId([
                'entity' => 'vehicles',
                'entity_id' => 1,
                'title' => 'Ruhsat',
                'path' => $path,
                'filename' => 'ruhsat.pdf',
                'mime' => 'application/pdf',
                'size' => 27,
                'expires_on' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertTrue($tenantA->run(fn () => Storage::disk('local')->exists($path)));

        $tenantB = $this->createTenant();
        $adminB = $this->makeUser('company_admin', [], $tenantB);

        $this->actingAsTenantUser($adminB, 'web', $tenantB)
            ->getJson('/api/v1/crm/documents/'.$documentId)
            ->assertNotFound();

        $this->deleteJson('/api/v1/crm/documents/'.$documentId)->assertNotFound();
        $this->assertFalse($tenantB->run(fn () => Storage::disk('local')->exists($path)));
        $this->assertTrue($tenantA->run(fn () => Storage::disk('local')->exists($path)));

        $this->actingAsTenantUser($adminA)
            ->get('/api/v1/crm/documents/'.$documentId)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->inTenant(fn () => $this->assertDatabaseHas('personal_data_access_logs', [
            'user_id' => $adminA->id,
            'action' => 'crm_document_download',
            'detail' => 'document_id:'.$documentId,
            'record_count' => 1,
        ]));

        $tenantA->run(fn () => Storage::disk('local')->delete($path));
    }
}
