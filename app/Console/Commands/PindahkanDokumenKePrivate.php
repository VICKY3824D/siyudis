<?php

namespace App\Console\Commands;

use App\Models\PengajuanFieldValue;
use App\Services\DokumenPengajuan;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Memindahkan dokumen pengajuan lama dari disk public ke disk private (B2) dan
 * mengganti nilai field dari URL publik menjadi path private.
 */
#[Signature('dokumen:pindahkan-ke-private {--dry-run : Hanya tampilkan yang akan dipindahkan}')]
#[Description('Pindahkan dokumen pengajuan lama dari disk public ke disk private')]
class PindahkanDokumenKePrivate extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $dipindah = 0;
        $hilang = 0;

        PengajuanFieldValue::query()
            ->with('pengajuanYudisium:id,user_id')
            ->where('value', 'like', '%/storage/'.DokumenPengajuan::FOLDER.'/%')
            ->chunkById(100, function ($fieldValues) use ($dryRun, &$dipindah, &$hilang) {
                foreach ($fieldValues as $fieldValue) {
                    $pathPublik = DokumenPengajuan::FOLDER.'/'.str($fieldValue->value)->afterLast('/'.DokumenPengajuan::FOLDER.'/');

                    if (! Storage::disk('public')->exists($pathPublik)) {
                        $hilang++;
                        $this->warn("File tidak ditemukan untuk field value #{$fieldValue->id}: {$pathPublik}");

                        continue;
                    }

                    $pathPrivate = DokumenPengajuan::FOLDER.'/'.$fieldValue->pengajuanYudisium->user_id.'/'.basename($pathPublik);
                    $dipindah++;

                    if ($dryRun) {
                        $this->line("[dry-run] #{$fieldValue->id}: {$pathPublik} -> {$pathPrivate}");

                        continue;
                    }

                    Storage::disk(DokumenPengajuan::DISK)->writeStream($pathPrivate, Storage::disk('public')->readStream($pathPublik));
                    $fieldValue->update(['value' => $pathPrivate]);
                    Storage::disk('public')->delete($pathPublik);
                }
            });

        $this->info(($dryRun ? 'Akan dipindahkan' : 'Dipindahkan').": {$dipindah}, file tidak ditemukan: {$hilang}");

        return self::SUCCESS;
    }
}
