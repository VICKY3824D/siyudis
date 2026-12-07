<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\RiwayatPerubahan;
use App\Models\User;
use App\Services\UserAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function __construct(private UserAccessService $userAccess) {}

    /**
     * Daftar pengguna dengan filter role, status aktif, dan pencarian nama/email/NIM (SA-01).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $users = User::query()
            ->with(['role', 'programStudi'])
            ->when($request->role_id, fn ($q) => $q->where('role_id', $request->role_id))
            ->when($request->filled('role'), fn ($q) => $q->whereHas('role', fn ($role) => $role->where('name', $request->string('role'))))
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $keyword = $request->string('q');

                $q->where(function ($search) use ($keyword) {
                    $search->where('nama', 'like', "%{$keyword}%")
                        ->orWhere('email', 'like', "%{$keyword}%")
                        ->orWhere('nomor_induk', 'like', "%{$keyword}%");
                });
            })
            ->orderBy('nama')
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
        return new UserResource($user->load(['role', 'programStudi']));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $user = $this->userAccess->ubahAkses($request->user(), $user, $request->validated());

        return new UserResource($user);
    }

    /**
     * Aktifkan atau nonaktifkan akun (SA-03).
     */
    public function updateStatus(UpdateUserStatusRequest $request, User $user): UserResource
    {
        $user = $this->userAccess->ubahStatus($request->user(), $user, $request->boolean('is_active'));

        return new UserResource($user);
    }

    /**
     * Riwayat aktivitas terbaru akun, sebagai pelaku maupun sasaran (SA-04).
     */
    public function riwayat(Request $request, User $user): JsonResponse
    {
        $riwayat = RiwayatPerubahan::query()
            ->with('detail')
            ->where(fn ($query) => $query->where('user_id', $user->id)->orWhere('target_user_id', $user->id))
            ->latest()
            ->latest('id')
            ->limit(min(max($request->integer('limit', 4), 1), 50))
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $riwayat,
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->userAccess->hapus($request->user(), $user);

        return response()->json(null, 204);
    }
}
