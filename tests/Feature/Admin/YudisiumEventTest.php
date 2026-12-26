<?php

use App\Models\Form;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->role = Role::create([
        'id' => 1,
        'name' => 'super_admin',
    ]);

    // Buat 4 prodi sesuai seeder (TRPL, TRI, TRE, TRIK)
    $this->prodiTRPL = ProgramStudi::create([
        'nama_prodi' => 'Teknologi Rekayasa Perangkat Lunak (TRPL)',
    ]);

    $this->prodiTRI = ProgramStudi::create([
        'nama_prodi' => 'Teknologi Rekayasa Internet (TRI)',
    ]);

    $this->prodiTRE = ProgramStudi::create([
        'nama_prodi' => 'Teknologi Rekayasa Elektro (TRE)',
    ]);

    $this->prodiTRIK = ProgramStudi::create([
        'nama_prodi' => 'Teknologi Rekayasa Instrumentasi dan Kontrol (TRIK)',
    ]);

    $this->user = User::create([
        'nomor_induk' => 'ADMIN-001',
        'nama' => 'Admin User',
        'email' => 'admin@example.com',
        'role_id' => $this->role->id,
        'program_studi_id' => $this->prodiTRPL->id,
    ]);

    $this->form = Form::create([
        'nama_form' => 'Form Yudisium Default',
        'deskripsi' => 'Deskripsi Form',
    ]);
});

test('unauthenticated users cannot access admin events', function () {
    $response = $this->getJson('/api/admin/events');

    $response->assertStatus(401);
});

test('admin can list yudisium events via /api/admin/events and /api/yudisium-events', function () {
    Sanctum::actingAs($this->user);

    YudisiumEvent::create([
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Periode 1',
        'periode' => '2026',
        'tgl_buka' => '2026-01-01 08:00:00',
        'tgl_tutup' => '2026-01-31 16:00:00',
        'tgl_yudisium' => '2026-02-15',
        'is_active' => true,
    ]);

    $response = $this->getJson('/api/admin/events');
    $response->assertStatus(200)
        ->assertJson(['status' => 'success'])
        ->assertJsonCount(1, 'data')
        ->assertJsonFragment(['nama_event' => 'Yudisium Periode 1', 'periode' => '2026']);

    $responseAlias = $this->getJson('/api/yudisium-events');
    $responseAlias->assertStatus(200)
        ->assertJson(['status' => 'success'])
        ->assertJsonCount(1, 'data')
        ->assertJsonFragment(['nama_event' => 'Yudisium Periode 1', 'periode' => '2026']);
});

test('admin can create a new yudisium event', function () {
    Sanctum::actingAs($this->user);

    $payload = [
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Periode Gasal',
        'periode' => '2025/2026',
        'tgl_buka' => '2026-03-01 08:00:00',
        'tgl_tutup' => '2026-03-20 16:00:00',
        'tgl_yudisium' => '2026-03-31',
        'is_active' => true,
    ];

    $response = $this->postJson('/api/admin/events', $payload);

    $response->assertStatus(201)
        ->assertJson([
            'status' => 'success',
            'message' => 'Periode yudisium berhasil dibuat',
            'data' => [
                'nama_event' => 'Yudisium Periode Gasal',
                'periode' => '2025/2026',
            ],
        ]);

    $this->assertDatabaseHas('yudisium_events', [
        'nama_event' => 'Yudisium Periode Gasal',
        'periode' => '2025/2026',
    ]);

    // Periode memakai salinan form template (usulan T-21)
    $this->assertDatabaseHas('forms', [
        'id' => $response->json('data.form_id'),
        'is_snapshot' => true,
        'sumber_form_id' => $this->form->id,
    ]);
});

test('admin can create event using Breakdown List API payload (tanggal_buka, tanggal_tutup)', function () {
    Sanctum::actingAs($this->user);

    $payload = [
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Periode IV',
        'periode' => 'TA 2025/2026',
        'tanggal_buka' => '2026-04-01 08:00:00',
        'tanggal_tutup' => '2026-04-20 16:00:00',
        'is_active' => true,
    ];

    $response = $this->postJson('/api/staf-akademik/yudisium-events', $payload);

    $response->assertStatus(201)
        ->assertJson([
            'status' => 'success',
            'message' => 'Periode yudisium berhasil dibuat',
            'data' => [
                'nama_event' => 'Yudisium Periode IV',
                'periode' => 'TA 2025/2026',
            ],
        ]);

    $this->assertDatabaseHas('yudisium_events', [
        'nama_event' => 'Yudisium Periode IV',
        'periode' => 'TA 2025/2026',
    ]);
});

test('returns 409 conflict when active events overlap', function () {
    Sanctum::actingAs($this->user);

    YudisiumEvent::create([
        'form_id' => $this->form->id,
        'nama_event' => 'Periode Aktif Pertama',
        'periode' => '2026',
        'tgl_buka' => '2026-05-01 08:00:00',
        'tgl_tutup' => '2026-05-20 16:00:00',
        'is_active' => true,
    ]);

    // Attempt to create overlapping active event
    $payload = [
        'form_id' => $this->form->id,
        'nama_event' => 'Periode Tumpang Tindih',
        'periode' => '2026',
        'tgl_buka' => '2026-05-15 08:00:00',
        'tgl_tutup' => '2026-05-30 16:00:00',
        'is_active' => true,
    ];

    $response = $this->postJson('/api/staf-akademik/yudisium-events', $payload);

    $response->assertStatus(409)
        ->assertJson([
            'status' => 'error',
            'message' => 'Event aktif tumpang tindih dengan periode yudisium lain',
        ]);
});

test('validation fails when tgl_tutup is before tgl_buka', function () {
    Sanctum::actingAs($this->user);

    $payload = [
        'form_id' => $this->form->id,
        'nama_event' => 'Periode Invalid',
        'periode' => '2026',
        'tgl_buka' => '2026-03-20 08:00:00',
        'tgl_tutup' => '2026-03-10 16:00:00',
    ];

    $response = $this->postJson('/api/admin/events', $payload);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['tgl_tutup']);
});

test('admin can view a single yudisium event', function () {
    Sanctum::actingAs($this->user);

    $event = YudisiumEvent::create([
        'form_id' => $this->form->id,
        'nama_event' => 'Periode Detail Test',
        'periode' => '2026',
        'tgl_buka' => '2026-04-01 08:00:00',
        'tgl_tutup' => '2026-04-30 16:00:00',
        'is_active' => true,
    ]);

    $response = $this->getJson("/api/admin/events/{$event->id}");

    $response->assertStatus(200)
        ->assertJson([
            'status' => 'success',
            'data' => [
                'id' => $event->id,
                'nama_event' => 'Periode Detail Test',
                'periode' => '2026',
            ],
        ]);
});

test('admin can update a yudisium event via patch /api/staf-akademik/yudisium-events/{id}', function () {
    Sanctum::actingAs($this->user);

    $event = YudisiumEvent::create([
        'form_id' => $this->form->id,
        'nama_event' => 'Periode Sebelum Update',
        'periode' => '2026',
        'tgl_buka' => '2026-05-01 08:00:00',
        'tgl_tutup' => '2026-05-31 16:00:00',
        'is_active' => true,
    ]);

    $response = $this->patchJson("/api/staf-akademik/yudisium-events/{$event->id}", [
        'tanggal_tutup' => '2026-06-15 16:00:00',
        'is_active' => false,
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'status' => 'success',
            'message' => 'Periode yudisium berhasil diperbarui',
            'data' => [
                'is_active' => false,
            ],
        ]);

    $this->assertDatabaseHas('yudisium_events', [
        'id' => $event->id,
        'is_active' => false,
    ]);
});

test('admin can delete a yudisium event without submissions', function () {
    Sanctum::actingAs($this->user);

    $event = YudisiumEvent::create([
        'form_id' => $this->form->id,
        'nama_event' => 'Periode Akan Dihapus',
        'periode' => '2026',
        'tgl_buka' => '2026-06-01 08:00:00',
        'tgl_tutup' => '2026-06-30 16:00:00',
        'is_active' => false,
    ]);

    $response = $this->deleteJson("/api/admin/events/{$event->id}");

    $response->assertStatus(200)
        ->assertJson([
            'status' => 'success',
            'message' => 'Periode yudisium berhasil dihapus',
        ]);

    $this->assertDatabaseMissing('yudisium_events', [
        'id' => $event->id,
    ]);
});

test('admin cannot delete an event with submissions', function () {
    Sanctum::actingAs($this->user);

    $event = YudisiumEvent::create([
        'form_id' => $this->form->id,
        'nama_event' => 'Periode Dengan Pengajuan',
        'periode' => '2026',
        'tgl_buka' => '2026-07-01 08:00:00',
        'tgl_tutup' => '2026-07-31 16:00:00',
        'is_active' => true,
    ]);

    $mahasiswa = User::create([
        'nomor_induk' => 'MHS-001',
        'nama' => 'Mahasiswa Test',
        'email' => 'mhs@example.com',
        'role_id' => $this->role->id,
        'program_studi_id' => $this->prodiTRPL->id,
    ]);

    PengajuanYudisium::create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'submitted',
    ]);

    $response = $this->deleteJson("/api/admin/events/{$event->id}");

    $response->assertStatus(422)
        ->assertJson([
            'status' => 'error',
            'message' => 'Tidak dapat menghapus periode yudisium karena sudah terdapat pengajuan mahasiswa yang terdaftar.',
        ]);

    $this->assertDatabaseHas('yudisium_events', [
        'id' => $event->id,
    ]);
});

test('mahasiswa can retrieve active form with event info (nama_event, periode)', function () {
    $event = YudisiumEvent::create([
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Periode Gasal',
        'periode' => '2025/2026',
        'tgl_buka' => now()->subDays(2),
        'tgl_tutup' => now()->addDays(10),
        'tgl_yudisium' => now()->addDays(20)->toDateString(),
        'is_active' => true,
    ]);

    $mahasiswa = User::create([
        'nomor_induk' => 'MHS-002',
        'nama' => 'Mahasiswa Aktif',
        'email' => 'mhs2@example.com',
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => $this->prodiTRPL->id,
    ]);

    Sanctum::actingAs($mahasiswa);

    $response = $this->getJson('/api/pengajuan/active-form');

    $response->assertStatus(200)
        ->assertJson([
            'status' => 'success',
            'data' => [
                'event' => [
                    'id' => $event->id,
                    'nama_event' => 'Yudisium Periode Gasal',
                    'periode' => '2025/2026',
                ],
            ],
        ]);
});

test('authenticated users can list program studi via GET /api/program-studi', function () {
    Sanctum::actingAs($this->user);

    $response = $this->getJson('/api/program-studi');

    $response->assertStatus(200)
        ->assertJson([
            'status' => 'success',
        ]);
});

test('staf akademik can create and update periode via /api/staf-akademik/yudisium-events', function () {
    $role = Role::factory()->create(['name' => 'staf_akademik']);

    Sanctum::actingAs(User::factory()->create(['role_id' => $role->id]));

    $eventId = $this->postJson('/api/staf-akademik/yudisium-events', [
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Staf',
        'periode' => '2030/2031',
        'tgl_buka' => '2030-08-01 08:00:00',
        'tgl_tutup' => '2030-08-20 16:00:00',
    ])->assertCreated()->json('data.id');

    $this->patchJson("/api/staf-akademik/yudisium-events/{$eventId}", [
        'nama_event' => 'Yudisium Staf Diubah',
    ])->assertOk();

    $this->assertDatabaseHas('yudisium_events', [
        'id' => $eventId,
        'nama_event' => 'Yudisium Staf Diubah',
    ]);
});

test('returns 403 when other roles create or update periode via /api/staf-akademik/yudisium-events', function (string $roleName) {
    $role = Role::factory()->create(['name' => $roleName]);
    $user = User::factory()->create(['role_id' => $role->id]);
    $event = YudisiumEvent::factory()->create(['nama_event' => 'Yudisium Asli']);

    Sanctum::actingAs($user);

    $this->postJson('/api/staf-akademik/yudisium-events', [
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Ilegal',
        'periode' => '2030/2031',
        'tgl_buka' => '2030-08-01 08:00:00',
        'tgl_tutup' => '2030-08-20 16:00:00',
    ])->assertForbidden();

    $this->patchJson("/api/staf-akademik/yudisium-events/{$event->id}", [
        'nama_event' => 'Yudisium Diubah',
    ])->assertForbidden();

    $this->assertDatabaseCount('yudisium_events', 1);
    expect($event->fresh()->nama_event)->toBe('Yudisium Asli');
})->with(['mahasiswa', 'kaprodi']);

test('mahasiswa can still list periode via GET /api/yudisium-events', function () {
    $role = Role::factory()->create(['name' => 'mahasiswa']);

    Sanctum::actingAs(User::factory()->create(['role_id' => $role->id]));

    $this->getJson('/api/yudisium-events')->assertOk();
});

test('creating periode automatically creates 4 berita acara for each prodi', function () {
    Sanctum::actingAs($this->user);

    $payload = [
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Auto BA Test',
        'periode' => '2026/2027',
        'tgl_buka' => '2026-08-01 08:00:00',
        'tgl_tutup' => '2026-08-20 16:00:00',
        'tgl_yudisium' => '2026-08-31',
        'is_active' => true,
    ];

    $response = $this->postJson('/api/admin/events', $payload);

    $response->assertStatus(201)
        ->assertJson([
            'status' => 'success',
            'message' => 'Periode yudisium berhasil dibuat',
        ]);

    $eventId = $response->json('data.id');

    // Verifikasi 4 BA tercipta
    $this->assertDatabaseCount('berita_acara', 4);

    // Verifikasi BA untuk masing-masing prodi
    $this->assertDatabaseHas('berita_acara', [
        'yudisium_event_id' => $eventId,
        'program_studi_id' => $this->prodiTRPL->id,
        'periode' => '2026/2027',
        'status' => 'draft',
    ]);

    $this->assertDatabaseHas('berita_acara', [
        'yudisium_event_id' => $eventId,
        'program_studi_id' => $this->prodiTRI->id,
        'periode' => '2026/2027',
        'status' => 'draft',
    ]);

    $this->assertDatabaseHas('berita_acara', [
        'yudisium_event_id' => $eventId,
        'program_studi_id' => $this->prodiTRE->id,
        'periode' => '2026/2027',
        'status' => 'draft',
    ]);

    $this->assertDatabaseHas('berita_acara', [
        'yudisium_event_id' => $eventId,
        'program_studi_id' => $this->prodiTRIK->id,
        'periode' => '2026/2027',
        'status' => 'draft',
    ]);
});

test('transaction rolls back when prodi incomplete', function () {
    Sanctum::actingAs($this->user);

    // Hapus satu prodi untuk simulasi prodi tidak lengkap
    $this->prodiTRIK->delete();

    $payload = [
        'form_id' => $this->form->id,
        'nama_event' => 'Periode Rollback Test',
        'periode' => '2026/2027',
        'tgl_buka' => '2026-09-01 08:00:00',
        'tgl_tutup' => '2026-09-20 16:00:00',
        'is_active' => true,
    ];

    $response = $this->postJson('/api/admin/events', $payload);

    $response->assertStatus(422)
        ->assertJson([
            'status' => 'error',
            'message' => 'Tidak dapat membuat periode: program studi tidak lengkap',
        ])
        ->assertJsonStructure(['missing_prodi']);

    // Verifikasi periode tidak tercipta (rollback berhasil)
    $this->assertDatabaseMissing('yudisium_events', [
        'nama_event' => 'Periode Rollback Test',
    ]);

    // Verifikasi BA tidak tercipta
    $this->assertDatabaseCount('berita_acara', 0);
});

test('jam yudisium ikut tersimpan bersama tanggalnya', function () {
    Sanctum::actingAs($this->user);

    $this->postJson('/api/admin/events', [
        'form_id' => $this->form->id,
        'nama_event' => 'Yudisium Periode Jam',
        'periode' => 'Yudisium Periode Jam',
        'tgl_buka' => '2026-03-01 00:00:00',
        'tgl_tutup' => '2026-03-20 23:59:00',
        'tgl_yudisium' => '2026-03-31 13:30:00',
        'is_active' => true,
    ])->assertCreated();

    expect(YudisiumEvent::where('nama_event', 'Yudisium Periode Jam')->value('tgl_yudisium')->format('Y-m-d H:i'))
        ->toBe('2026-03-31 13:30');
});
