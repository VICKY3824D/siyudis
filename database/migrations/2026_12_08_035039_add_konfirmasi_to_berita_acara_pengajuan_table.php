<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konfirmasi data mahasiswa di dalam BA (MHS-08, MHS-09, usulan T-13) dan waktu
 * pengiriman draft BA ke mahasiswa (STF-15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berita_acara_pengajuan', function (Blueprint $table) {
            $table->string('status_konfirmasi', 20)->nullable()->after('pengajuan_id');
            $table->text('catatan_revisi')->nullable()->after('status_konfirmasi');
            $table->timestamp('catatan_revisi_at')->nullable()->after('catatan_revisi');
            $table->timestamp('dikonfirmasi_at')->nullable()->after('catatan_revisi_at');
        });

        Schema::table('berita_acara', function (Blueprint $table) {
            $table->timestamp('draft_dikirim_at')->nullable()->after('diajukan_at');
        });
    }

    public function down(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $table->dropColumn('draft_dikirim_at');
        });

        Schema::table('berita_acara_pengajuan', function (Blueprint $table) {
            $table->dropColumn(['status_konfirmasi', 'catatan_revisi', 'catatan_revisi_at', 'dikonfirmasi_at']);
        });
    }
};
