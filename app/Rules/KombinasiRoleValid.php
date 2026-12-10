<?php

namespace App\Rules;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Lebih dari satu role hanya boleh untuk pasangan staf akademik + super admin.
 */
class KombinasiRoleValid implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || count(array_unique($value)) < 2) {
            return;
        }

        $namaRole = Role::query()->whereKey($value)->pluck('name')->sort()->values()->all();
        $roleGanda = collect(User::ROLE_GANDA)->sort()->values()->all();

        if ($namaRole !== $roleGanda) {
            $fail('Role ganda hanya boleh staf akademik dan super admin.');
        }
    }
}
