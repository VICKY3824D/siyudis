<?php

use App\Jobs\KirimNotifikasiJob;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\NotificationLog;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\TandaTangan;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Queue::fake();

    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->prodi = ProgramStudi::factory()->create();
    $this->mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => $this->prodi->id,
    ]);
    $this->event = YudisiumEvent::factory()->create();
    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'submitted',
    ]);
});

function logEmail(string $jenis): ?NotificationLog
{
    return NotificationLog::where('jenis', $jenis)->where('kanal', 'email')->first();
}

test('pengajuan dikembalikan mengirim notifikasi ke mahasiswa (GLB-08)', function () {
    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/kembalikan", ['catatan' => 'Transkrip buram'])
        ->assertOk();

    $log = logEmail('pengajuan_dikembalikan');
    expect($log->user_id)->toBe($this->mahasiswa->id)
        ->and($log->pengajuan_id)->toBe($this->pengajuan->id)
        ->and($log->pesan)->toContain('Transkrip buram');
    Queue::assertPushed(KirimNotifikasiJob::class, 1);
});

test('kirim draft BA mengirim notifikasi ke tiap mahasiswa di BA (GLB-08)', function () {
    $ba = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->staf->id,
        'status' => 'draft',
    ]);
    $ba->pengajuan()->attach($this->pengajuan->id);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/berita-acara/{$ba->id}/kirim-draft")
        ->assertOk();

    expect(logEmail('draft_ba_dikirim')->berita_acara_id)->toBe($ba->id);
});

test('BA terbit mengirim notifikasi ke tiap mahasiswa (GLB-08)', function () {
    Storage::fake('public');
    Storage::fake('local');
    $kadep = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'kadep'])->id]);
    TandaTangan::create(['user_id' => $kadep->id, 'file_path' => 'tanda-tangan/kadep.png']);
    Storage::disk('public')->put('tanda-tangan/kadep.png', 'ttd');
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $this->pengajuan->id]);

    $ba = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->staf->id,
        'status' => 'approved_manit',
    ]);
    $ba->pengajuan()->attach($this->pengajuan->id);
    BeritaAcaraApproval::factory()->create(['berita_acara_id' => $ba->id, 'role' => 'manit', 'user_id' => $this->staf->id]);

    $this->actingAs($kadep, 'sanctum')
        ->patchJson("/api/kadep/berita-acara/{$ba->id}/approve")
        ->assertOk();

    expect(logEmail('ba_terbit')->user_id)->toBe($this->mahasiswa->id);
});

test('kirim konfirmasi langsung mengubah status dan mengantrekan email rekap', function () {
    $this->pengajuan->update(['status' => 'checking_akademik']);
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $this->pengajuan->id]);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/kirim-konfirmasi")
        ->assertOk();

    expect($this->pengajuan->fresh()->status)->toBe('waiting_student_confirmation')
        ->and(logEmail('rekap_konfirmasi')->status)->toBe('antri');
    Queue::assertPushed(KirimNotifikasiJob::class);
});
