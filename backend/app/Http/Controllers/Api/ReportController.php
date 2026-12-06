<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Job;
use App\Support\PersonalDataLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ReportController extends Controller
{
    public function period(Request $request)
    {
        if ($request->user()->role !== 'company_admin') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Bu işlem için yetkiniz yok.'], 403));
        }
        $input = $request->validate(['period' => 'required|in:daily,weekly,monthly,yearly', 'date' => 'nullable|date_format:Y-m-d', 'format' => 'nullable|in:json,csv']);
        $timezone = tenant('timezone') ?: 'Europe/Istanbul';
        $anchor = Carbon::createFromFormat('!Y-m-d', $input['date'] ?? now($timezone)->toDateString(), $timezone);
        [$start, $end] = match ($input['period']) {
            'daily' => [$anchor->copy()->startOfDay(), $anchor->copy()->endOfDay()],
            'weekly' => [$anchor->copy()->startOfWeek(Carbon::MONDAY), $anchor->copy()->endOfWeek(Carbon::SUNDAY)],
            'monthly' => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
            'yearly' => [$anchor->copy()->startOfYear(), $anchor->copy()->endOfYear()],
        };
        $query = Job::query()->whereBetween('pickup_at', [$start->copy()->startOfDay()->utc(), $end->copy()->endOfDay()->utc()]);
        if (($input['format'] ?? 'json') === 'csv') {
            $rows = (clone $query)->orderBy('pickup_at')->get(['code', 'pickup_at', 'deadline_at', 'status', 'customer_name', 'customer_phone', 'pickup_address', 'dropoff_address', 'pax_count', 'price']);
            $periodLabel = $input['period'];
            PersonalDataLog::record($request, 'period_report_export', $rows->count(), 'period:'.$periodLabel.';date:'.$anchor->toDateString());
            return response()->streamDownload(function () use ($rows, $timezone) {
                $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['İş kodu', 'Alış zamanı', 'Bırakış zamanı', 'Durum', 'Müşteri', 'Telefon', 'Alış adresi', 'Bırakış adresi', 'Yolcu', 'Gelir (₺)'], ';', '"', '\\');
                foreach ($rows as $row) {
                    $values = [$row->code, Carbon::parse($row->pickup_at, 'UTC')->setTimezone($timezone)->format('d.m.Y H:i'), Carbon::parse($row->deadline_at, 'UTC')->setTimezone($timezone)->format('d.m.Y H:i'), $row->status, $row->customer_name, $row->customer_phone, $row->pickup_address, $row->dropoff_address, $row->pax_count, $row->price];
                    $values = array_map(fn ($value) => preg_match('/^[=+@\\-\\t\\r]/u', (string) ($value ?? '')) ? "'".(string) $value : (string) ($value ?? ''), $values);
                    fputcsv($out, $values, ';', '"', '\\');
                }
                fclose($out);
            }, "transfer-raporu-{$periodLabel}-{$start->format('Y-m-d')}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $jobs = (clone $query)->get(['status', 'price']);
        $completed = $jobs->where('status', 'completed');
        $pricedCompleted = $completed->whereNotNull('price');
        return response()->json(['data' => [
            'period' => $input['period'], 'date' => $anchor->toDateString(), 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
            'total_jobs' => $jobs->count(), 'active_jobs' => $jobs->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])->count(),
            'waiting_jobs' => $jobs->whereIn('status', ['created', 'rejected'])->count(), 'completed_jobs' => $completed->count(),
            'cancelled_jobs' => $jobs->where('status', 'cancelled')->count(), 'no_show_jobs' => $jobs->where('status', 'no_show')->count(),
            'revenue_completed' => (float) $pricedCompleted->sum(fn (Job $job) => (float) $job->price),
            'priced_completed_jobs' => $pricedCompleted->count(), 'status_counts' => $jobs->countBy('status'),
        ]]);
    }

    public function daily(Request $request)
    {
        if ($request->user()->role !== 'company_admin') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Bu işlem için yetkiniz yok.'], 403));
        }

        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $timezone = tenant('timezone') ?: 'Europe/Istanbul';
        $date = $data['date'] ?? now($timezone)->toDateString();
        $day = Carbon::createFromFormat('!Y-m-d', $date, $timezone);
        $jobs = Job::query()
            ->whereBetween('pickup_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->get(['status', 'price']);

        $counts = $jobs->countBy('status');
        $active = $jobs->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])->count();
        $completed = $jobs->where('status', 'completed');
        $pricedCompleted = $completed->whereNotNull('price');

        return response()->json(['data' => [
            'date' => $date,
            'total_jobs' => $jobs->count(),
            'active_jobs' => $active,
            'waiting_jobs' => $jobs->whereIn('status', ['created', 'rejected'])->count(),
            'completed_jobs' => $completed->count(),
            'cancelled_jobs' => $jobs->where('status', 'cancelled')->count(),
            'no_show_jobs' => $jobs->where('status', 'no_show')->count(),
            'revenue_completed' => (float) $pricedCompleted->sum(fn (Job $job) => (float) $job->price),
            'priced_completed_jobs' => $pricedCompleted->count(),
            'status_counts' => $counts,
        ]]);
    }

    public function emailDaily(Request $request)
    {
        if ($request->user()->role !== 'company_admin') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Raporu yalnız firma yöneticisi e-postayla gönderebilir.'], 403));
        }
        $input = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'email' => 'required|email:rfc|max:254',
        ]);
        if (in_array(config('mail.default'), ['log', 'array'], true) || config('mail.from.address') === 'hello@example.com') {
            abort(response()->json(['code' => 'mail_not_configured', 'message' => 'E-posta gönderimi yapılandırılmamış. SMTP bilgileri sunucuya eklenmeli.'], 503));
        }

        $timezone = tenant('timezone') ?: 'Europe/Istanbul';
        $day = Carbon::createFromFormat('!Y-m-d', $input['date'], $timezone);
        $rows = DB::table('jobs')
            ->leftJoin('drivers', 'drivers.id', '=', 'jobs.driver_id')
            ->leftJoin('users', 'users.id', '=', 'drivers.user_id')
            ->leftJoin('vehicles', 'vehicles.id', '=', 'jobs.vehicle_id')
            ->whereBetween('jobs.pickup_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->orderBy('jobs.pickup_at')
            ->get([
                'jobs.code', 'jobs.pickup_at', 'jobs.deadline_at', 'jobs.status', 'jobs.customer_name', 'jobs.customer_phone',
                'jobs.pickup_address', 'jobs.dropoff_address', 'jobs.pax_count', 'jobs.flight_no', 'jobs.price',
                'jobs.paid_amount', 'jobs.payment_method', 'jobs.route_distance_km', 'jobs.fuel_liters',
                'jobs.fuel_unit_price', 'jobs.other_expenses', 'users.name as driver_name', 'vehicles.plate',
            ]);

        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['İş kodu', 'Alış tarihi', 'Alış saati', 'Durum', 'Müşteri', 'Telefon', 'Alış adresi', 'Bırakış adresi', 'Yolcu', 'Uçuş', 'Şoför', 'Araç', 'Gelir (₺)', 'Tahsilat (₺)', 'Ödeme yöntemi', 'Rota (km)', 'Yakıt (L)', 'Yakıt gideri (₺)', 'Diğer gider (₺)'], ';', '"', '\\');
        foreach ($rows as $row) {
            $dateTime = Carbon::parse($row->pickup_at, 'UTC')->setTimezone($timezone);
            $values = [
                $row->code, $dateTime->format('d.m.Y'), $dateTime->format('H:i'), $row->status, $row->customer_name,
                $row->customer_phone, $row->pickup_address, $row->dropoff_address, $row->pax_count, $row->flight_no,
                $row->driver_name, $row->plate, $row->price, $row->paid_amount, $row->payment_method,
                $row->route_distance_km, $row->fuel_liters,
                round((float) ($row->fuel_liters ?? 0) * (float) ($row->fuel_unit_price ?? 0), 2), $row->other_expenses,
            ];
            $values = array_map(function ($value) {
                $value = (string) ($value ?? '');
                return preg_match('/^[=+@\\-\\t\\r]/u', $value) ? "'".$value : $value;
            }, $values);
            fputcsv($stream, $values, ';', '"', '\\');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        $expenseStream = fopen('php://temp', 'w+');
        fwrite($expenseStream, "\xEF\xBB\xBF");
        fputcsv($expenseStream, ['Araç', 'Tarih', 'Tür', 'Kategori', 'Açıklama', 'Tutar (₺)', 'Yakıt (L)', 'Sayaç (km)', 'Mesafe (km)', 'Tüketim (L/100 km)'], ';', '"', '\\');
        $vehicleExpenses = DB::table('vehicle_expenses')->join('vehicles', 'vehicles.id', '=', 'vehicle_expenses.vehicle_id')
            ->whereBetween('occurred_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->orderBy('occurred_at')->get([
                'vehicles.plate', 'vehicle_expenses.occurred_at', 'vehicle_expenses.type', 'vehicle_expenses.category',
                'vehicle_expenses.description', 'vehicle_expenses.amount', 'vehicle_expenses.liters',
                'vehicle_expenses.odometer_km', 'vehicle_expenses.distance_since_previous_km', 'vehicle_expenses.consumption_l_per_100km',
            ]);
        foreach ($vehicleExpenses as $expense) {
            $values = [
                $expense->plate, Carbon::parse($expense->occurred_at, 'UTC')->setTimezone($timezone)->format('d.m.Y H:i'),
                match ($expense->type) {
                    'fuel' => 'Yakıt', 'maintenance' => 'Bakım', 'insurance' => 'Sigorta', 'toll' => 'Otoyol / otopark',
                    'wash' => 'Yıkama', 'repair' => 'Onarım', default => 'Diğer',
                },
                $expense->category, $expense->description, $expense->amount, $expense->liters,
                $expense->odometer_km, $expense->distance_since_previous_km, $expense->consumption_l_per_100km,
            ];
            $values = array_map(function ($value) {
                $value = (string) ($value ?? '');
                return preg_match('/^[=+@\\-\\t\\r]/u', $value) ? "'".$value : $value;
            }, $values);
            fputcsv($expenseStream, $values, ';', '"', '\\');
        }
        rewind($expenseStream);
        $expenseCsv = stream_get_contents($expenseStream);
        fclose($expenseStream);
        $tenantName = tenant('name') ?: 'Firma';
        $filename = 'transfer-raporu-'.$input['date'].'.csv';
        $expenseFilename = 'arac-giderleri-'.$input['date'].'.csv';
        try {
            Mail::raw("{$tenantName} için {$input['date']} günlük transfer ve araç gideri dökümleri ektedir.", function ($message) use ($input, $tenantName, $filename, $csv, $expenseFilename, $expenseCsv) {
                $message->to($input['email'])->subject("{$tenantName} · {$input['date']} günlük rapor")
                    ->attachData($csv, $filename, ['mime' => 'text/csv; charset=UTF-8'])
                    ->attachData($expenseCsv, $expenseFilename, ['mime' => 'text/csv; charset=UTF-8']);
            });
        } catch (\Throwable $exception) {
            report($exception);
            abort(response()->json(['code' => 'mail_send_failed', 'message' => 'E-posta gönderilemedi. SMTP ayarlarını ve alıcı adresini kontrol edin.'], 502));
        }
        \App\Support\PersonalDataLog::record($request, 'report_email', count($rows), $input['date'].' → '.$input['email']);
        return response()->json(['ok' => true, 'message' => 'Rapor e-postayla gönderildi.']);
    }
}
