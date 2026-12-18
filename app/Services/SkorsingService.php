<?php

namespace App\Services;

use App\Exceptions\AksiDitolakException;
use App\Models\BeritaAcara;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Models\Skorsing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tandai skorsing dan keluarkan mahasiswa dari draft BA (STF-19). Data pengajuan,
 * penilaian, dan dokumen tetap tersimpan; mahasiswa mendaftar ulang di periode
 * berikutnya setelah masa skorsing selesai (MHS-12).
 */
class SkorsingService
{
    public const KONFIGURASI_BELUM_DISIMPAN = 'Simpan konfigurasi dokumen berita acara (nomor, tanggal, dan periode) terlebih dahulu.';

    public function __construct(
        private PencatatRiwayat $pencatat,
        private PengirimNotifikasi $notifikasi,
    ) {}

    /**
     * @param  list<int>  $pengajuanIds
     * @return Collection<int, Skorsing>
     */
    public function keluarkan(
        User $pelaku,
        BeritaAcara $beritaAcara,
        array $pengajuanIds,
        int $durasi,
        string $satuan,
        ?string $tanggalBerakhir,
        string $alasan,
    ): Collection {
        return DB::transaction(function () use ($pelaku, $beritaAcara, $pengajuanIds, $durasi, $satuan, $tanggalBerakhir, $alasan) {
            $beritaAcara = BeritaAcara::query()->lockForUpdate()->findOrFail($beritaAcara->id);

            $this->pastikanBisaDiskors($beritaAcara);

            $tanggalMulai = CarbonImmutable::instance($beritaAcara->tanggal_surat)->startOfDay();
            $tanggalBerakhir = $tanggalBerakhir !== null
                ? CarbonImmutable::parse($tanggalBerakhir)->startOfDay()
                : Skorsing::hitungTanggalBerakhir($tanggalMulai, $durasi, $satuan);

            $mahasiswa = $beritaAcara->pengajuan()->with('user')->whereIn('pengajuan_yudisium.id', $pengajuanIds)->get();

            if ($mahasiswa->count() !== count(array_unique($pengajuanIds))) {
                throw new AksiDitolakException('Sebagian mahasiswa yang dipilih tidak ada di draft berita acara ini.', 422);
            }

            $beritaAcara->pengajuan()->detach($mahasiswa->modelKeys());

            return $mahasiswa->map(function (PengajuanYudisium $pengajuan) use ($pelaku, $beritaAcara, $durasi, $satuan, $tanggalMulai, $tanggalBerakhir, $alasan) {
                $pengajuan->update(['status' => PengajuanYudisium::STATUS_SKORSING]);

                $skorsing = Skorsing::create([
                    'pengajuan_id' => $pengajuan->id,
                    'berita_acara_id' => $beritaAcara->id,
                    'durasi' => $durasi,
                    'satuan' => $satuan,
                    'tanggal_mulai' => $tanggalMulai,
                    'tanggal_berakhir' => $tanggalBerakhir,
                    'alasan' => $alasan,
                    'dibuat_by' => $pelaku->id,
                ]);

                $this->catatRiwayat($pelaku, $pengajuan, $skorsing);
                $this->kirimNotifikasi($pengajuan, $beritaAcara, $skorsing);

                return $skorsing->setRelation('pengajuan', $pengajuan);
            })->values();
        });
    }

    private function pastikanBisaDiskors(BeritaAcara $beritaAcara): void
    {
        if (! in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)) {
            throw new AksiDitolakException("Berita acara dengan status {$beritaAcara->status} tidak dapat diubah.");
        }

        if (blank($beritaAcara->nomor_surat) || $beritaAcara->tanggal_surat === null || blank($beritaAcara->periode)) {
            throw new AksiDitolakException(self::KONFIGURASI_BELUM_DISIMPAN, 422);
        }
    }

    private function catatRiwayat(User $pelaku, PengajuanYudisium $pengajuan, Skorsing $skorsing): void
    {
        $this->pencatat->catat(
            $pelaku,
            'berita_acara',
            'skorsing',
            $pengajuan,
            "Mahasiswa {$pengajuan->user?->nama} dikeluarkan dari draft berita acara karena skorsing",
            $skorsing->alasan,
            [
                'durasi' => ['lama' => null, 'baru' => $skorsing->durasi],
                'satuan' => ['lama' => null, 'baru' => $skorsing->satuan],
                'tanggal_berakhir' => ['lama' => null, 'baru' => $skorsing->tanggal_berakhir->toDateString()],
            ],
        );
    }

    private function kirimNotifikasi(PengajuanYudisium $pengajuan, BeritaAcara $beritaAcara, Skorsing $skorsing): void
    {
        $sampai = $skorsing->tanggalBerakhirTeks();

        $this->notifikasi->kirim(
            $pengajuan->user,
            NotificationLog::JENIS_SKORSING,
            'Kamu dikeluarkan dari draft berita acara yudisium',
            "Kamu dikeluarkan dari draft berita acara yudisium periode ini karena skorsing sampai {$sampai}.\n\n"
                ."Alasan: {$skorsing->alasan}\n\n"
                .'Setelah masa skorsing selesai, kamu bisa mendaftar ulang yudisium dari awal di periode berikutnya.',
            $pengajuan,
            $beritaAcara,
        );
    }
}
