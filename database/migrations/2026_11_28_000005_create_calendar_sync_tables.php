<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 7: busy times read from Google, the event we wrote per appointment, online meeting links. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_busy_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('staff_member_id');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->index(['tenant_id', 'staff_member_id', 'starts_at']);
            $table->foreign(['tenant_id', 'staff_member_id'])->references(['tenant_id', 'id'])->on('staff_members')->cascadeOnDelete();
        });
        Rls::enable('external_busy_blocks');

        Schema::table('appointments', function (Blueprint $table) {
            $table->string('google_event_id')->nullable();
            $table->string('meeting_url', 500)->nullable();
        });
        Schema::table('tenant_profiles', fn (Blueprint $table) => $table->string('meeting_url', 500)->nullable());
    }

    public function down(): void
    {
        Schema::table('tenant_profiles', fn (Blueprint $table) => $table->dropColumn('meeting_url'));
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn(['google_event_id', 'meeting_url']));
        Schema::dropIfExists('external_busy_blocks');
    }
};
