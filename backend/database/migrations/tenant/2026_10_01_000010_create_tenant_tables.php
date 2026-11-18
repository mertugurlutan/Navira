<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FİRMA veritabanı: her firmada aynı yapı. Yeni firma açılınca otomatik çalışır.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username')->unique();          // "emre" (giriş: emre@akdeniz)
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role');                         // driver | operator | company_admin
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $t) {
            $t->id();
            $t->string('plate')->unique();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->string('type')->nullable();
            $t->unsignedSmallInteger('capacity')->default(4);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('drivers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('license_no')->nullable();
            $t->string('status')->default('off_shift'); // available | busy | on_break | off_shift
            $t->foreignId('current_vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $t->decimal('last_lat', 10, 7)->nullable();
            $t->decimal('last_lng', 10, 7)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });

        Schema::create('places', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('address')->nullable();
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->timestamps();
        });

        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $t->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $t->foreignId('created_by')->constrained('users');
            $t->string('pickup_address');
            $t->decimal('pickup_lat', 10, 7);
            $t->decimal('pickup_lng', 10, 7);
            $t->string('dropoff_address');
            $t->decimal('dropoff_lat', 10, 7);
            $t->decimal('dropoff_lng', 10, 7);
            $t->dateTime('pickup_at')->index();         // UTC saklanır
            $t->dateTime('deadline_at');
            $t->string('customer_name');
            $t->string('customer_phone')->nullable();
            $t->unsignedSmallInteger('pax_count')->default(1);
            $t->unsignedSmallInteger('luggage_count')->default(0);
            $t->string('flight_no')->nullable();
            $t->text('notes')->nullable();
            $t->decimal('price', 10, 2)->nullable();
            $t->string('status')->default('created')->index();
            $t->timestamps();
        });

        // Her durum değişimi burada saklanır: raporların ve uyarı motorunun kaynağı.
        Schema::create('job_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $t->string('status');
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('source')->default('api');        // api | system
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('device_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('platform');                      // ios | android
            $t->string('token')->unique();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        // Laravel Sanctum oturum anahtarları (firma veritabanında durur).
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['personal_access_tokens', 'device_tokens', 'job_events', 'jobs', 'places', 'drivers', 'vehicles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
