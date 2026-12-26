<?php

namespace App\Http\Controllers\StafAkademik;

use App\Http\Controllers\Controller;
use App\Http\Requests\StafAkademik\KembalikanPengajuanRequest;
use App\Http\Requests\StafAkademik\UbahDataPengajuanRequest;
use App\Http\Requests\StoreDataPenilaianRequest;
use App\Http\Resources\DataPenilaianResource;
use App\Models\BeritaAcara;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\PengajuanYudisium;
use App\Services\KonfirmasiBeritaAcaraService;
use App\Services\PencatatRiwayat;
use App\Services\VerifikasiPengajuanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StafAkademikPengajuanController extends Controller
{
    public const SUDAH_DIGANTI = 'Mahasiswa ini sudah mendaftar ulang; pengajuan lama hanya riwayat.';

    public function __construct(
        private PencatatRiwayat $pencatat,
        private VerifikasiPengajuanService $verifikasi,
        private KonfirmasiBeritaAcaraService $konfirmasiBeritaAcara,
    ) {}

    /**
     * Antrean pengajuan dengan filter prodi, status, tanggal, dan pencarian nama/NIM (STF-03).
     */
    public function index(Request $request): JsonResponse
    {
        $query = PengajuanYudisium::with(['user.programStudi', 'yudisiumEvent', 'dataBeritaAcara'])
            ->latest('submitted_at')
            ->latest('id');

        if ($request->filled('q')) {
            $keyword = $request->string('q');
            $query->whereHas('user', fn ($user) => $user->where(function ($search) use ($keyword) {
                $search->where('nama', 'like', "%{$keyword}%")
                    ->orWhere('nomor_induk', 'like', "%{$keyword}%");
            }));
        }

        // Filter status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter program_studi_id dari users.program_studi_id mahasiswa
        if ($request->filled('program_studi_id')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('program_studi_id', $request->program_studi_id);
            });
        }

        // Filter tanggal pengajuan (submitted_at)
        if ($request->filled('tanggal_dari')) {
            $query->whereDate('submitted_at', '>=', $request->tanggal_dari);
        }

        if ($request->filled('tanggal_sampai')) {
            $query->whereDate('submitted_at', '<=', $request->tanggal_sampai);
        }

        $pengajuan = $query->with('beritaAcara')->paginate($this->perPage($request));
        $this->lampirkanBeritaAcara($pengajuan->getCollection());

        return response()->json([
            'status' => 'success',
            'data' => $pengajuan,
        ]);
    }

    /**
     * Detail pengajuan mahasiswa.
     */
    public function show(PengajuanYudisium $pengajuan): JsonResponse
    {
        $pengajuan->load([
            'user.programStudi',
            'yudisiumEvent',
            'fieldValues.formField',
            'dataBeritaAcara',
            'notificationLogs' => fn ($query) => $query->latest('id'),
        ]);

        // Verifikasi di FE membaca atribut penilaian dari penilaian, bukan data_berita_acara
        $pengajuan->setAttribute('penilaian', $pengajuan->dataBeritaAcara);

        return response()->json([
            'status' => 'success',
            'data' => $pengajuan,
        ]);
    }

    /**
     * Kembalikan pengajuan ke mahasiswa dengan catatan (STF-05).
     */
    public function kembalikan(KembalikanPengajuanRequest $request, PengajuanYudisium $pengajuan): JsonResponse
    {
        $pengajuan = $this->verifikasi->kembalikan($request->user(), $pengajuan->load('user'), $request->validated('catatan'));

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan dikembalikan ke mahasiswa untuk diperbaiki',
            'data' => $pengajuan,
        ]);
    }

    /**
     * Edit langsung identitas dan/atau file pengganti oleh staf (STF-06).
     */
    public function ubahData(UbahDataPengajuanRequest $request, PengajuanYudisium $pengajuan): JsonResponse
    {
        $pengajuan = $this->verifikasi->ubahData($request->user(), $pengajuan, $request->validated('field_values'));

        return response()->json([
            'status' => 'success',
            'message' => 'Data pengajuan berhasil diperbarui',
            'data' => $pengajuan,
        ]);
    }

    /**
     * Input/update data penilaian (upsert). Mahasiswa mengecek datanya sekali di draft BA (T-13);
     * alur rekap email lama sudah dihapus.
     */
    public function storePenilaian(
        StoreDataPenilaianRequest $request,
        PengajuanYudisium $pengajuan
    ): JsonResponse {
        // Validasi status
        $allowedStatuses = ['submitted', 'checking_akademik', 'verified_akademik'];

        // Data mahasiswa di BA dikunci selama approval dan setelah terbit (STF-12, K-37)
        $beritaAcara = $pengajuan->beritaAcaraTerakhir();

        if ($beritaAcara && ! in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Berita acara mahasiswa ini sedang diproses atau sudah terbit, data penilaian tidak dapat diubah.',
            ], 409);
        }

        // Data yang sudah dikonfirmasi mahasiswa terkunci, kecuali BA sedang ditolak pejabat (usulan T-30)
        if ($beritaAcara?->pivot->status_konfirmasi === BeritaAcara::KONFIRMASI_DIKONFIRMASI
            && $beritaAcara->status !== BeritaAcara::STATUS_DITOLAK) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data sudah dikonfirmasi mahasiswa dan terkunci. Data hanya bisa diubah saat berita acara dikembalikan pejabat.',
            ], 409);
        }

        // Atribut lengkap (predikat, kegiatan, dll.) diisi saat mahasiswa sudah di draft BA (STF-12)
        $diDraftBeritaAcara = $beritaAcara !== null;

        if (! in_array($pengajuan->status, $allowedStatuses) && ! $diDraftBeritaAcara) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan dengan status '.$pengajuan->status.' tidak dapat diubah datanya.',
            ], 409);
        }

        $pengajuan->load(['user.programStudi']);
        $nilaiLama = $pengajuan->dataBeritaAcara?->only(array_keys($request->validated())) ?? [];

        $dataBeritaAcara = DB::transaction(function () use ($request, $pengajuan) {
            // Penilaian pertama memindahkan pengajuan dari submitted ke checking_akademik
            if ($pengajuan->status === 'submitted') {
                $pengajuan->update(['status' => 'checking_akademik']);
            }

            // Upsert data penilaian
            return DataBeritaAcaraMahasiswa::updateOrCreate(
                ['pengajuan_id' => $pengajuan->id],
                $request->validated()
            );
        });

        $perubahanField = $this->pencatat->bandingkan($nilaiLama, $request->validated());
        $jumlahPerubahan = count($perubahanField);

        // Mahasiswa yang datanya diubah harus konfirmasi ulang di draft BA (K-36, usulan T-13)
        if ($jumlahPerubahan > 0) {
            $this->konfirmasiBeritaAcara->resetKonfirmasi($pengajuan);
        }

        $namaMahasiswa = $pengajuan->user->nama ?? 'Unknown';
        $namaProdi = $pengajuan->user->programStudi?->label() ?? 'Unknown';
        $ringkasan = $jumlahPerubahan > 0
            ? "Memperbarui {$jumlahPerubahan} atribut kelulusan atas nama {$namaMahasiswa} ({$namaProdi})"
            : "Menginput data penilaian atas nama {$namaMahasiswa} ({$namaProdi})";

        $this->pencatat->catat(
            pelaku: $request->user(),
            modul: 'pengajuan_yudisium',
            jenis: 'perubahan_data',
            objek: $pengajuan,
            ringkasan: $ringkasan,
            perubahanField: $perubahanField
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Data penilaian berhasil disimpan',
            'data' => new DataPenilaianResource($dataBeritaAcara),
        ]);
    }

    /**
     * Tandai benar dan checklist akhir (alur FE). Dari checking_akademik, data ditandai benar
     * (verified_akademik) dan mahasiswa masuk draft BA prodinya tanpa dikirimi draft dulu, karena
     * atribut BA masih dilengkapi staf. Setelah mahasiswa memilih Data Benar, checklist ini menjadi
     * checklist akhir. Tombol tandai benar di FE selalu tampil, jadi status lain cukup dibalas sukses.
     */
    public function checklist(Request $request, PengajuanYudisium $pengajuan): JsonResponse
    {
        if ($pengajuan->sudahDigantiPendaftaranBaru()) {
            return response()->json([
                'status' => 'error',
                'message' => self::SUDAH_DIGANTI,
            ], 409);
        }

        $sudahDiverifikasi = [
            PengajuanYudisium::STATUS_TERVERIFIKASI,
            PengajuanYudisium::STATUS_MENUNGGU_KONFIRMASI,
            PengajuanYudisium::STATUS_REVISI_MAHASISWA,
            PengajuanYudisium::STATUS_FINAL_CHECKED,
        ];

        if (in_array($pengajuan->status, $sudahDiverifikasi, true)) {
            return response()->json([
                'status' => 'success',
                'message' => 'Data pengajuan ini sudah diverifikasi.',
                'data' => [
                    ...$pengajuan->load(['user', 'yudisiumEvent', 'checkedBy'])->toArray(),
                    'berita_acara_id' => $pengajuan->beritaAcaraTerakhir()?->id,
                ],
            ]);
        }

        if ($pengajuan->status === PengajuanYudisium::STATUS_DIKONFIRMASI_MAHASISWA) {
            $pengajuan->update([
                'status' => PengajuanYudisium::STATUS_FINAL_CHECKED,
                'checked_akademik_by' => $request->user()->id,
            ]);
            $beritaAcara = $pengajuan->beritaAcaraTerakhir();
        } else {
            if ($pengajuan->status !== PengajuanYudisium::STATUS_CHECKING_AKADEMIK || ! $pengajuan->dataBeritaAcara) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Hanya pengajuan yang data penilaiannya sudah diisi atau sudah dikonfirmasi mahasiswa yang dapat di-checklist.',
                ], 409);
            }

            if ($pengajuan->dataBeritaAcara->status_bebas_pelanggaran === false) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Mahasiswa belum bebas pelanggaran (misalnya sedang skorsing), pengajuan tidak dapat di-checklist.',
                ], 409);
            }

            $beritaAcara = DB::transaction(function () use ($pengajuan, $request) {
                $pengajuan->update([
                    'status' => PengajuanYudisium::STATUS_TERVERIFIKASI,
                    'checked_akademik_by' => $request->user()->id,
                ]);

                return $this->verifikasi->masukkanKeBeritaAcara($pengajuan);
            });
        }

        $pengajuan->load(['user.programStudi']);

        $namaMahasiswa = $pengajuan->user->nama ?? 'Unknown';
        $namaProdi = $pengajuan->user->programStudi?->label() ?? 'Unknown';

        $this->pencatat->catat(
            pelaku: $request->user(),
            modul: 'pengajuan_yudisium',
            jenis: 'pengesahan',
            objek: $pengajuan,
            ringkasan: "Checklist akhir pengajuan mahasiswa {$namaMahasiswa} ({$namaProdi})"
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan berhasil di-checklist dan dirouting ke Kaprodi',
            'data' => [
                ...$pengajuan->fresh(['user', 'yudisiumEvent', 'checkedBy'])->toArray(),
                'berita_acara_id' => $beritaAcara?->id,
            ],
        ]);
    }

    /**
     * FE membutuhkan ID BA per baris untuk kirim draft dan mengajukan BA. Pengajuan yang belum
     * masuk BA diberi BA draft prodi dan periodenya, supaya draft bisa dikirim per mahasiswa.
     *
     * @param  Collection<int, PengajuanYudisium>  $pengajuan
     */
    private function lampirkanBeritaAcara(Collection $pengajuan): void
    {
        $draftPerProdi = BeritaAcara::query()
            ->whereIn('yudisium_event_id', $pengajuan->pluck('yudisium_event_id')->unique())
            ->whereIn('status', BeritaAcara::STATUS_BISA_DIUBAH)
            ->get()
            ->keyBy(fn (BeritaAcara $beritaAcara) => "{$beritaAcara->yudisium_event_id}-{$beritaAcara->program_studi_id}");

        $pengajuan->each(function (PengajuanYudisium $item) use ($draftPerProdi) {
            $beritaAcara = $item->beritaAcara->sortByDesc('id')->first()
                ?? $draftPerProdi->get("{$item->yudisium_event_id}-{$item->user?->program_studi_id}");

            $item->setAttribute('berita_acara_id', $beritaAcara?->id);
            $item->setAttribute('berita_acara_status', $beritaAcara?->status);
            // Kolom Predikat Kelulusan di tabel FE membaca penilaian.predikat_kelulusan (predikat yang diisi staf)
            $item->setAttribute('penilaian', ['predikat_kelulusan' => $item->dataBeritaAcara?->predikat]);

            // Banner BA dikembalikan di FE membaca catatan_revisi_internal per pengajuan
            if ($beritaAcara?->status === BeritaAcara::STATUS_DITOLAK && blank($item->catatan_revisi_internal)) {
                $item->setAttribute('catatan_revisi_internal', $beritaAcara->catatan_revisi_internal);
            }
            $item->unsetRelation('beritaAcara');
        });
    }
}
