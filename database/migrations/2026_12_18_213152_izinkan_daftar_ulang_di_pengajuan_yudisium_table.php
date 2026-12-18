<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mahasiswa yang diskors mendaftar ulang di periode berikutnya, jadi satu mahasiswa bisa
 * punya lebih dari satu pengajuan. Tetap paling banyak satu pengajuan per periode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_yudisium', function (Blueprint $table) {
            $table->unique(['user_id', 'yudisium_event_id']);
        });

        Schema::table('pengajuan_yudisium', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_yudisium', function (Blueprint $table) {
            $table->unique('user_id');
        });

        Schema::table('pengajuan_yudisium', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'yudisium_event_id']);
        });
    }
};
