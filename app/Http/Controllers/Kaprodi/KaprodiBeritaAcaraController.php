<?php

namespace App\Http\Controllers\Kaprodi;

use App\Exceptions\ApprovalException;
use App\Http\Controllers\PejabatBeritaAcaraController;
use App\Models\BeritaAcara;
use App\Services\BeritaAcaraApprovalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class KaprodiBeritaAcaraController extends PejabatBeritaAcaraController
{
    protected string $role = 'kaprodi';

    protected function batasiAkses(Request $request, Builder $query): void
    {
        $query->where('program_studi_id', $request->user()->program_studi_id);
    }

    /**
     * Kaprodi hanya boleh memproses berita acara prodinya sendiri
     * (dicocokkan lewat users.program_studi_id, sama seperti BeritaAcaraPdfController).
     */
    protected function pastikanBolehMengakses(Request $request, BeritaAcara $beritaAcara): void
    {
        if ((int) $beritaAcara->program_studi_id !== (int) $request->user()->program_studi_id) {
            throw new ApprovalException('Anda tidak berwenang memproses berita acara program studi lain.', 403);
        }

        parent::pastikanBolehMengakses($request, $beritaAcara);
    }

    /**
     * Kaprodi juga bisa melihat BA prodinya yang sudah dikembalikan.
     *
     * @return list<string>
     */
    protected function statusTerlihat(): array
    {
        return [...parent::statusTerlihat(), BeritaAcaraApprovalService::DITOLAK];
    }
}
