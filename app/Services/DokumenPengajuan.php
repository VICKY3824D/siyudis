<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Penyimpanan dokumen pengajuan di disk private (B2). Nilai field dokumen menyimpan
 * path relatif di disk ini, bukan URL publik; file dibuka lewat endpoint berotorisasi.
 */
class DokumenPengajuan
{
    public const DISK = 'local';

    public const FOLDER = 'pengajuan-dokumen';

    public static function simpan(UploadedFile $file, User $user): string
    {
        return $file->store(self::folderUser($user), self::DISK);
    }

    /**
     * Path hasil upload user ini dan file-nya masih ada.
     */
    public static function milikUser(mixed $value, User $user): bool
    {
        return is_string($value)
            && str_starts_with($value, self::folderUser($user).'/')
            && ! str_contains($value, '..')
            && Storage::disk(self::DISK)->exists($value);
    }

    public static function isPathPrivate(?string $value): bool
    {
        return is_string($value) && str_starts_with($value, self::FOLDER.'/') && ! str_contains($value, '..');
    }

    public static function folderUser(User $user): string
    {
        return self::FOLDER.'/'.$user->id;
    }
}
