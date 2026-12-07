<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGuideDocumentRequest;
use App\Models\GuideDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Panduan dan template unduhan (GLB-06, MHS-11, STF-18, SA-10).
 */
class GuideDocumentController extends Controller
{
    /**
     * Daftar dokumen sesuai role. Kategori yang belum diunggah tidak muncul (FE menampilkan empty state).
     */
    public function index(Request $request): JsonResponse
    {
        $dokumen = GuideDocument::query()
            ->whereIn('audience', GuideDocument::audienceUntuk($request->user()->role?->name))
            ->orderBy('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $dokumen,
        ]);
    }

    public function unduh(Request $request, GuideDocument $guideDocument): StreamedResponse|JsonResponse
    {
        if (! in_array($guideDocument->audience, GuideDocument::audienceUntuk($request->user()->role?->name), true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses ke dokumen ini.',
            ], 403);
        }

        return Storage::disk(GuideDocument::DISK)->download($guideDocument->file_path, $guideDocument->nama_file_asli, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Unggah dokumen per kategori. Unggah ulang mengganti dokumen lama dan menghapus filenya.
     */
    public function store(StoreGuideDocumentRequest $request): JsonResponse
    {
        $kategori = $request->validated('kategori');
        $file = $request->file('file');
        $lama = GuideDocument::firstWhere('kategori', $kategori);

        $path = $file->store('panduan', GuideDocument::DISK);

        $dokumen = GuideDocument::updateOrCreate(['kategori' => $kategori], [
            'audience' => GuideDocument::KATEGORI[$kategori]['audience'],
            'judul' => $request->validated('judul') ?? GuideDocument::KATEGORI[$kategori]['judul'],
            'file_path' => $path,
            'nama_file_asli' => $file->getClientOriginalName(),
            'ukuran' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        if ($lama && $lama->file_path !== $path) {
            Storage::disk(GuideDocument::DISK)->delete($lama->file_path);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Dokumen berhasil diunggah',
            'data' => $dokumen,
        ], $lama ? 200 : 201);
    }

    public function destroy(Request $request, GuideDocument $guideDocument): Response|JsonResponse
    {
        if (! GuideDocument::bolehDikelola($guideDocument->kategori, $request->user()->role?->name)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak berwenang menghapus dokumen ini.',
            ], 403);
        }

        Storage::disk(GuideDocument::DISK)->delete($guideDocument->file_path);
        $guideDocument->delete();

        return response()->noContent();
    }
}
