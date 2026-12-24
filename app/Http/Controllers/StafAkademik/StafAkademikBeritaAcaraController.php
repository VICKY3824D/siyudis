<?php

namespace App\Http\Controllers\StafAkademik;

use App\Http\Controllers\Controller;
use App\Http\Requests\StafAkademik\SkorsingBeritaAcaraRequest;
use App\Http\Requests\UpdateBeritaAcaraRequest;
use App\Http\Resources\BeritaAcaraStafResource;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\PengajuanYudisium;
use App\Models\User;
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
    /**
     * Kirim draft ke semua mahasiswa di BA, atau ke satu mahasiswa kalau pengajuan_id dikirim (alur FE).
     */
    public function kirimDraft(Request $request, BeritaAcara $beritaAcara): JsonResponse
    {
        $request->validate(['pengajuan_id' => ['nullable', 'integer', 'exists:pengajuan_yudisium,id']]);

        if ($request->filled('pengajuan_id')) {
            DB::transaction(fn () => $this->konfirmasi->kirimDraftMahasiswa(
                $request->user(),
                $beritaAcara,
                PengajuanYudisium::findOrFail($request->integer('pengajuan_id')),
            ));
        } else {
            $this->konfirmasi->kirimDraft($request->user(), $beritaAcara);
        }

        return $this->show($beritaAcara->refresh());
    }

    /**
     * Ajukan BA draft prodi dan periode ke Kaprodi saat FE belum mengetahui ID BA-nya. Syaratnya
     * sama dengan ajukan biasa; pengajuan_ids dari FE tidak dipakai karena isi BA dari server.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'yudisium_event_id' => ['required', 'integer', 'exists:yudisium_events,id'],
            'program_studi_id' => ['required', 'integer', 'exists:program_studi,id'],
        ]);

        $beritaAcara = BeritaAcara::query()
            ->where('yudisium_event_id', $request->integer('yudisium_event_id'))
            ->where('program_studi_id', $request->integer('program_studi_id'))
            ->whereIn('status', BeritaAcara::STATUS_BISA_DIUBAH)
            ->first();

        if (! $beritaAcara) {
            return response()->json([
                'status' => 'error',
                'message' => 'Berita acara draft untuk prodi dan periode ini tidak ditemukan.',
            ], 404);
        }

        $this->konfirmasi->ajukanKeKaprodi($request->user(), $beritaAcara);

        return $this->show($beritaAcara->refresh())->setStatusCode(201);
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
     * Nomor, tanggal, dan periode boleh ikut dikirim: disimpan dan diajukan sekaligus, dan
     * kalau pengajuan ditolak, perubahan konfigurasi ikut dibatalkan.
     */
    public function ajukan(UpdateBeritaAcaraRequest $request, BeritaAcara $beritaAcara): JsonResponse
    {
        DB::transaction(function () use ($request, $beritaAcara) {
            if ($request->validated() !== [] && in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)) {
                $this->simpanKonfigurasi($request->user(), $beritaAcara, $request->validated());
            }

            $this->konfirmasi->ajukanKeKaprodi($request->user(), $beritaAcara);
        });

        return $this->show($beritaAcara->refresh());
    }

    public function update(UpdateBeritaAcaraRequest $request, BeritaAcara $beritaAcara): JsonResponse
    {
        // BA terbit dikunci total (STF-09, K-37). Nomor dan tanggal boleh disimpan setelah diajukan (alur FE)
        if ($beritaAcara->isTerbit()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Berita acara sudah terbit dan tidak dapat diubah.',
            ], 409);
        }

        $this->simpanKonfigurasi($request->user(), $beritaAcara, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Data berita acara berhasil diperbarui',
            'data' => $beritaAcara->fresh(['yudisiumEvent', 'programStudi']),
        ]);
    }

    /**
     * Simpan nomor, tanggal, dan periode BA, lalu catat field yang berubah di riwayat.
     *
     * @param  array{nomor_surat?: ?string, tanggal_surat?: ?string, periode?: ?string}  $nilaiBaru
     */
    private function simpanKonfigurasi(User $pelaku, BeritaAcara $beritaAcara, array $nilaiBaru): void
    {
        $beritaAcara->load(['programStudi']);
        $perubahanField = $this->pencatat->bandingkan($beritaAcara->only(['nomor_surat', 'tanggal_surat', 'periode']), $nilaiBaru);

        $beritaAcara->update($nilaiBaru);

        if ($perubahanField === []) {
            return;
        }

        $jumlahPerubahan = count($perubahanField);
        $namaProdi = $beritaAcara->programStudi?->label() ?? 'Unknown';

        $this->pencatat->catat(
            pelaku: $pelaku,
            modul: 'berita_acara',
            jenis: 'perubahan_data',
            objek: $beritaAcara,
            ringkasan: "Memperbarui {$jumlahPerubahan} field berita acara {$namaProdi}",
            perubahanField: $perubahanField
        );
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
