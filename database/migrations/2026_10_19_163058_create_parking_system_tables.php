<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Система бронирования требует PostgreSQL.');
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('parking_spaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parking_id')->constrained()->restrictOnDelete();
            $table->string('number', 20);
            $table->smallInteger('floor')->default(0);
            $table->decimal('hourly_rate', 10, 2);
            $table->boolean('is_accessible')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['parking_id', 'number']);
        });
        DB::statement('ALTER TABLE parking_spaces ADD CONSTRAINT positive_hourly_rate CHECK (hourly_rate > 0)');

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('plate', 20);
            $table->string('brand', 80);
            $table->string('model', 80);
            $table->enum('accessibility_status', ['none', 'pending', 'approved'])->default('none');
            $table->timestamps();
            $table->unique(['user_id', 'plate']);
            $table->unique(['id', 'user_id']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id');
            $table->foreignId('parking_space_id')->constrained()->restrictOnDelete();
            $table->string('plate_snapshot', 20);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->decimal('hourly_rate', 10, 2);
            $table->decimal('total_price', 12, 2);
            $table->enum('status', ['confirmed', 'cancelled'])->default('confirmed');
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('request_token');
            $table->string('request_fingerprint', 64);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'request_token']);
            $table->index(['user_id', 'starts_at']);
            $table->foreign(['vehicle_id', 'user_id'])->references(['id', 'user_id'])->on('vehicles')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE bookings ADD CONSTRAINT booking_duration CHECK (ends_at >= starts_at + interval '30 minutes')");
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT booking_price CHECK (hourly_rate > 0 AND total_price > 0)');
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_space_no_overlap EXCLUDE USING gist (parking_space_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (status = 'confirmed')");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_vehicle_no_overlap EXCLUDE USING gist (vehicle_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (status = 'confirmed')");
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('parking_spaces');
    }
};
