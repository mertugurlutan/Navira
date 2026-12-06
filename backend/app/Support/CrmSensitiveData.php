<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

class CrmSensitiveData
{
    private const PREFIX = 'enc:v1:';
    private static ?array $schema = null;

    public static function encrypt(string $section, string $kind, array $data): array
    {
        foreach (self::sensitiveKeys($section, $kind) as $key) {
            if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
                continue;
            }
            $value = (string) $data[$key];
            if (!str_starts_with($value, self::PREFIX)) {
                $data[$key] = self::PREFIX . Crypt::encryptString($value);
            }
        }
        return $data;
    }

    public static function decrypt(string $section, string $kind, array $data): array
    {
        foreach (self::sensitiveKeys($section, $kind) as $key) {
            $value = $data[$key] ?? null;
            if (is_string($value) && str_starts_with($value, self::PREFIX)) {
                $data[$key] = Crypt::decryptString(substr($value, strlen(self::PREFIX)));
            }
        }
        return $data;
    }

    public static function sensitiveKeys(string $section, string $kind): array
    {
        self::$schema ??= json_decode(file_get_contents(config_path('crm-schema.json')), true, 512, JSON_THROW_ON_ERROR);
        $fields = self::$schema[$section][$kind]['fields'] ?? [];
        return array_values(array_map(
            static fn (array $field): string => $field['key'],
            array_filter($fields, static fn (array $field): bool => ($field['encrypted'] ?? false) === true)
        ));
    }
}
