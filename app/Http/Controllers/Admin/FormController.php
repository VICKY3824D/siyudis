<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFormRequest;
use App\Http\Requests\UpdateFormRequest;
use App\Models\Form;
use App\Services\FormBuilderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FormController extends Controller
{
    public function __construct(private FormBuilderService $formBuilder) {}

    public function index(Request $request): JsonResponse
    {
        $forms = Form::withCount('fields')
            ->when(! $request->boolean('termasuk_snapshot'), fn ($query) => $query->where('is_snapshot', false))
            ->latest()
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $forms,
        ]);
    }

    public function store(StoreFormRequest $request): JsonResponse
    {
        $form = Form::create($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Form berhasil dibuat',
            'data' => $form,
        ], 201);
    }

    public function show(Form $form): JsonResponse
    {
        $form->load(['fields' => function ($query) {
            $query->orderBy('order_position', 'asc');
        }]);

        return response()->json([
            'status' => 'success',
            'data' => $form,
        ]);
    }

    /**
     * Pratinjau form seperti yang dilihat mahasiswa dengan prodi, angkatan, dan
     * status alih program tertentu (SA-08).
     */
    public function preview(Request $request, Form $form): JsonResponse
    {
        $validated = $request->validate([
            'program_studi_id' => ['nullable', 'integer', 'exists:program_studi,id'],
            'angkatan' => ['nullable', 'integer', 'between:2000,2100'],
            'alih_program' => ['nullable', 'boolean'],
        ]);

        $fields = $form->fields()
            ->berlakuUntuk(
                $validated['program_studi_id'] ?? null,
                $validated['angkatan'] ?? null,
                $request->boolean('alih_program'),
            )
            ->where('is_visible', true)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'form' => $form->only(['id', 'nama_form', 'deskripsi']),
                'identitas' => $fields->where('section', 'identitas')->values(),
                'dokumen' => $fields->where('section', 'dokumen')->values(),
            ],
        ]);
    }

    public function update(UpdateFormRequest $request, Form $form): JsonResponse
    {
        $form = $this->formBuilder->ubahForm($form, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Form berhasil diperbarui',
            'data' => $form,
        ]);
    }

    public function destroy(Form $form): JsonResponse
    {
        $this->formBuilder->hapusForm($form);

        return response()->json([
            'status' => 'success',
            'message' => 'Form berhasil dihapus',
        ]);
    }
}
