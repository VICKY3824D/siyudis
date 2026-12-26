<?php

namespace App\Services;

use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\PengajuanYudisium;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class BeritaAcaraBuilder
{
    /**
     * Gelar lulusan per kode prodi, sesuai BA asli. Prodi lain memakai gelar Sarjana Terapan Teknik.
     */
    private const GELAR_PER_PRODI = [
        'TRPL' => 'Sarjana Terapan Komputer (S.Tr.Kom.)',
    ];

    private const GELAR_BAWAAN = 'Sarjana Terapan Teknik (S.Tr.T.)';

    /**
     * Dengan $hanyaPengajuanId, tabel hanya berisi baris mahasiswa itu (pratinjau draft untuk mahasiswa).
     */
    public function build(BeritaAcara $beritaAcara, ?int $hanyaPengajuanId = null): string
    {
        $beritaAcara->loadMissing(['programStudi.kaprodi', 'approvals.user.tandaTangan', 'yudisiumEvent']);

        $programStudi = $beritaAcara->programStudi;

        $template = $this->templateUntuk($beritaAcara);

        $mahasiswaList = $beritaAcara->pengajuan()
            ->with(['user', 'dataBeritaAcara'])
            ->when($hanyaPengajuanId, fn ($query) => $query->whereKey($hanyaPengajuanId))
            ->get();

        $tabelMahasiswa = $this->buildTabelMahasiswa($mahasiswaList);

        $kaprodiData = $this->resolveApproverData($beritaAcara, 'kaprodi', $programStudi->kaprodi);
        $manitData = $this->resolveApproverData($beritaAcara, 'manit');
        $kadepData = $this->resolveApproverData($beritaAcara, 'kadep');

        $tanggalYudisium = $beritaAcara->yudisiumEvent?->tgl_yudisium
            ? Carbon::parse($beritaAcara->yudisiumEvent->tgl_yudisium)->locale('id')
            : null;

        $replacements = [
            '{{prodi}}' => $this->escape($programStudi->nama_prodi),
            // Nama prodi tanpa kode singkatan, untuk kalimat pembuka dan kolom tanda tangan
            '{{nama_prodi}}' => $this->escape(trim((string) preg_replace('/\s*\([A-Z]+\)\s*$/', '', $programStudi->nama_prodi))),
            '{{gelar}}' => $this->escape(self::GELAR_PER_PRODI[$programStudi->kode] ?? self::GELAR_BAWAAN),
            '{{hari_yudisium}}' => $this->escape($tanggalYudisium?->translatedFormat('l') ?? '-'),
            '{{tanggal_yudisium}}' => $this->escape($tanggalYudisium?->translatedFormat('j F Y') ?? '-'),
            '{{jam_yudisium}}' => $this->escape($tanggalYudisium?->format('H.i') ?? '-'),
            '{{periode}}' => $this->escape($beritaAcara->periode ?? '-'),
            '{{nomor_surat}}' => $this->escape($beritaAcara->nomor_surat ?? '-'),
            '{{tanggal_surat}}' => $this->escape($beritaAcara->tanggal_surat ?? '-'),
            '{{tabel_mahasiswa}}' => $tabelMahasiswa,
            '{{ttd_kaprodi}}' => $kaprodiData['signature'],
            '{{ttd_manit}}' => $manitData['signature'],
            '{{ttd_kadep}}' => $kadepData['signature'],
            '{{nama_kaprodi}}' => $this->escape($kaprodiData['nama']),
            '{{nama_manit}}' => $this->escape($manitData['nama']),
            '{{nama_kadep}}' => $this->escape($kadepData['nama']),
            '{{nip_kaprodi}}' => $this->escape($kaprodiData['nip']),
            '{{nip_manit}}' => $this->escape($manitData['nip']),
            '{{nip_kadep}}' => $this->escape($kadepData['nip']),
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    /**
     * BA yang masih bisa diubah memakai template prodi terbaru; setelah diajukan ke Kaprodi
     * memakai salinan yang dikunci saat itu.
     */
    private function templateUntuk(BeritaAcara $beritaAcara): string
    {
        if ($beritaAcara->template_html !== null && ! in_array($beritaAcara->status, BeritaAcara::STATUS_BISA_DIUBAH, true)) {
            return $beritaAcara->template_html;
        }

        return $beritaAcara->programStudi->berita_acara_template ?? self::templateBawaan();
    }

    public static function templateBawaan(): string
    {
        return file_get_contents(resource_path('views/berita-acara/default.blade.php'));
    }

    /**
     * Resolve signature HTML dan nama approver dari tabel berita_acara_approvals.
     *
     * @return array{signature: string, nama: string, nip: string}
     */
    private function resolveApproverData(BeritaAcara $beritaAcara, string $role, ?User $unapprovedFallbackUser = null): array
    {
        $approval = $beritaAcara->approvalForRole($role);
        $isApproved = $approval?->status === BeritaAcaraApproval::STATUS_APPROVED;

        if (! $isApproved) {
            return [
                'signature' => '',
                'nama' => $unapprovedFallbackUser?->nama ?? '-',
                'nip' => $unapprovedFallbackUser?->nomor_induk ?? '-',
            ];
        }

        $approverUser = $approval->user;
        $nama = $approval->approver_nama ?? $approverUser?->nama ?? '-';
        $signaturePath = $approval->signature_path ?? $approverUser?->tandaTangan?->getRawOriginal('file_path');

        return [
            'signature' => $signaturePath ? $this->buildSignatureImage($signaturePath) : '',
            'nama' => $nama,
            'nip' => $approverUser?->nomor_induk ?? '-',
        ];
    }

    /**
     * Tabel mahasiswa dengan kolom dan format seperti BA asli DTEDI.
     *
     * @param  Collection<int, PengajuanYudisium>  $mahasiswaList
     */
    private function buildTabelMahasiswa(Collection $mahasiswaList): string
    {
        if ($mahasiswaList->isEmpty()) {
            return '<p>Tidak ada mahasiswa yang memenuhi syarat.</p>';
        }

        $rows = '';
        foreach ($mahasiswaList as $index => $pengajuan) {
            $data = $pengajuan->dataBeritaAcara;
            $rows .= '<tr>';
            $rows .= '<td class="tengah">'.($index + 1).'</td>';
            $rows .= '<td>'.$this->escape($pengajuan->user->nama ?? '-').'</td>';
            $rows .= '<td>'.$this->nim($pengajuan->user->nomor_induk).'</td>';
            $rows .= '<td class="tengah">'.$this->escape($this->angka($data?->ipk)).'</td>';
            $rows .= '<td class="tengah">'.$this->escape($this->persen($data?->persen_nilai_d)).'</td>';
            $rows .= '<td class="tengah">'.$this->escape($this->teks($data?->sks_ditempuh)).'</td>';
            $rows .= '<td class="tengah">'.$this->escape($this->persen($data?->similarity_index)).'</td>';
            $rows .= '<td class="tengah">'.$this->escape($this->skorBahasaInggris($data?->jenis_tes_bahasa_inggris, $data?->skor_bahasa_inggris)).'</td>';
            $rows .= '<td>'.$this->sertifikatKegiatan($data?->sertifikat_kegiatan, $data?->sertifikat_level).'</td>';
            $rows .= '<td>'.$this->escape($this->judulPa($data?->status_judul_pa)).'</td>';
            $rows .= '<td>'.$this->escape($this->sertifikatKompetensi($data?->penerbit_sertifikat_kompetensi, $data?->sertifikat_kompetensi)).'</td>';
            $rows .= '<td>'.$this->escape($this->statusEtik($data?->status_bebas_pelanggaran, $data?->status_kode_etik)).'</td>';
            $rows .= '</tr>';
        }

        return '<table class="tabel-mahasiswa">
            <thead>
                <tr>
                    <th style="width: 3%;">No</th>
                    <th style="width: 14%;">Nama</th>
                    <th style="width: 10%;">NIM</th>
                    <th style="width: 5%;">IPK</th>
                    <th style="width: 5%;">Nilai D (%)</th>
                    <th style="width: 5%;">SKS yang di tempuh</th>
                    <th style="width: 7%;">Jumlah Similarity Indek (%)</th>
                    <th style="width: 8%;">Skor Kemampuan Bahasa Inggris</th>
                    <th style="width: 14%;">Sertifikat Kegiatan/ Kepanitiaan/ Kompetisi Level (Internasional/ Nasional/ Regional/ Lokal)</th>
                    <th style="width: 8%;">Judul PA disetujui / tidak</th>
                    <th style="width: 11%;">Sertifikat Kompetensi</th>
                    <th style="width: 10%;">Tidak sedang pemeriksaan/ Hukuman terkait kekerasan/ Pelanggaran Etik</th>
                </tr>
            </thead>
            <tbody>
                '.$rows.'
            </tbody>
        </table>';
    }

    /**
     * NIM dipotong setelah garis miring kedua (22/504193/ lalu SV/21607) seperti BA asli,
     * supaya tidak terpotong di tengah angka.
     */
    private function nim(?string $nim): string
    {
        if (blank($nim)) {
            return '-';
        }

        if (preg_match('#^([^/]+/[^/]+/)(.+)$#', $nim, $bagian)) {
            return $this->escape($bagian[1]).'<br>'.$this->escape($bagian[2]);
        }

        return $this->escape($nim);
    }

    private function teks(mixed $nilai): string
    {
        return $nilai === null || trim((string) $nilai) === '' ? '-' : (string) $nilai;
    }

    /**
     * IPK dua desimal dengan koma, seperti BA asli (3,85).
     */
    private function angka(mixed $nilai): string
    {
        return $nilai === null || $nilai === '' ? '-' : number_format((float) $nilai, 2, ',', '');
    }

    private function persen(mixed $nilai): string
    {
        if ($nilai === null || $nilai === '') {
            return '-';
        }

        return rtrim(rtrim(number_format((float) $nilai, 2, ',', ''), '0'), ',').'%';
    }

    private function skorBahasaInggris(?string $jenisTes, mixed $skor): string
    {
        if ($skor === null || $skor === '') {
            return '-';
        }

        return filled($jenisTes) ? "{$jenisTes}: {$skor}" : (string) $skor;
    }

    /**
     * Daftar sertifikat kegiatan "» tingkat-nama" per baris; tanpa daftar memakai isian sertifikat_level.
     *
     * @param  array<int, array{nama?: string, tingkat?: string}>|null  $kegiatan
     */
    private function sertifikatKegiatan(?array $kegiatan, ?string $sertifikatLevel): string
    {
        $baris = collect($kegiatan ?? [])
            ->map(fn (array $item): string => trim(implode('-', array_filter([$item['tingkat'] ?? '', $item['nama'] ?? '']))))
            ->filter()
            ->map(fn (string $item): string => '&raquo; '.$this->escape($item));

        if ($baris->isEmpty()) {
            return nl2br($this->escape($this->teks($sertifikatLevel)), false);
        }

        return $baris->implode('<br>');
    }

    private function judulPa(?string $status): string
    {
        return match ($status) {
            'disetujui' => 'disetujui',
            'tidak_disetujui' => 'tidak disetujui',
            default => $this->teks($status),
        };
    }

    /**
     * Kolom "Tidak sedang pemeriksaan/hukuman": "-" kalau bersih, seperti BA asli.
     */
    private function statusEtik(?bool $bebasPelanggaran, ?string $keterangan): string
    {
        if ($bebasPelanggaran !== false) {
            return '-';
        }

        return filled($keterangan) ? $keterangan : 'Sedang pemeriksaan/hukuman';
    }

    private function sertifikatKompetensi(?string $penerbit, ?string $sertifikat): string
    {
        if (blank($sertifikat)) {
            return '-';
        }

        return blank($penerbit) ? $sertifikat : "{$penerbit}-{$sertifikat}";
    }

    /**
     * Build signature image sebagai base64 data URI.
     */
    private function buildSignatureImage(string $filePath): string
    {
        if (! Storage::disk('public')->exists($filePath)) {
            return '';
        }

        $imageData = Storage::disk('public')->get($filePath);
        $base64 = base64_encode($imageData);
        $mimeType = Storage::disk('public')->mimeType($filePath);

        return '<img src="data:'.$this->escape($mimeType).';base64,'.$base64.'" alt="Tanda Tangan" />';
    }

    /**
     * Escape HTML untuk keamanan.
     */
    private function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}
