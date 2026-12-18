<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skorsing mahasiswa yang dikeluarkan dari draft BA (STF-19). Baris pivot BA dihapus
 * saat dikeluarkan, jadi BA asal disimpan di sini sebagai jejak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skorsing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_yudisium')->cascadeOnDelete();
            $table->foreignId('berita_acara_id')->nullable()->constrained('berita_acara')->nullOnDelete();
            $table->unsignedSmallInteger('durasi');
            $table->string('satuan', 10);
            $table->date('tanggal_mulai');
            $table->date('tanggal_berakhir');
            $table->text('alasan');
            $table->foreignId('dibuat_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skorsing');
    }
};
