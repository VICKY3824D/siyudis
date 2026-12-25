<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreYudisiumEventRequest;
use App\Http\Requests\UpdateYudisiumEventRequest;
use App\Models\YudisiumEvent;
use App\Services\YudisiumEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class YudisiumEventController extends Controller
{
    public function __construct(private YudisiumEventService $eventService) {}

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

        $events = $query->urutanUtama()->get();

        return response()->json([
            'status' => 'success',
            'data' => $events,
        ]);
    }

    /**
     * Membuat periode yudisium baru (langsung aktif, memakai salinan form terbaru).
     */
    public function store(StoreYudisiumEventRequest $request): JsonResponse
    {
        $event = $this->eventService->buat($request->user(), $request->validated());
        $event->load('form:id,nama_form');

        return response()->json([
            'status' => 'success',
            'message' => 'Periode yudisium berhasil dibuat',
            'data' => $event,
        ], 201);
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
     * Memperbarui data periode yudisium. Kirim is_active = false untuk menutup periode.
     */
    public function update(UpdateYudisiumEventRequest $request, YudisiumEvent $event): JsonResponse
    {
        $event = $this->eventService->perbarui($request->user(), $event, $request->validated());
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
