<?php

namespace App\Support;

class Totp
{
    private const PERIOD = 30;
    private const DIGITS = 6;

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function provisioningUri(string $issuer, string $account, string $secret): string
    {
        $label = rawurlencode($issuer.':'.$account);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function codeAt(string $secret, int $timestamp): string
    {
        return self::codeForStep($secret, intdiv($timestamp, self::PERIOD));
    }

    /**
     * Return the accepted time step, or null for an invalid/replayed code.
     * A one-step clock-skew window is allowed in either direction.
     */
    public static function verify(string $secret, string $code, int $timestamp, ?int $lastUsedStep = null): ?int
    {
        if (!preg_match('/^[0-9]{6}$/', $code)) {
            return null;
        }

        $currentStep = intdiv($timestamp, self::PERIOD);
        foreach ([$currentStep - 1, $currentStep, $currentStep + 1] as $step) {
            if ($step < 0 || ($lastUsedStep !== null && $step <= $lastUsedStep)) {
                continue;
            }

            if (hash_equals(self::codeForStep($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function generateRecoveryCodes(int $count = 10): array
    {
        return array_map(static function (): string {
            $raw = strtoupper(bin2hex(random_bytes(5)));
            return substr($raw, 0, 5).'-'.substr($raw, 5, 5);
        }, range(1, $count));
    }

    private static function codeForStep(string $secret, int $step): string
    {
        $key = self::base32Decode($secret);
        $high = intdiv($step, 0x100000000);
        $low = $step % 0x100000000;
        $hash = hash_hmac('sha1', pack('N2', $high, $low), $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;

        return str_pad((string) ($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private static function base32Encode(string $input): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($input) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) === 5) {
                $encoded .= $alphabet[bindec($chunk)];
            }
        }

        return $encoded;
    }

    private static function base32Decode(string $input): string
    {
        $input = strtoupper(rtrim(str_replace(' ', '', $input), '='));
        if ($input === '' || !preg_match('/^[A-Z2-7]+$/', $input)) {
            throw new \InvalidArgumentException('Invalid Base32 TOTP secret.');
        }

        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($input) as $char) {
            $bits .= str_pad(decbin(strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }

        if ($decoded === '') {
            throw new \InvalidArgumentException('Invalid Base32 TOTP secret.');
        }

        return $decoded;
    }
}
