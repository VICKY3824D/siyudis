<?php

use App\Models\Role;
use App\Models\User;

test('dokumentasi API terbuka di luar production', function () {
    $this->get('/docs/api')->assertOk();
});

test('dokumentasi API di production hanya untuk super admin', function (string $role, int $status) {
    app()->detectEnvironment(fn () => 'production');
    $user = User::factory()->create(['role_id' => Role::factory()->create(['name' => $role])->id]);

    $this->actingAs($user)->get('/docs/api')->assertStatus($status);
})->with([
    'super admin' => ['super_admin', 200],
    'staf akademik' => ['staf_akademik', 403],
]);

test('dokumentasi API di production tertutup untuk tamu', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('/docs/api')->assertForbidden();
});
