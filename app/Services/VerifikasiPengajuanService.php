<?php

namespace App\Services;

use App\Exceptions\AksiDitolakException;
use App\Models\BeritaAcara;
use App\Models\FormField;
use App\Models\NotificationLog;
use App\Models\PengajuanFieldValue;
use App\Models\PengajuanYudisium;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi pengajuan oleh staf akademik: kembalikan ke mahasiswa (STF-05)
 * dan edit langsung data/file (STF-06).
 */
class VerifikasiPengajuanService
{
    /**
     * Status yang boleh dikembalikan ke mahasiswa: sebelum data ditandai benar.
     *
     * @var list<string>
     */
    private const STATUS_BISA_DIKEMBALIKAN = ['submitted', 'checking_akademik'];

    public function __construct(
        private PencatatRiwayat $pencatat,
        private PengirimNotifikasi $notifikasi,
    ) {}

    public function kembalikan(User $staf, PengajuanYudisium $pengajuan, string $catatan): PengajuanYudisium
    {
        if (! in_array($pengajuan->status, self::STATUS_BISA_DIKEMBALIKAN, true)) {
            throw new AksiDitolakException("Pengajuan dengan status {$pengajuan->status} tidak dapat dikembalikan.");
        }

        $pengajuan->update([
            'status' => PengajuanYudisium::STATUS_DIKEMBALIKAN,
            'catatan_pengembalian' => $catatan,
            'dikembalikan_at' => now(),
            'dikembalikan_by' => $staf->id,
        ]);

        $this->pencatat->catat(
            $staf,
            'pengajuan_yudisium',
            'dikembalikan',
            $pengajuan,
            "Pengajuan {$pengajuan->user?->nama} dikembalikan untuk diperbaiki",
            $catatan,
        );

        $this->notifikasi->kirim(
            $pengajuan->user,
            NotificationLog::JENIS_PENGAJUAN_DIKEMBALIKAN,
            'Pengajuan yudisium dikembalikan',
            "Pengajuan yudisium kamu dikembalikan staf akademik untuk diperbaiki.\n\nCatatan: {$catatan}",
            $pengajuan,
        );

        return $pengajuan;
    }

    /**
     * Edit langsung identitas dan/atau file pengganti oleh staf. File lama tidak
     * dihapus; path lama dan baru tercatat di riwayat.
     *
     * @param  array<int, array{form_field_id: int, value?: string|null}>  $fieldValues
     */
    public function ubahData(User $staf, PengajuanYudisium $pengajuan, array $fieldValues): PengajuanYudisium
    {
        if (! in_array($pengajuan->status, PengajuanYudisium::STATUS_BISA_DIEDIT_STAF, true)) {
            throw new AksiDitolakException("Pengajuan dengan status {$pengajuan->status} tidak dapat diubah datanya.");
        }

        $pengajuan->loadMissing(['user', 'yudisiumEvent.form.fields', 'fieldValues']);
        $fields = $pengajuan->yudisiumEvent->form->fields->keyBy('id');
        $nilaiLama = $pengajuan->fieldValues->pluck('value', 'form_field_id');

        $perubahan = [];
        $errors = [];

        foreach ($fieldValues as $fieldValue) {
            $field = $fields->get((int) $fieldValue['form_field_id']);
            $nilai = $fieldValue['value'] ?? null;

            if (! $field) {
                $errors["field_{$fieldValue['form_field_id']}"] = 'Field tidak berlaku untuk form pengajuan ini';

                continue;
            }

            $nilai = $this->normalisasiNilai($field, $nilai, $staf, $pengajuan->user, $errors);
            $lama = $nilaiLama->get($field->id);

            if ($lama !== $nilai) {
                $perubahan[$field->id] = ['field' => $field, 'lama' => $lama, 'baru' => $nilai];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($pengajuan, $perubahan) {
            foreach ($perubahan as $fieldId => $nilai) {
                PengajuanFieldValue::updateOrCreate(
                    ['pengajuan_id' => $pengajuan->id, 'form_field_id' => $fieldId],
                    ['value' => $nilai['baru']],
                );
            }
        });

        if ($perubahan !== []) {
            $this->pencatat->catat(
                $staf,
                'pengajuan_yudisium',
                'perubahan_data',
                $pengajuan,
                'Staf akademik mengubah '.count($perubahan)." isian pengajuan {$pengajuan->user?->nama}",
                null,
                collect($perubahan)->mapWithKeys(fn (array $nilai) => [
                    $nilai['field']->field_name => ['lama' => $nilai['lama'], 'baru' => $nilai['baru']],
                ])->all(),
            );
        }

        return $pengajuan->fresh(['fieldValues.formField']);
    }

    /**
     * Mahasiswa yang datanya ditandai benar otomatis masuk BA prodinya pada periode yang
     * sama selama BA masih draft atau dikembalikan pejabat (usulan T-29, T-27). Kalau BA sudah diajukan, sedang approval,
     * atau terbit, mahasiswa tidak dimasukkan dan menunggu periode berikutnya.
     */
    public function masukkanKeBeritaAcara(PengajuanYudisium $pengajuan): ?BeritaAcara
    {
        if ($pengajuan->sudahDigantiPendaftaranBaru()) {
            return null;
        }

        $pengajuan->loadMissing('user');

        $beritaAcara = BeritaAcara::query()
            ->where('yudisium_event_id', $pengajuan->yudisium_event_id)
            ->where('program_studi_id', $pengajuan->user?->program_studi_id)
            ->whereIn('status', BeritaAcara::STATUS_BISA_DIUBAH)
            ->first();

        $beritaAcara?->pengajuan()->syncWithoutDetaching([$pengajuan->id]);

        return $beritaAcara;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function normalisasiNilai(FormField $field, ?string $nilai, User $staf, User $mahasiswa, array &$errors): ?string
    {
        if ($nilai === null || $nilai === '') {
            if ($field->is_required) {
                $errors["field_{$field->id}"] = "{$field->field_name} wajib diisi";
            }

            return null;
        }

        if (in_array($field->data_type, FormField::TIPE_UNGGAH, true)
            && ! DokumenPengajuan::milikUser($nilai, $staf)
            && ! DokumenPengajuan::milikUser($nilai, $mahasiswa)) {
            $errors["field_{$field->id}"] = "{$field->field_name} harus berupa file hasil upload";
        }

        if ($field->data_type === 'link' && ! filter_var($nilai, FILTER_VALIDATE_URL)) {
            $errors["field_{$field->id}"] = "{$field->field_name} harus berupa URL yang valid";
        }

        if ($field->isNomorWa()) {
            $nomor = FormField::normalisasiNomorWa($nilai);

            if ($nomor === null) {
                $errors["field_{$field->id}"] = "{$field->field_name} harus diawali 8 tanpa 0 di depan, 9 sampai 13 digit";
            }

            return $nomor;
        }

        return $nilai;
    }
}
