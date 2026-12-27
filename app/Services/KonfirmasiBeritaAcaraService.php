<?php

namespace App\Services;

use App\Exceptions\AksiDitolakException;
use App\Models\BeritaAcara;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

        $beritaAcara->pengajuan()->with('user')->whereIn('pengajuan_yudisium.id', $belumDikonfirmasi)->get()
            ->each(fn (PengajuanYudisium $pengajuan) => $this->tungguKonfirmasi($beritaAcara, $pengajuan));

        $this->pencatat->catat(
            $staf,
            'berita_acara',
            'perubahan_data',
            $beritaAcara,
            'Draft berita acara dikirim ke '.$beritaAcara->pengajuan()->count().' mahasiswa untuk dikonfirmasi',
        );

        return $beritaAcara;
    }

    /**
     * Kirim draft ke satu mahasiswa (alur FE): pengajuan yang datanya sudah diisi masuk ke BA
     * prodinya, lalu menunggu konfirmasi. Dipakai juga oleh tandai benar dan kirim ulang
     * setelah mahasiswa mengirim catatan revisi.
     */
    public function kirimDraftMahasiswa(User $staf, BeritaAcara $beritaAcara, PengajuanYudisium $pengajuan): BeritaAcara
    {
        $this->pastikanBisaDiubah($beritaAcara);
        $pengajuan->loadMissing(['user', 'dataBeritaAcara']);

        if ($pengajuan->yudisium_event_id !== $beritaAcara->yudisium_event_id
            || $pengajuan->user?->program_studi_id !== $beritaAcara->program_studi_id) {
            throw new AksiDitolakException('Mahasiswa ini bukan bagian dari berita acara prodi dan periode tersebut.', 422);
        }

        if ($pengajuan->sudahDigantiPendaftaranBaru()) {
            throw new AksiDitolakException('Mahasiswa ini sudah mendaftar ulang; pengajuan lama hanya riwayat.');
        }

        $bisaDikirim = [
            PengajuanYudisium::STATUS_CHECKING_AKADEMIK,
            PengajuanYudisium::STATUS_TERVERIFIKASI,
            PengajuanYudisium::STATUS_MENUNGGU_KONFIRMASI,
            PengajuanYudisium::STATUS_REVISI_MAHASISWA,
        ];

        if (! in_array($pengajuan->status, $bisaDikirim, true)) {
            throw new AksiDitolakException("Draft tidak dapat dikirim untuk pengajuan berstatus {$pengajuan->status}.");
        }

        // Konfirmasi mahasiswa mengunci data, jadi atribut BA harus lengkap sebelum draft dikirim
        if (! $pengajuan->dataBeritaAcara?->isLengkap()) {
            throw new AksiDitolakException('Lengkapi atribut berita acara mahasiswa ini terlebih dahulu.', 422);
        }

        if ($pengajuan->dataBeritaAcara->status_bebas_pelanggaran === false) {
            throw new AksiDitolakException('Mahasiswa belum bebas pelanggaran, draft tidak dapat dikirim.');
        }

        $beritaAcara->pengajuan()->syncWithoutDetaching([$pengajuan->id]);
        $this->tungguKonfirmasi($beritaAcara, $pengajuan);

        $this->pencatat->catat(
            $staf,
            'berita_acara',
            'perubahan_data',
            $beritaAcara,
            "Draft berita acara dikirim ke {$pengajuan->user?->nama} untuk dikonfirmasi",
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

        DB::transaction(function () use ($beritaAcara, $pengajuan) {
            $beritaAcara->pengajuan()->updateExistingPivot($pengajuan->id, [
                'status_konfirmasi' => BeritaAcara::KONFIRMASI_DIKONFIRMASI,
                'dikonfirmasi_at' => now(),
            ]);
            $pengajuan->update(['status' => PengajuanYudisium::STATUS_DIKONFIRMASI_MAHASISWA]);
        });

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

        DB::transaction(function () use ($beritaAcara, $pengajuan, $catatan) {
            $beritaAcara->pengajuan()->updateExistingPivot($pengajuan->id, [
                'status_konfirmasi' => BeritaAcara::KONFIRMASI_PERLU_REVISI,
                'catatan_revisi' => $catatan,
                'catatan_revisi_at' => now(),
            ]);
            $pengajuan->update(['status' => PengajuanYudisium::STATUS_REVISI_MAHASISWA]);
        });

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

        $perluKonfirmasiUlang = [
            PengajuanYudisium::STATUS_DIKONFIRMASI_MAHASISWA,
            PengajuanYudisium::STATUS_REVISI_MAHASISWA,
            PengajuanYudisium::STATUS_FINAL_CHECKED,
        ];

        if (in_array($pengajuan->status, $perluKonfirmasiUlang, true)) {
            $pengajuan->update(['status' => PengajuanYudisium::STATUS_MENUNGGU_KONFIRMASI]);
        }
    }

    /**
     * Syarat: draft sudah dikirim, semua atribut lengkap, semua mahasiswa konfirmasi, dan
     * semua pengajuan dari periode yang sama dengan BA. Nomor dan tanggal dokumen boleh
     * disimpan setelah diajukan (alur FE).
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

        $masalah = $this->masalahPengajuan($beritaAcara, $mahasiswa);

        if ($masalah !== []) {
            throw new AksiDitolakException('Berita acara belum bisa dikirim ke Kaprodi.', 422, ['masalah' => $masalah]);
        }

        $tanpaNip = $this->pejabatTanpaNip($beritaAcara);

        if ($tanpaNip !== []) {
            throw new AksiDitolakException(
                'Berita acara belum bisa dikirim ke Kaprodi. NIP belum diisi untuk '.implode(', ', $tanpaNip).'. Hubungi super admin.',
                422,
            );
        }

        $programStudi = $beritaAcara->programStudi;

        // Template dikunci di sini: yang disetujui pejabat sama dengan yang terbit
        $beritaAcara->update([
            'status' => 'diajukan',
            'diajukan_by' => $staf->id,
            'diajukan_at' => now(),
            'template_html' => $programStudi->berita_acara_template ?? BeritaAcaraBuilder::templateBawaan(),
            'template_versi' => $programStudi->berita_acara_template_versi,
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
            && $this->masalahPengajuan($beritaAcara, $mahasiswa) === []
            && $this->pejabatTanpaNip($beritaAcara) === [];
    }

    /**
     * Pejabat aktif yang akan mengesahkan BA ini tetapi NIP-nya belum valid.
     *
     * @return list<string>
     */
    private function pejabatTanpaNip(BeritaAcara $beritaAcara): array
    {
        return User::query()
            ->with('role')
            ->whereIn('kunci_jabatan', ["kaprodi-{$beritaAcara->program_studi_id}", 'manit', 'kadep'])
            ->orderBy('id')
            ->get()
            ->reject(fn (User $pejabat): bool => $pejabat->punyaNip())
            ->map(fn (User $pejabat): string => "{$pejabat->nama} (".ucfirst($pejabat->role->name).')')
            ->values()
            ->all();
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

    /**
     * Tandai mahasiswa menunggu konfirmasi di BA dan di status pengajuannya, lalu kirim email.
     */
    private function tungguKonfirmasi(BeritaAcara $beritaAcara, PengajuanYudisium $pengajuan): void
    {
        $beritaAcara->pengajuan()->updateExistingPivot($pengajuan->id, [
            'status_konfirmasi' => BeritaAcara::KONFIRMASI_MENUNGGU,
            'dikonfirmasi_at' => null,
        ]);
        $pengajuan->update(['status' => PengajuanYudisium::STATUS_MENUNGGU_KONFIRMASI]);
        $beritaAcara->update(['draft_dikirim_at' => now()]);

        $this->notifikasi->kirim(
            $pengajuan->user,
            NotificationLog::JENIS_DRAFT_BA_DIKIRIM,
            'Draft berita acara yudisium siap dikonfirmasi',
            'Draft berita acara yudisium prodi kamu sudah dikirim staf akademik. Periksa data kamu, lalu konfirmasi atau kirim catatan revisi.',
            $pengajuan,
            $beritaAcara,
        );
    }

    private function pastikanBisaDiubah(BeritaAcara $beritaAcara): void
    {
        if (! in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)) {
            throw new AksiDitolakException("Berita acara dengan status {$beritaAcara->status} tidak dapat diubah.");
        }
    }
}
