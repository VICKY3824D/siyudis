<?php

namespace App\Http\Controllers;

use App\Models\PengajuanYudisium;
use App\Models\YudisiumEvent;
use App\Services\TrackerPengajuanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MahasiswaDashboardController extends Controller
{
    public function __construct(private TrackerPengajuanService $tracker) {}

    /**
     * Dashboard mahasiswa: periode aktif, status pengajuan dan BA, tracker 7 tahap, flag aksi (MHS-01).
     * bisa_mengajukan menjadi dasar tombol "Ajukan Sekarang".
     */
    public function __invoke(Request $request): JsonResponse
    {
        $periode = YudisiumEvent::where('is_active', true)->latest('id')->first();
        $pengajuan = PengajuanYudisium::where('user_id', $request->user()->id)->latest('id')->first();
        $beritaAcara = $pengajuan?->beritaAcaraTerakhir();

        $bisaMengajukan = $periode !== null
            && $periode->isSedangBerlangsung()
            && ($pengajuan === null || $pengajuan->bolehDaftarUlangDi($periode));
        $skorsing = $pengajuan?->status === PengajuanYudisium::STATUS_SKORSING ? $pengajuan->skorsingTerakhir : null;

        return response()->json([
            'status' => 'success',
            'data' => [
                'periode_aktif' => $periode ? [
                    ...$periode->only(['id', 'nama_event', 'periode', 'tgl_buka', 'tgl_tutup']),
                    'sedang_buka' => $periode->isSedangBerlangsung(),
                ] : null,
                'pengajuan' => $pengajuan?->only(['id', 'status', 'submitted_at', 'catatan_pengembalian']),
                'berita_acara' => $beritaAcara?->only(['id', 'status', 'terbit_at']),
                'bisa_mengajukan' => $bisaMengajukan,
                'skorsing' => $skorsing ? [
                    'tanggal_berakhir' => $skorsing->tanggal_berakhir->toDateString(),
                    'alasan' => $skorsing->alasan,
                    'sudah_berakhir' => $skorsing->sudahBerakhir(),
                ] : null,
                'tracker' => $pengajuan ? $this->tracker->untuk($pengajuan) : null,
            ],
        ]);
    }
}
