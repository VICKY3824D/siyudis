<?php

namespace App\Http\Controllers;

use App\Models\ProgramStudi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BeritaAcaraTemplateController extends Controller
{
    /**
     * Placeholder yang diperbolehkan dalam template.
     */
    private const ALLOWED_PLACEHOLDERS = [
        '{{prodi}}',
        '{{periode}}',
        '{{nomor_surat}}',
        '{{tanggal_surat}}',
        '{{tabel_mahasiswa}}',
        '{{ttd_kaprodi}}',
        '{{ttd_manit}}',
        '{{ttd_kadep}}',
        '{{nama_kaprodi}}',
        '{{nama_manit}}',
        '{{nama_kadep}}',
        '{{nama_prodi}}',
        '{{gelar}}',
        '{{hari_yudisium}}',
        '{{tanggal_yudisium}}',
        '{{jam_yudisium}}',
        '{{nip_kaprodi}}',
        '{{nip_manit}}',
        '{{nip_kadep}}',
    ];

    /**
     * Placeholder yang harus ada supaya BA lengkap: tabel mahasiswa serta nama dan
     * tanda tangan ketiga pejabat (SA-09).
     */
    private const REQUIRED_PLACEHOLDERS = [
        '{{tabel_mahasiswa}}',
        '{{ttd_kaprodi}}',
        '{{ttd_manit}}',
        '{{ttd_kadep}}',
        '{{nama_kaprodi}}',
        '{{nama_manit}}',
        '{{nama_kadep}}',
    ];

    /**
     * GET template berita acara untuk program studi. Status "default" berarti prodi
     * belum mengunggah template dan BA memakai template bawaan sistem.
     */
    public function show(ProgramStudi $prodi): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->dataTemplate($prodi),
        ]);
    }

    /**
     * Preview template dengan data contoh, tanpa menyimpan (SA-09).
     */
    public function preview(Request $request, ProgramStudi $prodi): JsonResponse
    {
        $template = $request->input('template', $prodi->berita_acara_template)
            ?? file_get_contents(resource_path('views/berita-acara/default.blade.php'));

        $contoh = [
            '{{prodi}}' => e($prodi->nama_prodi),
            '{{periode}}' => 'Contoh Periode',
            '{{nomor_surat}}' => '000/BA/CONTOH',
            '{{tanggal_surat}}' => now()->toDateString(),
            '{{tabel_mahasiswa}}' => '<table border="1"><tr><td>1</td><td>Nama Mahasiswa</td><td>NIM</td></tr></table>',
            '{{ttd_kaprodi}}' => '[tanda tangan Kaprodi]',
            '{{ttd_manit}}' => '[tanda tangan Manit]',
            '{{ttd_kadep}}' => '[tanda tangan Kadep]',
            '{{nama_kaprodi}}' => 'Nama Kaprodi',
            '{{nama_manit}}' => 'Nama Manit',
            '{{nama_kadep}}' => 'Nama Kadep',
            '{{nama_prodi}}' => e(trim((string) preg_replace('/\s*\([A-Z]+\)\s*$/', '', $prodi->nama_prodi))),
            '{{gelar}}' => 'Sarjana Terapan (contoh gelar)',
            '{{hari_yudisium}}' => 'Selasa',
            '{{tanggal_yudisium}}' => '30 Juni 2026',
            '{{jam_yudisium}}' => '09.00',
            '{{nip_kaprodi}}' => '000000000000000001',
            '{{nip_manit}}' => '000000000000000002',
            '{{nip_kadep}}' => '000000000000000003',
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'html' => str_replace(array_keys($contoh), array_values($contoh), $template),
            ],
        ]);
    }

    /**
     * PUT (update) template berita acara untuk program studi.
     */
    public function update(Request $request, ProgramStudi $prodi): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'template' => 'nullable|string',
            'file_name' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data tidak valid',
                'errors' => $validator->errors(),
            ], 422);
        }

        $template = $request->input('template');

        // Validasi: tolak tag <script>
        if ($template && stripos($template, '<script') !== false) {
            return response()->json([
                'status' => 'error',
                'message' => 'Template tidak boleh mengandung tag <script>',
            ], 422);
        }

        // Validasi: cek placeholder yang tidak dikenal (opsional warning)
        if ($template) {
            preg_match_all('/\{\{[^}]+\}\}/', $template, $matches);
            $usedPlaceholders = $matches[0] ?? [];
            $unknownPlaceholders = array_diff($usedPlaceholders, self::ALLOWED_PLACEHOLDERS);

            if (! empty($unknownPlaceholders)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Template mengandung placeholder yang tidak dikenal: '.implode(', ', $unknownPlaceholders),
                    'allowed_placeholders' => self::ALLOWED_PLACEHOLDERS,
                ], 422);
            }

            $missingPlaceholders = array_values(array_diff(self::REQUIRED_PLACEHOLDERS, $usedPlaceholders));

            if ($missingPlaceholders !== []) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Template belum memuat placeholder wajib: '.implode(', ', $missingPlaceholders),
                    'required_placeholders' => self::REQUIRED_PLACEHOLDERS,
                ], 422);
            }
        }

        // Tiap perubahan template menaikkan versi; BA terbit menyimpan versi yang dipakai (K-23)
        if ($template !== $prodi->berita_acara_template) {
            $prodi->berita_acara_template = $template;
            $prodi->berita_acara_template_versi++;
        }

        // Kembali ke template bawaan menghapus metadata file. Unggah ulang isi yang sama
        // dengan nama file lain hanya memperbarui metadata, tanpa menaikkan versi.
        $fileName = $template === null ? null : ($request->input('file_name') ?? $prodi->berita_acara_template_file_name);
        $prodi->berita_acara_template_file_name = $fileName;

        if ($prodi->isDirty()) {
            $prodi->berita_acara_template_updated_at = $template === null ? null : now();
            $prodi->save();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Template berita acara berhasil diperbarui',
            'data' => $this->dataTemplate($prodi),
        ]);
    }

    /**
     * @return array{template: ?string, file_name: ?string, updated_at: ?string, status_template: string, versi: int, allowed_placeholders: list<string>, required_placeholders: list<string>}
     */
    private function dataTemplate(ProgramStudi $prodi): array
    {
        return [
            'template' => $prodi->berita_acara_template,
            'file_name' => $prodi->berita_acara_template_file_name,
            'updated_at' => $prodi->berita_acara_template_updated_at?->toJSON(),
            'status_template' => $prodi->berita_acara_template ? 'aktif' : 'default',
            'versi' => $prodi->berita_acara_template_versi,
            'allowed_placeholders' => self::ALLOWED_PLACEHOLDERS,
            'required_placeholders' => self::REQUIRED_PLACEHOLDERS,
        ];
    }
}
