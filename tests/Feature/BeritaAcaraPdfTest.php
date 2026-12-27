<?php

use App\Models\BeritaAcara;
use App\Models\BeritaAcaraApproval;
use App\Models\DataBeritaAcaraMahasiswa;
use App\Models\Form;
use App\Models\PengajuanYudisium;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\TandaTangan;
use App\Models\User;
use App\Models\YudisiumEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
});

test('preview mengganti semua placeholder dengan benar', function () {
    $stafAkademikRole = Role::factory()->create(['name' => 'staf_akademik']);
    $kaprodiRole = Role::factory()->create(['name' => 'kaprodi']);
    $mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);

    $stafAkademik = User::factory()->create(['role_id' => $stafAkademikRole->id]);
    $prodi = ProgramStudi::factory()->create(['nama_prodi' => 'Teknik Informatika']);
    $kaprodi = User::factory()->create([
        'role_id' => $kaprodiRole->id,
        'program_studi_id' => $prodi->id,
        'nama' => 'Dr. Kaprodi',
    ]);
    $prodi->update(['kaprodi_id' => $kaprodi->id]);

    $mahasiswa = User::factory()->create([
        'role_id' => $mahasiswaRole->id,
        'program_studi_id' => $prodi->id,
    ]);

    $form = Form::factory()->create();
    $event = YudisiumEvent::factory()->create([
        'form_id' => $form->id,
        'periode' => '2026/2027',
    ]);

    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);

    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $pengajuan->id,
    ]);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi->id,
        'periode' => '2026/2027',
        'nomor_surat' => '001/BA/2026',
        'tanggal_surat' => '2026-10-05',
        'diajukan_by' => $stafAkademik->id,
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    $response = actingAs($stafAkademik, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/preview")
        ->assertStatus(200)
        ->assertJsonStructure([
            'status',
            'data' => ['html', 'jumlah_mahasiswa'],
        ]);

    $html = $response->json('data.html');

    expect($html)->toContain('Teknik Informatika');
    expect($html)->toContain('2026/2027');
    expect($html)->toContain('001/BA/2026');
    expect($html)->not->toContain('{{prodi}}');
    expect($html)->not->toContain('{{periode}}');
});

test('tanda tangan hanya tampil kalau berita acara di-approve', function () {
    $kaprodiRole = Role::factory()->create(['name' => 'kaprodi']);
    $manitRole = Role::factory()->create(['name' => 'manit']);
    $kadepRole = Role::factory()->create(['name' => 'kadep']);
    $mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);

    $prodi = ProgramStudi::factory()->create();
    $kaprodi = User::factory()->create(['role_id' => $kaprodiRole->id, 'program_studi_id' => $prodi->id]);
    $manit = User::factory()->create(['role_id' => $manitRole->id]);
    $kadep = User::factory()->create(['role_id' => $kadepRole->id]);
    $prodi->update(['kaprodi_id' => $kaprodi->id]);

    TandaTangan::factory()->create(['user_id' => $kaprodi->id, 'file_path' => 'tanda-tangan/kaprodi.png']);
    TandaTangan::factory()->create(['user_id' => $manit->id, 'file_path' => 'tanda-tangan/manit.png']);
    TandaTangan::factory()->create(['user_id' => $kadep->id, 'file_path' => 'tanda-tangan/kadep.png']);

    Storage::disk('public')->put('tanda-tangan/kaprodi.png', 'fake-image-data');
    Storage::disk('public')->put('tanda-tangan/manit.png', 'fake-image-data');
    Storage::disk('public')->put('tanda-tangan/kadep.png', 'fake-image-data');

    $mahasiswa = User::factory()->create(['role_id' => $mahasiswaRole->id, 'program_studi_id' => $prodi->id]);

    $form = Form::factory()->create();
    $event = YudisiumEvent::factory()->create(['form_id' => $form->id]);

    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);

    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuan->id]);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi->id,
        'diajukan_by' => $kaprodi->id,
    ]);
    BeritaAcaraApproval::factory()->create([
        'berita_acara_id' => $beritaAcara->id,
        'cycle' => 1,
        'role' => 'kaprodi',
        'user_id' => $kaprodi->id,
        'approver_nama' => $kaprodi->nama,
        'status' => BeritaAcaraApproval::STATUS_APPROVED,
        'acted_at' => now(),
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    $response = actingAs($kaprodi, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/preview");

    $html = $response->json('data.html');
    expect(substr_count($html, 'alt="Tanda Tangan"'))->toBe(1);
});

test('export returns PDF with correct content type', function () {
    $manitRole = Role::factory()->create(['name' => 'manit']);
    $kadepRole = Role::factory()->create(['name' => 'kadep']);
    $kaprodiRole = Role::factory()->create(['name' => 'kaprodi']);
    $mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);

    $prodi = ProgramStudi::factory()->create();
    $kaprodi = User::factory()->create(['role_id' => $kaprodiRole->id, 'program_studi_id' => $prodi->id]);
    $manit = User::factory()->create(['role_id' => $manitRole->id]);
    $kadep = User::factory()->create(['role_id' => $kadepRole->id]);
    $prodi->update(['kaprodi_id' => $kaprodi->id]);

    $mahasiswa = User::factory()->create(['role_id' => $mahasiswaRole->id, 'program_studi_id' => $prodi->id]);

    $form = Form::factory()->create();
    $event = YudisiumEvent::factory()->create(['form_id' => $form->id]);

    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'completed',
    ]);

    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuan->id]);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi->id,
        'diajukan_by' => $kaprodi->id,
        'status' => 'completed',
    ]);
    foreach (['kaprodi' => $kaprodi, 'manit' => $manit, 'kadep' => $kadep] as $role => $approver) {
        BeritaAcaraApproval::factory()->create([
            'berita_acara_id' => $beritaAcara->id,
            'cycle' => 1,
            'role' => $role,
            'user_id' => $approver->id,
            'approver_nama' => $approver->nama,
            'status' => BeritaAcaraApproval::STATUS_APPROVED,
            'acted_at' => now(),
        ]);
    }
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    actingAs($manit, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/export")
        ->assertStatus(200)
        ->assertHeader('Content-Type', 'application/pdf');
});

test('mahasiswa tidak dapat mengunduh berita acara yang belum terbit (MHS-10)', function () {
    $stafAkademikRole = Role::factory()->create(['name' => 'staf_akademik']);
    $mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);

    $stafAkademik = User::factory()->create(['role_id' => $stafAkademikRole->id]);
    $prodi = ProgramStudi::factory()->create();
    $mahasiswa = User::factory()->create(['role_id' => $mahasiswaRole->id, 'program_studi_id' => $prodi->id]);

    $form = Form::factory()->create();
    $event = YudisiumEvent::factory()->create(['form_id' => $form->id]);

    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);

    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuan->id]);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi->id,
        'diajukan_by' => $stafAkademik->id,
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    actingAs($mahasiswa, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/export")
        ->assertStatus(409)
        ->assertJson([
            'status' => 'error',
            'message' => 'Berita acara belum terbit.',
        ]);

    // Staf tetap bisa mengunduh PDF draft (APR-03)
    actingAs($stafAkademik, 'sanctum')
        ->get("/api/berita-acara/{$beritaAcara->id}/export")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('kaprodi prodi lain tidak dapat mengakses berita acara', function () {
    $kaprodiRole = Role::factory()->create(['name' => 'kaprodi']);
    $mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);

    $prodi1 = ProgramStudi::factory()->create();
    $prodi2 = ProgramStudi::factory()->create();
    $kaprodi1 = User::factory()->create(['role_id' => $kaprodiRole->id, 'program_studi_id' => $prodi1->id]);
    $mahasiswa2 = User::factory()->create(['role_id' => $mahasiswaRole->id, 'program_studi_id' => $prodi2->id]);

    $form = Form::factory()->create();
    $event = YudisiumEvent::factory()->create(['form_id' => $form->id]);

    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa2->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);

    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuan->id]);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi2->id,
        'diajukan_by' => $kaprodi1->id,
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    actingAs($kaprodi1, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/preview")
        ->assertStatus(403);
});

test('mahasiswa dapat mengakses berita acara jika pengajuannya terdaftar', function () {
    $mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);
    $prodi = ProgramStudi::factory()->create();
    $mahasiswa = User::factory()->create(['role_id' => $mahasiswaRole->id, 'program_studi_id' => $prodi->id]);
    $stafAkademikRole = Role::factory()->create(['name' => 'staf_akademik']);
    $stafAkademik = User::factory()->create(['role_id' => $stafAkademikRole->id]);

    $form = Form::factory()->create();
    $event = YudisiumEvent::factory()->create(['form_id' => $form->id]);

    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);

    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuan->id]);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi->id,
        'diajukan_by' => $stafAkademik->id,
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    actingAs($mahasiswa, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/preview")
        ->assertStatus(200);
});

test('nilai HTML jahat ter-escape dengan benar', function () {
    $stafAkademikRole = Role::factory()->create(['name' => 'staf_akademik']);
    $mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);

    $stafAkademik = User::factory()->create(['role_id' => $stafAkademikRole->id]);
    $prodi = ProgramStudi::factory()->create(['nama_prodi' => '<script>alert("xss")</script>']);
    $mahasiswa = User::factory()->create([
        'role_id' => $mahasiswaRole->id,
        'program_studi_id' => $prodi->id,
        'nama' => '<img src=x onerror=alert(1)>',
    ]);

    $form = Form::factory()->create();
    $event = YudisiumEvent::factory()->create(['form_id' => $form->id]);

    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);

    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $pengajuan->id,
        'status_judul_pa' => '<b>malicious</b>',
    ]);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi->id,
        'diajukan_by' => $stafAkademik->id,
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    $response = actingAs($stafAkademik, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/preview");

    $html = $response->json('data.html');

    expect($html)->toContain('&lt;script&gt;');
    expect($html)->toContain('&lt;img src=x');
    expect($html)->toContain('&lt;b&gt;malicious&lt;/b&gt;');
    expect($html)->not->toContain('<script>alert("xss")</script>');
    expect($html)->not->toContain('<img src=x onerror=alert(1)>');
});

test('preview dan export tetap menampilkan tanda tangan serta nama approver saat approve meski signature dan kaprodi prodi berganti', function () {
    $stafAkademikRole = Role::factory()->create(['name' => 'staf_akademik']);
    $kaprodiRole = Role::factory()->create(['name' => 'kaprodi']);
    $manitRole = Role::factory()->create(['name' => 'manit']);
    $kadepRole = Role::factory()->create(['name' => 'kadep']);
    $mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);

    $prodi = ProgramStudi::factory()->create();
    $stafAkademik = User::factory()->create(['role_id' => $stafAkademikRole->id]);
    $kaprodiLama = User::factory()->create([
        'role_id' => $kaprodiRole->id,
        'program_studi_id' => $prodi->id,
        'nama' => 'Dr. Kaprodi Lama',
    ]);
    $kaprodiBaru = User::factory()->create([
        'role_id' => $kaprodiRole->id,
        'program_studi_id' => $prodi->id,
        'nama' => 'Dr. Kaprodi Baru',
        // Calon pengganti belum aktif selama Kaprodi lama masih menjabat (jabatan unik, usulan T-18)
        'is_active' => false,
    ]);
    $manit = User::factory()->create(['role_id' => $manitRole->id, 'nama' => 'Dr. Manit Asli']);
    $kadep = User::factory()->create(['role_id' => $kadepRole->id, 'nama' => 'Dr. Kadep Asli']);
    $prodi->update(['kaprodi_id' => $kaprodiLama->id]);

    $oldKaprodiBytes = UploadedFile::fake()->image('kaprodi-lama.png', 40, 20)->getContent();
    $newKaprodiFile = UploadedFile::fake()->image('kaprodi-baru.png', 80, 40);
    $newKaprodiBytes = $newKaprodiFile->getContent();

    Storage::disk('public')->put('tanda-tangan/kaprodi-lama.png', $oldKaprodiBytes);
    Storage::disk('public')->put('tanda-tangan/manit.png', UploadedFile::fake()->image('manit.png')->getContent());
    Storage::disk('public')->put('tanda-tangan/kadep.png', UploadedFile::fake()->image('kadep.png')->getContent());

    TandaTangan::factory()->create(['user_id' => $kaprodiLama->id, 'file_path' => 'tanda-tangan/kaprodi-lama.png']);
    TandaTangan::factory()->create(['user_id' => $manit->id, 'file_path' => 'tanda-tangan/manit.png']);
    TandaTangan::factory()->create(['user_id' => $kadep->id, 'file_path' => 'tanda-tangan/kadep.png']);

    $mahasiswa = User::factory()->create(['role_id' => $mahasiswaRole->id, 'program_studi_id' => $prodi->id]);
    $form = Form::factory()->create();
    $event = YudisiumEvent::factory()->create(['form_id' => $form->id]);
    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);
    DataBeritaAcaraMahasiswa::factory()->create(['pengajuan_id' => $pengajuan->id]);

    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi->id,
        'diajukan_by' => $stafAkademik->id,
        'status' => 'diajukan',
        'nomor_surat' => '10003/UN1/SV.2.6/DTEDI/PK.04.00/2026',
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    actingAs($kaprodiLama, 'sanctum')
        ->patchJson("/api/kaprodi/berita-acara/{$beritaAcara->id}/approve")
        ->assertOk();
    actingAs($manit, 'sanctum')
        ->patchJson("/api/manit/berita-acara/{$beritaAcara->id}/approve")
        ->assertOk();
    actingAs($kadep, 'sanctum')
        ->patchJson("/api/kadep/berita-acara/{$beritaAcara->id}/approve")
        ->assertOk();

    // Setelah completed: kaprodi lama ganti signature, ubah nama user, dan prodi ganti kaprodi
    actingAs($kaprodiLama, 'sanctum')
        ->put('/api/signature/me', ['file' => $newKaprodiFile])
        ->assertOk();
    $kaprodiLama->update(['nama' => 'Dr. Kaprodi Berubah Nama']);
    $prodi->update(['kaprodi_id' => $kaprodiBaru->id]);

    $previewResponse = actingAs($stafAkademik, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/preview")
        ->assertOk();

    $html = $previewResponse->json('data.html');

    expect($html)->toContain(base64_encode($oldKaprodiBytes))
        ->and($html)->not->toContain(base64_encode($newKaprodiBytes))
        ->and($html)->toContain('Dr. Kaprodi Lama')
        ->and($html)->not->toContain('Dr. Kaprodi Baru')
        ->and($html)->not->toContain('Dr. Kaprodi Berubah Nama');

    actingAs($stafAkademik, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/export")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('dokumen BA bawaan mengikuti format BA asli: tabel, gelar, tanggal rapat, dan NIP pejabat', function () {
    $stafAkademik = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $prodi = ProgramStudi::factory()->create(['nama_prodi' => 'Teknologi Rekayasa Perangkat Lunak (TRPL)']);
    $kaprodi = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'kaprodi'])->id,
        'program_studi_id' => $prodi->id,
        'nomor_induk' => '111198212201610101',
    ]);
    $prodi->update(['kaprodi_id' => $kaprodi->id]);

    $mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => $prodi->id,
        'nama' => 'Mahasiswa Contoh',
        'nomor_induk' => '22/000001/SV/00001',
    ]);
    $event = YudisiumEvent::factory()->create(['tgl_yudisium' => '2026-06-30 13:30:00']);
    $pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $mahasiswa->id,
        'yudisium_event_id' => $event->id,
        'status' => 'final_checked_akademik',
    ]);
    DataBeritaAcaraMahasiswa::factory()->create([
        'pengajuan_id' => $pengajuan->id,
        'ipk' => 3.85,
        'persen_nilai_d' => 0,
        'similarity_index' => 7,
        'jenis_tes_bahasa_inggris' => 'TEVocS',
        'skor_bahasa_inggris' => '70',
        'status_judul_pa' => 'disetujui',
        'status_bebas_pelanggaran' => true,
    ]);
    $beritaAcara = BeritaAcara::factory()->create([
        'yudisium_event_id' => $event->id,
        'program_studi_id' => $prodi->id,
        'diajukan_by' => $stafAkademik->id,
    ]);
    $beritaAcara->pengajuan()->attach($pengajuan->id);

    $html = actingAs($stafAkademik, 'sanctum')
        ->getJson("/api/berita-acara/{$beritaAcara->id}/preview")
        ->assertOk()
        ->json('data.html');

    expect(strpos($html, 'Mahasiswa Contoh'))->toBeLessThan(strpos($html, '22/000001/<br>SV/00001'))
        ->and($html)->toContain('3,85')
        ->and($html)->toContain('0%')
        ->and($html)->toContain('7%')
        ->and($html)->toContain('TEVocS: 70')
        ->and($html)->toContain('Hari Selasa tanggal 30 Juni 2026 Pukul 13.30 WIB')
        ->and($html)->toContain('Sarjana Terapan Teknologi Rekayasa Perangkat Lunak')
        ->and($html)->toContain('Sarjana Terapan Komputer (S.Tr.Kom.)')
        ->and($html)->toContain('NIP. 111198212201610101')
        ->and($html)->not->toContain('{{');
});
