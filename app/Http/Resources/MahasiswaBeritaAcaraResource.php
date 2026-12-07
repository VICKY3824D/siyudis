<?php

namespace App\Http\Resources;

use App\Models\PengajuanYudisium;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris mahasiswa di dalam BA (STF-11, MHS-07).
 *
 * @mixin PengajuanYudisium
 */
class MahasiswaBeritaAcaraResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $penilaian = $this->dataBeritaAcara;

        return [
            'pengajuan_id' => $this->id,
            'nama' => $this->user?->nama,
            'nomor_induk' => $this->user?->nomor_induk,
            'predikat' => $penilaian?->predikat,
            'status_atribut' => $penilaian?->isLengkap() ? 'lengkap' : 'belum_lengkap',
            'status_konfirmasi' => $this->pivot?->status_konfirmasi,
            'catatan_revisi' => $this->when(
                $request->user()?->role?->name !== 'mahasiswa',
                fn () => $this->pivot?->catatan_revisi,
            ),
            'penilaian' => $penilaian ? new DataPenilaianResource($penilaian) : null,
        ];
    }
}
