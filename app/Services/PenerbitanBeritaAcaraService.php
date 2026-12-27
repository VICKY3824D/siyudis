<?php

namespace App\Services;

use App\Models\BeritaAcara;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penerbitan BA (STF-17, K-13): PDF final dirender sekali dari generator HTML + DomPDF
 * (usulan K-19) dan disimpan di disk private. Unduhan berikutnya memakai file ini,
 * sehingga BA terbit tidak berubah walau template, nama, atau tanda tangan berganti.
 */
class PenerbitanBeritaAcaraService
{
    public const DISK = 'local';

    public function __construct(private BeritaAcaraBuilder $builder) {}

    public function terbitkan(BeritaAcara $beritaAcara): BeritaAcara
    {
        if ($beritaAcara->pdf_path && Storage::disk(self::DISK)->exists($beritaAcara->pdf_path)) {
            return $beritaAcara;
        }

        $path = "berita-acara/ba-{$beritaAcara->id}-c{$beritaAcara->current_cycle}.pdf";

        Storage::disk(self::DISK)->put($path, $this->renderPdf($beritaAcara));

        $beritaAcara->loadMissing('programStudi');

        // Versi template dikunci saat diajukan; BA lama tanpa kunci memakai versi prodi saat ini
        $beritaAcara->forceFill([
            'pdf_path' => $path,
            'terbit_at' => $beritaAcara->terbit_at ?? now(),
            'template_versi' => $beritaAcara->template_versi ?? $beritaAcara->programStudi->berita_acara_template_versi,
        ])->save();

        return $beritaAcara;
    }

    /**
     * Render PDF dari kondisi BA saat ini; dipakai untuk draft dan untuk file final.
     */
    public function renderPdf(BeritaAcara $beritaAcara): string
    {
        return Pdf::loadHTML($this->builder->build($beritaAcara))
            ->setPaper('A4', 'portrait')
            ->output();
    }

    /**
     * Nama file unduhan, misalnya "Berita Acara Yudisium TRIK - 30 Juni 2026.pdf".
     */
    public function namaFile(BeritaAcara $beritaAcara): string
    {
        $beritaAcara->loadMissing(['programStudi', 'yudisiumEvent']);

        $keterangan = $beritaAcara->yudisiumEvent?->tgl_yudisium?->locale('id')->translatedFormat('j F Y') ?? $beritaAcara->periode;
        $nama = "Berita Acara Yudisium {$beritaAcara->programStudi->label()} - {$keterangan}";

        // Karakter yang tidak boleh ada di nama file atau header diganti tanda hubung
        return preg_replace('/[^A-Za-z0-9 ().-]+/', '-', Str::ascii($nama)).'.pdf';
    }
}
