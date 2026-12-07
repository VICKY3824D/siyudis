<?php

namespace App\Http\Requests;

use App\Models\FormField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateFormFieldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'program_studi_id' => 'sometimes|nullable|integer|exists:program_studi,id',
            'field_name' => 'sometimes|required|string|max:255',
            'field_desc' => 'nullable|string',
            'data_type' => 'sometimes|required|in:freetext,pdf,link,image,number,single_option',
            'section' => 'nullable|in:identitas,dokumen',
            'options' => 'nullable|array',
            'sumber_opsi' => 'nullable|in:program_studi,dosen_pembimbing',
            'angkatan' => 'nullable|array',
            'angkatan.*' => 'integer|between:2000,2100',
            'khusus_alih_program' => 'boolean',
            'is_required' => 'boolean',
            'is_visible' => 'boolean',
            'order_position' => 'nullable|integer',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('angkatan') && $this->input('angkatan') === []) {
            $this->merge(['angkatan' => null]);
        }
    }

    /**
     * Unggah dokumen hanya di Dokumen Persyaratan dan Identitas hanya bertipe teks (K-38).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->filled('section')) {
                    return;
                }

                $dataType = $this->input('data_type', $this->route('field')?->data_type);

                if ($this->input('section') !== FormField::sectionUntukTipe($dataType)) {
                    $validator->errors()->add('section', 'Unggah dokumen hanya boleh di Dokumen Persyaratan, dan Identitas hanya bertipe teks.');
                }
            },
        ];
    }
}
