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
     * Role mahasiswa hanya boleh dikirim ulang untuk user yang memang sudah mahasiswa.
     */
    public function rules(): array
    {
        $roleValid = $this->route('user')?->isMahasiswa()
            ? Rule::exists('roles', 'id')
            : Rule::exists('roles', 'id')->where(fn ($query) => $query->where('name', '!=', 'mahasiswa'));

        return [
            'nama' => ['sometimes', 'string', 'max:255'],
            'role_id' => ['sometimes', 'integer', $roleValid],
            'role_ids' => ['sometimes', 'array', 'min:1', 'max:2', new KombinasiRoleValid],
            'role_ids.*' => ['integer', 'distinct', $roleValid],
            'program_studi_id' => ['nullable', 'exists:program_studi,id'],
        ];
    }
}
