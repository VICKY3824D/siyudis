<?php

use App\Jobs\KirimNotifikasiJob;
use App\Mail\NotifikasiMahasiswaMail;
use App\Models\Form;
use App\Models\FormField;
use App\Models\NotificationLog;
use App\Models\PengajuanFieldValue;
use App\Models\PengajuanYudisium;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;
use App\Services\PengirimNotifikasi;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->staf = User::factory()->create(['role_id' => Role::factory()->create(['name' => 'staf_akademik'])->id]);
    $this->mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'email' => 'ani@mail.ugm.ac.id',
    ]);

    $form = Form::factory()->create();
    $this->pengajuan = PengajuanYudisium::factory()->create([
        'user_id' => $this->mahasiswa->id,
        'yudisium_event_id' => YudisiumEvent::factory()->create(['form_id' => $form->id])->id,
    ]);
    $fieldWa = FormField::create([
        'form_id' => $form->id,
        'field_name' => FormField::FIELD_NOMOR_WA,
        'is_system' => true,
        'data_type' => 'freetext',
        'is_required' => true,
        'order_position' => 1,
    ]);
    PengajuanFieldValue::create(['pengajuan_id' => $this->pengajuan->id, 'form_field_id' => $fieldWa->id, 'value' => '+6281234567890']);
});

function kirimNotifikasiContoh(): array
{
    return app(PengirimNotifikasi::class)->kirim(
        test()->mahasiswa,
        NotificationLog::JENIS_PENGAJUAN_DIKEMBALIKAN,
        'Pengajuan yudisium dikembalikan',
        'Transkrip buram',
        test()->pengajuan,
    );
}

test('notifikasi email diantrekan dan WhatsApp dilewati selama provider belum ada (GLB-08, T-26)', function () {
    Queue::fake();

    [$email, $whatsApp] = kirimNotifikasiContoh();

    expect($email->status)->toBe('antri')
        ->and($email->tujuan)->toBe('ani@mail.ugm.ac.id')
        ->and($whatsApp->status)->toBe('dilewati')
        ->and($whatsApp->tujuan)->toBe('+6281234567890');

    Queue::assertPushed(KirimNotifikasiJob::class, 1);
});

test('job menandai email terkirim', function () {
    Mail::fake();

    [$email] = kirimNotifikasiContoh();

    $email->refresh();
    expect($email->status)->toBe('terkirim')
        ->and($email->percobaan)->toBe(1)
        ->and($email->dikirim_at)->not->toBeNull();
    Mail::assertSent(NotifikasiMahasiswaMail::class, fn ($mail) => $mail->hasTo('ani@mail.ugm.ac.id') && $mail->judul === 'Pengajuan yudisium dikembalikan');
});

test('email yang gagal setelah semua percobaan ditandai gagal dengan pesan terpotong', function () {
    $log = NotificationLog::factory()->create(['user_id' => $this->mahasiswa->id]);

    (new KirimNotifikasiJob($log))->failed(new RuntimeException(str_repeat('x', 800)));

    expect($log->fresh()->status)->toBe('gagal')
        ->and(strlen($log->fresh()->error))->toBeLessThanOrEqual(500);
});

test('staf melihat status pengiriman dan mengirim ulang email yang gagal', function () {
    Queue::fake();
    $gagal = NotificationLog::factory()->gagal()->create(['user_id' => $this->mahasiswa->id, 'pengajuan_id' => $this->pengajuan->id]);
    NotificationLog::factory()->create(['user_id' => $this->mahasiswa->id]);

    $this->actingAs($this->staf, 'sanctum')
        ->getJson('/api/staf-akademik/notifikasi?status=gagal')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $gagal->id);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/notifikasi/{$gagal->id}/kirim-ulang")
        ->assertOk();

    expect($gagal->fresh()->status)->toBe('antri')
        ->and($gagal->fresh()->percobaan)->toBe(0);
    Queue::assertPushed(KirimNotifikasiJob::class);
});

test('notifikasi yang tidak gagal tidak bisa dikirim ulang', function () {
    $terkirim = NotificationLog::factory()->create(['user_id' => $this->mahasiswa->id, 'status' => 'terkirim']);

    $this->actingAs($this->staf, 'sanctum')
        ->postJson("/api/staf-akademik/notifikasi/{$terkirim->id}/kirim-ulang")
        ->assertStatus(409);
});

test('mahasiswa tidak bisa melihat log notifikasi', function () {
    $this->actingAs($this->mahasiswa, 'sanctum')
        ->getJson('/api/staf-akademik/notifikasi')
        ->assertForbidden();
});
