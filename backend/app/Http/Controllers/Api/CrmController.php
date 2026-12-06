<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;\nuse App\Support\CrmSensitiveData;

/** Web-only management surface. Every query uses the authenticated tenant connection. */
class CrmController extends Controller
{
    private function staff(Request $request, bool $admin = false): void
    {
        abort_unless($request->user()->isStaff() && (!$admin || $request->user()->role === 'company_admin'), 403);
    }
    private function definitions(): array
    {
        return json_decode(file_get_contents(config_path('crm-schema.json')), true, 512, JSON_THROW_ON_ERROR);
    }
    private function definition(string $kind): array
    {
        $definition = $this->definitions()['resources'][$kind] ?? null;
        abort_unless($definition, 404);
        return $definition;
    }
    public function schema(Request $request)
    {
        $this->staff($request);
        return response()->json(['data' => $this->definitions()]);
    }
    private function validateFields(Request $request, array $fields): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $rule = [$field['required'] ? 'required' : 'nullable'];
            $type = $field['type'];
            if ($type === 'reference') {
                $rule[] = 'integer';
                $rule[] = Rule::exists('crm_records', 'id')->where('kind', $field['resource']);
            } elseif ($type === 'number') {
                $rule[] = 'numeric';
                if (isset($field['min'])) $rule[] = 'min:'.$field['min'];
                if (isset($field['max'])) $rule[] = 'max:'.$field['max'];
            } elseif ($type === 'time') {
                $rule[] = 'date_format:H:i';
            } elseif ($type === 'date') {
                $rule[] = 'date_format:Y-m-d';
            } else {
                $rule[] = 'string';
                $rule[] = 'max:'.($type === 'textarea' && $field['key'] !== 'address' ? 3000 : ($field['key'] === 'name' ? 160 : ($field['key'] === 'code' ? 80 : 255)));
                if ($type === 'email') $rule[] = 'email';
                if ($type === 'select') $rule[] = Rule::in(array_keys($field['options']));
            }
            $rules[$field['key']] = $rule;
        }
        $rules['is_active'] = ['sometimes', 'boolean'];
        if (isset($rules['valid_until']) && $request->filled('valid_from')) $rules['valid_until'][] = 'after_or_equal:valid_from';
        if (isset($rules['time_from'])) {
            $rules['time_from'][] = 'required_with:time_until';
            $rules['time_until'][] = 'required_with:time_from';
        }
        foreach (['image_url','link_url'] as $url) if(isset($rules[$url])) { $rules[$url][]='url:http,https'; }
        $data = $request->validate($rules);
        // Check geographic relationships, not just existence of independent IDs.
        foreach ([['city_id', 'country_id'], ['district_id', 'city_id'], ['region_id', 'city_id']] as [$child, $parent]) {
            if (!empty($data[$child]) && !empty($data[$parent])) {
                $details = json_decode(DB::table('crm_records')->where('id', $data[$child])->value('details') ?: '{}', true);
                if (!empty($details[$parent]) && (int) $details[$parent] !== (int) $data[$parent]) {
                    throw ValidationException::withMessages([$child => 'Seçilen kayıt üst konumla eşleşmiyor.']);
                }
            }
        }
        return $data;
    }
    private function recordPayload(object $row): array
    {
        return array_merge(CrmSensitiveData::decrypt('resources', $row->kind, json_decode($row->details, true)), [
            'id' => $row->id, 'name' => $row->name, 'code' => $row->code,
            'is_active' => (bool) $row->is_active, 'created_at' => $row->created_at,
        ]);
    }
    private function placesQuery(string $kind)
    {
        $q = DB::table('places')->leftJoin('crm_profiles as profile', function ($join) {
            $join->on('profile.entity_id', '=', 'places.id')->where('profile.entity', '=', 'places');
        });
        if ($kind === 'meeting-points') $q->where('profile.details->type', 'meeting');
        return $q;
    }
    public function index(Request $request, string $kind)
    {
        $this->staff($request, in_array($kind, ['accounts','tariffs','price-rules','site-content']));
        $def = $this->definition($kind);
        $isPlace = ($def['storage'] ?? '') === 'places';
        $query = $isPlace ? $this->placesQuery($kind) : DB::table('crm_records')->where('kind', $kind);
        $prefix = $isPlace ? 'places.' : '';
        if ($term = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($term, $prefix, $isPlace) {
                $q->where($prefix.'name', 'like', '%'.$term.'%')->orWhere($isPlace ? 'places.address' : 'code', 'like', '%'.$term.'%');
            });
        }
        if (!$isPlace && in_array($request->query('active'), ['0', '1'], true)) $query->where('is_active', (int) $request->query('active'));
        $page = $query->orderBy($prefix.'name')->orderBy($prefix.'id')->paginate(min(200, max(1, (int) $request->query('per_page', 25))), $isPlace ? ['places.*', 'profile.details'] : ['*']);
        $rows = collect($page->items())->map(fn ($row) => $isPlace
            ? array_merge(json_decode($row->details ?: '{}', true), ['id' => $row->id, 'name' => $row->name, 'address' => $row->address, 'lat' => $row->lat, 'lng' => $row->lng, 'type' => json_decode($row->details ?: '{}', true)['type'] ?? 'address'])
            : $this->recordPayload($row));
        return response()->json(['data' => $rows, 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }
    public function store(Request $request, string $kind)
    {
        return $this->save($request, $kind, null);
    }
    public function update(Request $request, string $kind, int $id)
    {
        return $this->save($request, $kind, $id);
    }
    private function save(Request $request, string $kind, ?int $id)
    {
        $this->staff($request, true);
        $def = $this->definition($kind);
        if ($kind === 'site-content') $request->validate(['code' => ['required','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'], 'image_url'=>'nullable|url:https']);
        $data = $this->validateFields($request, $def['fields']);
        $isPlace = ($def['storage'] ?? '') === 'places';
        if ($kind === 'meeting-points') $data['type'] = 'meeting';
        $table = $isPlace ? 'places' : 'crm_records';
        if ($id) {
            $query = $isPlace ? $this->placesQuery($kind)->where('places.id', $id) : DB::table($table)->where('kind', $kind)->where('id', $id);
            abort_unless($query->exists(), 404);
        }
        if (!$isPlace) $request->validate(['code' => [Rule::unique('crm_records')->where('kind', $kind)->ignore($id)]]);
        else $request->validate(['name' => [Rule::unique('places')->ignore($id)]]);
        $savedId = DB::transaction(function () use ($data, $id, $kind, $isPlace, $table) {
            $base = $isPlace ? array_intersect_key($data, array_flip(['name', 'address', 'lat', 'lng'])) : [
                'kind' => $kind, 'name' => $data['name'], 'code' => $data['code'], 'is_active' => $data['is_active'] ?? true,
                'details' => json_encode(CrmSensitiveData::encrypt('resources', $kind, $data), JSON_UNESCAPED_UNICODE),
            ];
            $base['updated_at'] = now();
            if ($id) DB::table($table)->where('id', $id)->update($base);
            else $id = DB::table($table)->insertGetId($base + ['created_at' => now()]);
            if ($isPlace) $this->writeProfile('places', $id, $data);
            return $id;
        });
        return response()->json(['data' => ['id' => $savedId] + $data], $id ? 200 : 201);
    }
    public function destroy(Request $request, string $kind, int $id)
    {
        $this->staff($request, true);
        $def = $this->definition($kind);
        if (($def['storage'] ?? '') === 'places') {
            abort_unless($this->placesQuery($kind)->where('places.id', $id)->exists(), 404);
            DB::transaction(function () use ($id) {
                DB::table('crm_profiles')->where('entity', 'places')->where('entity_id', $id)->delete();
                DB::table('places')->where('id', $id)->delete();
            });
        } else {
            abort_unless(DB::table('crm_records')->where('kind', $kind)->where('id', $id)->exists(), 404);
            foreach (['account_id','pickup_region_id','dropoff_region_id','vehicle_category_id'] as $column) {
                abort_if(DB::table('jobs')->where($column,$id)->exists(),409,'Bu kayıt transferlerde kullanılıyor. Pasifleştirebilirsiniz.');
            }
            abort_if(DB::table('crm_ledger')->where('account_id',$id)->exists(),409,'Bu carinin muhasebe hareketleri var.');
            foreach ($this->definitions()['resources'] as $resource => $schema) {
                foreach ($schema['fields'] as $f) {
                    if (($f['resource'] ?? '') !== $kind) continue;
                    $q = ($schema['storage'] ?? '') === 'places'
                        ? DB::table('crm_profiles')->where('entity', 'places')
                        : DB::table('crm_records')->where('kind', $resource);
                    abort_if($q->where('details->'.$f['key'], $id)->exists(), 409, 'Bu kayıt başka bir kartta kullanılıyor. Silmek yerine pasifleştirin.');
                }
            }
            foreach ($this->definitions()['profiles'] as $entity => $schema) foreach ($schema['fields'] as $f) {
                if (($f['resource'] ?? '') === $kind) abort_if(DB::table('crm_profiles')->where('entity', $entity)->where('details->'.$f['key'], $id)->exists(), 409, 'Bu kayıt filo kartlarında kullanılıyor.');
            }
            abort_if(DB::table('crm_job_partners')->where('account_id',$id)->exists(), 409, 'Bu cari bir transfer hizmetinde kullanılıyor; pasife alabilirsiniz.');
            DB::table('crm_records')->where('kind', $kind)->where('id', $id)->delete();
        }
        return response()->json(['ok' => true]);
    }
    private function writeProfile(string $entity, int $id, array $data): void
    {
        $existing = DB::table('crm_profiles')->where('entity', $entity)->where('entity_id', $id)->first();
        DB::table('crm_profiles')->updateOrInsert(['entity' => $entity, 'entity_id' => $id], [
            'details' => json_encode(CrmSensitiveData::encrypt('profiles', $entity, $data), JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => $existing->created_at ?? now(),
        ]);
    }
    public function profile(Request $request, string $entity, int $id)
    {
        $this->staff($request, true);
        abort_unless(isset($this->definitions()['profiles'][$entity]), 404);
        abort_unless(DB::table($entity)->where('id', $id)->exists(), 404);
        $raw = DB::table('crm_profiles')->where('entity', $entity)->where('entity_id', $id)->value('details');
        return response()->json(['data' => CrmSensitiveData::decrypt('profiles', $entity, json_decode($raw ?: '{}', true))]);
    }
    public function updateProfile(Request $request, string $entity, int $id)
    {
        $this->staff($request, true);
        $schema = $this->definitions()['profiles'][$entity] ?? null;
        abort_unless($schema && DB::table($entity)->where('id', $id)->exists(), 404);
        $data = $this->validateFields($request, $schema['fields']);
        $this->writeProfile($entity, $id, $data);
        return response()->json(['data' => $data]);
    }
    public function activity(Request $request)
    {
        $this->staff($request, true);
        $q = DB::table('crm_activity')->orderByDesc('id');
        if ($term = trim((string) $request->query('q', ''))) $q->where(fn ($q) => $q->where('actor_name', 'like', '%'.$term.'%')->orWhere('resource', 'like', '%'.$term.'%'));
        $page = $q->paginate(25);
        return response()->json(['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }
}
