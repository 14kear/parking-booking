<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users DROP CONSTRAINT users_role_check, ADD CHECK (role IN ('client','admin','manager','employee'))");
        Schema::table('users', function (Blueprint $table) {
            $table->string('country', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('address')->nullable();
            $table->enum('resident_status', ['none', 'pending', 'approved', 'rejected'])->default('none');
            $table->string('resident_reason', 500)->nullable();
        });

        DB::statement("ALTER TABLE vehicles DROP CONSTRAINT vehicles_accessibility_status_check, ADD CHECK (accessibility_status IN ('none','pending','approved','rejected'))");
        Schema::table('vehicles', function (Blueprint $table) {
            $table->text('proof_path')->nullable();
            $table->string('review_reason', 500)->nullable();
        });

        Schema::table('parking_spaces', function (Blueprint $table) {
            $table->integer('map_row')->nullable();
            $table->integer('map_col')->nullable();
            $table->string('closure_reason', 160)->nullable();
            $table->unique(['parking_id', 'floor', 'map_row', 'map_col'], 'map_position');
        });
        // Расставляем прежние места по шесть в ряду на каждом этаже.
        DB::statement(<<<'SQL'
            WITH positions AS (
                SELECT id, row_number() OVER (PARTITION BY parking_id, floor ORDER BY id) - 1 AS position
                FROM parking_spaces
            )
            UPDATE parking_spaces SET map_row = 1 + position / 6, map_col = 1 + position % 6
            FROM positions WHERE parking_spaces.id = positions.id
        SQL);

        Schema::create('parking_settings', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('discount');
            $table->integer('hold_minutes');
            $table->string('country', 100);
            $table->string('city', 100);
        });
        DB::statement('ALTER TABLE parking_settings ADD CHECK (discount BETWEEN 0 AND 100), ADD CHECK (hold_minutes BETWEEN 1 AND 1440)');
        DB::table('parking_settings')->insert([
            'id' => 1, 'discount' => 10, 'hold_minutes' => 15, 'country' => 'Россия', 'city' => 'Москва',
        ]);

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->uuid('number')->unique();
            $table->foreignId('user_id')->nullable()->index()->constrained();
            $table->string('guest_name', 100)->nullable();
            $table->text('guest_phone')->nullable();
            $table->text('guest_secret')->nullable();
            $table->string('request_key', 64)->unique();
            $table->string('fingerprint', 64);
            $table->enum('state', ['review', 'confirmation', 'payment', 'paid', 'cancelled', 'expired', 'rejected']);
            $table->timestampTz('expires_at')->nullable();
            $table->decimal('base', 14, 2);
            $table->integer('discount_percent');
            $table->decimal('discount_amount', 14, 2);
            $table->decimal('total', 14, 2);
            $table->timestampsTz();
            $table->index(['state', 'expires_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('reservation_id')->nullable()->index()->constrained();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE bookings
                ALTER COLUMN user_id DROP NOT NULL,
                ALTER COLUMN vehicle_id DROP NOT NULL,
                ALTER COLUMN plate_snapshot DROP NOT NULL,
                DROP CONSTRAINT bookings_status_check,
                ADD CHECK (status IN ('confirmed','held','cancelled')),
                ADD CHECK (vehicle_id IS NULL OR user_id IS NOT NULL),
                ADD CHECK (reservation_id IS NOT NULL OR (vehicle_id IS NOT NULL AND user_id IS NOT NULL)),
                DROP CONSTRAINT bookings_space_no_overlap,
                DROP CONSTRAINT bookings_vehicle_no_overlap
        SQL);
        // Интервалы с общей границей разрешены. Временный резерв тоже занимает место и автомобиль.
        DB::statement(<<<'SQL'
            ALTER TABLE bookings
                ADD CONSTRAINT bookings_space_no_overlap EXCLUDE USING gist
                    (parking_space_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)
                    WHERE (status IN ('confirmed','held')),
                ADD CONSTRAINT bookings_vehicle_no_overlap EXCLUDE USING gist
                    (vehicle_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)
                    WHERE (status IN ('confirmed','held'))
        SQL);

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->unique()->constrained();
            $table->decimal('amount', 14, 2);
            $table->enum('status', ['pending', 'failed', 'paid', 'cancelled', 'refunded']);
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->index()->constrained();
            $table->boolean('success');
            $table->timestampTz('created_at');
        });
        DB::statement('CREATE UNIQUE INDEX one_successful_attempt ON payment_attempts (payment_id) WHERE success');

        Schema::create('additional_services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->decimal('price', 10, 2);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE additional_services ADD CHECK (price >= 0)');
        DB::table('additional_services')->insert([
            ['name' => 'Помощь с аккумулятором', 'price' => 750],
            ['name' => 'Дозаправка автомобиля', 'price' => 1200],
        ]);

        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->index()->constrained();
            $table->foreignId('additional_service_id')->constrained();
            $table->foreignId('employee_id')->nullable()->constrained('users');
            $table->enum('status', ['waiting', 'assigned', 'accepted', 'working', 'done', 'cancelled']);
            $table->decimal('price', 10, 2);
            $table->boolean('prepaid');
            $table->timestampTz('desired_at');
            $table->string('comment', 500)->nullable();
            $table->string('employee_comment', 500)->nullable();
            $table->timestampsTz();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('space_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parking_space_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 160);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestampsTz();
            $table->index(['parking_space_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE space_blocks ADD CHECK (ends_at IS NULL OR ends_at > starts_at)');

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100);
            $table->string('subject_type', 80);
            $table->unsignedBigInteger('subject_id');
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestampTz('created_at');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Для отката восстановите резервную копию, сделанную перед обновлением. Брони и платежи содержат историю.');
    }
};
