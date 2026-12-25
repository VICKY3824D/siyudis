<?php

namespace App\Http\Requests\Admin;

use App\Models\Skorsing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Skorsing dari popout super admin. Satuan dari FE boleh berhuruf besar (misalnya "Bulan").
 */
class SkorsingMahasiswaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('satuan'))) {
            $this->merge(['satuan' => strtolower(trim($this->input('satuan')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'integer', 'exists:users,id'],
            'durasi' => ['required', 'integer', 'min:1', 'max:999'],
            'satuan' => ['required', Rule::in(Skorsing::SATUAN)],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_berakhir' => ['nullable', 'date'],
            'alasan' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pilih mahasiswa yang diskorsing.',
            'durasi.required' => 'Durasi skorsing wajib diisi.',
            'durasi.integer' => 'Durasi skorsing harus berupa bilangan bulat.',
            'durasi.min' => 'Durasi skorsing minimal :min.',
            'satuan.required' => 'Satuan durasi wajib dipilih.',
            'satuan.in' => 'Satuan durasi harus hari, minggu, bulan, atau tahun.',
            'alasan.required' => 'Keterangan atau alasan skorsing wajib diisi.',
        ];
    }
}
