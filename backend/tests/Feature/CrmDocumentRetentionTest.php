<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class CrmDocumentRetentionTest extends TenantTestCase
{
    public function test_document_classification_legal_hold_and_retention_date_protect_manual_deletion(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('company_admin');
        $vehicle = $this->makeVehicle();

        $this->actingAsTenantUser($admin);
        $response = $this->post('/api/v1/crm/documents', [
            'entity' => 'vehicles',
            'entity_id' => $vehicle->id,
            'title' => 'Araç ruhsatı',
            'file' => UploadedFile::fake()->create('registration.pdf', 20, 'application/pdf'),
        ]);
        $response->assertCreated();
        $id = (int) $response->json('data.id');

        $document = $this->inTenant(fn () => DB::table('crm_documents')->find($id));
        $this->assertSame('unclassified', $document->document_type);
        $this->assertNull($document->legal_hold);
        $this->assertNull($document->retention_reviewed_at);

        $this->putJson('/api/v1/crm/documents/'.$id.'/retention', [
            'document_type' => 'vehicle_registration',
            'purpose' => 'Araç işletme ve ruhsat doğrulaması',
            'legal_basis' => 'İşletme ilişkisinin yürütülmesi; dayanak teyidi bekliyor',
            'retention_started_on' => '2026-01-01',
            'retention_until' => '2028-01-01',
            'legal_hold' => true,
            'legal_hold_reason' => 'Devam eden uyuşmazlık dosyası',
        ])->assertOk()->assertJsonPath('data.document_type', 'vehicle_registration')
            ->assertJsonPath('data.legal_hold', true);

        $this->deleteJson('/api/v1/crm/documents/'.$id)->assertStatus(409);

        $this->putJson('/api/v1/crm/documents/'.$id.'/retention', [
            'legal_hold' => false,
        ])->assertOk()->assertJsonPath('data.legal_hold', false)
            ->assertJsonPath('data.legal_hold_reason', null);

        $this->deleteJson('/api/v1/crm/documents/'.$id)->assertStatus(409);

        $this->putJson('/api/v1/crm/documents/'.$id.'/retention', [
            'retention_started_on' => '2019-01-01',
            'retention_until' => '2020-01-01',
        ])->assertOk();

        $this->deleteJson('/api/v1/crm/documents/'.$id)->assertOk();
        $this->assertSame(0, $this->inTenant(fn () => DB::table('crm_documents')->where('id', $id)->count()));
        $this->assertTrue($this->inTenant(fn () => DB::table('personal_data_access_logs')->where([
            'action' => 'crm_document_upload',
            'detail' => 'document_id:'.$id,
            'user_id' => $admin->id,
        ])->exists()));
        $this->assertTrue($this->inTenant(fn () => DB::table('personal_data_access_logs')->where([
            'action' => 'crm_document_retention_update',
            'user_id' => $admin->id,
            'record_count' => 1,
        ])->exists()));
        $this->assertTrue($this->inTenant(fn () => DB::table('personal_data_access_logs')->where([
            'action' => 'crm_document_delete',
            'detail' => 'document_id:'.$id,
            'user_id' => $admin->id,
        ])->exists()));
    }

    public function test_legal_hold_requires_a_reason_and_invalid_document_types_are_rejected(): void
    {
        $admin = $this->makeUser('company_admin');
        $vehicle = $this->makeVehicle();
        $id = $this->inTenant(fn () => DB::table('crm_documents')->insertGetId([
            'entity' => 'vehicles',
            'entity_id' => $vehicle->id,
            'title' => 'Belge',
            'path' => 'crm/documents/document.pdf',
            'filename' => 'document.pdf',
            'mime' => 'application/pdf',
            'size' => 20,
            'document_type' => 'unclassified',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $this->actingAsTenantUser($admin)
            ->putJson('/api/v1/crm/documents/'.$id.'/retention', ['legal_hold' => true])
            ->assertUnprocessable();

        $this->putJson('/api/v1/crm/documents/'.$id.'/retention', [
            'document_type' => 'unknown_sensitive_type',
        ])->assertUnprocessable();

        $this->deleteJson('/api/v1/crm/documents/'.$id)->assertStatus(409);
    }

    public function test_document_retention_report_is_aggregate_only_and_read_only(): void
    {
        $this->inTenant(function (): void {
            DB::table('crm_documents')->insert([
                [
                    'entity' => 'vehicles', 'entity_id' => 1, 'title' => 'PRIVATE_TITLE',
                    'path' => 'private/a.pdf', 'filename' => 'PRIVATE_FILENAME.pdf',
                    'mime' => 'application/pdf', 'size' => 10, 'document_type' => 'unclassified',
                    'purpose' => null, 'legal_basis' => null, 'retention_until' => null,
                    'legal_hold' => null, 'created_at' => now(), 'updated_at' => now(),
                ],
                [
                    'entity' => 'vehicles', 'entity_id' => 1, 'title' => 'Another private title',
                    'path' => 'private/b.pdf', 'filename' => 'another.pdf',
                    'mime' => 'application/pdf', 'size' => 10, 'document_type' => 'insurance',
                    'purpose' => 'Insurance administration', 'legal_basis' => 'Review pending',
                    'retention_until' => now()->subDay()->toDateString(), 'legal_hold' => 1,
                    'created_at' => now(), 'updated_at' => now(),
                ],
            ]);
        });

        $this->assertSame(0, Artisan::call('privacy:crm-document-retention-report'));
        $output = Artisan::output();

        $this->assertStringContainsString('unclassified', $output);
        $this->assertStringContainsString('insurance', $output);
        $this->assertStringContainsString('Hold unreviewed', $output);
        $this->assertStringContainsString('Hold active', $output);
        $this->assertStringNotContainsString('PRIVATE_TITLE', $output);
        $this->assertStringNotContainsString('PRIVATE_FILENAME', $output);
        $this->assertStringContainsString('Hiçbir dosyayı silmez', $output);
        $this->assertSame(2, $this->inTenant(fn () => DB::table('crm_documents')->count()));
    }
}
