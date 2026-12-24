<?php

namespace App\Http\Controllers\StafAkademik;

use App\Http\Controllers\Controller;
use App\Models\BeritaAcara;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\YudisiumEvent;
use App\Services\KonfirmasiBeritaAcaraService;
use Illuminate\Http\JsonResponse;

class StafDashboardController extends Controller
{
    /**
     * Kelompok status untuk card per prodi (keputusan Mirna, setelah alur rekap lama dihapus).
     *
     * @var array<string, list<string>>
     */
    public const KELOMPOK_STATUS = [
        'verif' => ['submitted', 'checking_akademik', 'verified_akademik'],
        'tunggu' => ['dikembalikan', 'waiting_student_confirmation', 'student_revision_requested'],
        'final' => ['confirmed_by_student', 'final_checked_akademik'],
    ];

    public function __construct(private KonfirmasiBeritaAcaraService $konfirmasi) {}

    /**
     * Dashboard staf untuk periode aktif; periode null sebagai empty state (STF-01).
     */
    public function __invoke(): JsonResponse
    {
        $periode = YudisiumEvent::where('is_active', true)->latest('id')->first();

        if (! $periode) {
            return response()->json([
                'status' => 'success',
                'data' => ['periode' => null],
            ]);
        }

        $draftBeritaAcara = BeritaAcara::query()
            ->with(['pengajuan.user', 'pengajuan.dataBeritaAcara'])
            ->where('yudisium_event_id', $periode->id)
            ->whereIn('status', BeritaAcara::STATUS_BISA_DIUBAH)
            ->get();

        $mahasiswaDraft = $draftBeritaAcara->flatMap->pengajuan;

        return response()->json([
            'status' => 'success',
            'data' => [
                'periode' => $periode->only(['id', 'nama_event', 'periode', 'tgl_buka', 'tgl_tutup']),
                'jumlah_pengajuan' => PengajuanYudisium::where('yudisium_event_id', $periode->id)->count(),
                'draft_berita_acara' => [
                    'jumlah' => $draftBeritaAcara->count(),
                    'mahasiswa_total' => $mahasiswaDraft->count(),
                    'mahasiswa_atribut_lengkap' => $mahasiswaDraft->filter(fn ($pengajuan) => $pengajuan->dataBeritaAcara?->isLengkap())->count(),
                ],
                'berita_acara_siap_diajukan' => $draftBeritaAcara->filter(fn (BeritaAcara $beritaAcara) => $this->konfirmasi->siapDiajukan($beritaAcara))->count(),
                'per_prodi' => $this->rekapPerProdi($periode),
            ],
        ]);
    }

    /**
     * Jumlah pengajuan per prodi per kelompok status, satu query groupBy.
     *
     * @return list<array{program_studi_id: int, nama_prodi: string, verif: int, tunggu: int, final: int}>
     */
    private function rekapPerProdi(YudisiumEvent $periode): array
    {
        $jumlah = PengajuanYudisium::query()
            ->join('users', 'users.id', '=', 'pengajuan_yudisium.user_id')
            ->where('pengajuan_yudisium.yudisium_event_id', $periode->id)
            ->groupBy('users.program_studi_id', 'pengajuan_yudisium.status')
            ->selectRaw('users.program_studi_id, pengajuan_yudisium.status, count(*) as jumlah')
            ->get();

        return ProgramStudi::orderBy('id')->get(['id', 'nama_prodi'])
            ->map(function (ProgramStudi $prodi) use ($jumlah) {
                $baris = ['program_studi_id' => $prodi->id, 'nama_prodi' => $prodi->nama_prodi];

                foreach (self::KELOMPOK_STATUS as $kelompok => $statuses) {
                    $baris[$kelompok] = (int) $jumlah
                        ->where('program_studi_id', $prodi->id)
                        ->whereIn('status', $statuses)
                        ->sum('jumlah');
                }

                return $baris;
            })
            ->all();
    }
}
