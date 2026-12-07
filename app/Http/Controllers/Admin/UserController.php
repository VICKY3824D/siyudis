<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\PencatatRiwayat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function __construct(private PencatatRiwayat $pencatat) {}

    public function index(Request $request)
    {
        $users = User::query()
            ->with('role')
            ->when($request->role_id, fn ($q) => $q->where('role_id', $request->role_id))
            ->paginate($request->integer('limit', 15));

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request)
    {
        $user = User::create([
            'nomor_induk' => 'STAFF-'.Str::random(8),
            'nama' => $request->nama,
            'email' => $request->email,
            'role_id' => $request->role_id,
            'program_studi_id' => $request->program_studi_id,
            'password' => bcrypt(Str::random(16)),
        ]);

        return new UserResource($user->load('role'));
    }

    public function show(User $user)
    {
        return new UserResource($user->load('role'));
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        $roleLama = $user->role?->name;
        $prodiLama = $user->programStudi?->nama_prodi;

        $user->update($request->validated());
        $user->load(['role', 'programStudi']);

        $this->catatPerubahanAkses($request->user(), $user, $roleLama, $prodiLama);

        return new UserResource($user);
    }

    /**
     * Catat perubahan role dan/atau prodi user ke riwayat (N-06).
     */
    private function catatPerubahanAkses(User $pelaku, User $user, ?string $roleLama, ?string $prodiLama): void
    {
        $perubahan = [];

        if ($roleLama !== $user->role?->name) {
            $perubahan['role'] = ['lama' => $roleLama, 'baru' => $user->role?->name];
        }

        if ($prodiLama !== $user->programStudi?->nama_prodi) {
            $perubahan['program_studi'] = ['lama' => $prodiLama, 'baru' => $user->programStudi?->nama_prodi];
        }

        if ($perubahan === []) {
            return;
        }

        $this->pencatat->catat(
            $pelaku,
            'akun',
            'perubahan_data',
            $user,
            "Role/prodi {$user->nama} diubah",
            null,
            $perubahan,
        );
    }

    public function destroy(User $user)
    {
        $hasActivePengajuan = DB::table('pengajuan_yudisium')
            ->where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->exists();

        if ($hasActivePengajuan) {
            return response()->json([
                'status' => 'error',
                'message' => 'User masih memiliki pengajuan yudisium yang sedang berjalan',
            ], 409);
        }

        $user->delete();

        return response()->json(null, 204);
    }
}
