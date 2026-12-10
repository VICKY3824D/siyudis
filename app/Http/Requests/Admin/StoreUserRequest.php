<?php

namespace App\Http\Requests\Admin;

use App\Rules\KombinasiRoleValid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Isi `role_ids` (role ganda staf + super admin) atau `role_id` tunggal.
     */
    public function rules(): array
    {
        $bukanMahasiswa = Rule::exists('roles', 'id')->where(fn ($query) => $query->where('name', '!=', 'mahasiswa'));

        return [
            'nama' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role_id' => ['required_without:role_ids', 'integer', $bukanMahasiswa],
            'role_ids' => ['required_without:role_id', 'array', 'min:1', 'max:2', new KombinasiRoleValid],
            'role_ids.*' => ['integer', 'distinct', $bukanMahasiswa],
            'program_studi_id' => ['nullable', 'exists:program_studi,id'],
        ];
    }
}
