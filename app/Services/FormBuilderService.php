<?php

namespace App\Services;

use App\Exceptions\AksiDitolakException;
use App\Models\Form;
use App\Models\FormField;
use App\Models\YudisiumEvent;

/**
 * Aturan form builder super admin (SA-06): form tidak bisa diubah selama periode
 * berjalan (K-28), field inti dikunci (K-25), dan field yang sudah punya jawaban
 * hanya di-soft delete (K-39).
 */
class FormBuilderService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function ubahForm(Form $form, array $data): Form
    {
        $this->pastikanTidakAdaPeriodeBerjalan();
        $this->pastikanBukanSnapshot($form);

        $form->update($data);

        return $form;
    }

    public function hapusForm(Form $form): void
    {
        $this->pastikanTidakAdaPeriodeBerjalan();

        if ($form->yudisiumEvents()->exists() || $form->snapshots()->whereHas('yudisiumEvents')->exists()) {
            throw new AksiDitolakException('Form tidak dapat dihapus karena sudah dipakai periode yudisium.');
        }

        $form->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function tambahField(Form $form, array $data): FormField
    {
        $this->pastikanTidakAdaPeriodeBerjalan();
        $this->pastikanBukanSnapshot($form);

        $data['order_position'] ??= $form->fields()->max('order_position') + 1;

        return $form->fields()->create($data)->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function ubahField(FormField $field, array $data): FormField
    {
        $this->pastikanTidakAdaPeriodeBerjalan();
        $this->pastikanBukanSnapshot($field->form);

        if ($field->is_system) {
            $field->fill(array_intersect_key($data, array_flip(FormField::ATRIBUT_TERKUNCI)));

            if ($field->isDirty(FormField::ATRIBUT_TERKUNCI)) {
                throw new AksiDitolakException('Field inti dikunci. Hanya deskripsi, urutan, dan tampilan yang bisa diubah.');
            }
        }

        $field->update($data);

        return $field;
    }

    public function hapusField(FormField $field): void
    {
        $this->pastikanTidakAdaPeriodeBerjalan();
        $this->pastikanBukanSnapshot($field->form);

        if ($field->is_system) {
            throw new AksiDitolakException('Field inti tidak dapat dihapus.');
        }

        if ($field->values()->exists()) {
            $field->delete();

            return;
        }

        $field->forceDelete();
    }

    private function pastikanBukanSnapshot(Form $form): void
    {
        if ($form->is_snapshot) {
            throw new AksiDitolakException('Form ini adalah salinan milik periode yudisium dan tidak dapat diubah.');
        }
    }

    private function pastikanTidakAdaPeriodeBerjalan(): void
    {
        if (YudisiumEvent::adaPeriodeBerjalan()) {
            throw new AksiDitolakException('Form tidak dapat diubah selama periode yudisium berjalan. Perubahan berlaku mulai periode berikutnya.');
        }
    }
}
