<?php

namespace App\Services;

use App\Exceptions\AksiDitolakException;
use App\Models\BeritaAcara;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Konfirmasi data mahasiswa di dalam BA (usulan T-13): staf mengirim draft (STF-15),
 * mahasiswa mengonfirmasi (MHS-09) atau mengirim catatan revisi (MHS-08), konfirmasi
 * direset saat staf mengubah datanya (K-36), lalu BA dikirim ke Kaprodi (STF-16).
 */
class KonfirmasiBeritaAcaraService
{
    public function __construct(
        private PencatatRiwayat $pencatat,
        private PengirimNotifikasi $notifikasi,
    ) {}

    /**
     * Mahasiswa yang sudah dikonfirmasi pada pengiriman sebelumnya tidak direset.
     */
    public function kirimDraft(User $staf, BeritaAcara $beritaAcara): BeritaAcara
    {
        $this->pastikanBisaDiubah($beritaAcara);

        $belumDikonfirmasi = $beritaAcara->pengajuan()
            ->where(fn ($query) => $query->whereNull('berita_acara_pengajuan.status_konfirmasi')
                ->orWhere('berita_acara_pengajuan.status_konfirmasi', '!=', BeritaAcara::KONFIRMASI_DIKONFIRMASI))
            ->pluck('pengajuan_yudisium.id');

        if ($beritaAcara->pengajuan()->doesntExist()) {
            throw new AksiDitolakException('Berita acara belum berisi mahasiswa.', 422);
        }

        $beritaAcara->pengajuan()->updateExistingPivot($belumDikonfirmasi->all(), [
            'status_konfirmasi' => BeritaAcara::KONFIRMASI_MENUNGGU,
            'dikonfirmasi_at' => null,
        ]);

        $beritaAcara->update(['draft_dikirim_at' => now()]);

        $beritaAcara->pengajuan()->with('user')->whereIn('pengajuan_yudisium.id', $belumDikonfirmasi)->get()
            ->each(fn (PengajuanYudisium $pengajuan) => $this->notifikasi->kirim(
                $pengajuan->user,
                NotificationLog::JENIS_DRAFT_BA_DIKIRIM,
                'Draft berita acara yudisium siap dikonfirmasi',
                'Draft berita acara yudisium prodi kamu sudah dikirim staf akademik. Periksa data kamu, lalu konfirmasi atau kirim catatan revisi.',
                $pengajuan,
                $beritaAcara,
            ));

        $this->pencatat->catat(
            $staf,
            'berita_acara',
            'perubahan_data',
            $beritaAcara,
            'Draft berita acara dikirim ke '.$beritaAcara->pengajuan()->count().' mahasiswa untuk dikonfirmasi',
        );

        return $beritaAcara;
    }

    public function konfirmasi(User $mahasiswa, PengajuanYudisium $pengajuan): BeritaAcara
    {
        $beritaAcara = $this->beritaAcaraMahasiswa($pengajuan);
        $status = $beritaAcara->pivot->status_konfirmasi;

        if ($status === BeritaAcara::KONFIRMASI_DIKONFIRMASI) {
            throw new AksiDitolakException('Data kamu di berita acara sudah dikonfirmasi.');
        }

        $beritaAcara->pengajuan()->updateExistingPivot($pengajuan->id, [
            'status_konfirmasi' => BeritaAcara::KONFIRMASI_DIKONFIRMASI,
            'dikonfirmasi_at' => now(),
        ]);

        $this->pencatat->catat(
            $mahasiswa,
            'pengajuan_yudisium',
            'perubahan_data',
            $pengajuan,
            "Mahasiswa {$mahasiswa->nama} mengonfirmasi datanya di draft berita acara",
        );

        return $beritaAcara;
    }

    /**
     * Ditolak setelah mahasiswa konfirmasi (K-07).
     */
    public function kirimCatatanRevisi(User $mahasiswa, PengajuanYudisium $pengajuan, string $catatan): BeritaAcara
    {
        $beritaAcara = $this->beritaAcaraMahasiswa($pengajuan);

        if ($beritaAcara->pivot->status_konfirmasi === BeritaAcara::KONFIRMASI_DIKONFIRMASI) {
            throw new AksiDitolakException('Data sudah dikonfirmasi, catatan revisi tidak dapat dikirim.');
        }

        $beritaAcara->pengajuan()->updateExistingPivot($pengajuan->id, [
            'status_konfirmasi' => BeritaAcara::KONFIRMASI_PERLU_REVISI,
            'catatan_revisi' => $catatan,
            'catatan_revisi_at' => now(),
        ]);

        $this->pencatat->catat(
            $mahasiswa,
            'pengajuan_yudisium',
            'pengajuan_revisi',
            $pengajuan,
            "Mahasiswa {$mahasiswa->nama} mengirim catatan revisi draft berita acara",
            $catatan,
        );

        return $beritaAcara;
    }

    /**
     * Data penilaian yang diubah staf setelah draft dikirim harus dikonfirmasi ulang (K-36).
     */
    public function resetKonfirmasi(PengajuanYudisium $pengajuan): void
    {
        $beritaAcara = $pengajuan->beritaAcaraTerakhir();

        if ($beritaAcara?->pivot->status_konfirmasi === null) {
            return;
        }

        $beritaAcara->pengajuan()->updateExistingPivot($pengajuan->id, [
            'status_konfirmasi' => BeritaAcara::KONFIRMASI_MENUNGGU,
            'dikonfirmasi_at' => null,
        ]);
    }

    /**
     * Syarat: draft sudah dikirim, nomor dan tanggal dokumen terisi, semua atribut lengkap,
     * semua mahasiswa konfirmasi, dan semua pengajuan dari periode yang sama dengan BA.
     */
    public function ajukanKeKaprodi(User $staf, BeritaAcara $beritaAcara): BeritaAcara
    {
        $this->pastikanBisaDiubah($beritaAcara);

        $mahasiswa = $beritaAcara->pengajuan()->with(['user', 'dataBeritaAcara'])->get();

        if ($mahasiswa->isEmpty()) {
            throw new AksiDitolakException('Berita acara belum berisi mahasiswa.', 422);
        }

        if ($beritaAcara->draft_dikirim_at === null) {
            throw new AksiDitolakException('Draft berita acara belum dikirim ke mahasiswa.', 422);
        }

        if (blank($beritaAcara->nomor_surat) || $beritaAcara->tanggal_surat === null) {
            throw new AksiDitolakException('Isi dan simpan nomor serta tanggal dokumen berita acara terlebih dahulu.', 422);
        }

        $masalah = $this->masalahPengajuan($beritaAcara, $mahasiswa);

        if ($masalah !== []) {
            throw new AksiDitolakException('Berita acara belum bisa dikirim ke Kaprodi.', 422, ['masalah' => $masalah]);
        }

        $beritaAcara->update([
            'status' => 'diajukan',
            'diajukan_by' => $staf->id,
            'diajukan_at' => now(),
        ]);

        $this->pencatat->catat(
            $staf,
            'berita_acara',
            'pengesahan',
            $beritaAcara,
            "Berita acara dengan {$mahasiswa->count()} mahasiswa dikirim ke Kaprodi",
        );

        return $beritaAcara;
    }

    /**
     * BA siap dikirim ke Kaprodi kalau draft sudah dikirim dan tidak ada masalah pada mahasiswanya.
     * Dipakai juga oleh dashboard staf (STF-01).
     */
    public function siapDiajukan(BeritaAcara $beritaAcara): bool
    {
        $mahasiswa = $beritaAcara->relationLoaded('pengajuan')
            ? $beritaAcara->pengajuan
            : $beritaAcara->pengajuan()->with(['user', 'dataBeritaAcara'])->get();

        return in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)
            && $beritaAcara->draft_dikirim_at !== null
            && $mahasiswa->isNotEmpty()
            && $this->masalahPengajuan($beritaAcara, $mahasiswa) === [];
    }

    /**
     * @param  Collection<int, PengajuanYudisium>  $mahasiswa
     * @return list<string>
     */
    private function masalahPengajuan(BeritaAcara $beritaAcara, Collection $mahasiswa): array
    {
        $masalah = [];

        foreach ($mahasiswa as $pengajuan) {
            $nama = $pengajuan->user?->nama;

            if ($pengajuan->yudisium_event_id !== $beritaAcara->yudisium_event_id) {
                $masalah[] = "{$nama}: pengajuan dari periode lain";
            }

            if (! $pengajuan->dataBeritaAcara?->isLengkap()) {
                $masalah[] = "{$nama}: atribut penilaian belum lengkap";
            }

            if ($pengajuan->pivot->status_konfirmasi !== BeritaAcara::KONFIRMASI_DIKONFIRMASI) {
                $masalah[] = "{$nama}: belum mengonfirmasi data";
            }
        }

        return $masalah;
    }

    private function beritaAcaraMahasiswa(PengajuanYudisium $pengajuan): BeritaAcara
    {
        $beritaAcara = $pengajuan->beritaAcaraTerakhir();

        if (! $beritaAcara || $beritaAcara->pivot->status_konfirmasi === null) {
            throw new AksiDitolakException('Draft berita acara belum dikirim ke kamu.');
        }

        if (! in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)) {
            throw new AksiDitolakException('Berita acara sudah diproses, konfirmasi tidak dapat diubah.');
        }

        return $beritaAcara;
    }

    private function pastikanBisaDiubah(BeritaAcara $beritaAcara): void
    {
        if (! in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)) {
            throw new AksiDitolakException("Berita acara dengan status {$beritaAcara->status} tidak dapat diubah.");
        }
    }
}
