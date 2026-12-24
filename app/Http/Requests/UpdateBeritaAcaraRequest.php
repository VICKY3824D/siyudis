<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBeritaAcaraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Satu nomor hanya untuk satu BA, lintas prodi dan periode
            'nomor_surat' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('berita_acara', 'nomor_surat')->ignore($this->route('beritaAcara')),
            ],
            'tanggal_surat' => ['nullable', 'date'],
            'periode' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'nomor_surat.max' => 'Nomor surat tidak boleh lebih dari :max karakter.',
            'nomor_surat.unique' => 'Nomor surat sudah dipakai berita acara lain.',
            'tanggal_surat.date' => 'Tanggal surat harus berupa tanggal yang valid.',
            'periode.max' => 'Periode tidak boleh lebih dari :max karakter.',
        ];
    }
}
