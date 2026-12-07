<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alur rekap email lama (kirim rekap → konfirmasi benar/salah → checklist) dihapus;
 * mahasiswa cukup mengecek datanya di draft BA (T-13). Pengajuan yang masih berada di
 * status alur lama dikembalikan ke checking_akademik supaya staf bisa menandai benar.
 * Kolom catatan_koreksi_mahasiswa dibiarkan agar catatan lama tidak hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('pengajuan_yudisium')
            ->whereIn('status', ['waiting_student_confirmation', 'confirmed_by_student', 'student_revision_requested'])
            ->update(['status' => 'checking_akademik']);
    }

    /**
     * Status lama per pengajuan tidak disimpan, jadi tidak bisa dikembalikan.
     */
    public function down(): void {}
};
