<?php

namespace App\Services;

use App\Models\BeritaAcara;
use App\Models\PengajuanYudisium;

/**
 * Tracker 7 tahap pengajuan mahasiswa (MHS-02), dihitung dari status pengajuan, status BA,
 * dan status konfirmasi mahasiswa di BA. Approval berjenjang Kaprodi, Manit, Kadep (K-10).
 */
class TrackerPengajuanService
{
    public const TAHAPAN = [
        1 => 'Pengajuan yudisium',
        2 => 'Verifikasi pengajuan',
        3 => 'Verifikasi draft BA',
        4 => 'Validasi Kaprodi',
        5 => 'Pengesahan Manit',
        6 => 'Pengesahan Kadep',
        7 => 'Penerbitan BA',
    ];

    public const FLAG_PERBAIKI = 'perbaiki';

    public const FLAG_TINJAU_DRAFT = 'tinjau_draft';

    public const FLAG_UNDUH_BA = 'unduh_ba';

    public const FLAG_SKORSING = 'skorsing';

    /**
     * Tahap BA yang sedang menunggu approval pejabat.
     *
     * @var array<string, int>
     */
    private const TAHAP_APPROVAL = [
        'diajukan' => 4,
        'approved_kaprodi' => 5,
        'approved_manit' => 6,
    ];

    /**
     * @return array{tahap_aktif: int, keterangan: string|null, flags: list<string>, tahapan: list<array{no: int, nama: string, status: string}>}
     */
    public function untuk(PengajuanYudisium $pengajuan): array
    {
        $beritaAcara = $pengajuan->beritaAcaraTerakhir();
        $flags = [];
        $keterangan = null;
        $semuaSelesai = false;

        if ($pengajuan->status === PengajuanYudisium::STATUS_SKORSING) {
            // Dikeluarkan dari draft BA (STF-19): berhenti di verifikasi draft BA
            $tahapAktif = 3;
            $flags[] = self::FLAG_SKORSING;
            $berakhir = $pengajuan->skorsingTerakhir?->tanggalBerakhirTeks();
            $keterangan = "Kamu dikeluarkan dari draft berita acara karena skorsing sampai {$berakhir}. Setelah itu, daftar ulang dari awal di periode berikutnya.";
        } elseif ($beritaAcara?->isTerbit()) {
            $tahapAktif = 7;
            $semuaSelesai = true;
            $flags[] = self::FLAG_UNDUH_BA;
        } elseif ($beritaAcara && isset(self::TAHAP_APPROVAL[$beritaAcara->status])) {
            $tahapAktif = self::TAHAP_APPROVAL[$beritaAcara->status];
        } elseif ($beritaAcara || in_array($pengajuan->status, ['verified_akademik', 'final_checked_akademik'], true)) {
            $tahapAktif = 3;
            $keterangan = $this->keteranganDraft($beritaAcara);

            if (in_array($beritaAcara?->pivot->status_konfirmasi, [BeritaAcara::KONFIRMASI_MENUNGGU, BeritaAcara::KONFIRMASI_PERLU_REVISI], true)) {
                $flags[] = self::FLAG_TINJAU_DRAFT;
            }
        } else {
            $tahapAktif = 2;

            if ($pengajuan->status === PengajuanYudisium::STATUS_DIKEMBALIKAN) {
                $flags[] = self::FLAG_PERBAIKI;
                $keterangan = 'Pengajuan dikembalikan staf akademik, perbaiki sesuai catatan.';
            }
        }

        $tahapan = [];

        foreach (self::TAHAPAN as $no => $nama) {
            $tahapan[] = [
                'no' => $no,
                'nama' => $nama,
                'status' => match (true) {
                    $no < $tahapAktif, $semuaSelesai => 'selesai',
                    $no === $tahapAktif => 'berjalan',
                    default => 'belum',
                },
            ];
        }

        return [
            'tahap_aktif' => $tahapAktif,
            'keterangan' => $keterangan,
            'flags' => $flags,
            'tahapan' => $tahapan,
        ];
    }

    /**
     * Catatan penolakan pejabat tidak ditampilkan ke mahasiswa (K-11: catatan per dokumen untuk staf).
     */
    private function keteranganDraft(?BeritaAcara $beritaAcara): ?string
    {
        return match (true) {
            $beritaAcara === null => 'Menunggu draft berita acara prodi.',
            $beritaAcara->status === BeritaAcara::STATUS_DITOLAK => 'Berita acara dikembalikan pejabat, sedang diperbaiki staf akademik.',
            $beritaAcara->draft_dikirim_at === null => 'Draft berita acara sedang disiapkan staf akademik.',
            $beritaAcara->pivot->status_konfirmasi === BeritaAcara::KONFIRMASI_DIKONFIRMASI => 'Data sudah kamu konfirmasi, menunggu berita acara diajukan.',
            default => null,
        };
    }
}
