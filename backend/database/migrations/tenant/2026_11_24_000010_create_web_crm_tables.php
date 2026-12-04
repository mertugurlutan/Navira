<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('crm_records', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 40);
            $t->string('name', 160);
            $t->string('code', 80);
            $t->boolean('is_active')->default(true);
            $t->json('details');
            $t->timestamps();
            $t->unique(['kind', 'code']);
            $t->index(['kind', 'is_active']);
        });
        Schema::create('crm_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('entity', 30);
            $t->unsignedBigInteger('entity_id');
            $t->json('details');
            $t->timestamps();
            $t->unique(['entity', 'entity_id']);
        });
        Schema::create('crm_activity', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('actor_name', 160)->nullable();
            $t->string('method', 10);
            $t->string('resource', 255);
            $t->unsignedSmallInteger('status');
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('crm_activity');
        Schema::dropIfExists('crm_profiles');
        Schema::dropIfExists('crm_records');
    }
};
