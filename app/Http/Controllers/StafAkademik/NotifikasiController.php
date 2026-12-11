<?php

namespace App\Http\Controllers\StafAkademik;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Services\PengirimNotifikasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotifikasiController extends Controller
{
    public function __construct(private PengirimNotifikasi $pengirim) {}

    /**
     * Status pengiriman notifikasi (GLB-08), dengan filter status, jenis, kanal, dan pengajuan.
     */
    public function index(Request $request): JsonResponse
    {
        $logs = NotificationLog::query()
            ->with('user:id,nama,nomor_induk,email')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('jenis'), fn ($query) => $query->where('jenis', $request->string('jenis')))
            ->when($request->filled('kanal'), fn ($query) => $query->where('kanal', $request->string('kanal')))
            ->when($request->filled('pengajuan_id'), fn ($query) => $query->where('pengajuan_id', $request->integer('pengajuan_id')))
            ->latest('id')
            ->paginate($request->integer('limit', config('siyudis.per_page')));

        return response()->json([
            'status' => 'success',
            'data' => $logs,
        ]);
    }

    public function kirimUlang(NotificationLog $notificationLog): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => 'Email dimasukkan kembali ke antrean pengiriman.',
            'data' => $this->pengirim->kirimUlang($notificationLog),
        ]);
    }
}
