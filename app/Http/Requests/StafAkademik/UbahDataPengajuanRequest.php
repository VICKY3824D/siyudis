<?php

namespace App\Http\Requests\StafAkademik;

use Illuminate\Foundation\Http\FormRequest;

class UbahDataPengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'field_values' => ['required', 'array', 'min:1'],
            'field_values.*.form_field_id' => ['required', 'integer'],
            'field_values.*.value' => ['nullable', 'string'],
        ];
    }
}
