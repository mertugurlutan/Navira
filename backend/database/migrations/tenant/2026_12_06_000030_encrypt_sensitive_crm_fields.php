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

        foreach (DB::table('crm_records')->select(['id', 'kind', 'details'])->orderBy('id')->cursor() as $row) {
            $details = json_decode($row->details ?: '{}', true, 512, JSON_THROW_ON_ERROR);
            $encrypted = CrmSensitiveData::encrypt('resources', $row->kind, $details);
            if ($encrypted !== $details) {
                DB::table('crm_records')->where('id', $row->id)->update([
                    'details' => json_encode($encrypted, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
            }
        }

        foreach (DB::table('crm_profiles')->select(['id', 'entity', 'details'])->orderBy('id')->cursor() as $row) {
            $details = json_decode($row->details ?: '{}', true, 512, JSON_THROW_ON_ERROR);
            $encrypted = CrmSensitiveData::encrypt('profiles', $row->entity, $details);
            if ($encrypted !== $details) {
                DB::table('crm_profiles')->where('id', $row->id)->update([
                    'details' => json_encode($encrypted, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Encrypted personal data is intentionally not reverted to plaintext.
    }
};
