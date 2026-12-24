<?php

use App\Http\Controllers\Admin\FormController;
use App\Http\Controllers\Admin\FormFieldController;
use App\Http\Controllers\Admin\RiwayatPerubahanController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SkorsingController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\YudisiumEventController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\BeritaAcaraPdfController;
use App\Http\Controllers\BeritaAcaraTemplateController;
use App\Http\Controllers\DosenPembimbingController;
use App\Http\Controllers\GuideDocumentController;
use App\Http\Controllers\Kadep\KadepBeritaAcaraController;
use App\Http\Controllers\Kaprodi\KaprodiBeritaAcaraController;
use App\Http\Controllers\MahasiswaDashboardController;
use App\Http\Controllers\Manit\ManitBeritaAcaraController;
use App\Http\Controllers\PengajuanKonfirmasiController;
use App\Http\Controllers\PengajuanYudisiumController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgramStudiController;
use App\Http\Controllers\StafAkademik\NotifikasiController;
use App\Http\Controllers\StafAkademik\StafAkademikBeritaAcaraController;
use App\Http\Controllers\StafAkademik\StafAkademikPengajuanController;
use App\Http\Controllers\StafAkademik\StafDashboardController;
use App\Http\Controllers\TandaTanganController;
use App\Http\Controllers\UploadController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Public Auth Routes
Route::prefix('auth/google')->group(function () {
    Route::get('/redirect', [GoogleAuthController::class, 'redirectToGoogle']);
    Route::get('/callback', [GoogleAuthController::class, 'handleGoogleCallback']);
});

// Protected Routes (Butuh Header Authorization: Bearer {token})
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [GoogleAuthController::class, 'logout']);

    // Profil User
    Route::get('/me', [ProfileController::class, 'show']);
    Route::match(['put', 'patch'], '/me', [ProfileController::class, 'update']);
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::match(['put', 'patch'], '/profile', [ProfileController::class, 'update']);
    Route::match(['put', 'patch'], '/user', [ProfileController::class, 'update']);

    // Pengajuan Yudisium (Mahasiswa)
    Route::middleware('role:mahasiswa')->group(function () {
        Route::get('/pengajuan/active-form', [PengajuanYudisiumController::class, 'activeForm']);
        Route::get('/pengajuan/me', [PengajuanYudisiumController::class, 'me']);
        Route::post('/pengajuan', [PengajuanYudisiumController::class, 'store']);
        Route::put('/pengajuan', [PengajuanYudisiumController::class, 'update']);
    });

    Route::get('/mahasiswa/dashboard', MahasiswaDashboardController::class)->middleware('role:mahasiswa');

    // Draft BA dan konfirmasi data di dalamnya (Mahasiswa)
    Route::middleware('role:mahasiswa')->prefix('pengajuan/me')->group(function () {
        Route::get('/berita-acara', [PengajuanKonfirmasiController::class, 'beritaAcara']);
        Route::post('/berita-acara/konfirmasi', [PengajuanKonfirmasiController::class, 'konfirmasiBeritaAcara']);
        Route::post('/berita-acara/catatan-revisi', [PengajuanKonfirmasiController::class, 'catatanRevisiBeritaAcara']);
    });

    // Panduan dan template unduhan (GLB-06); izin unggah/hapus dicek per kategori
    Route::get('/panduan', [GuideDocumentController::class, 'index']);
    Route::get('/panduan/{guideDocument}/unduh', [GuideDocumentController::class, 'unduh']);
    Route::post('/panduan', [GuideDocumentController::class, 'store']);
    Route::delete('/panduan/{guideDocument}', [GuideDocumentController::class, 'destroy']);

    // Upload Dokumen
    Route::post('/uploads', [UploadController::class, 'store']);
    Route::get('/pengajuan-dokumen/{fieldValue}', [UploadController::class, 'show']);

    // Master Data — Prodi & Periode Yudisium
    Route::get('/program-studi', [ProgramStudiController::class, 'index']);
    Route::get('/dosen-pembimbing', [DosenPembimbingController::class, 'index']);
    Route::get('/yudisium-events', [YudisiumEventController::class, 'index']);

    // Berita Acara Preview & Export
    Route::get('/berita-acara/{beritaAcara}/preview', [BeritaAcaraPdfController::class, 'preview']);
    Route::get('/berita-acara/{beritaAcara}/export', [BeritaAcaraPdfController::class, 'export']);

    // Staf Akademik Routes
    Route::middleware('role:staf_akademik,super_admin')->prefix('staf-akademik')->group(function () {
        Route::get('/dashboard', StafDashboardController::class);
        Route::get('/pengajuan', [StafAkademikPengajuanController::class, 'index']);
        Route::get('/pengajuan/{pengajuan}', [StafAkademikPengajuanController::class, 'show']);
        Route::post('/pengajuan/{pengajuan}/kembalikan', [StafAkademikPengajuanController::class, 'kembalikan']);
        Route::patch('/pengajuan/{pengajuan}/field-values', [StafAkademikPengajuanController::class, 'ubahData']);
        Route::put('/pengajuan/{pengajuan}/penilaian', [StafAkademikPengajuanController::class, 'storePenilaian']);
        Route::post('/pengajuan/{pengajuan}/checklist', [StafAkademikPengajuanController::class, 'checklist']);

        Route::get('/notifikasi', [NotifikasiController::class, 'index']);
        Route::post('/notifikasi/{notificationLog}/kirim-ulang', [NotifikasiController::class, 'kirimUlang']);

        Route::post('/yudisium-events', [YudisiumEventController::class, 'store']);
        Route::patch('/yudisium-events/{event}', [YudisiumEventController::class, 'update']);

        Route::get('/berita-acara', [StafAkademikBeritaAcaraController::class, 'index']);
        Route::get('/berita-acara/{beritaAcara}', [StafAkademikBeritaAcaraController::class, 'show']);
        Route::get('/berita-acara/{beritaAcara}/catatan', [StafAkademikBeritaAcaraController::class, 'catatan']);
        Route::post('/berita-acara/{beritaAcara}/kirim-draft', [StafAkademikBeritaAcaraController::class, 'kirimDraft']);
        Route::post('/berita-acara/{beritaAcara}/skorsing', [StafAkademikBeritaAcaraController::class, 'skorsing']);
        Route::post('/berita-acara/{beritaAcara}/ajukan', [StafAkademikBeritaAcaraController::class, 'ajukan']);
        Route::post('/berita-acara', [StafAkademikBeritaAcaraController::class, 'store']);
        Route::patch('/berita-acara/{beritaAcara}', [StafAkademikBeritaAcaraController::class, 'update']);
    });

    // Approval per berita acara berjenjang: Kaprodi (prodi sendiri) -> Manit -> Kadep
    Route::middleware('role:kaprodi')->prefix('kaprodi')->group(function () {
        Route::get('/berita-acara', [KaprodiBeritaAcaraController::class, 'index']);
        Route::get('/berita-acara/status-prodi', [KaprodiBeritaAcaraController::class, 'statusProdi']);
        Route::get('/berita-acara/{beritaAcara}', [KaprodiBeritaAcaraController::class, 'show']);
        Route::get('/berita-acara/{beritaAcara}/mahasiswa', [KaprodiBeritaAcaraController::class, 'mahasiswa']);
        Route::patch('/berita-acara/{beritaAcara}/approve', [KaprodiBeritaAcaraController::class, 'approve']);
        Route::patch('/berita-acara/{beritaAcara}/reject', [KaprodiBeritaAcaraController::class, 'reject']);
    });

    Route::middleware('role:manit')->prefix('manit')->group(function () {
        Route::get('/berita-acara', [ManitBeritaAcaraController::class, 'index']);
        Route::get('/berita-acara/status-prodi', [ManitBeritaAcaraController::class, 'statusProdi']);
        Route::get('/berita-acara/{beritaAcara}', [ManitBeritaAcaraController::class, 'show']);
        Route::get('/berita-acara/{beritaAcara}/mahasiswa', [ManitBeritaAcaraController::class, 'mahasiswa']);
        Route::patch('/berita-acara/{beritaAcara}/approve', [ManitBeritaAcaraController::class, 'approve']);
        Route::patch('/berita-acara/{beritaAcara}/reject', [ManitBeritaAcaraController::class, 'reject']);
    });

    Route::middleware('role:kadep')->prefix('kadep')->group(function () {
        Route::get('/berita-acara', [KadepBeritaAcaraController::class, 'index']);
        Route::get('/berita-acara/status-prodi', [KadepBeritaAcaraController::class, 'statusProdi']);
        Route::get('/berita-acara/{beritaAcara}', [KadepBeritaAcaraController::class, 'show']);
        Route::get('/berita-acara/{beritaAcara}/mahasiswa', [KadepBeritaAcaraController::class, 'mahasiswa']);
        Route::patch('/berita-acara/{beritaAcara}/approve', [KadepBeritaAcaraController::class, 'approve']);
        Route::patch('/berita-acara/{beritaAcara}/reject', [KadepBeritaAcaraController::class, 'reject']);
    });

    // E-Signature (Kaprodi/Manit/Kadep)
    Route::middleware('role:kaprodi,manit,kadep')->group(function () {
        Route::post('/signature', [TandaTanganController::class, 'store']);
        Route::get('/signature/me', [TandaTanganController::class, 'me']);
        Route::put('/signature/me', [TandaTanganController::class, 'update']);
    });

    // Admin Routes
    // Skorsing dari popout super admin; staf akademik juga boleh mengakses (alur FE)
    Route::prefix('admin')->middleware('role:staf_akademik,super_admin')->group(function () {
        Route::apiResource('skorsing', SkorsingController::class)->except(['show']);
    });

    Route::prefix('admin')->middleware('role:super_admin')->group(function () {
        // Berita Acara Template
        Route::get('/program-studi/{prodi}/berita-acara-template', [BeritaAcaraTemplateController::class, 'show']);
        Route::put('/program-studi/{prodi}/berita-acara-template', [BeritaAcaraTemplateController::class, 'update']);
        Route::post('/program-studi/{prodi}/berita-acara-template/preview', [BeritaAcaraTemplateController::class, 'preview']);

        Route::apiResource('forms', FormController::class);

        Route::get('forms/{form}/preview', [FormController::class, 'preview']);
        Route::get('forms/{form}/fields', [FormFieldController::class, 'index']);
        Route::post('forms/{form}/fields', [FormFieldController::class, 'store']);
        Route::patch('forms/{form}/fields/{field}', [FormFieldController::class, 'update']);
        Route::delete('forms/{form}/fields/{field}', [FormFieldController::class, 'destroy']);

        Route::apiResource('events', YudisiumEventController::class);
        Route::apiResource('users', AdminUserController::class)->except(['edit', 'create']);
        Route::patch('users/{user}/status', [AdminUserController::class, 'updateStatus']);
        Route::get('users/{user}/riwayat', [AdminUserController::class, 'riwayat']);
        Route::apiResource('roles', RoleController::class)->only(['index']);
        Route::apiResource('dosen-pembimbing', DosenPembimbingController::class)
            ->except(['show'])
            ->parameters(['dosen-pembimbing' => 'dosenPembimbing']);

        // Riwayat Perubahan
        Route::get('riwayat', [RiwayatPerubahanController::class, 'index']);
        Route::get('riwayat/ringkasan', [RiwayatPerubahanController::class, 'ringkasan']);
        Route::get('riwayat/{riwayat}', [RiwayatPerubahanController::class, 'show']);
    });
});
