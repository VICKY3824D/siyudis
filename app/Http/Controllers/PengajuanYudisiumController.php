<?php

namespace App\Http\Controllers;

use App\Exceptions\AksiDitolakException;
use App\Http\Requests\StorePengajuanYudisiumRequest;
use App\Http\Requests\UpdatePengajuanYudisiumRequest;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\FormField;
use App\Models\PengajuanFieldValue;
use App\Models\PengajuanYudisium;
use App\Models\User;
use App\Models\YudisiumEvent;
use App\Services\DokumenPengajuan;
use App\Services\PencatatRiwayat;
use App\Services\TrackerPengajuanService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PengajuanYudisiumController extends Controller
{
    public function __construct(
        private PencatatRiwayat $pencatat,
        private TrackerPengajuanService $tracker,
    ) {}

    /**
     * Ambil struktur form dinamis (field pengajuan) sesuai event yudisium
     * yang sedang aktif untuk program studi mahasiswa yang login.
     */
    public function activeForm(Request $request): JsonResponse
    {
        $user = $request->user();

        // Dokumen khusus alih program tetap dikirim (ditandai khusus_alih_program) karena
        // mahasiswa yang memilih alih program baru diketahui saat mengisi form (MHS-03, K-40).
        $event = YudisiumEvent::with(['form.fields' => function ($query) use ($user) {
            $query->where('is_visible', true)
                ->berlakuUntuk($user->program_studi_id, $user->angkatan(), true)
                ->orderBy('order_position');
        }])
            ->sedangBerlangsung()
            ->latest('tgl_buka')
            ->first();

        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Belum ada periode yudisium yang aktif',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'event' => $event->only(['id', 'nama_event', 'periode', 'tgl_buka', 'tgl_tutup', 'tgl_yudisium']),
                'fields' => $event->form->fields,
            ],
        ]);
    }

    /**
     * Submit form pengajuan yudisium. Mahasiswa hanya punya satu pengajuan, kecuali yang diskors:
     * setelah masa skorsing selesai, dia mendaftar ulang dari awal di periode lain (MHS-12).
     */
    public function store(StorePengajuanYudisiumRequest $request): JsonResponse
    {
        $user = $request->user();

        $event = YudisiumEvent::with(['form.fields' => function ($query) use ($user, $request) {
            $query->berlakuUntuk($user->program_studi_id, $user->angkatan(), $request->boolean('alih_program'));
        }])
            ->findOrFail($request->integer('yudisium_event_id'));

        $this->pastikanBolehMendaftar($user, $event);

        if (! $event->isSedangBerlangsung()) {
            throw ValidationException::withMessages([
                'yudisium_event_id' => 'Periode yudisium ini sedang tidak dibuka untuk pengajuan.',
            ]);
        }

        $this->validateFieldValues($event, $request->array('field_values'), $user);

        try {
            $pengajuan = $this->simpanPengajuanBaru($user, $event, $this->normalisasiNilai($event, $request->array('field_values')));
        } catch (UniqueConstraintViolationException) {
            // Submit bersamaan dari akun yang sama: user_id + periode unik di pengajuan_yudisium (MHS-04)
            return response()->json([
                'status' => 'error',
                'message' => 'Anda sudah pernah submit pengajuan yudisium',
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan yudisium berhasil disubmit',
            'data' => [
                'pengajuan_id' => $pengajuan->id,
                'status' => $pengajuan->status,
            ],
        ], 201);
    }

    private function pastikanBolehMendaftar(User $user, YudisiumEvent $event): void
    {
        $pengajuanTerakhir = PengajuanYudisium::with('skorsingTerakhir')
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        if ($pengajuanTerakhir === null || $pengajuanTerakhir->bolehDaftarUlangDi($event)) {
            return;
        }

        $skorsing = $pengajuanTerakhir->status === PengajuanYudisium::STATUS_SKORSING ? $pengajuanTerakhir->skorsingTerakhir : null;

        throw new AksiDitolakException(match (true) {
            $skorsing !== null && ! $skorsing->sudahBerakhir() => 'Kamu masih dalam masa skorsing sampai '.$skorsing->tanggalBerakhirTeks().'.',
            $skorsing !== null => 'Daftar ulang setelah skorsing hanya bisa di periode berikutnya.',
            default => 'Anda sudah pernah submit pengajuan yudisium',
        });
    }

    /**
     * @param  array<int, array{form_field_id: int, value?: string|null}>  $fieldValues
     */
    private function simpanPengajuanBaru(User $user, YudisiumEvent $event, array $fieldValues): PengajuanYudisium
    {
        return DB::transaction(function () use ($user, $event, $fieldValues) {
            // Kunci baris user supaya dua submit bersamaan tidak sama-sama lolos pengecekan
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $this->pastikanBolehMendaftar($user, $event);

            $pengajuan = PengajuanYudisium::create([
                'user_id' => $user->id,
                'yudisium_event_id' => $event->id,
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            foreach ($fieldValues as $fieldValue) {
                PengajuanFieldValue::create([
                    'pengajuan_id' => $pengajuan->id,
                    'form_field_id' => $fieldValue['form_field_id'],
                    'value' => $fieldValue['value'] ?? null,
                ]);
            }

            return $pengajuan;
        });
    }

    /**
     * Update field_values pengajuan yang sudah ada. Baris `pengajuan_yudisium`
     * tetap satu (tidak dibuat baru) — hanya value tiap field yang di-upsert.
     *
     * Hanya boleh selama status masih `submitted` (belum disentuh staf akademik).
     */
    public function update(UpdatePengajuanYudisiumRequest $request): JsonResponse
    {
        $pengajuan = PengajuanYudisium::with(['yudisiumEvent.form.fields' => function ($query) use ($request) {
            $query->berlakuUntuk($request->user()->program_studi_id, $request->user()->angkatan(), $request->boolean('alih_program'));
        }, 'fieldValues'])
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->first();

        if (! $pengajuan) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda belum pernah submit pengajuan yudisium',
            ], 404);
        }

        $sedangDiperbaiki = $pengajuan->status === PengajuanYudisium::STATUS_DIKEMBALIKAN;

        if ($pengajuan->status !== PengajuanYudisium::STATUS_SUBMITTED && ! $sedangDiperbaiki) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan sudah mulai diproses staf akademik, tidak bisa diubah langsung. Gunakan alur konfirmasi data.',
            ], 409);
        }

        // Perbaikan pengajuan yang dikembalikan memakai form lama dan ditolak kalau periode sudah tutup (MHS-06, K-42)
        if ($sedangDiperbaiki && ! $pengajuan->yudisiumEvent->isSedangBerlangsung()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Periode yudisium sudah ditutup, pengajuan tidak dapat diperbaiki.',
            ], 409);
        }

        $pengajuan->load(['user.programStudi']);

        $this->validateFieldValues($pengajuan->yudisiumEvent, $request->array('field_values'), $request->user());

        $fieldValues = $this->normalisasiNilai($pengajuan->yudisiumEvent, $request->array('field_values'));

        $perubahanField = $this->pencatat->bandingkan(
            $pengajuan->fieldValues->mapWithKeys(fn (PengajuanFieldValue $fieldValue) => ["field_{$fieldValue->form_field_id}" => $fieldValue->value])->all(),
            collect($fieldValues)->mapWithKeys(fn (array $fieldValue) => ["field_{$fieldValue['form_field_id']}" => $fieldValue['value'] ?? null])->all(),
        );
        $jumlahPerubahan = count($perubahanField);

        DB::transaction(function () use ($pengajuan, $fieldValues, $sedangDiperbaiki) {
            // Setelah diperbaiki, pengajuan kembali ke antrean staf
            if ($sedangDiperbaiki) {
                $pengajuan->update(['status' => PengajuanYudisium::STATUS_SUBMITTED]);
            }

            foreach ($fieldValues as $fieldValue) {
                PengajuanFieldValue::updateOrCreate(
                    [
                        'pengajuan_id' => $pengajuan->id,
                        'form_field_id' => $fieldValue['form_field_id'],
                    ],
                    ['value' => $fieldValue['value'] ?? null]
                );
            }
        });

        if ($jumlahPerubahan > 0) {
            $namaMahasiswa = $pengajuan->user->nama ?? 'Unknown';
            $namaProdi = $pengajuan->user->programStudi?->label() ?? 'Unknown';

            $this->pencatat->catat(
                pelaku: $request->user(),
                modul: 'pengajuan_yudisium',
                jenis: 'perubahan_data',
                objek: $pengajuan,
                ringkasan: "Mahasiswa {$namaMahasiswa} ({$namaProdi}) memperbarui {$jumlahPerubahan} field pengajuan",
                perubahanField: $perubahanField
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan yudisium berhasil diperbarui',
            'data' => $pengajuan->fresh(['yudisiumEvent', 'fieldValues.formField']),
        ]);
    }

    /**
     * Cek status pengajuan milik mahasiswa yang sedang login.
     */
    public function me(Request $request): JsonResponse
    {
        $pengajuan = PengajuanYudisium::with(['yudisiumEvent', 'fieldValues.formField', 'dataBeritaAcara'])
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->first();

        if (! $pengajuan) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda belum pernah submit pengajuan yudisium',
            ], 404);
        }

        // Detail pengajuan sendiri: data, dokumen (dokumen_url per isian), dan tracker (MHS-05)
        return response()->json([
            'status' => 'success',
            'data' => [
                ...$pengajuan->toArray(),
                ...$this->infoSkorsing($pengajuan),
                ...$this->infoDaftarUlang($pengajuan),
                ...$this->tanggalTahapan($pengajuan),
                'tracker' => $this->tracker->untuk($pengajuan),
            ],
        ]);
    }

    /**
     * Tanggal selesai tiap tahap yang ditampilkan dashboard mahasiswa di bawah tanda selesai.
     * Persetujuan pejabat hanya diambil dari cycle BA yang sedang berjalan, jadi persetujuan
     * sebelum BA dikembalikan tidak ikut tampil.
     *
     * @return array{verified_at: string|null, student_confirmed_at: string|null, kaprodi_approved_at: string|null, manit_signed_at: string|null, kadep_signed_at: string|null}
     */
    private function tanggalTahapan(PengajuanYudisium $pengajuan): array
    {
        $beritaAcara = $pengajuan->beritaAcaraTerakhir();

        $disetujui = $beritaAcara?->approvals()
            ->where('cycle', $beritaAcara->current_cycle ?? 1)
            ->where('status', BeritaAcaraApproval::STATUS_APPROVED)
            ->pluck('acted_at', 'role');

        $dikonfirmasi = $beritaAcara?->pivot->status_konfirmasi === BeritaAcara::KONFIRMASI_DIKONFIRMASI;

        return [
            'verified_at' => $this->keIso($beritaAcara?->pivot->created_at),
            'student_confirmed_at' => $dikonfirmasi ? $this->keIso($beritaAcara->pivot->dikonfirmasi_at) : null,
            'kaprodi_approved_at' => $this->keIso($disetujui?->get('kaprodi')),
            'manit_signed_at' => $this->keIso($disetujui?->get('manit')),
            'kadep_signed_at' => $this->keIso($disetujui?->get('kadep')),
        ];
    }

    private function keIso(mixed $tanggal): ?string
    {
        return $tanggal ? Carbon::parse($tanggal)->toISOString() : null;
    }

    /**
     * FE memakai bisa_mengajukan untuk membuka form pendaftaran baru walau mahasiswa sudah punya
     * pengajuan (daftar ulang), dan is_post_suspension untuk banner daftar ulang setelah skorsing.
     *
     * @return array{bisa_mengajukan: bool, is_post_suspension: bool}
     */
    private function infoDaftarUlang(PengajuanYudisium $pengajuan): array
    {
        $periode = YudisiumEvent::periodeUtama();
        $bisaMengajukan = $periode !== null
            && $periode->isSedangBerlangsung()
            && $pengajuan->bolehDaftarUlangDi($periode);

        return [
            'bisa_mengajukan' => $bisaMengajukan,
            'is_post_suspension' => $bisaMengajukan && $pengajuan->status === PengajuanYudisium::STATUS_SKORSING,
        ];
    }

    /**
     * Field skorsing dalam format yang dibaca FE (getSuspensionInfo). Akun tetap aktif, jadi FE
     * mengenali skorsing dari is_skorsing.
     *
     * @return array{is_skorsing: bool, skorsing_selesai_at: string|null, durasi_skorsing: string|null, alasan_skorsing: string|null}
     */
    private function infoSkorsing(PengajuanYudisium $pengajuan): array
    {
        $skorsing = $pengajuan->status === PengajuanYudisium::STATUS_SKORSING ? $pengajuan->skorsingTerakhir : null;
        $berjalan = $skorsing !== null && ! $skorsing->sudahBerakhir();

        return [
            'is_skorsing' => $berjalan,
            'skorsing_selesai_at' => $berjalan ? $skorsing->tanggal_berakhir->toDateString() : null,
            'durasi_skorsing' => $berjalan ? "{$skorsing->durasi} {$skorsing->satuan}" : null,
            'alasan_skorsing' => $berjalan ? $skorsing->alasan : null,
        ];
    }

    /**
     * Simpan nomor WA dalam format +62 (usulan T-19).
     *
     * @param  array<int, array{form_field_id: int, value?: string|null}>  $fieldValues
     * @return array<int, array{form_field_id: int, value?: string|null}>
     */
    private function normalisasiNilai(YudisiumEvent $event, array $fieldValues): array
    {
        $fieldNomorWa = $event->form->fields->first(fn (FormField $field) => $field->isNomorWa());

        return array_map(function (array $fieldValue) use ($fieldNomorWa) {
            if ($fieldNomorWa && (int) $fieldValue['form_field_id'] === $fieldNomorWa->id && filled($fieldValue['value'] ?? null)) {
                $fieldValue['value'] = FormField::normalisasiNomorWa($fieldValue['value']);
            }

            return $fieldValue;
        }, $fieldValues);
    }

    /**
     * Validasi field_values terhadap field wajib & tipe data pada form yang aktif.
     *
     * @param  array<int, array{form_field_id: int, value: mixed}>  $fieldValues
     */
    private function validateFieldValues(YudisiumEvent $event, array $fieldValues, User $user): void
    {
        $submitted = collect($fieldValues)->keyBy('form_field_id');
        $errors = [];
        $applicableFieldIds = $event->form->fields->pluck('id');

        // Tolak field_values yang menunjuk field di luar form ini atau di luar
        // prodi mahasiswa (mis. field khusus prodi lain).
        foreach ($submitted->keys() as $fieldId) {
            if (! $applicableFieldIds->contains($fieldId)) {
                $errors["field_{$fieldId}"] = 'Field tidak berlaku untuk form/program studi Anda';
            }
        }

        foreach ($event->form->fields as $field) {
            $value = $submitted->get($field->id)['value'] ?? null;

            if ($field->is_required && ($value === null || $value === '')) {
                $errors["field_{$field->id}"] = "{$field->field_name} wajib diisi";

                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            $error = match ($field->data_type) {
                'number' => is_numeric($value) ? null : "{$field->field_name} harus berupa angka",
                'freetext' => $field->isNomorWa() && FormField::normalisasiNomorWa($value) === null
                    ? "{$field->field_name} harus diawali 8 tanpa 0 di depan, 9 sampai 13 digit"
                    : null,
                'single_option' => in_array($value, $field->options ?? [], true) ? null : "{$field->field_name} tidak sesuai pilihan yang tersedia",
                'link' => filter_var($value, FILTER_VALIDATE_URL) ? null : "{$field->field_name} harus berupa URL yang valid",
                'pdf', 'image' => DokumenPengajuan::milikUser($value, $user) ? null : "{$field->field_name} harus berupa file hasil upload Anda",
                default => null,
            };

            if ($error) {
                $errors["field_{$field->id}"] = $error;
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }
}
