<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RiwayatPerubahan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RiwayatPerubahanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = RiwayatPerubahan::with([
            'user:id,nama,email,role_id',
            'user.role:id,name',
            'pengajuan.user:id,nama,nomor_induk,program_studi_id',
            'pengajuan.user.programStudi:id,nama_prodi',
            'beritaAcara.programStudi:id,nama_prodi',
            'targetUser:id,nama,email',
            'yudisiumEvent:id,nama_event,periode',
        ])->filter($this->filterDari($request))->latest();

        $riwayat = $query->paginate($request->integer('limit', config('siyudis.per_page')));

        return response()->json([
            'status' => 'success',
            'data' => $riwayat,
        ]);
    }

    public function ringkasan(Request $request): JsonResponse
    {
        $jumlahPerJenis = RiwayatPerubahan::query()
            ->filter($this->filterDari($request))
            ->selectRaw('jenis, count(*) as total')
            ->groupBy('jenis')
            ->pluck('total', 'jenis');

        $ringkasan = collect(['pengajuan_revisi', 'dikembalikan', 'perubahan_data', 'pengesahan'])
            ->mapWithKeys(fn (string $jenis) => [$jenis => (int) $jumlahPerJenis->get($jenis, 0)])
            ->all();

        return response()->json([
            'status' => 'success',
            'data' => $ringkasan,
        ]);
    }

    public function show(RiwayatPerubahan $riwayat): JsonResponse
    {
        $riwayat->load([
            'user:id,nama,email,role_id',
            'user.role:id,name',
            'pengajuan.user:id,nama,nomor_induk,program_studi_id',
            'pengajuan.user.programStudi:id,nama_prodi',
            'beritaAcara.programStudi:id,nama_prodi',
            'targetUser:id,nama,email',
            'yudisiumEvent:id,nama_event,periode',
            'detail',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $riwayat,
        ]);
    }

    /**
     * @return array{role_name?: string|null, modul?: string|null, jenis?: string|null, tanggal_dari?: string|null, tanggal_sampai?: string|null, q?: string|null}
     */
    private function filterDari(Request $request): array
    {
        return $request->only(['role_name', 'modul', 'jenis', 'tanggal_dari', 'tanggal_sampai', 'q']);
    }
}
