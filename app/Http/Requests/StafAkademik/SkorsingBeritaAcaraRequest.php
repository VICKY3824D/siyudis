<?php

namespace App\Http\Requests\StafAkademik;

use App\Models\BeritaAcara;
use App\Models\Skorsing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SkorsingBeritaAcaraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'pengajuan_ids' => ['required', 'array', 'min:1'],
            'pengajuan_ids.*' => ['required', 'integer', 'distinct'],
            'durasi' => ['required', 'integer', 'min:1', 'max:999'],
            'satuan' => ['required', Rule::in(Skorsing::SATUAN)],
            'tanggal_berakhir' => ['nullable', 'date'],
            'alasan' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * Tanggal berakhir yang diedit manual tidak boleh sebelum tanggal dokumen BA.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var BeritaAcara $beritaAcara */
                $beritaAcara = $this->route('beritaAcara');

                if (! $this->filled('tanggal_berakhir') || $beritaAcara->tanggal_surat === null || $validator->errors()->has('tanggal_berakhir')) {
                    return;
                }

                if (Carbon::parse($this->input('tanggal_berakhir'))->lt($beritaAcara->tanggal_surat)) {
                    $validator->errors()->add('tanggal_berakhir', 'Tanggal berakhir skorsing tidak boleh sebelum tanggal dokumen berita acara.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pengajuan_ids.required' => 'Pilih minimal satu mahasiswa.',
            'pengajuan_ids.min' => 'Pilih minimal satu mahasiswa.',
            'durasi.required' => 'Durasi skorsing wajib diisi.',
            'durasi.integer' => 'Durasi skorsing harus berupa bilangan bulat.',
            'durasi.min' => 'Durasi skorsing minimal :min.',
            'satuan.required' => 'Satuan durasi wajib dipilih.',
            'satuan.in' => 'Satuan durasi harus hari, minggu, bulan, atau tahun.',
            'tanggal_berakhir.date' => 'Format tanggal berakhir tidak valid.',
            'alasan.required' => 'Keterangan atau alasan skorsing wajib diisi.',
        ];
    }
}
