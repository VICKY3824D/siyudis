<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatatanRevisiBeritaAcaraRequest;
use App\Http\Requests\KonfirmasiMahasiswaRequest;
use App\Http\Resources\DataPenilaianResource;
use App\Http\Resources\MahasiswaBeritaAcaraResource;
use App\Models\PengajuanYudisium;
use App\Services\KonfirmasiBeritaAcaraService;
use App\Services\PencatatRiwayat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PengajuanKonfirmasiController extends Controller
{
    public function __construct(
        private PencatatRiwayat $pencatat,
        private KonfirmasiBeritaAcaraService $konfirmasiBeritaAcara,
    ) {}

    /**
     * GET data penilaian milik mahasiswa yang login.
     */
    public function rekap(Request $request): JsonResponse
    {
        $pengajuan = PengajuanYudisium::with('dataBeritaAcara')
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $pengajuan || ! $pengajuan->dataBeritaAcara) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data penilaian belum tersedia.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => new DataPenilaianResource($pengajuan->dataBeritaAcara),
        ]);
    }

    /**
     * Draft BA prodi mahasiswa (read-only), berisi semua mahasiswa di BA itu (MHS-07, K-46).
     * Setelah terbit, terbit_at terisi dan BA resmi bisa diunduh lewat export (MHS-10).
     * Mengembalikan data null kalau mahasiswa belum masuk BA mana pun.
     */
    public function beritaAcara(Request $request): JsonResponse
    {
        $pengajuan = PengajuanYudisium::where('user_id', $request->user()->id)->latest('id')->first();
        $beritaAcara = $pengajuan?->beritaAcaraTerakhir();

        if (! $beritaAcara) {
            return response()->json([
                'status' => 'success',
                'message' => 'Draft berita acara belum tersedia.',
                'data' => null,
            ]);
        }

        $beritaAcara->load(['programStudi', 'yudisiumEvent', 'pengajuan.user', 'pengajuan.dataBeritaAcara']);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $beritaAcara->id,
                'status' => $beritaAcara->status,
                'periode' => $beritaAcara->periode,
                'program_studi' => $beritaAcara->programStudi?->only(['id', 'nama_prodi']),
                'yudisium_event' => $beritaAcara->yudisiumEvent?->only(['id', 'nama_event', 'periode']),
                'pengajuan_id' => $pengajuan->id,
                'draft_dikirim_at' => $beritaAcara->draft_dikirim_at,
                'terbit_at' => $beritaAcara->terbit_at,
                'bisa_diunduh' => $beritaAcara->isTerbit(),
                'status_konfirmasi' => $beritaAcara->pengajuan->firstWhere('id', $pengajuan->id)?->pivot->status_konfirmasi,
                'mahasiswa' => MahasiswaBeritaAcaraResource::collection($beritaAcara->pengajuan),
            ],
        ]);
    }

    /**
     * Konfirmasi data mahasiswa di dalam draft BA yang sudah dikirim staf (MHS-09, usulan T-13).
     */
    public function konfirmasiBeritaAcara(Request $request): JsonResponse
    {
        $pengajuan = PengajuanYudisium::where('user_id', $request->user()->id)->latest('id')->firstOrFail();

        $this->konfirmasiBeritaAcara->konfirmasi($request->user(), $pengajuan);

        return response()->json([
            'status' => 'success',
            'message' => 'Data kamu di berita acara berhasil dikonfirmasi.',
        ]);
    }

    /**
     * Catatan revisi draft BA oleh mahasiswa, diteruskan ke staf (MHS-08, K-07, usulan T-13).
     */
    public function catatanRevisiBeritaAcara(CatatanRevisiBeritaAcaraRequest $request): JsonResponse
    {
        $pengajuan = PengajuanYudisium::where('user_id', $request->user()->id)->latest('id')->firstOrFail();

        $this->konfirmasiBeritaAcara->kirimCatatanRevisi($request->user(), $pengajuan, $request->validated('catatan'));

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan revisi terkirim ke staf akademik.',
        ]);
    }

    /**
     * Konfirmasi data oleh mahasiswa (benar/salah).
     */
    public function konfirmasi(KonfirmasiMahasiswaRequest $request): JsonResponse
    {
        $pengajuan = PengajuanYudisium::where('user_id', $request->user()->id)->first();

        if (! $pengajuan) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan tidak ditemukan.',
            ], 404);
        }

        // Validasi status
        if ($pengajuan->status !== 'waiting_student_confirmation') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya pengajuan dengan status waiting_student_confirmation yang dapat dikonfirmasi.',
            ], 409);
        }

        $pengajuan->load(['user.programStudi']);
        $namaMahasiswa = $pengajuan->user->nama ?? 'Unknown';
        $namaProdi = $pengajuan->user->programStudi->kode ?? 'Unknown';

        if ($request->konfirmasi === 'benar') {
            $pengajuan->update(['status' => 'confirmed_by_student']);

            $this->pencatat->catat(
                pelaku: $request->user(),
                modul: 'pengajuan_yudisium',
                jenis: 'perubahan_data',
                objek: $pengajuan,
                ringkasan: "Mahasiswa {$namaMahasiswa} ({$namaProdi}) mengkonfirmasi data benar"
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Data berhasil dikonfirmasi sebagai benar.',
                'data' => $pengajuan->fresh(['user', 'yudisiumEvent']),
            ]);
        }

        // konfirmasi === 'salah'
        $pengajuan->update([
            'status' => 'student_revision_requested',
            'catatan_koreksi_mahasiswa' => $request->catatan,
        ]);

        $this->pencatat->catat(
            pelaku: $request->user(),
            modul: 'pengajuan_yudisium',
            jenis: 'pengajuan_revisi',
            objek: $pengajuan,
            ringkasan: "Mahasiswa {$namaMahasiswa} ({$namaProdi}) melaporkan data salah",
            catatan: $request->catatan
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Data ditandai salah, staf akademik akan melakukan koreksi.',
            'data' => $pengajuan->fresh(['user', 'yudisiumEvent']),
        ]);
    }
}
