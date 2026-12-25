<?php

namespace App\Services;

use App\Exceptions\AksiDitolakException;
use App\Models\BeritaAcara;
use App\Models\Form;
use App\Models\ProgramStudi;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Siklus periode yudisium (STF-02): periode langsung aktif, beberapa periode boleh aktif
 * asal tanggalnya tidak bertabrakan, form yang dipakai otomatis form terbaru, dan draft BA
 * untuk keempat prodi dibuat dalam transaksi yang sama.
 */
class YudisiumEventService
{
    public const OVERLAP_MESSAGE = 'Event aktif tumpang tindih dengan periode yudisium lain';

    public const BELUM_ADA_FORM = 'Belum ada form pendaftaran. Buat form terlebih dahulu.';

    /** @var list<string> */
    public const KODE_PRODI = ['TRPL', 'TRI', 'TRE', 'TRIK'];

    public function __construct(private PencatatRiwayat $pencatat) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function buat(User $pelaku, array $data): YudisiumEvent
    {
        $data['is_active'] = true;

        $this->pastikanTidakBertabrakan(null, $data['tgl_buka'], $data['tgl_tutup']);

        $formTerbaru = Form::query()->where('is_snapshot', false)->latest('id')->first()
            ?? throw new AksiDitolakException(self::BELUM_ADA_FORM, 422);
        $programStudi = $this->ambilProdiWajib();

        $event = DB::transaction(function () use ($pelaku, $data, $programStudi, $formTerbaru) {
            $data['form_id'] = $formTerbaru->buatSnapshot()->id;
            $event = YudisiumEvent::create($data);

            foreach ($programStudi as $prodi) {
                BeritaAcara::create([
                    'yudisium_event_id' => $event->id,
                    'program_studi_id' => $prodi->id,
                    'periode' => $event->periode,
                    'status' => 'draft',
                    'diajukan_by' => $pelaku->id,
                ]);
            }

            return $event;
        });

        $this->pencatat->catat(
            $pelaku,
            'periode',
            'perubahan_data',
            $event,
            "Periode {$event->nama_event} ({$event->periode}) dibuat",
        );

        return $event;
    }

    /**
     * Perbarui periode. Menutup periode cukup dengan is_active = false.
     *
     * @param  array<string, mixed>  $data
     */
    public function perbarui(User $pelaku, YudisiumEvent $event, array $data): YudisiumEvent
    {
        $akanAktif = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $event->is_active;

        if ($akanAktif) {
            $this->pastikanTidakBertabrakan(
                $event,
                $data['tgl_buka'] ?? $event->tgl_buka,
                $data['tgl_tutup'] ?? $event->tgl_tutup,
            );
        }

        $nilaiLama = $event->only(array_keys($data));
        $event->update($data);

        $perubahan = collect($event->getChanges())
            ->except('updated_at')
            ->mapWithKeys(fn ($nilaiBaru, string $field) => [
                $field => ['lama' => $nilaiLama[$field] ?? null, 'baru' => $nilaiBaru],
            ])
            ->all();

        if ($perubahan !== []) {
            $ditutup = array_key_exists('is_active', $perubahan) && ! $event->is_active;

            $this->pencatat->catat(
                $pelaku,
                'periode',
                'perubahan_data',
                $event,
                "Periode {$event->nama_event} ({$event->periode}) ".($ditutup ? 'ditutup' : 'diperbarui'),
                null,
                $perubahan,
            );
        }

        return $event;
    }

    /**
     * Periode aktif lain boleh ada, asal rentang tanggalnya tidak bertabrakan.
     */
    private function pastikanTidakBertabrakan(?YudisiumEvent $kecuali, mixed $tglBuka, mixed $tglTutup): void
    {
        $tumpangTindih = YudisiumEvent::query()
            ->where('is_active', true)
            ->when($kecuali, fn ($query) => $query->whereKeyNot($kecuali->id))
            ->where('tgl_buka', '<=', $tglTutup)
            ->where('tgl_tutup', '>=', $tglBuka)
            ->exists();

        if ($tumpangTindih) {
            throw new AksiDitolakException(self::OVERLAP_MESSAGE);
        }
    }

    /**
     * @return Collection<int, ProgramStudi>
     */
    private function ambilProdiWajib(): Collection
    {
        $programStudi = ProgramStudi::where(function ($query) {
            foreach (self::KODE_PRODI as $kode) {
                $query->orWhere('nama_prodi', 'like', "%({$kode})%");
            }
        })->get();

        if ($programStudi->count() !== count(self::KODE_PRODI)) {
            $ditemukan = $programStudi->map(fn (ProgramStudi $prodi) => $prodi->kode)->all();

            throw new AksiDitolakException(
                'Tidak dapat membuat periode: program studi tidak lengkap',
                422,
                ['missing_prodi' => array_values(array_diff(self::KODE_PRODI, $ditemukan))],
            );
        }

        return $programStudi;
    }
}
