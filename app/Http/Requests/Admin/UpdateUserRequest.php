<?php

namespace App\Http\Requests\Admin;

use App\Rules\KombinasiRoleValid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `role_ids` untuk role ganda; `role_id` tunggal tetap diterima.
     */
    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'string', 'max:255'],
            'role_id' => ['sometimes', 'integer', Rule::exists('roles', 'id')],
            'role_ids' => ['sometimes', 'array', 'min:1', 'max:2', new KombinasiRoleValid],
            'role_ids.*' => ['integer', 'distinct', Rule::exists('roles', 'id')],
            'program_studi_id' => ['nullable', 'exists:program_studi,id'],
        ];
    }
}
