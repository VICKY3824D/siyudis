<?php

namespace App\Http\Controllers\StafAkademik;

use App\Http\Controllers\Controller;
use App\Http\Requests\StafAkademik\KembalikanPengajuanRequest;
use App\Http\Requests\StafAkademik\UbahDataPengajuanRequest;
use App\Http\Requests\StoreDataPenilaianRequest;
use App\Http\Resources\DataPenilaianResource;
use App\Models\BeritaAcara;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Services\KonfirmasiBeritaAcaraService;
use App\Services\PencatatRiwayat;
use App\Services\PengirimNotifikasi;
use App\Services\VerifikasiPengajuanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StafAkademikPengajuanController extends Controller
{
    public function __construct(
        private PencatatRiwayat $pencatat,
        private VerifikasiPengajuanService $verifikasi,
        private KonfirmasiBeritaAcaraService $konfirmasiBeritaAcara,
        private PengirimNotifikasi $notifikasi,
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

        $pengajuan = $query->paginate($request->integer('limit', 15));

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
     * Input/update 9 data penilaian (upsert).
     *
     * Pengajuan yang sudah dikonfirmasi mahasiswa hanya bisa diubah jika tertahan
     * karena belum bebas pelanggaran. Statusnya kembali ke checking_akademik agar
     * mahasiswa mengonfirmasi ulang data yang baru.
     */
    public function storePenilaian(
        StoreDataPenilaianRequest $request,
        PengajuanYudisium $pengajuan
    ): JsonResponse {
        // Validasi status
        $allowedStatuses = ['submitted', 'checking_akademik', 'student_revision_requested'];
        $tertahanPelanggaran = $pengajuan->status === 'confirmed_by_student'
            && $pengajuan->dataBeritaAcara?->status_bebas_pelanggaran === false;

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

        if (! in_array($pengajuan->status, $allowedStatuses) && ! $tertahanPelanggaran && ! $diDraftBeritaAcara) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan dengan status '.$pengajuan->status.' tidak dapat diubah datanya.',
            ], 409);
        }

        $pengajuan->load(['user.programStudi']);
        $dataLama = $pengajuan->dataBeritaAcara;
        $nilaiLama = $dataLama ? $dataLama->only(array_keys($request->validated())) : [];

        $dataBeritaAcara = DB::transaction(function () use ($request, $pengajuan, $tertahanPelanggaran) {
            // Update status jika dari submitted / tertahan pelanggaran -> checking_akademik
            if ($pengajuan->status === 'submitted' || $tertahanPelanggaran) {
                $pengajuan->update(['status' => 'checking_akademik']);
            }

            // Upsert data penilaian
            return DataBeritaAcaraMahasiswa::updateOrCreate(
                ['pengajuan_id' => $pengajuan->id],
                $request->validated()
            );
        });

        $nilaiBaru = $request->validated();
        $perubahanField = [];
        $jumlahPerubahan = 0;

        foreach ($nilaiBaru as $field => $baru) {
            $lama = $nilaiLama[$field] ?? null;
            if ($lama != $baru) {
                $perubahanField[$field] = [
                    'lama' => is_array($lama) ? json_encode($lama) : $lama,
                    'baru' => is_array($baru) ? json_encode($baru) : $baru,
                ];
                $jumlahPerubahan++;
            }
        }

        // Mahasiswa yang datanya diubah harus konfirmasi ulang di draft BA (K-36, usulan T-13)
        if ($jumlahPerubahan > 0) {
            $this->konfirmasiBeritaAcara->resetKonfirmasi($pengajuan);
        }

        $namaMahasiswa = $pengajuan->user->nama ?? 'Unknown';
        $namaProdi = $pengajuan->user->programStudi->kode ?? 'Unknown';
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
     * Kirim email konfirmasi ke mahasiswa.
     */
    public function kirimKonfirmasi(Request $request, PengajuanYudisium $pengajuan): JsonResponse
    {
        // Validasi sudah ada data penilaian
        if (! $pengajuan->dataBeritaAcara) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data penilaian belum diinput, tidak dapat mengirim konfirmasi.',
            ], 422);
        }

        // Validasi status
        $allowedStatuses = ['checking_akademik', 'student_revision_requested', 'waiting_student_confirmation'];
        if (! in_array($pengajuan->status, $allowedStatuses)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan dengan status '.$pengajuan->status.' tidak dapat dikirim konfirmasi.',
            ], 409);
        }

        $pengajuan->load(['user.programStudi', 'yudisiumEvent', 'dataBeritaAcara']);

        // Email dikirim lewat antrean; status langsung berubah dan kegagalan kirim terlihat di log notifikasi (GLB-08)
        DB::transaction(function () use ($pengajuan) {
            $pengajuan->update(['status' => 'waiting_student_confirmation']);

            $this->notifikasi->kirim(
                $pengajuan->user,
                NotificationLog::JENIS_REKAP_KONFIRMASI,
                'Konfirmasi Data Yudisium',
                'Rekap data penilaian yudisium kamu siap dikonfirmasi.',
                $pengajuan,
            );
        });

        $namaMahasiswa = $pengajuan->user->nama ?? 'Unknown';
        $namaProdi = $pengajuan->user->programStudi->kode ?? 'Unknown';

        $this->pencatat->catat(
            pelaku: $request->user(),
            modul: 'pengajuan_yudisium',
            jenis: 'perubahan_data',
            objek: $pengajuan,
            ringkasan: "Mengirim konfirmasi data ke mahasiswa {$namaMahasiswa} ({$namaProdi})"
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Email konfirmasi dimasukkan ke antrean pengiriman ke '.$pengajuan->user->email,
        ]);
    }

    /**
     * Checklist akhir & routing ke Kaprodi.
     */
    public function checklist(Request $request, PengajuanYudisium $pengajuan): JsonResponse
    {
        // Validasi status
        if ($pengajuan->status !== 'confirmed_by_student') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya pengajuan dengan status confirmed_by_student yang dapat di-checklist.',
            ], 409);
        }

        if ($pengajuan->dataBeritaAcara?->status_bebas_pelanggaran === false) {
            return response()->json([
                'status' => 'error',
                'message' => 'Mahasiswa belum bebas pelanggaran (misalnya sedang skorsing), pengajuan tidak dapat di-checklist.',
            ], 409);
        }

        $pengajuan->load(['user.programStudi']);

        $beritaAcara = DB::transaction(function () use ($pengajuan, $request) {
            $pengajuan->update([
                'status' => 'final_checked_akademik',
                'checked_akademik_by' => $request->user()->id,
            ]);

            return $this->verifikasi->masukkanKeBeritaAcara($pengajuan);
        });

        $namaMahasiswa = $pengajuan->user->nama ?? 'Unknown';
        $namaProdi = $pengajuan->user->programStudi->kode ?? 'Unknown';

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
}
