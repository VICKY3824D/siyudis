<?php

namespace App\Services;

use App\Models\BeritaAcara;
use App\Models\PengajuanYudisium;
use App\Models\RiwayatPerubahan;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Support\Facades\Log;

class PencatatRiwayat
{
    /**
     * Field yang nilainya berbeda antara data lama dan baru, siap dipakai sebagai
     * $perubahanField. Dibandingkan longgar (!=) supaya "3.5" dan 3.5 tidak dianggap berubah;
     * nilai array disimpan sebagai JSON.
     *
     * @param  array<string, mixed>  $nilaiLama
     * @param  array<string, mixed>  $nilaiBaru
     * @return array<string, array{lama: mixed, baru: mixed}>
     */
    public function bandingkan(array $nilaiLama, array $nilaiBaru): array
    {
        $perubahan = [];

        foreach ($nilaiBaru as $field => $baru) {
            $lama = $nilaiLama[$field] ?? null;

            if ($lama != $baru) {
                $perubahan[$field] = [
                    'lama' => is_array($lama) ? json_encode($lama) : $lama,
                    'baru' => is_array($baru) ? json_encode($baru) : $baru,
                ];
            }
        }

        return $perubahan;
    }

    /**
     * Catat satu aktivitas ke riwayat perubahan bersama (GLB-07).
     *
     * Objek menentukan subjek riwayat: pengajuan, berita acara, user sasaran
     * (perubahan akun/role), atau periode yudisium. Nama pelaku disimpan sebagai
     * snapshot supaya riwayat tetap terbaca setelah akun pelaku dihapus.
     *
     * @param  array<string, array{lama?: mixed, baru?: mixed}>  $perubahanField
     */
    public function catat(
        User $pelaku,
        string $modul,
        string $jenis,
        PengajuanYudisium|BeritaAcara|User|YudisiumEvent|null $objek,
        string $ringkasan,
        ?string $catatan = null,
        array $perubahanField = []
    ): void {
        try {
            $riwayat = RiwayatPerubahan::create([
                'user_id' => $pelaku->id,
                'user_nama' => $pelaku->nama,
                'role_name' => $pelaku->role?->name ?? 'unknown',
                'modul' => $modul,
                'jenis' => $jenis,
                'pengajuan_id' => $objek instanceof PengajuanYudisium ? $objek->id : null,
                'berita_acara_id' => $objek instanceof BeritaAcara ? $objek->id : null,
                'target_user_id' => $objek instanceof User ? $objek->id : null,
                'yudisium_event_id' => $objek instanceof YudisiumEvent ? $objek->id : null,
                'ringkasan' => $ringkasan,
                'catatan' => $catatan,
            ]);

            if (! empty($perubahanField)) {
                foreach ($perubahanField as $field => $nilai) {
                    $riwayat->detail()->create([
                        'field' => $field,
                        'nilai_lama' => $nilai['lama'] ?? null,
                        'nilai_baru' => $nilai['baru'] ?? null,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Gagal mencatat riwayat perubahan', [
                'user_id' => $pelaku->id,
                'modul' => $modul,
                'jenis' => $jenis,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}
