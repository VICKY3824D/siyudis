<?php

use App\Models\BeritaAcara;
use App\Models\Form;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\RiwayatPerubahan;
use App\Models\Role;
use App\Models\TandaTangan;
use App\Models\User;
use App\Models\YudisiumEvent;
use App\Services\PencatatRiwayat;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->roles = collect(['super_admin', 'staf_akademik', 'mahasiswa', 'kaprodi', 'manit', 'kadep'])
        ->mapWithKeys(fn (string $name) => [$name => Role::factory()->create(['name' => $name])]);

    $this->admin = User::factory()->create(['role_id' => $this->roles['super_admin']->id]);
    $this->stafAkademik = User::factory()->create(['role_id' => $this->roles['staf_akademik']->id, 'nama' => 'Staf Satu']);
    $this->prodi = ProgramStudi::factory()->create(['nama_prodi' => 'Teknologi Rekayasa Perangkat Lunak (TRPL)']);
    $this->event = YudisiumEvent::factory()->create();

    $this->mahasiswa = User::factory()->create([
        'role_id' => $this->roles['mahasiswa']->id,
        'program_studi_id' => $this->prodi->id,
    ]);

    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => $this->event->id,
        'status' => 'final_checked_akademik',
    ]);

    $this->beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $this->event->id,
        'program_studi_id' => $this->prodi->id,
        'diajukan_by' => $this->stafAkademik->id,
        'status' => 'diajukan',
    ]);
    $this->beritaAcara->pengajuan()->attach($this->pengajuan->id);
});

test('daftar riwayat admin memuat nama prodi pengajuan dan berita acara (N-10)', function () {
    RiwayatPerubahan::factory()->create([
        'user_id' => $this->stafAkademik->id,
        'pengajuan_id' => $this->pengajuan->id,
        'berita_acara_id' => $this->beritaAcara->id,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/admin/riwayat')
        ->assertOk()
        ->assertJsonPath('data.data.0.pengajuan.user.program_studi.nama_prodi', $this->prodi->nama_prodi)
        ->assertJsonPath('data.data.0.berita_acara.program_studi.nama_prodi', $this->prodi->nama_prodi);
});

test('detail riwayat admin memuat nama prodi (N-10)', function () {
    $riwayat = RiwayatPerubahan::factory()->create([
        'user_id' => $this->stafAkademik->id,
        'pengajuan_id' => $this->pengajuan->id,
        'berita_acara_id' => $this->beritaAcara->id,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/admin/riwayat/{$riwayat->id}")
        ->assertOk()
        ->assertJsonPath('data.pengajuan.user.program_studi.nama_prodi', $this->prodi->nama_prodi)
        ->assertJsonPath('data.berita_acara.program_studi.nama_prodi', $this->prodi->nama_prodi);
});

test('menghapus pelaku tidak menghapus riwayatnya dan nama pelaku tetap tersimpan', function () {
    app(PencatatRiwayat::class)->catat(
        $this->stafAkademik,
        'pengajuan_yudisium',
        'perubahan_data',
        $this->pengajuan,
        'Data penilaian diperbarui',
    );

    $riwayat = RiwayatPerubahan::firstOrFail();
    expect($riwayat->user_nama)->toBe('Staf Satu');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/users/{$this->stafAkademik->id}")
        ->assertNoContent();

    $riwayat->refresh();
    expect($riwayat->user_id)->toBeNull()
        ->and($riwayat->user_nama)->toBe('Staf Satu');
});

test('menghapus mahasiswa tidak menghapus riwayat pengajuannya', function () {
    $this->beritaAcara->pengajuan()->detach();
    $this->pengajuan->update(['status' => 'completed']);

    $riwayat = RiwayatPerubahan::factory()->create([
        'user_id' => $this->stafAkademik->id,
        'pengajuan_id' => $this->pengajuan->id,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/admin/users/{$this->mahasiswa->id}")
        ->assertNoContent();

    $this->assertDatabaseHas('riwayat_perubahan', ['id' => $riwayat->id, 'pengajuan_id' => null]);
});

test('approve berita acara oleh kaprodi dicatat di riwayat', function () {
    $kaprodi = User::factory()->create([
        'role_id' => $this->roles['kaprodi']->id,
        'program_studi_id' => $this->prodi->id,
    ]);
    TandaTangan::create(['user_id' => $kaprodi->id, 'file_path' => "tanda-tangan/{$kaprodi->id}.png"]);
    Storage::fake('public');
    Storage::disk('public')->put("tanda-tangan/{$kaprodi->id}.png", 'ttd');

    $this->actingAs($kaprodi, 'sanctum')
        ->patchJson("/api/kaprodi/berita-acara/{$this->beritaAcara->id}/approve")
        ->assertOk();

    $riwayat = RiwayatPerubahan::where('berita_acara_id', $this->beritaAcara->id)->sole();
    expect($riwayat->user_id)->toBe($kaprodi->id)
        ->and($riwayat->role_name)->toBe('kaprodi')
        ->and($riwayat->modul)->toBe('berita_acara')
        ->and($riwayat->jenis)->toBe('pengesahan');
});

test('reject berita acara dicatat di riwayat beserta catatannya', function () {
    $kaprodi = User::factory()->create([
        'role_id' => $this->roles['kaprodi']->id,
        'program_studi_id' => $this->prodi->id,
    ]);

    $this->actingAs($kaprodi, 'sanctum')
        ->patchJson("/api/kaprodi/berita-acara/{$this->beritaAcara->id}/reject", [
            'catatan_revisi_internal' => 'Nomor surat salah',
        ])
        ->assertOk();

    $riwayat = RiwayatPerubahan::where('berita_acara_id', $this->beritaAcara->id)->sole();
    expect($riwayat->jenis)->toBe('dikembalikan')
        ->and($riwayat->modul)->toBe('berita_acara')
        ->and($riwayat->catatan)->toBe('Nomor surat salah');
});

test('perubahan role user oleh super admin dicatat dengan user sasaran dan detail role', function () {
    $target = User::factory()->create(['role_id' => $this->roles['mahasiswa']->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$target->id}", ['role_id' => $this->roles['staf_akademik']->id])
        ->assertOk();

    $riwayat = RiwayatPerubahan::where('target_user_id', $target->id)->sole();
    expect($riwayat->user_id)->toBe($this->admin->id)
        ->and($riwayat->modul)->toBe('akun')
        ->and($riwayat->jenis)->toBe('perubahan_data');

    $detail = $riwayat->detail()->where('field', 'role')->sole();
    expect($detail->nilai_lama)->toBe('mahasiswa')
        ->and($detail->nilai_baru)->toBe('staf_akademik');
});

test('update user tanpa perubahan role atau prodi tidak dicatat', function () {
    $target = User::factory()->create(['role_id' => $this->roles['mahasiswa']->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/admin/users/{$target->id}", ['role_id' => $this->roles['mahasiswa']->id])
        ->assertOk();

    expect(RiwayatPerubahan::where('target_user_id', $target->id)->exists())->toBeFalse();
});

test('pembuatan dan perubahan periode dicatat di riwayat', function () {
    foreach (['TRI', 'TRE', 'TRIK'] as $kode) {
        ProgramStudi::factory()->create(['nama_prodi' => "Prodi ({$kode})"]);
    }
    $this->event->update(['is_active' => false]);

    $response = $this->actingAs($this->stafAkademik, 'sanctum')
        ->postJson('/api/staf-akademik/yudisium-events', [
            'form_id' => Form::factory()->create()->id,
            'nama_event' => 'Yudisium Genap',
            'periode' => '2026/2027',
            'tgl_buka' => '2027-01-01 08:00:00',
            'tgl_tutup' => '2027-01-31 16:00:00',
        ])
        ->assertCreated();

    $eventId = $response->json('data.id');

    $this->actingAs($this->stafAkademik, 'sanctum')
        ->patchJson("/api/staf-akademik/yudisium-events/{$eventId}", ['nama_event' => 'Yudisium Genap Revisi'])
        ->assertOk();

    $riwayat = RiwayatPerubahan::where('yudisium_event_id', $eventId)->orderBy('id')->get();
    expect($riwayat)->toHaveCount(2)
        ->and($riwayat->pluck('modul')->unique()->all())->toBe(['periode']);

    $detail = $riwayat[1]->detail()->where('field', 'nama_event')->sole();
    expect($detail->nilai_lama)->toBe('Yudisium Genap')
        ->and($detail->nilai_baru)->toBe('Yudisium Genap Revisi');
});

test('ringkasan riwayat input penilaian memuat kode prodi mahasiswa', function () {
    $this->beritaAcara->pengajuan()->detach();
    $this->pengajuan->update(['status' => 'submitted']);

    $this->actingAs($this->stafAkademik, 'sanctum')
        ->putJson("/api/staf-akademik/pengajuan/{$this->pengajuan->id}/penilaian", [
            'ipk' => 3.5,
            'persen_nilai_d' => 0,
            'sks_ditempuh' => 110,
            'similarity_index' => 10,
            'skor_bahasa_inggris' => 500,
            'status_judul_pa' => 'disetujui',
            'status_bebas_pelanggaran' => true,
        ])
        ->assertOk();

    expect(RiwayatPerubahan::where('pengajuan_id', $this->pengajuan->id)->sole()->ringkasan)
        ->toEndWith("atas nama {$this->mahasiswa->nama} (TRPL)");
});

test('ringkasan riwayat perubahan berita acara memuat kode prodi', function () {
    $this->beritaAcara->update(['status' => 'draft']);

    $this->actingAs($this->stafAkademik, 'sanctum')
        ->patchJson("/api/staf-akademik/berita-acara/{$this->beritaAcara->id}", ['nomor_surat' => '99/BA/2026'])
        ->assertOk();

    expect(RiwayatPerubahan::where('berita_acara_id', $this->beritaAcara->id)->sole()->ringkasan)
        ->toBe('Memperbarui 1 field berita acara TRPL');
});
