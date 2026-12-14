<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->smallInteger('personal_discount')->default(0);
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT personal_discount_range CHECK (personal_discount BETWEEN 0 AND 100)');
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('personal_discount'));
    }
};
