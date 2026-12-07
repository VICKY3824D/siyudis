<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDosenPembimbingRequest extends FormRequest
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
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'nip' => ['sometimes', 'nullable', 'string', 'max:50', Rule::unique('dosen_pembimbing', 'nip')->ignore($this->route('dosenPembimbing'))],
            'program_studi_id' => ['sometimes', 'nullable', 'integer', Rule::exists('program_studi', 'id')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
