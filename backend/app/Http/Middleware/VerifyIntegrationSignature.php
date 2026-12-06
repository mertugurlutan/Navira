<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class VerifyIntegrationSignature
{
    private const MAX_CLOCK_SKEW_SECONDS = 300;

    public function handle(Request $request, Closure $next)
    {
        $timestamp = (string) $request->header('X-Integration-Timestamp', '');
        $signature = strtolower((string) $request->header('X-Integration-Signature', ''));
        $idempotencyKey = (string) $request->header('Idempotency-Key', '');
        $token = (string) $request->bearerToken();

        if (!preg_match('/^[0-9]{10}$/', $timestamp)
            || !preg_match('/^[a-f0-9]{64}$/', $signature)
            || $idempotencyKey === ''
            || strlen($idempotencyKey) > 128
            || !str_starts_with($token, 'ati_')) {
            return response()->json([
                'code' => 'integration_signature_required',
                'message' => 'Geçerli imza, zaman damgası ve Idempotency-Key başlıkları gerekli.',
            ], 401);
        }

        if (abs(now()->timestamp - (int) $timestamp) > self::MAX_CLOCK_SKEW_SECONDS) {
            return response()->json([
                'code' => 'integration_timestamp_expired',
                'message' => 'İstek zaman damgası kabul edilen zaman aralığının dışında.',
            ], 401);
        }

        // Bind method, exact path, timestamp, idempotency key, and raw body to the HMAC.
        $canonical = implode("\n", [
            strtoupper($request->method()),
            $request->getPathInfo(),
            $timestamp,
            $idempotencyKey,
            $request->getContent(),
        ]);
        $integrationToken = $request->attributes->get('integration_token');
        if (!$integrationToken || empty($integrationToken->signature_secret)) {
            return response()->json([
                'code' => 'integration_signature_unavailable',
                'message' => 'Bu anahtar imzalı API erişimini desteklemiyor. Yeni bir entegrasyon anahtarı oluşturun.',
            ], 409);
        }

        try {
            $signingSecret = Crypt::decryptString($integrationToken->signature_secret);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $exception) {
            return response()->json([
                'code' => 'integration_signature_unavailable',
                'message' => 'İmzalama anahtarı çözümlenemedi. Yeni bir entegrasyon anahtarı oluşturun.',
            ], 409);
        }

        $expected = hash_hmac('sha256', $canonical, $signingSecret);

        if (!hash_equals($expected, $signature)) {
            return response()->json([
                'code' => 'integration_signature_invalid',
                'message' => 'İstek imzası doğrulanamadı.',
            ], 401);
        }

        return $next($request);
    }
}
