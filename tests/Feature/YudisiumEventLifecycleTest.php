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

test('periode baru ditolak 409 selama masih ada periode aktif walau tanggalnya tidak bertabrakan', function () {
    YudisiumEvent::factory()->create([
        'form_id' => $this->form->id,
        'tgl_buka' => '2026-05-01 08:00:00',
        'tgl_tutup' => '2026-05-31 16:00:00',
        'is_active' => true,
    ]);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson('/api/staf-akademik/yudisium-events', $this->payload)
        ->assertStatus(409)
        ->assertJsonPath('message', 'Masih ada periode yudisium aktif. Tutup periode tersebut terlebih dahulu.');

    expect(YudisiumEvent::count())->toBe(1);
});

test('periode yang ditutup tidak bisa diaktifkan lagi selama ada periode aktif lain', function () {
    $lama = YudisiumEvent::factory()->create([
        'form_id' => $this->form->id,
        'tgl_buka' => '2026-05-01 08:00:00',
        'tgl_tutup' => '2026-05-31 16:00:00',
        'is_active' => false,
    ]);
    YudisiumEvent::factory()->create(['form_id' => $this->form->id, 'is_active' => true]);

    $this->actingAs($this->staf, 'sanctum')
        ->patchJson("/api/staf-akademik/yudisium-events/{$lama->id}", ['is_active' => true])
        ->assertStatus(409);

    expect($lama->fresh()->is_active)->toBeFalse();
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
