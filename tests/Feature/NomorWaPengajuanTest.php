<?php

use App\Models\Form;
use App\Models\FormField;
use App\Models\PengajuanFieldValue;
use App\Models\ProgramStudi;
use App\Models\Role;
use App\Models\User;
use App\Models\YudisiumEvent;

beforeEach(function () {
    $this->mahasiswa = User::factory()->create([
        'role_id' => Role::factory()->create(['name' => 'mahasiswa'])->id,
        'program_studi_id' => ProgramStudi::factory()->create()->id,
    ]);

    $form = Form::factory()->create();
    $this->fieldWa = FormField::create([
        'form_id' => $form->id,
        'field_name' => FormField::FIELD_NOMOR_WA,
        'data_type' => 'freetext',
        'is_system' => true,
        'is_required' => true,
        'order_position' => 1,
    ]);

    $this->event = YudisiumEvent::factory()->create([
        'form_id' => $form->id,
        'tgl_buka' => now()->subDay(),
        'tgl_tutup' => now()->addWeek(),
        'is_active' => true,
    ]);
});

function submitNomorWa(string $nomor)
{
    return test()->actingAs(test()->mahasiswa, 'sanctum')->postJson('/api/pengajuan', [
        'yudisium_event_id' => test()->event->id,
        'field_values' => [['form_field_id' => test()->fieldWa->id, 'value' => $nomor]],
        'pakta_integritas' => true,
    ]);
}

test('nomor WA tanpa 0 di depan disimpan sebagai +62 (usulan T-19)', function () {
    submitNomorWa('81234567890')->assertCreated();

    expect(PengajuanFieldValue::sole()->value)->toBe('+6281234567890');
});

test('nomor WA dengan format salah ditolak 422 (usulan T-19)', function (string $nomor) {
    submitNomorWa($nomor)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(["field_{$this->fieldWa->id}"]);
})->with(['081234567890', '6281234567890', '8123', '81234abc90']);
