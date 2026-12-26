<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatatanRevisiBeritaAcaraRequest;
use App\Http\Resources\MahasiswaBeritaAcaraResource;
use App\Models\PengajuanYudisium;
use App\Services\KonfirmasiBeritaAcaraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PengajuanKonfirmasiController extends Controller
{
    public function __construct(private KonfirmasiBeritaAcaraService $konfirmasiBeritaAcara) {}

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
                // Mahasiswa hanya melihat barisnya sendiri di draft konfirmasi (alur FE)
                'mahasiswa' => MahasiswaBeritaAcaraResource::collection($beritaAcara->pengajuan->where('id', $pengajuan->id)->values()),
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
}
