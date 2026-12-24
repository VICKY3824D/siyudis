<?php

namespace App\Http\Controllers\StafAkademik;

use App\Http\Controllers\Controller;
use App\Http\Requests\StafAkademik\SkorsingBeritaAcaraRequest;
use App\Http\Requests\StoreBeritaAcaraRequest;
use App\Http\Requests\UpdateBeritaAcaraRequest;
use App\Http\Resources\BeritaAcaraStafResource;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\PengajuanYudisium;
use App\Models\YudisiumEvent;
use App\Services\KonfirmasiBeritaAcaraService;
use App\Services\PencatatRiwayat;
use App\Services\SkorsingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StafAkademikBeritaAcaraController extends Controller
{
    public function __construct(
        private PencatatRiwayat $pencatat,
        private KonfirmasiBeritaAcaraService $konfirmasi,
        private SkorsingService $skorsing,
    ) {}

    /**
     * Daftar BA untuk staf: card per prodi dengan jumlah atribut lengkap dibanding total (N-05, STF-10).
     */
    public function index(Request $request): JsonResponse
    {
        $beritaAcara = BeritaAcara::query()
            ->with(['programStudi', 'yudisiumEvent', 'pengajuan.dataBeritaAcara'])
            ->withCount('skorsing')
            ->when($request->filled('yudisium_event_id'), fn ($query) => $query->where('yudisium_event_id', $request->integer('yudisium_event_id')))
            ->when($request->filled('program_studi_id'), fn ($query) => $query->where('program_studi_id', $request->integer('program_studi_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('id')
            ->paginate($this->perPage($request));

        return BeritaAcaraStafResource::collection($beritaAcara)
            ->additional(['status' => 'success'])
            ->response();
    }

    /**
     * Detail BA beserta tabel mahasiswanya (N-05, STF-11).
     */
    public function show(BeritaAcara $beritaAcara): JsonResponse
    {
        return $this->detail($beritaAcara);
    }

    /**
     * Catatan pengembalian dari pejabat per dokumen BA (STF-13).
     */
    public function catatan(BeritaAcara $beritaAcara): JsonResponse
    {
        $catatanPejabat = $beritaAcara->approvals()
            ->where('status', BeritaAcaraApproval::STATUS_REJECTED)
            ->orderBy('acted_at')
            ->get(['cycle', 'role', 'approver_nama', 'catatan', 'acted_at']);

        $catatanMahasiswa = $beritaAcara->pengajuan()
            ->with('user:id,nama,nomor_induk')
            ->whereNotNull('berita_acara_pengajuan.catatan_revisi')
            ->get()
            ->map(fn ($pengajuan) => [
                'pengajuan_id' => $pengajuan->id,
                'nama' => $pengajuan->user?->nama,
                'nomor_induk' => $pengajuan->user?->nomor_induk,
                'status_konfirmasi' => $pengajuan->pivot->status_konfirmasi,
                'catatan' => $pengajuan->pivot->catatan_revisi,
                'dikirim_at' => $pengajuan->pivot->catatan_revisi_at,
            ]);

        return response()->json([
            'status' => 'success',
            'data' => [
                'catatan_mahasiswa' => $catatanMahasiswa,
                'catatan_pejabat' => $catatanPejabat,
            ],
        ]);
    }

    /**
     * Kirim draft BA ke semua mahasiswa di dalamnya untuk dikonfirmasi (STF-15, usulan T-13).
     */
    public function kirimDraft(Request $request, BeritaAcara $beritaAcara): JsonResponse
    {
        $this->konfirmasi->kirimDraft($request->user(), $beritaAcara);

        return $this->show($beritaAcara->refresh());
    }

    /**
     * Tandai skorsing dan keluarkan mahasiswa terpilih dari draft BA (STF-19).
     */
    public function skorsing(SkorsingBeritaAcaraRequest $request, BeritaAcara $beritaAcara): JsonResponse
    {
        $skorsing = $this->skorsing->keluarkan(
            $request->user(),
            $beritaAcara,
            $request->array('pengajuan_ids'),
            $request->integer('durasi'),
            $request->string('satuan')->toString(),
            $request->input('tanggal_berakhir'),
            $request->string('alasan')->toString(),
        );

        return $this->detail(
            $beritaAcara->refresh(),
            "{$skorsing->count()} mahasiswa dikeluarkan dari draft berita acara karena skorsing",
        );
    }

    /**
     * Kirim BA ke Kaprodi setelah semua atribut lengkap dan semua mahasiswa konfirmasi (STF-16, usulan T-13).
     */
    public function ajukan(Request $request, BeritaAcara $beritaAcara): JsonResponse
    {
        $this->konfirmasi->ajukanKeKaprodi($request->user(), $beritaAcara);

        return $this->show($beritaAcara->refresh());
    }

    public function store(StoreBeritaAcaraRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $pengajuanList = PengajuanYudisium::with('user')
            ->whereIn('id', $validated['pengajuan_ids'])
            ->get();

        if ($pengajuanList->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada pengajuan yang valid',
            ], 422);
        }

        foreach ($pengajuanList as $pengajuan) {
            if ($pengajuan->status !== 'final_checked_akademik') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Semua pengajuan harus berstatus final_checked_akademik',
                ], 422);
            }

            if ($pengajuan->user->program_studi_id !== (int) $validated['program_studi_id']) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Semua mahasiswa harus dari program studi yang sama',
                ], 422);
            }

            // Mahasiswa yang sudah otomatis masuk draft BA prodi ini boleh diajukan (usulan T-29)
            $sudahDiBaLain = $pengajuan->beritaAcara()
                ->where(fn ($query) => $query->whereNotIn('berita_acara.status', BeritaAcara::STATUS_BISA_DIUBAH)
                    ->orWhere('berita_acara.yudisium_event_id', '!=', $validated['yudisium_event_id'])
                    ->orWhere('berita_acara.program_studi_id', '!=', $validated['program_studi_id']))
                ->exists();

            if ($sudahDiBaLain) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Salah satu pengajuan sudah terdaftar di berita acara lain',
                ], 409);
            }
        }

        $event = YudisiumEvent::findOrFail($validated['yudisium_event_id']);

        $beritaAcara = DB::transaction(function () use ($request, $validated, $event) {
            // Pakai draft otomatis atau BA yang ditolak untuk prodi + periode ini (usulan T-27)
            $beritaAcara = BeritaAcara::query()
                ->where('yudisium_event_id', $validated['yudisium_event_id'])
                ->where('program_studi_id', $validated['program_studi_id'])
                ->whereIn('status', BeritaAcara::STATUS_BISA_DIUBAH)
                ->lockForUpdate()
                ->first() ?? new BeritaAcara;

            $beritaAcara->fill([
                'yudisium_event_id' => $validated['yudisium_event_id'],
                'program_studi_id' => $validated['program_studi_id'],
                'periode' => $event->periode,
                'status' => 'diajukan',
                'diajukan_by' => $request->user()->id,
                'diajukan_at' => now(),
            ])->save();

            $beritaAcara->pengajuan()->syncWithoutDetaching($validated['pengajuan_ids']);

            return $beritaAcara;
        });

        $beritaAcara->load(['programStudi']);
        $namaProdi = $beritaAcara->programStudi?->label() ?? 'Unknown';
        $jumlahMahasiswa = count($validated['pengajuan_ids']);

        $this->pencatat->catat(
            pelaku: $request->user(),
            modul: 'berita_acara',
            jenis: 'pengesahan',
            objek: $beritaAcara,
            ringkasan: "Mengajukan berita acara {$namaProdi} dengan {$jumlahMahasiswa} mahasiswa"
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Berita acara berhasil dibuat',
            'data' => $beritaAcara->load(['yudisiumEvent', 'programStudi', 'pengajuan']),
        ], 201);
    }

    public function update(UpdateBeritaAcaraRequest $request, BeritaAcara $beritaAcara): JsonResponse
    {
        // BA terbit dikunci total (STF-09, K-37)
        if ($beritaAcara->isTerbit()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Berita acara sudah terbit dan tidak dapat diubah.',
            ], 409);
        }

        $beritaAcara->load(['programStudi']);
        $nilaiLama = $beritaAcara->only(['nomor_surat', 'tanggal_surat', 'periode']);
        $nilaiBaru = $request->validated();

        $perubahanField = $this->pencatat->bandingkan($nilaiLama, $nilaiBaru);
        $jumlahPerubahan = count($perubahanField);

        $beritaAcara->update($nilaiBaru);

        if ($jumlahPerubahan > 0) {
            $namaProdi = $beritaAcara->programStudi?->label() ?? 'Unknown';

            $this->pencatat->catat(
                pelaku: $request->user(),
                modul: 'berita_acara',
                jenis: 'perubahan_data',
                objek: $beritaAcara,
                ringkasan: "Memperbarui {$jumlahPerubahan} field berita acara {$namaProdi}",
                perubahanField: $perubahanField
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data berita acara berhasil diperbarui',
            'data' => $beritaAcara->fresh(['yudisiumEvent', 'programStudi']),
        ]);
    }

    /**
     * Detail BA beserta tabel mahasiswa dan mahasiswa yang dikeluarkan karena skorsing.
     */
    private function detail(BeritaAcara $beritaAcara, ?string $message = null): JsonResponse
    {
        $beritaAcara->load(['programStudi', 'yudisiumEvent', 'pengajuan.user', 'pengajuan.dataBeritaAcara', 'skorsing.pengajuan.user'])
            ->loadCount('skorsing');

        return response()->json(array_filter([
            'status' => 'success',
            'message' => $message,
            'data' => new BeritaAcaraStafResource($beritaAcara),
        ], fn ($nilai) => $nilai !== null));
    }
}
