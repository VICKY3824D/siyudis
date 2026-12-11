<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    /**
     * Mengembalikan Auth URL Google ke Frontend.
     */
    public function redirectToGoogle(): JsonResponse
    {
        $url = Socialite::driver('google')
            ->stateless()
            ->redirect()
            ->getTargetUrl();

        return response()->json([
            'status' => 'success',
            'url' => $url,
        ]);
    }

    /**
     * Memproses callback OAuth dari Google & menerbitkan token Sanctum.
     */
    public function handleGoogleCallback(Request $request): JsonResponse
    {
        try {
            /** @var \Laravel\Socialite\Two\User $googleUser */
            $googleUser = Socialite::driver('google')->stateless()->user();
            $email = $googleUser->getEmail();

            // Validasi Domain Email UGM
            $domainDiizinkan = config('siyudis.email_domains');

            if (! in_array(Str::after($email, '@'), $domainDiizinkan, true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Login gagal. Wajib menggunakan akun email resmi UGM (@'.implode(' / @', $domainDiizinkan).').',
                ], 403);
            }

            // Cocokkan google_id dulu; email hanya untuk akun yang belum terhubung ke Google (N-04)
            $user = User::where('google_id', $googleUser->getId())->first()
                ?? User::where('email', $email)->whereNull('google_id')->first();

            if (! $user && User::where('email', $email)->exists()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Email ini sudah terhubung dengan akun Google lain. Hubungi admin.',
                ], 409);
            }

            if ($user && ! $user->is_active) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akun Anda dinonaktifkan. Hubungi admin.',
                ], 403);
            }

            if (! $user) {
                // Ambil NIM/NIP sementara dari prefix email jika user baru
                $nomorInduk = explode('@', $email)[0];

                $user = User::create([
                    'nomor_induk' => $nomorInduk,
                    'nama' => $googleUser->getName(),
                    'email' => $email,
                    'google_id' => $googleUser->getId(),
                    'avatar' => $googleUser->getAvatar(),
                    'role_id' => Role::where('name', 'mahasiswa')->value('id'),
                ]);
            } else {
                // Hubungkan google_id saat login pertama; foto Google hanya dipakai kalau user belum punya foto
                $user->update([
                    'google_id' => $user->google_id ?? $googleUser->getId(),
                    'avatar' => $user->avatar ?? $googleUser->getAvatar(),
                ]);
            }

            // Terbitkan Sanctum Bearer Token
            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'status' => 'success',
                'message' => 'Login berhasil',
                'data' => [
                    'user' => $user->load(['programStudi', 'role', 'roles']),
                    'token' => $token,
                    'token_type' => 'Bearer',
                ],
            ]);

        } catch (Exception $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'Autentikasi Google gagal. Silakan coba login ulang.',
            ], 500);
        }
    }

    /**
     * Logout & hapus token aktif.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Berhasil logout',
        ]);
    }
}
