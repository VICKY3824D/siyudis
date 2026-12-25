<?php

use App\Models\BeritaAcara;
use App\Models\Form;
use App\Models\ProgramStudi;
use App\Models\RiwayatPerubahan;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;

beforeEach(function () {
    foreach (['TRPL', 'TRI', 'TRE', 'TRIK'] as $kode) {
        ProgramStudi::factory()->create(['nama_prodi' => "Prodi ({$kode})"]);
    }

    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->form = Form::factory()->create();
    $this->payload = [
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Genap',
        'periode' => '2026/2027',
        'tgl_buka' => '2027-01-01 08:00:00',
        'tgl_tutup' => '2027-01-31 16:00:00',
    ];
});

test('periode baru selalu langsung aktif', function () {
    $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/yudisium-events', [...$this->payload, 'is_active' => false])
        ->assertCreated()
        ->assertJsonPath('data.is_active', true);
});

test('periode baru boleh dibuat walau ada periode aktif lain selama tanggalnya tidak bertabrakan', function () {
    YudisiumEvent::factory()->create([
        'form_id' => $this->form->id,
        'tgl_buka' => '2026-05-01 08:00:00',
        'tgl_tutup' => '2026-05-31 16:00:00',
        'is_active' => true,
    ]);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/yudisium-events', $this->payload)
        ->assertCreated();

    expect(YudisiumEvent::where('is_active', true)->count())->toBe(2);
});

test('periode yang ditutup bisa diaktifkan lagi kalau tidak bertabrakan dengan periode aktif lain', function (string $buka, string $tutup, int $status, bool $aktif) {
    $lama = YudisiumEvent::factory()->create([
        'form_id' => $this->form->id,
        'tgl_buka' => '2026-05-01 08:00:00',
        'tgl_tutup' => '2026-05-31 16:00:00',
        'is_active' => false,
    ]);
    YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'tgl_buka' => $buka, 'tgl_tutup' => $tutup, 'is_active' => true]);

    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/yudisium-events/{$lama->id}", ['is_active' => true])
        ->assertStatus($status);

    expect($lama->fresh()->is_active)->toBe($aktif);
})->with([
    'tidak bertabrakan' => ['2026-07-01 08:00:00', '2026-07-31 16:00:00', 200, true],
    'bertabrakan' => ['2026-05-15 08:00:00', '2026-06-15 16:00:00', 409, false],
]);

test('periode baru otomatis memakai salinan form terbaru, bukan form yang dikirim', function () {
    $formTerbaru = Form::factory()->create();

    $response = $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/yudisium-events', $this->payload)
        ->assertCreated();

    expect(Form::find($response->json('data.form_id')))
        ->is_snapshot->toBeTrue()
        ->sumber_form_id->toBe($formTerbaru->id);
});

test('periode baru ditolak kalau belum ada form', function () {
    $this->form->delete();

    $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/yudisium-events', $this->payload)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Belum ada form pendaftaran. Buat form terlebih dahulu.');
});

test('form periode tidak bisa diganti lewat ubah periode', function () {
    $event = YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'is_active' => true]);
    $formLain = Form::factory()->create();

    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/yudisium-events/{$event->id}", ['form_id' => $formLain->id, 'nama_event' => 'Baru'])
        ->assertOk();

    expect($event->fresh()->form_id)->toBe($this->form->id);
});

test('menutup periode secara manual dicatat di riwayat', function () {
    $event = YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'is_active' => true]);

    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/yudisium-events/{$event->id}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect(RiwayatPerubahan::where('yudisium_event_id', $event->id)->sole()->ringkasan)->toContain('ditutup');
});

test('kegagalan saat membuat periode tidak membocorkan pesan exception dan tidak menyisakan data', function () {
    config(['app.debug' => false]);
    BeritaAcara::creating(fn () => throw new RuntimeException('SQLSTATE rahasia internal'));

    $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/yudisium-events', $this->payload)
        ->assertStatus(500)
        ->assertDontSee('rahasia internal');

    expect(YudisiumEvent::count())->toBe(0);
});

test('daftar periode mendahulukan periode aktif yang sedang dibuka', function () {
    $this->travelTo('2027-03-10 09:00:00');
    $sedangBuka = YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'tgl_buka' => '2027-03-01', 'tgl_tutup' => '2027-03-31', 'is_active' => true]);
    YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'tgl_buka' => '2027-04-01', 'tgl_tutup' => '2027-04-30', 'is_active' => true]);

    $this->actingAs($this->staf, 'sanctum')
        ->getJson('/api/yudisium-events')
        ->assertOk()
        ->assertJsonPath('data.0.id', $sedangBuka->id);
});

test('di antara dua periode, periode utama adalah yang terakhir dibuka, bukan yang akan datang', function () {
    $this->travelTo('2027-04-05 09:00:00');
    $baruLewat = YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'tgl_buka' => '2027-03-01', 'tgl_tutup' => '2027-03-31', 'is_active' => true]);
    YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'tgl_buka' => '2027-01-01', 'tgl_tutup' => '2027-01-31', 'is_active' => true]);
    YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'tgl_buka' => '2027-05-01', 'tgl_tutup' => '2027-05-31', 'is_active' => true]);

    expect(YudisiumEvent::periodeUtama()->id)->toBe($baruLewat->id);
});
