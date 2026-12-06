<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\Job;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VehicleController extends Controller
{
    private function staffOnly(Request $request): void
    {
        if (!$request->user()->isStaff()) {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Bu işlem için yetkiniz yok.'], 403));
        }
    }

    public function index(Request $request)
    {
        $this->staffOnly($request);
        $query = Vehicle::orderBy('plate');
        if ($request->user()->role !== 'company_admin') $query->select(['id', 'plate', 'brand', 'model', 'type', 'capacity', 'is_active']);
        $page = $query->paginate(min(max((int) $request->query('per_page', 100), 1), 200));
        return response()->json(['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function store(Request $request)
    {
        $this->staffOnly($request);
        $data = $request->validate([
            'plate' => ['required', 'string', 'max:30', Rule::unique('vehicles', 'plate')],
            'brand' => 'nullable|string|max:80',
            'model' => 'required|string|max:100',
            'type' => 'nullable|string|max:60',
            'capacity' => 'required|integer|min:1|max:60',
        ]);
        $data['plate'] = mb_strtoupper(trim($data['plate']));
        $vehicle = Vehicle::create($data + ['is_active' => true]);
        return response()->json(['data' => $vehicle], 201);
    }

    public function update(Request $request, int $id)
    {
        $this->staffOnly($request);
        $data = $request->validate([
            'plate' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('vehicles', 'plate')->ignore($id)],
            'brand' => 'sometimes|nullable|string|max:80',
            'model' => 'sometimes|required|string|max:100',
            'type' => 'sometimes|nullable|string|max:60',
            'capacity' => 'sometimes|required|integer|min:1|max:60',
            'is_active' => 'sometimes|boolean',
        ]);
        if (isset($data['plate'])) {
            $data['plate'] = mb_strtoupper(trim($data['plate']));
        }

        // Serialize vehicle changes with job assignment. Assignment locks driver -> user -> vehicle.
        $vehicle = DB::transaction(function () use ($id, $data) {
            $vehicle = Vehicle::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('is_active', $data) && !$data['is_active']
                && Job::where('vehicle_id', $vehicle->id)
                    ->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])
                    ->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Açık işlerde kullanılan araç devre dışı bırakılamaz.']);
            }
            if (isset($data['capacity']) && Job::where('vehicle_id', $vehicle->id)
                ->whereNotIn('status', ['completed', 'cancelled', 'rejected', 'no_show'])
                ->where('pax_count', '>', $data['capacity'])->exists()) {
                throw ValidationException::withMessages(['capacity' => 'Kapasite, bu araçla atanmış açık işler için yetersiz kalır.']);
            }
            $vehicle->update($data);
            return $vehicle->fresh();
        });

        if (array_key_exists('is_active', $data) && !$data['is_active']) {
            Driver::where('current_vehicle_id', $vehicle->id)->update([
                'current_vehicle_id' => null,
                'status' => 'off_shift',
                'last_lat' => null,
                'last_lng' => null,
                'last_seen_at' => null,
            ]);
        }

        $result = $request->user()->role === 'company_admin'
            ? $vehicle
            : $vehicle->only(['id', 'plate', 'brand', 'model', 'type', 'capacity', 'is_active']);
        return response()->json(['data' => $result]);
    }

    // Deactivate instead of deleting so completed jobs retain their vehicle reference.
    public function destroy(Request $request, int $id)
    {
        $this->staffOnly($request);
        $vehicle = DB::transaction(function () use ($id) {
            $vehicle = Vehicle::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if (Job::where('vehicle_id', $vehicle->id)->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])->exists()) {
                abort(response()->json(['code' => 'vehicle_has_open_jobs', 'message' => 'Açık işlerde kullanılan araç devre dışı bırakılamaz.'], 409));
            }
            $vehicle->update(['is_active' => false]);
            return $vehicle;
        });
        Driver::where('current_vehicle_id', $vehicle->id)->update([
            'current_vehicle_id' => null,
            'status' => 'off_shift',
            'last_lat' => null,
            'last_lng' => null,
            'last_seen_at' => null,
        ]);
        return response()->json(['ok' => true]);
    }
}
