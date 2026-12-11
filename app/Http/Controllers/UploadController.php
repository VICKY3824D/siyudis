<?php

namespace App\Http\Controllers;

use App\Models\PengajuanFieldValue;
use App\Services\DokumenPengajuan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UploadController extends Controller
{
    /**
     * Upload satu file dokumen (field bertipe pdf/image), maksimal 5 MB (K-27), ke disk
     * private (B2). `file_path` dipakai sebagai `value` saat submit pengajuan.
     * `file_url` berisi nilai yang sama supaya alur frontend lama tetap jalan.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.config('siyudis.upload.dokumen.max_kb'), 'mimes:'.implode(',', config('siyudis.upload.dokumen.mimes'))],
        ]);

        $path = DokumenPengajuan::simpan($request->file('file'), $request->user());

        return response()->json([
            'status' => 'success',
            'data' => [
                'file_path' => $path,
                'file_url' => $path,
                'mime_type' => $request->file('file')->getMimeType(),
                'size' => $request->file('file')->getSize(),
            ],
        ], 201);
    }

    /**
     * Buka dokumen pengajuan: hanya pemilik, staf akademik, dan super admin.
     */
    public function show(Request $request, PengajuanFieldValue $fieldValue): StreamedResponse
    {
        $user = $request->user();
        $pemilik = (int) $fieldValue->pengajuanYudisium?->user_id === (int) $user->id;

        abort_unless($pemilik || $user->isStafAkademik() || $user->isSuperAdmin(), 403);

        $path = $fieldValue->value;

        abort_unless(DokumenPengajuan::isPathPrivate($path) && Storage::disk(DokumenPengajuan::DISK)->exists($path), 404);

        return Storage::disk(DokumenPengajuan::DISK)->response($path);
    }
}
