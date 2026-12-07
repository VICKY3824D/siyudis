<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreYudisiumEventRequest;
use App\Http\Requests\UpdateYudisiumEventRequest;
use App\Models\BeritaAcara;
use App\Models\ProgramStudi;
use App\Models\YudisiumEvent;
use App\Services\PencatatRiwayat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class YudisiumEventController extends Controller
{
    private const OVERLAP_MESSAGE = 'Event aktif tumpang tindih dengan periode yudisium lain';

    public function __construct(private PencatatRiwayat $pencatat) {}

    /**
     * Menampilkan daftar periode yudisium.
     */
    public function index(Request $request): JsonResponse
    {
        $query = YudisiumEvent::with('form:id,nama_form')
            ->withCount('pengajuan');

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $events = $query->latest('id')->get();

        return response()->json([
            'status' => 'success',
            'data' => $events,
        ]);
    }

    /**
     * Membuat periode yudisium baru.
     */
    public function store(StoreYudisiumEventRequest $request): JsonResponse
    {
        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;

        if ($isActive) {
            $hasOverlap = YudisiumEvent::where('is_active', true)
                ->where('tgl_buka', '<=', $request->input('tgl_tutup'))
                ->where('tgl_tutup', '>=', $request->input('tgl_buka'))
                ->exists();

            if ($hasOverlap) {
                return response()->json([
                    'status' => 'error',
                    'message' => self::OVERLAP_MESSAGE,
                ], 409);
            }
        }

        // Ambil semua prodi berdasarkan kode (TRPL, TRI, TRE, TRIK)
        $kodeProdi = ['TRPL', 'TRI', 'TRE', 'TRIK'];
        $programStudi = ProgramStudi::where(function ($query) use ($kodeProdi) {
            foreach ($kodeProdi as $kode) {
                $query->orWhere('nama_prodi', 'like', "%({$kode})%");
            }
        })->get();

        // Validasi: pastikan 4 prodi ditemukan
        if ($programStudi->count() !== 4) {
            $found = $programStudi->pluck('nama_prodi')->toArray();
            $missing = array_diff($kodeProdi, array_map(function ($nama) {
                preg_match('/\(([A-Z]+)\)/', $nama, $matches);

                return $matches[1] ?? '';
            }, $found));

            return response()->json([
                'status' => 'error',
                'message' => 'Tidak dapat membuat periode: program studi tidak lengkap',
                'missing_prodi' => array_values($missing),
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Buat periode yudisium
            $event = YudisiumEvent::create($request->validated());

            // Buat 4 BA untuk masing-masing prodi
            foreach ($programStudi as $prodi) {
                BeritaAcara::create([
                    'yudisium_event_id' => $event->id,
                    'program_studi_id' => $prodi->id,
                    'periode' => $event->periode,
                    'status' => 'draft',
                    'diajukan_by' => $request->user()->id,
                ]);
            }

            DB::commit();

            $this->pencatat->catat(
                $request->user(),
                'periode',
                'perubahan_data',
                $event,
                "Periode {$event->nama_event} ({$event->periode}) dibuat",
            );

            $event->load('form:id,nama_form');

            return response()->json([
                'status' => 'success',
                'message' => 'Periode yudisium berhasil dibuat',
                'data' => $event,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membuat periode yudisium: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Menampilkan detail periode yudisium beserta form dan field-nya.
     */
    public function show(YudisiumEvent $event): JsonResponse
    {
        $event->load([
            'form.fields' => function ($query) {
                $query->orderBy('order_position', 'asc');
            },
        ])->loadCount('pengajuan');

        return response()->json([
            'status' => 'success',
            'data' => $event,
        ]);
    }

    /**
     * Memperbarui data periode yudisium.
     */
    public function update(UpdateYudisiumEventRequest $request, YudisiumEvent $event): JsonResponse
    {
        $targetIsActive = $request->has('is_active') ? $request->boolean('is_active') : $event->is_active;
        $targetBuka = $request->input('tgl_buka', $event->tgl_buka);
        $targetTutup = $request->input('tgl_tutup', $event->tgl_tutup);

        if ($targetIsActive) {
            $hasOverlap = YudisiumEvent::where('id', '!=', $event->id)
                ->where('is_active', true)
                ->where('tgl_buka', '<=', $targetTutup)
                ->where('tgl_tutup', '>=', $targetBuka)
                ->exists();

            if ($hasOverlap) {
                return response()->json([
                    'status' => 'error',
                    'message' => self::OVERLAP_MESSAGE,
                ], 409);
            }
        }

        $nilaiLama = $event->only(array_keys($request->validated()));

        $event->update($request->validated());

        $perubahan = collect($event->getChanges())
            ->except('updated_at')
            ->mapWithKeys(fn ($nilaiBaru, string $field) => [
                $field => ['lama' => $nilaiLama[$field] ?? null, 'baru' => $nilaiBaru],
            ])
            ->all();

        if ($perubahan !== []) {
            $this->pencatat->catat(
                $request->user(),
                'periode',
                'perubahan_data',
                $event,
                "Periode {$event->nama_event} ({$event->periode}) diperbarui",
                null,
                $perubahan,
            );
        }

        $event->load('form:id,nama_form');

        return response()->json([
            'status' => 'success',
            'message' => 'Periode yudisium berhasil diperbarui',
            'data' => $event,
        ]);
    }

    /**
     * Menghapus periode yudisium jika belum memiliki data pengajuan mahasiswa.
     */
    public function destroy(YudisiumEvent $event): JsonResponse
    {
        if ($event->pengajuan()->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak dapat menghapus periode yudisium karena sudah terdapat pengajuan mahasiswa yang terdaftar.',
            ], 422);
        }

        $event->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Periode yudisium berhasil dihapus',
        ]);
    }
}
