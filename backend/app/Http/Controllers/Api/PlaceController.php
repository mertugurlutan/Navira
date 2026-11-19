<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PlaceController extends Controller
{
    private function authorizeStaff(Request $request): void
    {
        if (!$request->user()->isStaff()) {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Bu işlem için yetkiniz yok.'], 403));
        }
    }

    private function apiKey(): string
    {
        return trim((string) config('services.google_places.key'));
    }

    private function unavailable(string $message, int $status = 503)
    {
        return response()->json(['code' => 'places_unavailable', 'message' => $message], $status);
    }

    /** Company-specific saved addresses live in the active tenant database. */
    public function index(Request $request)
    {
        $this->authorizeStaff($request);
        $query = DB::table('places')->orderBy('name');
        if ($term = trim((string) $request->query('q', ''))) {
            $query->where(function ($where) use ($term) {
                $where->where('name', 'like', '%'.$term.'%')->orWhere('address', 'like', '%'.$term.'%');
            });
        }
        return response()->json(['data' => $query->limit(100)->get(['id', 'name', 'address', 'lat', 'lng'])]);
    }

    public function store(Request $request)
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'name' => 'required|string|max:120|unique:places,name',
            'address' => 'required|string|max:255',
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);
        $id = DB::table('places')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        return response()->json(['data' => DB::table('places')->where('id', $id)->first()], 201);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'name' => 'required|string|max:120|unique:places,name,'.$id,
            'address' => 'required|string|max:255',
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);
        $updated = DB::table('places')->where('id', $id)->update($data + ['updated_at' => now()]);
        abort_unless($updated || DB::table('places')->where('id', $id)->exists(), 404);
        return response()->json(['data' => DB::table('places')->where('id', $id)->first()]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeStaff($request);
        abort_unless(DB::table('places')->where('id', $id)->delete(), 404);
        return response()->json(['ok' => true]);
    }

    public function autocomplete(Request $request)
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'q' => 'required|string|min:3|max:150',
            'session_token' => ['required', 'string', 'min:12', 'max:120', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        if (!$key = $this->apiKey()) {
            return $this->unavailable('Adres arama servisi henüz yapılandırılmadı. Kayıtlı adresleri kullanabilir veya daha sonra Places API anahtarı ekleyebilirsiniz.');
        }

        try {
            $response = Http::withHeaders([
                'X-Goog-Api-Key' => $key,
                'X-Goog-FieldMask' => 'suggestions.placePrediction.placeId,suggestions.placePrediction.text.text',
            ])->timeout(8)->post('https://places.googleapis.com/v1/places:autocomplete', [
                'input' => trim($data['q']),
                'languageCode' => 'tr',
                'includedRegionCodes' => ['tr'],
                'sessionToken' => $data['session_token'],
            ]);
        } catch (\Throwable) {
            return $this->unavailable('Adres servisine şu anda ulaşılamıyor.', 502);
        }

        if (!$response->successful()) {
            return $this->unavailable('Adres araması başarısız oldu. Anahtar ve Places API ayarlarını kontrol edin.', 502);
        }

        $suggestions = collect($response->json('suggestions', []))
            ->map(fn (array $item) => $item['placePrediction'] ?? null)
            ->filter(fn (?array $item) => !empty($item['placeId']) && !empty($item['text']['text']))
            ->take(6)
            ->map(fn (array $item) => ['id' => $item['placeId'], 'label' => $item['text']['text']])
            ->values();

        return response()->json(['data' => $suggestions]);
    }

    public function details(Request $request, string $placeId)
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'session_token' => ['required', 'string', 'min:12', 'max:120', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        if (!preg_match('/^[A-Za-z0-9_-]{5,200}$/', $placeId)) {
            return response()->json(['code' => 'invalid_place', 'message' => 'Adres seçimi geçersiz.'], 422);
        }
        if (!$key = $this->apiKey()) {
            return $this->unavailable('Adres arama servisi henüz yapılandırılmadı.');
        }

        try {
            $response = Http::withHeaders([
                'X-Goog-Api-Key' => $key,
                'X-Goog-FieldMask' => 'location,formattedAddress,displayName',
            ])->timeout(8)->get('https://places.googleapis.com/v1/places/'.rawurlencode($placeId), [
                'sessionToken' => $data['session_token'],
            ]);
        } catch (\Throwable) {
            return $this->unavailable('Adres koordinatı şu anda alınamıyor.', 502);
        }

        if (!$response->successful()) {
            return $this->unavailable('Adres koordinatı alınamadı. Anahtar ve Places API ayarlarını kontrol edin.', 502);
        }

        $place = $response->json();
        $location = $place['location'] ?? null;
        if (!isset($location['latitude'], $location['longitude'])) {
            return $this->unavailable('Seçilen adres için koordinat bulunamadı.', 422);
        }

        return response()->json(['data' => [
            'label' => $place['formattedAddress'] ?? $place['displayName']['text'] ?? '',
            'lat' => (float) $location['latitude'],
            'lng' => (float) $location['longitude'],
        ]]);
    }
}
