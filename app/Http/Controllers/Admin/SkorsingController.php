<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SkorsingMahasiswaRequest;
use App\Models\Skorsing;
use App\Models\User;
use App\Services\SkorsingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Skorsing dari halaman Riwayat Perubahan super admin (alur FE). Akun mahasiswa tetap aktif;
 * pengajuan ulang ditolak selama masa skorsing.
 */
class SkorsingController extends Controller
{
    public function __construct(private SkorsingService $skorsing) {}

    /**
     * Daftar skorsing yang masih berjalan.
     */
    public function index(Request $request): JsonResponse
    {
        $daftar = Skorsing::query()
            ->berjalan()
            ->with('pengajuan.user.programStudi')
            ->when($request->filled('search'), fn ($query) => $query->whereHas('pengajuan.user', fn ($user) => $user
                ->where(fn ($cari) => $cari
                    ->where('nama', 'like', '%'.$request->string('search').'%')
                    ->orWhere('nomor_induk', 'like', '%'.$request->string('search').'%'))))
            ->latest('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $daftar->map(fn (Skorsing $skorsing) => $this->data($skorsing))->values(),
        ]);
    }

    public function store(SkorsingMahasiswaRequest $request): JsonResponse
    {
        $skorsing = $this->skorsing->skors(
            $request->user(),
            User::findOrFail($request->integer('user_id')),
            $request->integer('durasi'),
            $request->validated('satuan'),
            $request->validated('tanggal_mulai'),
            $request->validated('tanggal_berakhir'),
            $request->validated('alasan'),
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Mahasiswa berhasil diskorsing.',
            'data' => $this->data($skorsing->load('pengajuan.user.programStudi')),
        ], 201);
    }

    public function update(SkorsingMahasiswaRequest $request, Skorsing $skorsing): JsonResponse
    {
        $skorsing = $this->skorsing->ubah(
            $request->user(),
            $skorsing,
            $request->integer('durasi'),
            $request->validated('satuan'),
            $request->validated('tanggal_mulai'),
            $request->validated('tanggal_berakhir'),
            $request->validated('alasan'),
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Skorsing berhasil diperbarui.',
            'data' => $this->data($skorsing->load('pengajuan.user.programStudi')),
        ]);
    }

    /**
     * Cabut skorsing: masa skorsing berakhir hari ini.
     */
    public function destroy(Request $request, Skorsing $skorsing): JsonResponse
    {
        $skorsing = $this->skorsing->cabut($request->user(), $skorsing);

        return response()->json([
            'status' => 'success',
            'message' => 'Skorsing berhasil dicabut.',
            'data' => $this->data($skorsing->load('pengajuan.user.programStudi')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Skorsing $skorsing): array
    {
        $mahasiswa = $skorsing->pengajuan?->user;

        return [
            'id' => $skorsing->id,
            'user_id' => $mahasiswa?->id,
            'pengajuan_id' => $skorsing->pengajuan_id,
            'berita_acara_id' => $skorsing->berita_acara_id,
            'nama' => $mahasiswa?->nama,
            'nomor_induk' => $mahasiswa?->nomor_induk,
            // FE membaca NIM mahasiswa sebagai nim
            'nim' => $mahasiswa?->nomor_induk,
            'program_studi' => $mahasiswa?->programStudi?->only(['id', 'nama_prodi']),
            'durasi' => $skorsing->durasi,
            'satuan' => $skorsing->satuan,
            'tanggal_mulai' => $skorsing->tanggal_mulai->toDateString(),
            'tanggal_berakhir' => $skorsing->tanggal_berakhir->toDateString(),
            'alasan' => $skorsing->alasan,
            'berjalan' => ! $skorsing->sudahBerakhir(),
        ];
    }
}
