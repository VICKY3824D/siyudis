<?php

namespace App\Http\Controllers;

use App\Exceptions\ApprovalException;
use App\Http\Requests\RejectPengajuanRequest;
use App\Models\BeritaAcara;
use App\Services\BeritaAcaraApprovalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dasar untuk Kaprodi, Manit, dan Kadep. Approval berjenjang Kaprodi, lalu Manit,
 * lalu Kadep (K-10); tiap role hanya memproses BA yang sedang menunggu tahapnya.
 */
abstract class PejabatBeritaAcaraController extends Controller
{
    /** 'kaprodi', 'manit', atau 'kadep', diisi oleh subclass. */
    protected string $role;

    public function __construct(protected BeritaAcaraApprovalService $approval) {}

    /**
     * Default: BA yang menunggu tahap role ini. ?status= untuk melihat BA yang sudah
     * lewat tahap role ini.
     */
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', $this->statusMenunggu());

        if (! in_array($status, $this->statusTerlihat(), true)) {
            $status = $this->statusMenunggu();
        }

        $query = BeritaAcara::with(['programStudi', 'yudisiumEvent'])
            ->withCount('pengajuan')
            ->where('status', $status);

        $this->batasiAkses($request, $query);

        return response()->json([
            'status' => 'success',
            'data' => $query->latest()->paginate($request->integer('limit', 15)),
        ]);
    }

    /**
     * Detail + daftar mahasiswa. Untuk preview tabel HTML, pakai GET /berita-acara/{id}/preview.
     */
    public function show(Request $request, BeritaAcara $beritaAcara): JsonResponse
    {
        $this->pastikanBolehMengakses($request, $beritaAcara);

        $beritaAcara->load([
            'programStudi', 'yudisiumEvent', 'pengajuan.user', 'pengajuan.dataBeritaAcara',
            'approvals.user',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $beritaAcara,
        ]);
    }

    public function approve(Request $request, BeritaAcara $beritaAcara): JsonResponse
    {
        $this->pastikanBolehMengakses($request, $beritaAcara);

        $beritaAcara = $this->approval->approve($beritaAcara, $request->user(), $this->role);

        $pesan = [
            BeritaAcaraApprovalService::APPROVED_KAPRODI => 'Disetujui Kaprodi, diteruskan ke Manit',
            BeritaAcaraApprovalService::APPROVED_MANIT => 'Disetujui Manit, diteruskan ke Kadep',
            BeritaAcaraApprovalService::COMPLETED => 'Disetujui Kadep, berita acara final',
        ];

        return response()->json([
            'status' => 'success',
            'message' => $pesan[$beritaAcara->status],
            'data' => $beritaAcara,
        ]);
    }

    public function reject(RejectPengajuanRequest $request, BeritaAcara $beritaAcara): JsonResponse
    {
        $this->pastikanBolehMengakses($request, $beritaAcara);

        $beritaAcara = $this->approval->reject(
            $beritaAcara,
            $request->user(),
            $request->validated('catatan_revisi_internal'),
            $this->role,
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Berita acara dikembalikan ke Staf Akademik untuk direvisi',
            'data' => $beritaAcara,
        ]);
    }

    /**
     * Kaprodi dibatasi ke prodinya; Manit dan Kadep melihat semua prodi.
     *
     * @param  Builder<BeritaAcara>  $query
     */
    protected function batasiAkses(Request $request, Builder $query): void {}

    protected function pastikanBolehMengakses(Request $request, BeritaAcara $beritaAcara): void
    {
        if (! in_array($beritaAcara->status, $this->statusTerlihat(), true)) {
            throw new ApprovalException('Berita acara belum sampai ke tahap '.ucfirst($this->role).'.', 409);
        }
    }

    protected function statusMenunggu(): string
    {
        return BeritaAcaraApprovalService::TAHAP[$this->role]['menunggu'];
    }

    /**
     * Status BA yang sudah sampai ke tahap role ini atau lewat.
     *
     * @return list<string>
     */
    protected function statusTerlihat(): array
    {
        $urutan = [
            BeritaAcaraApprovalService::DIAJUKAN,
            BeritaAcaraApprovalService::APPROVED_KAPRODI,
            BeritaAcaraApprovalService::APPROVED_MANIT,
            BeritaAcaraApprovalService::COMPLETED,
        ];

        return array_values(array_slice($urutan, array_search($this->statusMenunggu(), $urutan, true)));
    }
}
