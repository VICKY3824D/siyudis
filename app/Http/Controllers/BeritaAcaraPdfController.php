<?php

namespace App\Http\Controllers;

use App\Models\BeritaAcara;
use App\Models\User;
use App\Services\BeritaAcaraApprovalService;
use App\Services\BeritaAcaraBuilder;
use App\Services\PenerbitanBeritaAcaraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BeritaAcaraPdfController extends Controller
{
    /** Tanpa header ini browser menyembunyikan nama file dari FE yang beda domain (CORS). */
    private const HEADER_NAMA_FILE = ['Access-Control-Expose-Headers' => 'Content-Disposition'];

    public function __construct(
        private BeritaAcaraBuilder $builder,
        private PenerbitanBeritaAcaraService $penerbitan,
    ) {}

    public function preview(Request $request, BeritaAcara $beritaAcara): JsonResponse
    {
        if (! $this->canAccess($request->user(), $beritaAcara)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses untuk melihat berita acara ini',
            ], 403);
        }

        // Sebelum terbit, mahasiswa hanya melihat barisnya sendiri di pratinjau draft
        $hanyaPengajuanId = $request->user()->role?->name === 'mahasiswa' && ! $beritaAcara->isTerbit()
            ? $beritaAcara->pengajuan()->where('user_id', $request->user()->id)->value('pengajuan_yudisium.id')
            : null;

        $html = $this->builder->build($beritaAcara, $hanyaPengajuanId);
        $jumlahMahasiswa = $hanyaPengajuanId ? 1 : $beritaAcara->pengajuan()->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'html' => $html,
                'jumlah_mahasiswa' => $jumlahMahasiswa,
            ],
        ]);
    }

    /**
     * BA terbit diunduh dari file PDF final yang tersimpan (MHS-10, APR-06, N-03).
     * Sebelum terbit, staf dan pejabat bisa mengunduh PDF draft (APR-03); mahasiswa tidak.
     */
    public function export(Request $request, BeritaAcara $beritaAcara): Response|StreamedResponse|JsonResponse
    {
        $user = $request->user();

        if (! $this->canAccess($user, $beritaAcara)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses untuk mengexport berita acara ini',
            ], 403);
        }

        if ($beritaAcara->pengajuan()->doesntExist()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada mahasiswa dalam berita acara ini',
            ], 409);
        }

        $namaFile = $this->penerbitan->namaFile($beritaAcara);

        if ($beritaAcara->isTerbit()) {
            // BA terbit sebelum fitur ini belum punya file final: dibuat sekali di sini
            $this->penerbitan->terbitkan($beritaAcara);

            return Storage::disk(PenerbitanBeritaAcaraService::DISK)->download($beritaAcara->pdf_path, $namaFile, [
                'Content-Type' => 'application/pdf',
                ...self::HEADER_NAMA_FILE,
            ]);
        }

        if ($user->role?->name === 'mahasiswa') {
            return response()->json([
                'status' => 'error',
                'message' => 'Berita acara belum terbit.',
            ], 409);
        }

        return response($this->penerbitan->renderPdf($beritaAcara), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Draft '.$namaFile.'"',
            ...self::HEADER_NAMA_FILE,
        ]);
    }

    private function canAccess(User $user, BeritaAcara $beritaAcara): bool
    {
        $role = $user->role?->name;

        if (in_array($role, ['super_admin', 'staf_akademik'], true)) {
            return true;
        }

        // Manit dan Kadep hanya melihat BA yang sudah sampai tahapnya (K-10)
        if (in_array($role, ['manit', 'kadep'], true)) {
            return in_array($beritaAcara->status, $this->statusSampaiTahap($role), true);
        }

        if ($role === 'kaprodi') {
            return $user->program_studi_id === $beritaAcara->program_studi_id;
        }

        if ($role === 'mahasiswa') {
            return $beritaAcara->pengajuan()
                ->where('user_id', $user->id)
                ->exists();
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function statusSampaiTahap(string $role): array
    {
        return $role === 'manit'
            ? [BeritaAcaraApprovalService::APPROVED_KAPRODI, BeritaAcaraApprovalService::APPROVED_MANIT, BeritaAcaraApprovalService::COMPLETED]
            : [BeritaAcaraApprovalService::APPROVED_MANIT, BeritaAcaraApprovalService::COMPLETED];
    }
}
