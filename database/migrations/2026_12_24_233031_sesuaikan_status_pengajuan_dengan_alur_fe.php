<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alur cek data BA mengikuti FE: status konfirmasi mahasiswa ikut disimpan di status pengajuan.
 * Pengajuan final_checked_akademik yang masih di BA draft atau dikembalikan pejabat dan belum
 * dikonfirmasi dipindah ke status FE sesuai status konfirmasinya, supaya draft bisa dikirim dari FE.
 * Yang sudah dikonfirmasi dibiarkan final_checked_akademik.
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const STATUS_PER_KONFIRMASI = [
        'menunggu' => 'waiting_student_confirmation',
        'perlu_revisi' => 'student_revision_requested',
    ];

    public function up(): void
    {
        $pengajuanDiBaDraft = DB::table('berita_acara_pengajuan')
            ->join('berita_acara', 'berita_acara.id', '=', 'berita_acara_pengajuan.berita_acara_id')
            ->join('pengajuan_yudisium', 'pengajuan_yudisium.id', '=', 'berita_acara_pengajuan.pengajuan_id')
            ->whereIn('berita_acara.status', ['draft', 'ditolak'])
            ->where('pengajuan_yudisium.status', 'final_checked_akademik')
            ->get(['pengajuan_yudisium.id', 'berita_acara_pengajuan.status_konfirmasi']);

        foreach ($pengajuanDiBaDraft as $baris) {
            if ($baris->status_konfirmasi === 'dikonfirmasi') {
                continue;
            }

            DB::table('pengajuan_yudisium')
                ->where('id', $baris->id)
                ->update(['status' => self::STATUS_PER_KONFIRMASI[$baris->status_konfirmasi] ?? 'verified_akademik']);
        }
    }

    /**
     * Status baru ini tidak dikenal alur lama, jadi dikembalikan ke final_checked_akademik.
     */
    public function down(): void
    {
        DB::table('pengajuan_yudisium')
            ->whereIn('status', ['verified_akademik', 'waiting_student_confirmation', 'student_revision_requested', 'confirmed_by_student'])
            ->update(['status' => 'final_checked_akademik']);
    }
};
