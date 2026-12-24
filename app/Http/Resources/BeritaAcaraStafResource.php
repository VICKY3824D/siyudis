<?php

namespace App\Http\Resources;

use App\Models\BeritaAcara;
use App\Models\Skorsing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * BA untuk halaman staf: card status per prodi (STF-10) dan tabel mahasiswa (STF-11).
 *
 * @mixin BeritaAcara
 */
class BeritaAcaraStafResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $mahasiswa = $this->pengajuan;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'periode' => $this->periode,
            'nomor_surat' => $this->nomor_surat,
            'tanggal_surat' => $this->tanggal_surat?->toDateString(),
            'current_cycle' => $this->current_cycle,
            'diajukan_at' => $this->diajukan_at,
            'draft_dikirim_at' => $this->draft_dikirim_at,
            'terbit_at' => $this->terbit_at,
            'jumlah_dikonfirmasi' => $mahasiswa->where('pivot.status_konfirmasi', BeritaAcara::KONFIRMASI_DIKONFIRMASI)->count(),
            'program_studi' => $this->programStudi?->only(['id', 'nama_prodi']),
            'yudisium_event' => $this->yudisiumEvent?->only(['id', 'nama_event', 'periode']),
            'jumlah_mahasiswa' => $mahasiswa->count(),
            'jumlah_atribut_lengkap' => $mahasiswa->filter(fn ($pengajuan) => $pengajuan->dataBeritaAcara?->isLengkap())->count(),
            'jumlah_skorsing' => (int) ($this->skorsing_count ?? 0),
            'mahasiswa_skorsing' => $this->whenLoaded('skorsing', fn () => $this->skorsing->map(fn (Skorsing $skorsing) => [
                'pengajuan_id' => $skorsing->pengajuan_id,
                'nama' => $skorsing->pengajuan?->user?->nama,
                'nomor_induk' => $skorsing->pengajuan?->user?->nomor_induk,
                'durasi' => $skorsing->durasi,
                'satuan' => $skorsing->satuan,
                'tanggal_berakhir' => $skorsing->tanggal_berakhir->toDateString(),
                'alasan' => $skorsing->alasan,
            ])->values()),
            'mahasiswa' => $this->when(
                $request->route('beritaAcara') !== null,
                fn () => MahasiswaBeritaAcaraResource::collection($mahasiswa),
            ),
        ];
    }
}
