<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE shifts ADD CHECK (ends_at > starts_at),
            ADD EXCLUDE USING gist (employee_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)");
        Schema::table('parking_settings', fn (Blueprint $table) => $table->integer('max_wait_minutes')->default(15));
        Schema::table('additional_services', fn (Blueprint $table) => $table->integer('duration_minutes')->default(15));
        Schema::table('service_orders', function (Blueprint $table) {
            $table->integer('duration_minutes')->default(15);
            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('planned_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->index(['status', 'desired_at']);
        });
        DB::statement('UPDATE service_orders SET assigned_at = updated_at, planned_at = desired_at WHERE employee_id IS NOT NULL');
        DB::statement("UPDATE service_orders SET started_at = updated_at WHERE status = 'working'");
        DB::statement("UPDATE service_orders SET finished_at = updated_at WHERE status = 'done'");
    }

    public function down(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'desired_at']);
            $table->dropColumn(['duration_minutes', 'assigned_at', 'planned_at', 'started_at', 'finished_at']);
        });
        Schema::table('additional_services', fn (Blueprint $table) => $table->dropColumn('duration_minutes'));
        Schema::table('parking_settings', fn (Blueprint $table) => $table->dropColumn('max_wait_minutes'));
        Schema::dropIfExists('shifts');
    }
};
