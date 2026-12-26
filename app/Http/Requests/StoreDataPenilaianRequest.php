<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDataPenilaianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Saat verifikasi cukup predikat; atribut lain boleh menyusul dan dicek lengkap sebelum draft dikirim.
     */
    public function rules(): array
    {
        return [
            'ipk' => ['nullable', 'numeric', 'min:0', 'max:4'],
            'persen_nilai_d' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sks_ditempuh' => ['nullable', 'integer', 'min:0'],
            'similarity_index' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'skor_bahasa_inggris' => ['nullable', 'integer', 'min:0'],
            'sertifikat_level' => ['nullable', 'string', 'max:255'],
            'status_judul_pa' => ['nullable', 'string', 'in:disetujui,tidak_disetujui'],
            'sertifikat_kompetensi' => ['nullable', 'string', 'max:255'],
            'status_bebas_pelanggaran' => ['nullable', 'boolean'],
            'predikat' => ['nullable', 'string', 'max:100'],
            'jenis_tes_bahasa_inggris' => ['nullable', 'string', 'max:100'],
            'judul_pa' => ['nullable', 'string', 'max:500'],
            'penerbit_sertifikat_kompetensi' => ['nullable', 'string', 'max:255'],
            'sertifikat_kegiatan' => ['nullable', 'array'],
            'sertifikat_kegiatan.*.nama' => ['required', 'string', 'max:255'],
            'sertifikat_kegiatan.*.tingkat' => ['required', 'string', 'max:100'],
            'status_kode_etik' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'ipk.required' => 'IPK wajib diisi.',
            'ipk.numeric' => 'IPK harus berupa angka.',
            'ipk.min' => 'IPK tidak boleh kurang dari :min.',
            'ipk.max' => 'IPK tidak boleh lebih dari :max.',

            'persen_nilai_d.required' => 'Persentase nilai D wajib diisi.',
            'persen_nilai_d.numeric' => 'Persentase nilai D harus berupa angka.',
            'persen_nilai_d.min' => 'Persentase nilai D tidak boleh kurang dari :min.',
            'persen_nilai_d.max' => 'Persentase nilai D tidak boleh lebih dari :max.',

            'sks_ditempuh.required' => 'SKS ditempuh wajib diisi.',
            'sks_ditempuh.integer' => 'SKS ditempuh harus berupa bilangan bulat.',
            'sks_ditempuh.min' => 'SKS ditempuh tidak boleh kurang dari :min.',

            'similarity_index.required' => 'Similarity index wajib diisi.',
            'similarity_index.numeric' => 'Similarity index harus berupa angka.',
            'similarity_index.min' => 'Similarity index tidak boleh kurang dari :min.',
            'similarity_index.max' => 'Similarity index tidak boleh lebih dari :max.',

            'skor_bahasa_inggris.required' => 'Skor bahasa Inggris wajib diisi.',
            'skor_bahasa_inggris.integer' => 'Skor bahasa Inggris harus berupa bilangan bulat.',
            'skor_bahasa_inggris.min' => 'Skor bahasa Inggris tidak boleh kurang dari :min.',

            'status_judul_pa.required' => 'Status judul PA wajib diisi.',
            'status_judul_pa.in' => 'Status judul PA harus berupa disetujui atau tidak_disetujui.',

            'status_bebas_pelanggaran.required' => 'Status bebas pelanggaran wajib diisi.',
            'status_bebas_pelanggaran.boolean' => 'Status bebas pelanggaran harus berupa true atau false.',
        ];
    }
}
