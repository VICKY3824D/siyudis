<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tanggal yudisium ikut menyimpan jam rapat supaya bisa dicetak di berita acara.
     */
    public function up(): void
    {
        Schema::table('yudisium_events', function (Blueprint $table) {
            $table->dateTime('tgl_yudisium')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('yudisium_events', function (Blueprint $table) {
            $table->date('tgl_yudisium')->nullable()->change();
        });
    }
};
