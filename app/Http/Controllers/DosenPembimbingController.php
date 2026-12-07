<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDosenPembimbingRequest;
use App\Http\Requests\UpdateDosenPembimbingRequest;
use App\Http\Resources\DosenPembimbingResource;
use App\Models\DosenPembimbing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Master dosen pembimbing (GLB-05). Daftar aktif untuk semua user login,
 * pengelolaan oleh super admin.
 */
class DosenPembimbingController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $dosen = DosenPembimbing::query()
            ->when(! $request->boolean('semua'), fn ($query) => $query->where('is_active', true))
            ->when($request->filled('program_studi_id'), fn ($query) => $query->where(function ($prodi) use ($request) {
                $prodi->whereNull('program_studi_id')->orWhere('program_studi_id', $request->integer('program_studi_id'));
            }))
            ->orderBy('nama')
            ->get();

        return DosenPembimbingResource::collection($dosen);
    }

    public function store(StoreDosenPembimbingRequest $request): JsonResponse
    {
        $dosen = DosenPembimbing::create($request->validated());

        return (new DosenPembimbingResource($dosen))->response()->setStatusCode(201);
    }

    public function update(UpdateDosenPembimbingRequest $request, DosenPembimbing $dosenPembimbing): DosenPembimbingResource
    {
        $dosenPembimbing->update($request->validated());

        return new DosenPembimbingResource($dosenPembimbing);
    }

    /**
     * Jawaban pengajuan menyimpan nama dosen sebagai teks, jadi menghapus master tidak
     * mengubah pengajuan lama. Untuk menyembunyikan dari pilihan, cukup is_active = false.
     */
    public function destroy(DosenPembimbing $dosenPembimbing): JsonResponse
    {
        $dosenPembimbing->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Dosen pembimbing berhasil dihapus',
        ]);
    }
}
