<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->decimal('current_odometer_km', 11, 1)->nullable();
            $table->decimal('average_fuel_consumption', 8, 2)->nullable();
            $table->decimal('average_fuel_cost_per_km', 10, 2)->nullable();
        });

        Schema::create('vehicle_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('category', 60);
            $table->string('description', 255)->nullable();
            $table->decimal('amount', 10, 2);
            $table->decimal('liters', 10, 2)->nullable();
            $table->decimal('odometer_km', 11, 1)->nullable();
            $table->decimal('distance_since_previous_km', 11, 1)->nullable();
            $table->decimal('consumption_l_per_100km', 8, 2)->nullable();
            $table->dateTime('occurred_at')->index();
            $table->string('receipt_path', 500)->nullable();
            $table->string('receipt_name', 255)->nullable();
            $table->timestamps();
            $table->index(['vehicle_id', 'type', 'odometer_km']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_expenses');
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['current_odometer_km', 'average_fuel_consumption', 'average_fuel_cost_per_km']);
        });
    }
};
