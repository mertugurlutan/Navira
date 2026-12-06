<?php

use App\\Support\\CrmSensitiveData;
use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration {
    public function up(): void
    {
        if (!class_exists(CrmSensitiveData::class)) {
            throw new RuntimeException('CRM sensitive-data encryption service is unavailable.');
        }

        DB::table('crm_records')->orderBy('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                $details = json_decode($row->details ?: '{}', true, 512, JSON_THROW_ON_ERROR);
                $encrypted = CrmSensitiveData::encrypt('resources', $row->kind, $details);
                if ($encrypted !== $details) {
                    DB::table('crm_records')->where('id', $row->id)->update([
                        'details' => json_encode($encrypted, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]);
                }
            }
        });

        DB::table('crm_profiles')->orderBy('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                $details = json_decode($row->details ?: '{}', true, 512, JSON_THROW_ON_ERROR);
                $encrypted = CrmSensitiveData::encrypt('profiles', $row->entity, $details);
                if ($encrypted !== $details) {
                    DB::table('crm_profiles')->where('id', $row->id)->update([
                        'details' => json_encode($encrypted, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Encrypted personal data is intentionally not reverted to plaintext.
    }
};
