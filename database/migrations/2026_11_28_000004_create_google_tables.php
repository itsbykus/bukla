<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 7: a staff member's Google Calendar connection (refresh token encrypted by the model). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('staff_member_id')->unique();
            $table->string('google_email')->nullable();
            $table->text('refresh_token');
            $table->string('status')->default('connected');
            $table->string('last_error')->nullable();
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'staff_member_id'])->references(['tenant_id', 'id'])->on('staff_members')->cascadeOnDelete();
        });
        Rls::enable('google_connections');
    }

    public function down(): void
    {
        Schema::dropIfExists('google_connections');
    }
};
