<?php

return [
    // KVKK İmha Yönetmeliği Madde 7/3 kapsamında tutulması gereken işlem kayıtları.
    'destruction_actions' => [
        'privacy_anonymize_jobs',
        'privacy_anonymize_driver_locations',
        'crm_document_delete',
    ],

    // Kayıt yönetimi olayları; saklama süresi ayrıca veri sorumlusu tarafından belirlenmeli.
    'operational_audit_actions' => [
        'crm_document_upload',
        'crm_document_retention_update',
    ],

    'destruction_minimum_years' => 3,

    // Genel erişim olayları için süre henüz onaylanmadı; 3 yıl tüm loglara genellenmez.
    'access_event_retention_months' => null,

    // Hukuki saklama matrisi ve veri sorumlusu onayı olmadan prune kapalıdır.
    'automatic_pruning_enabled' => false,
];
