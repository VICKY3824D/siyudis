<?php

namespace App\Http\Controllers;

use App\Exceptions\ApprovalException;
use App\Http\Requests\RejectPengajuanRequest;
use App\Http\Resources\MahasiswaBeritaAcaraResource;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\User;
use App\Models\YudisiumEvent;
use App\Services\BeritaAcaraApprovalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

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

        // Riwayat FE membaca tanggal persetujuan tiap role dari approvals[].acted_at
        $query = BeritaAcara::with([
            'programStudi',
            'yudisiumEvent',
            'approvals:id,berita_acara_id,cycle,role,status,approver_nama,acted_at',
        ])
            ->withCount('pengajuan')
            ->where('status', $status);

        $this->batasiAkses($request, $query);

        return response()->json([
            'status' => 'success',
            'tanda_tangan_tersedia' => $this->punyaTandaTangan($request->user()),
            'data' => $query->latest()->paginate($this->perPage($request)),
        ]);
    }

    /**
     * Card status BA per prodi untuk satu periode (APR-03). Default periode aktif terbaru.
     */
    public function statusProdi(Request $request): JsonResponse
    {
        $query = BeritaAcara::with('programStudi:id,nama_prodi')
            ->whereIn('status', $this->statusTerlihat())
            ->when(
                $request->filled('yudisium_event_id'),
                fn (Builder $query) => $query->where('yudisium_event_id', $request->integer('yudisium_event_id')),
                fn (Builder $query) => $query->where('yudisium_event_id', YudisiumEvent::periodeUtama()?->id),
            );

        $this->batasiAkses($request, $query);

        return response()->json([
            'status' => 'success',
            'data' => $query->orderBy('program_studi_id')->get()->map(fn (BeritaAcara $beritaAcara) => [
                'berita_acara_id' => $beritaAcara->id,
                'program_studi' => $beritaAcara->programStudi,
                'status' => $beritaAcara->status,
                'menunggu_saya' => $beritaAcara->status === $this->statusMenunggu(),
            ]),
        ]);
    }

    /**
     * Tabel mahasiswa BA (no, nama, NIM, predikat) dengan pencarian dan pagination (APR-03).
     */
    public function mahasiswa(Request $request, BeritaAcara $beritaAcara): JsonResponse
    {
        $this->pastikanBolehMengakses($request, $beritaAcara);

        $mahasiswa = $beritaAcara->pengajuan()
            ->with(['user', 'dataBeritaAcara'])
            ->when($request->filled('q'), function (Builder $query) use ($request) {
                $keyword = $request->string('q');
                $query->whereHas('user', fn (Builder $user) => $user->where(fn (Builder $search) => $search
                    ->where('nama', 'like', "%{$keyword}%")
                    ->orWhere('nomor_induk', 'like', "%{$keyword}%")));
            })
            ->orderBy('pengajuan_yudisium.id')
            ->paginate($this->perPage($request));

        return MahasiswaBeritaAcaraResource::collection($mahasiswa)
            ->additional(['status' => 'success'])
            ->response();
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

        // Halaman FE pejabat membaca user.name dan user.nim untuk tabel mahasiswa
        $beritaAcara->pengajuan->each(fn ($pengajuan) => $pengajuan->user?->append(['name', 'nim']));

        return response()->json([
            'status' => 'success',
            'tanda_tangan_tersedia' => $this->punyaTandaTangan($request->user()),
            'tahap_sebelumnya' => $this->tahapSebelumnya($beritaAcara),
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

    /**
     * Penanda dashboard kalau pejabat belum mengunggah tanda tangan (APR-02, K-14).
     */
    private function punyaTandaTangan(User $user): bool
    {
        $path = $user->tandaTangan?->getRawOriginal('file_path');

        return $path !== null && Storage::disk('public')->exists($path);
    }

    /**
     * Banner tahap sebelumnya: approval terakhir pada cycle berjalan (APR-03).
     *
     * @return array{role: string, approver_nama: string|null, acted_at: mixed}|null
     */
    private function tahapSebelumnya(BeritaAcara $beritaAcara): ?array
    {
        $approval = $beritaAcara->approvals
            ->where('cycle', $beritaAcara->current_cycle ?? 1)
            ->where('status', BeritaAcaraApproval::STATUS_APPROVED)
            ->sortByDesc('acted_at')
            ->first();

        return $approval ? [
            'role' => $approval->role,
            'approver_nama' => $approval->approver_nama,
            'acted_at' => $approval->acted_at,
        ] : null;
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
