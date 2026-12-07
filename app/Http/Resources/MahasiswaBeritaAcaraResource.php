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
            'penilaian' => $penilaian ? new DataPenilaianResource($penilaian) : null,
        ];
    }
}
