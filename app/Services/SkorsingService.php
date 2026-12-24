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
 * Tandai skorsing dan keluarkan mahasiswa dari draft BA (STF-19), atau skorsing langsung
 * dari popout super admin (alur FE). Akun mahasiswa tidak dinonaktifkan: ia tetap bisa login,
 * tetapi tidak bisa mengajukan ulang selama masa skorsing. Data pengajuan, penilaian, dan
 * dokumen tetap tersimpan; mahasiswa mendaftar ulang di periode berikutnya (MHS-12).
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

    /**
     * Skorsing dari popout super admin untuk pengajuan terakhir mahasiswa. Kalau mahasiswa ada
     * di draft BA, ia dikeluarkan dari BA itu. BA yang sudah diajukan atau terbit tidak diubah.
     */
    public function skors(
        User $pelaku,
        User $mahasiswa,
        int $durasi,
        string $satuan,
        ?string $tanggalMulai,
        ?string $tanggalBerakhir,
        string $alasan,
    ): Skorsing {
        if (! $mahasiswa->isMahasiswa()) {
            throw new AksiDitolakException('Skorsing hanya untuk akun mahasiswa.', 422);
        }

        return DB::transaction(function () use ($pelaku, $mahasiswa, $durasi, $satuan, $tanggalMulai, $tanggalBerakhir, $alasan) {
            $pengajuan = PengajuanYudisium::query()
                ->where('user_id', $mahasiswa->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $pengajuan) {
                throw new AksiDitolakException('Mahasiswa ini belum punya pengajuan yudisium.', 422);
            }

            $pengajuan->setRelation('user', $mahasiswa);

            if ($pengajuan->status === PengajuanYudisium::STATUS_SKORSING && ! $pengajuan->skorsingTerakhir?->sudahBerakhir()) {
                throw new AksiDitolakException('Mahasiswa ini masih dalam masa skorsing. Ubah durasinya dari daftar skorsing.');
            }

            $beritaAcara = $pengajuan->beritaAcaraTerakhir();

            if ($beritaAcara && ! in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)) {
                throw new AksiDitolakException('Berita acara mahasiswa ini sedang diproses atau sudah terbit, mahasiswa tidak dapat diskorsing.');
            }

            [$mulai, $berakhir] = $this->rentangTanggal($durasi, $satuan, $tanggalMulai, $tanggalBerakhir);

            $beritaAcara?->pengajuan()->detach($pengajuan->id);
            $pengajuan->update(['status' => PengajuanYudisium::STATUS_SKORSING]);

            $skorsing = Skorsing::create([
                'pengajuan_id' => $pengajuan->id,
                'berita_acara_id' => $beritaAcara?->id,
                'durasi' => $durasi,
                'satuan' => $satuan,
                'tanggal_mulai' => $mulai,
                'tanggal_berakhir' => $berakhir,
                'alasan' => $alasan,
                'dibuat_by' => $pelaku->id,
            ]);

            $this->pencatat->catat(
                $pelaku,
                'pengajuan_yudisium',
                'skorsing',
                $pengajuan,
                "Mahasiswa {$mahasiswa->nama} diskorsing sampai {$skorsing->tanggalBerakhirTeks()}",
                $alasan,
                [
                    'durasi' => ['lama' => null, 'baru' => $skorsing->durasi],
                    'satuan' => ['lama' => null, 'baru' => $skorsing->satuan],
                    'tanggal_berakhir' => ['lama' => null, 'baru' => $skorsing->tanggal_berakhir->toDateString()],
                ],
            );

            $this->notifikasi->kirim(
                $mahasiswa,
                NotificationLog::JENIS_SKORSING,
                'Kamu dalam masa skorsing',
                "Kamu diskorsing sampai {$skorsing->tanggalBerakhirTeks()} dan tidak dapat mengajukan yudisium selama masa skorsing.\n\n"
                    ."Alasan: {$alasan}\n\n"
                    .'Setelah masa skorsing selesai, kamu bisa mendaftar ulang yudisium dari awal di periode berikutnya.',
                $pengajuan,
                $beritaAcara,
            );

            return $skorsing->setRelation('pengajuan', $pengajuan);
        });
    }

    /**
     * Ubah durasi, tanggal, atau alasan skorsing yang masih berjalan.
     */
    public function ubah(
        User $pelaku,
        Skorsing $skorsing,
        int $durasi,
        string $satuan,
        ?string $tanggalMulai,
        ?string $tanggalBerakhir,
        string $alasan,
    ): Skorsing {
        $this->pastikanMasihBerjalan($skorsing);

        [$mulai, $berakhir] = $this->rentangTanggal($durasi, $satuan, $tanggalMulai ?? $skorsing->tanggal_mulai->toDateString(), $tanggalBerakhir);

        $lama = [
            'durasi' => $skorsing->durasi,
            'satuan' => $skorsing->satuan,
            'tanggal_mulai' => $skorsing->tanggal_mulai->toDateString(),
            'tanggal_berakhir' => $skorsing->tanggal_berakhir->toDateString(),
            'alasan' => $skorsing->alasan,
        ];
        $baru = [
            'durasi' => $durasi,
            'satuan' => $satuan,
            'tanggal_mulai' => $mulai->toDateString(),
            'tanggal_berakhir' => $berakhir->toDateString(),
            'alasan' => $alasan,
        ];

        $skorsing->update($baru);
        $perubahan = $this->pencatat->bandingkan($lama, $baru);

        if ($perubahan !== []) {
            $skorsing->loadMissing('pengajuan.user');
            $this->pencatat->catat(
                $pelaku,
                'pengajuan_yudisium',
                'skorsing',
                $skorsing->pengajuan,
                "Skorsing {$skorsing->pengajuan->user?->nama} diubah, berakhir {$skorsing->tanggalBerakhirTeks()}",
                $alasan,
                $perubahan,
            );
        }

        return $skorsing;
    }

    /**
     * Cabut skorsing: masa skorsing berakhir hari ini. Mahasiswa tetap mendaftar ulang di
     * periode berikutnya, sama seperti skorsing yang selesai dengan sendirinya.
     */
    public function cabut(User $pelaku, Skorsing $skorsing): Skorsing
    {
        $this->pastikanMasihBerjalan($skorsing);

        $berakhirLama = $skorsing->tanggal_berakhir->toDateString();
        $skorsing->update(['tanggal_berakhir' => today()]);
        $skorsing->loadMissing('pengajuan.user');

        $this->pencatat->catat(
            $pelaku,
            'pengajuan_yudisium',
            'skorsing',
            $skorsing->pengajuan,
            "Skorsing {$skorsing->pengajuan->user?->nama} dicabut",
            null,
            ['tanggal_berakhir' => ['lama' => $berakhirLama, 'baru' => today()->toDateString()]],
        );

        $this->notifikasi->kirim(
            $skorsing->pengajuan->user,
            NotificationLog::JENIS_SKORSING,
            'Skorsing kamu dicabut',
            'Skorsing kamu sudah dicabut. Kamu bisa mendaftar ulang yudisium dari awal di periode berikutnya.',
            $skorsing->pengajuan,
        );

        return $skorsing;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function rentangTanggal(int $durasi, string $satuan, ?string $tanggalMulai, ?string $tanggalBerakhir): array
    {
        $mulai = $tanggalMulai !== null ? CarbonImmutable::parse($tanggalMulai)->startOfDay() : CarbonImmutable::today();
        $berakhir = $tanggalBerakhir !== null
            ? CarbonImmutable::parse($tanggalBerakhir)->startOfDay()
            : Skorsing::hitungTanggalBerakhir($mulai, $durasi, $satuan);

        if ($berakhir->lte($mulai)) {
            throw new AksiDitolakException('Tanggal berakhir skorsing harus setelah tanggal mulai.', 422);
        }

        return [$mulai, $berakhir];
    }

    private function pastikanMasihBerjalan(Skorsing $skorsing): void
    {
        if ($skorsing->sudahBerakhir()) {
            throw new AksiDitolakException('Masa skorsing ini sudah berakhir.');
        }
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
