<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->decimal('route_distance_km', 10, 2)->nullable();
            $table->decimal('fuel_liters', 10, 2)->nullable();
            $table->decimal('fuel_unit_price', 10, 2)->nullable();
            $table->decimal('other_expenses', 10, 2)->default(0);
            $table->string('expense_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropColumn(['route_distance_km', 'fuel_liters', 'fuel_unit_price', 'other_expenses', 'expense_note']);
        });
    }
};
