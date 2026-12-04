<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Job extends Model
{
    protected $table = 'jobs';
    protected $guarded = [];
    protected $hidden = ['sale_paid_amount','sale_currency','sale_amount','exchange_rate','driver_currency','driver_fee', 'account_id', 'auto_price', 'import_key', 'price', 'paid_amount', 'payment_method', 'payment_note', 'route_distance_km', 'fuel_liters', 'fuel_unit_price', 'other_expenses', 'expense_note'];
    protected $casts = [
        'pickup_at' => 'datetime',
        'deadline_at' => 'datetime',
        'customer_notice_consent_at' => 'datetime',
        'uetds_reported_at' => 'datetime',
        'greeter_accepted_at' => 'datetime', 'greeter_absent_at' => 'datetime', 'greeted_at' => 'datetime',
        'pickup_lat' => 'float', 'pickup_lng' => 'float',
        'dropoff_lat' => 'float', 'dropoff_lng' => 'float',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $job) { if (($job->sale_currency ?? 'TRY') === 'TRY') { $job->sale_amount = $job->price; $job->sale_paid_amount = $job->paid_amount ?? 0; } });
    }

    // Şoförün yapabileceği durum geçişleri (mevcut durum => gidilebilecek durumlar)
    public const DRIVER_FLOW = [
        'assigned' => ['accepted', 'rejected'],
        'accepted' => ['on_the_way'],
        'on_the_way' => ['arrived'],
        'arrived' => ['picked_up', 'no_show'],
        'picked_up' => ['completed'],
    ];

    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }

    public function events()
    {
        return $this->hasMany(JobEvent::class)->orderBy('created_at');
    }

    public function canDriverMoveTo(string $to): bool
    {
        return in_array($to, self::DRIVER_FLOW[$this->status] ?? [], true);
    }

    // Durumu değiştirir ve olay kaydı yazar (raporlar ve uyarılar bu kayda dayanır).
    public function moveTo(string $status, ?User $actor = null, ?float $lat = null, ?float $lng = null, string $source = 'api'): void
    {
        DB::transaction(function () use ($status, $actor, $lat, $lng, $source) {
            $job = static::query()->lockForUpdate()->findOrFail($this->getKey());
            $job->update(['status' => $status]);
            $job->events()->create([
                'status' => $status, 'lat' => $lat, 'lng' => $lng,
                'actor_id' => $actor?->id, 'source' => $source,
            ]);
        });

        $this->refresh();
    }
}
