# SIYUDIS Backend

SIYUDIS (Sistem Informasi Yudisium) adalah aplikasi untuk mengelola pengajuan yudisium dari mahasiswa sampai berita acara (BA) yudisium terbit. Pengguna aplikasi ini adalah mahasiswa, staf akademik, pejabat (Kaprodi, Manit, Kadep), dan super admin.

Repo ini berisi backend berupa REST API. Frontend ada di repo terpisah: [nadhirafas/siyudis-fe](https://github.com/nadhirafas/siyudis-fe).

## Tech Stack

- PHP 8.4, Laravel 13
- MySQL
- Laravel Sanctum untuk token API (Bearer)
- Laravel Socialite untuk login Google
- barryvdh/laravel-dompdf untuk PDF berita acara
- dedoc/scramble untuk dokumentasi API
- Pest untuk testing, Laravel Pint untuk format kode

## Setup Lokal

Yang perlu disiapkan:

- PHP 8.4 dengan ekstensi `pdo_mysql` dan `gd`, ditambah `pdo_sqlite` untuk menjalankan tes
- Composer
- MySQL
- `upload_max_filesize` minimal `10M` dan `post_max_size` di atasnya (misalnya `12M`) di `php.ini`, karena dokumen panduan boleh sampai 10 MB

```bash
git clone https://github.com/VICKY3824D/siyudis.git
cd siyudis
composer install
cp .env.example .env
php artisan key:generate
```

Buat database MySQL kosong (nama default `siyudis`), sesuaikan `DB_*` di `.env`, lalu:

```bash
php artisan migrate --seed
php artisan storage:link
```

Seeder hanya mengisi role, program studi, dan form pengajuan default. Akun mahasiswa dibuat otomatis saat pertama kali login Google. Untuk super admin pertama, login sekali lewat FE, lalu ubah role akun tersebut:

```bash
php artisan tinker --execute '$id = App\Models\Role::where("name", "super_admin")->value("id"); $u = App\Models\User::where("email", "nama@ugm.ac.id")->firstOrFail(); $u->roles()->sync([$id]); $u->update(["role_id" => $id]);'
```

Jalankan di Git Bash atau terminal Linux/macOS; PowerShell 5.1 membuang tanda kutip di dalam perintah ini. Setelah itu akun staf dan pejabat dibuat, dan role akun lain diatur, dari halaman super admin.

### Google OAuth

Buat OAuth Client ID sendiri di Google Cloud Console (tipe Web application), lalu isi di `.env`:

```
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=http://localhost:5173/auth/callback
```

Redirect URI mengarah ke **frontend**, bukan backend. Google mengembalikan `?code=...` ke halaman FE, lalu FE menukarnya ke `GET /api/auth/google/callback` dan menerima token Sanctum. URI yang sama harus didaftarkan di Google Console.

### Menjalankan

```bash
php artisan serve
php artisan queue:work
```

Jalankan keduanya di terminal terpisah. Queue worker wajib hidup karena notifikasi email dikirim lewat antrean.

Di repo frontend, arahkan `VITE_API_URL` di `.env` ke backend ini: `http://localhost:8000/api`.

## Konfigurasi Penting

**.env**

| Key | Keterangan |
| --- | --- |
| `GOOGLE_*` | Kredensial OAuth, lihat di atas |
| `QUEUE_CONNECTION` | Default `database`. Butuh worker yang berjalan |
| `MAIL_MAILER` | Untuk lokal cukup `log`: email ditulis ke `storage/logs/laravel.log`. Lihat [Notifikasi Email](#notifikasi-email) |
| `NOTIFIKASI_WHATSAPP_ENABLED` | Default `false`. Provider WhatsApp belum ada; lihat [Notifikasi WhatsApp](#notifikasi-whatsapp-belum-selesai) |

**config/siyudis.php**: domain email yang boleh login, batas ukuran dan tipe file upload per jenis (dokumen, tanda tangan, panduan, avatar), dan default jumlah data per halaman.

**config/notifikasi.php**: jumlah percobaan dan jeda kirim ulang notifikasi.

**Penyimpanan file**

- Disk `local` (private): dokumen pengajuan mahasiswa, dokumen panduan, dan PDF BA terbit. Hanya bisa diakses lewat endpoint yang berotorisasi. Nilai field dokumen menyimpan path relatif, bukan URL.
- Disk `public`: avatar dan tanda tangan pejabat. Butuh `storage:link`.

## Notifikasi Email

Email dikirim otomatis ke mahasiswa saat:

- pengajuannya dikembalikan staf,
- draft BA dikirim untuk dikonfirmasi,
- BA terbit,
- ia diskors atau dikeluarkan dari draft BA karena skorsing, dan
- skorsingnya dicabut.

Pengembalian BA oleh pejabat dan perubahan durasi skorsing tidak mengirim email.

> **Perhatian:** selama `MAIL_MAILER=log`, notifikasi tetap tercatat `terkirim` di `notification_logs` padahal mahasiswa tidak menerima apa pun.

**Tes di lokal dengan Mailpit**

Mailpit menampung email di komputer sendiri, tidak mengirimnya ke internet. Di Laragon, programnya ada di folder `bin/mailpit`.

1. Jalankan `mailpit.exe`.
2. Isi `.env`:

   ```env
   MAIL_MAILER=smtp
   MAIL_HOST=127.0.0.1
   MAIL_PORT=1025
   ```

3. Hentikan queue worker yang sedang berjalan, lalu jalankan lagi `php artisan queue:work`.
4. Lakukan salah satu aksi di atas, lalu buka `http://localhost:8025`.

**Memasang di server**

1. Siapkan akun email khusus sistem, bukan akun pribadi, supaya notifikasi tidak bergantung pada satu orang.
2. Isi `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, dan `MAIL_PASSWORD` sesuai penyedia email.
3. Ganti `MAIL_FROM_ADDRESS` dan `APP_NAME` dari nilai bawaan, karena keduanya tampil sebagai pengirim email.
4. Pastikan `queue:work` selalu hidup, misalnya dengan Supervisor. Setiap kali `.env` berubah, jalankan `php artisan config:cache` dan `php artisan queue:restart`.

## Role dan Hak Akses

Ada 6 role: `mahasiswa`, `staf_akademik`, `kaprodi`, `manit`, `kadep`, `super_admin`.

- Akses route dibatasi middleware `role:...` (lihat `routes/api.php`).
- Satu user bisa punya beberapa role lewat tabel `role_user`, tetapi role ganda hanya diizinkan untuk kombinasi `staf_akademik` + `super_admin` (`User::ROLE_GANDA`). `role_id` di tabel `users` adalah role utama.
- Jabatan Kaprodi (satu per prodi), Manit, dan Kadep hanya boleh dipegang satu user aktif. Aturan ini dijaga oleh unique index pada kolom `users.kunci_jabatan`, yang diisi otomatis saat user disimpan.
- Jabatan pejabat tidak bisa diganti selama masih ada periode yang aktif, karena BA periode itu masih bisa diproses. Tutup semua periode aktif dulu sebelum mengganti pejabat.
- Login hanya untuk email dengan domain di `config/siyudis.php`. Akun nonaktif ditolak dan tokennya dicabut.

## Alur Bisnis

Bagian ini menjelaskan proses yudisium dari pembukaan periode sampai berita acara terbit.

**Periode yudisium.** Staf atau super admin membuat periode. Beberapa periode boleh aktif bersamaan asal tanggalnya tidak bertabrakan. Saat periode dibuat, form pendaftaran terbaru otomatis disalin menjadi snapshot (kalau belum ada form, pembuatan ditolak 422) dan draft BA dibuat untuk setiap prodi. Tombol "Buka Periode" di FE selalu membuat periode baru, bukan membuka ulang periode lama. Dashboard dan daftar periode memakai urutan `YudisiumEvent::scopeUrutanUtama()`: periode aktif yang sedang dibuka lebih dulu.

**Pengajuan mahasiswa.** Mahasiswa mengisi form dinamis, lalu staf memeriksanya. Status pengajuan berurutan:

| Status | Arti |
| --- | --- |
| `submitted` | Diajukan mahasiswa |
| `dikembalikan` | Dikembalikan staf untuk diperbaiki mahasiswa |
| `checking_akademik` | Staf mulai mengisi data penilaian |
| `verified_akademik` | Staf menandai data benar; masuk draft BA prodi |
| `waiting_student_confirmation` | Draft dikirim ke mahasiswa untuk dikonfirmasi |
| `confirmed_by_student` / `student_revision_requested` | Mahasiswa memilih Data Benar atau mengirim catatan revisi |
| `final_checked_akademik` | Checklist akhir staf, siap diajukan dalam BA |
| `completed` | BA terbit |
| `skorsing` | Dikeluarkan dari draft BA karena skorsing |

**Berita acara.** Setelah semua mahasiswa dichecklist, staf mengajukan BA. Saat diajukan, template BA prodi disalin ke BA itu, sehingga perubahan template sesudahnya tidak mengubah BA yang sedang diproses. Approval berjenjang: Kaprodi, kemudian Manit, kemudian Kadep. BA terbit otomatis setelah Kadep menyetujui. Penolakan di tahap mana pun mengembalikan BA ke staf (status `ditolak`). Setelah diperbaiki, BA diajukan ulang mulai dari Kaprodi dengan `current_cycle` baru.

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> diajukan: staf mengajukan
    diajukan --> approved_kaprodi: Kaprodi
    approved_kaprodi --> approved_manit: Manit
    approved_manit --> completed: Kadep, BA terbit
    diajukan --> ditolak
    approved_kaprodi --> ditolak
    approved_manit --> ditolak
    ditolak --> diajukan: diperbaiki, diajukan ulang
```

**Skorsing.** Mahasiswa bisa diskors dari dua tempat: staf dari halaman BA ketika BA dikembalikan pejabat (`POST /api/staf-akademik/berita-acara/{id}/skorsing`), atau super admin dari halaman riwayat (`/api/admin/skorsing`). Durasi dalam hari, minggu, bulan, atau tahun. Pengajuan berstatus `skorsing` dan keluar dari draft BA. Akun mahasiswa tidak dinonaktifkan, tetapi ia tidak bisa mendaftar ulang selama masa skorsing.

**Daftar ulang.** Mahasiswa mendaftar ulang di periode lain (`infoDaftarUlang` di `GET /api/pengajuan/me`) bila pengajuan lamanya:

- `skorsing` dan masa skorsingnya sudah selesai,
- `dikembalikan` dan periodenya sudah tidak berlangsung, atau
- `verified_akademik`/`final_checked_akademik` tetapi belum masuk BA.

Pengajuan lama yang sudah diganti pendaftaran baru hanya menjadi riwayat dan tidak bisa diproses lagi.

Dashboard mahasiswa menampilkan proses ini sebagai tracker (`TrackerPengajuanService`).

**Panduan dan dokumen.** Ada lima dokumen PDF, satu file per kategori (`GuideDocument::KATEGORI`). Mengunggah ulang mengganti file lama.

| Kategori | Dilihat oleh | Dikelola oleh |
| --- | --- | --- |
| `panduan_pengajuan`, `template_form_pengajuan`, `template_pembatalan_mk_pilihan`, `template_checklist_judul_ta` | Mahasiswa, staf, super admin | Staf dan super admin |
| `panduan_penggunaan` | Staf, super admin, Kaprodi, Manit, Kadep | Super admin |

Akun dengan role ganda cukup punya salah satu role yang berwenang.

## Struktur Kode

```
app/
  Http/Controllers/   per area: Admin/, StafAkademik/, Kaprodi/, Manit/, Kadep/, Auth/
  Http/Requests/      validasi input (Form Request)
  Http/Middleware/    EnsureUserHasRole (alias `role`)
  Services/           aturan bisnis
  Jobs/               KirimNotifikasiJob
  Models/             Eloquent model beserta konstanta status
  Exceptions/         AksiDitolakException, ApprovalException
```

Pola yang dipakai:

- **Controller pejabat** (Kaprodi, Manit, Kadep) turunan dari `PejabatBeritaAcaraController`. Subclass hanya menentukan role-nya.
- **Aturan bisnis ada di Service**, bukan di controller. Contohnya `BeritaAcaraApprovalService` (approval), `VerifikasiPengajuanService` (verifikasi staf), `YudisiumEventService` (periode), dan `UserAccessService` (manajemen akun).
- **Aksi yang ditolak aturan bisnis** dilempar sebagai `AksiDitolakException` atau `ApprovalException`. Keduanya dirender otomatis menjadi JSON error (409, 422, atau 403) dan tidak masuk log.
- **Semua perubahan penting dicatat** lewat `PencatatRiwayat::catat()` ke tabel `riwayat_perubahan`. Pakai `PencatatRiwayat::bandingkan()` untuk menyusun detail field lama dan baru.
- **Notifikasi** dikirim lewat `PengirimNotifikasi`, yang mencatat ke `notification_logs` lalu men-dispatch `KirimNotifikasiJob`. Tiap kanal (`KanalEmail`, `KanalWhatsApp`) mengimplementasikan `KanalNotifikasi`.
- **Format respons** konsisten: `{ "status": "success" | "error", "message": ..., "data": ... }`.

Komentar di kode sering merujuk kode requirement seperti `MHS-03`, `STF-12`, `K-25`, atau `T-19`. Kode-kode ini berasal dari dokumen kebutuhan tim. Tautan ke dokumen tersebut akan ditambahkan menyusul.

## Dokumentasi API

Dokumentasi API dibuat otomatis oleh Scramble dari route dan Form Request:

- UI: `/docs/api`
- OpenAPI JSON: `/docs/api.json`

Di luar production dokumentasi terbuka untuk siapa saja; di production hanya untuk super admin (gate `viewApiDocs`).

Semua endpoint ada di bawah prefix `/api`. Selain login Google, semua endpoint membutuhkan header `Authorization: Bearer {token}`.

## Testing

```bash
php artisan test --compact
php artisan test --compact tests/Feature/PengajuanSubmissionTest.php
php artisan test --compact --filter=nama_tes
```

Tes memakai SQLite in-memory (diatur di `phpunit.xml`), jadi tidak menyentuh database MySQL. File `.env.testing` tidak wajib. Kalau dibuat, isi `APP_KEY`-nya dengan `php artisan key:generate --env=testing`.

Konvensi tes:

- Pakai Pest, dan sebagian besar berupa feature test yang memanggil endpoint API.
- Data dibuat dengan factory. Role dibuat di `beforeEach` sesuai kebutuhan tes.
- Nama tes ditulis dalam bahasa Indonesia dan menjelaskan perilakunya, misalnya `test('akun nonaktif ditolak 403 tanpa token', ...)`.
- Setiap perubahan perilaku atau bug fix disertai tes yang mencakupnya.

## Konvensi Tim

- **Branch**: `<nama>/<jenis>/<topik>`, contohnya `mirna/feat/guide-documents` atau `mirna/fix/hapus-ttl`. Jenis yang dipakai: `feat`, `fix`, `refactor`, `docs`, `chore`.
- **Commit**: `<jenis>: <deskripsi singkat dalam bahasa Indonesia>`, ditambah kode requirement kalau ada, misalnya `feat: dashboard staf per periode aktif (STF-01)`.
- **Merge** ke `master` lewat pull request.
- **Format kode**: jalankan `vendor/bin/pint --dirty` sebelum commit.
- **Struktur baru**: file baru dibuat dengan `php artisan make:...`. Penamaan domain memakai bahasa Indonesia (`PencatatRiwayat`, `kembalikan()`, `masukkanKeBeritaAcara()`), sedangkan istilah framework tetap bahasa Inggris.

## Hal yang Perlu Diperhatikan

Hal-hal di bawah ini sengaja dibuat begitu. Jangan diubah tanpa diskusi tim.

- **Field inti form dikunci.** Field `is_system` (Nama Lengkap, NIM, Program Studi, Dosen Pembimbing, No. WA, link video TA) tidak bisa dihapus, dan atribut di `FormField::ATRIBUT_TERKUNCI` tidak bisa diubah lewat form builder.
- **Form periode berupa snapshot.** Mengubah form hanya berlaku untuk periode berikutnya. Form milik periode yang sudah berjalan tidak boleh diedit.
- **BA terbit dikunci total.** Data BA dan data mahasiswa di dalamnya tidak bisa diubah setelah terbit. Data penilaian juga terkunci selama BA sedang dalam proses approval.
- **Verifikasi awal cukup predikat.** Atribut BA lain (IPK, SKS, dan seterusnya) boleh menyusul di draft BA, tetapi harus lengkap sebelum draft dikirim ke mahasiswa.
- **Mengubah data mereset konfirmasi.** Selama BA masih draft atau sedang dikembalikan pejabat, staf boleh mengubah data yang sudah dikonfirmasi mahasiswa, tetapi mahasiswa itu harus mengonfirmasi ulang.
- **Mahasiswa hanya melihat datanya sendiri sebelum BA terbit.** Draft dan pratinjau BA untuk mahasiswa hanya berisi barisnya sendiri. PDF BA yang sudah terbit berisi semua mahasiswa.
- **NIP dan jam rapat di BA diambil dari data lain.** NIP pejabat berasal dari `nomor_induk` akunnya. NIP (18 angka) diisi super admin di Manajemen Role atau pejabat sendiri di halaman profilnya, dan wajib untuk Kaprodi, Manit, dan Kadep. Tanpa NIP yang valid, BA tidak bisa diajukan, disetujui, atau terbit. Jam rapat diambil dari `tgl_yudisium` periode. Periode lama yang tersimpan tanpa jam tercetak "Pukul 00.00".
- **Nomor BA diisi staf, satu nomor per prodi.** Prodi yang yudisium di hari yang sama tetap memakai nomor berbeda, dan nomor yang sudah dipakai BA lain ditolak. Nomor boleh menyusul setelah BA diajukan, tetapi Kadep tidak bisa menyetujui BA yang nomornya masih kosong. Setelah terbit, nomor tidak bisa diubah.
- **Nama file PDF BA dibuat backend.** Formatnya `Berita Acara Yudisium TRIK - 30 Juni 2026.pdf`, dengan tanggal dari `tgl_yudisium`, dan diawali `Draft` kalau belum terbit. FE membacanya dari header `Content-Disposition`.
- **Tanda tangan di-snapshot saat approve.** File disalin ke `tanda-tangan-snapshots/` supaya BA lama tidak berubah kalau pejabat mengganti tanda tangannya.
- **Riwayat tidak ikut terhapus.** Menghapus user atau pengajuan tidak menghapus riwayatnya, dan nama pelaku disimpan sebagai snapshot.
- **Template BA dikunci saat diajukan.** Salinan template disimpan di `berita_acara.template_html`; BA yang sudah diajukan tidak ikut berubah kalau template prodi diedit.
- **Wajib empat prodi.** Pembuatan periode membutuhkan empat prodi (`YudisiumEventService::KODE_PRODI`), yang dicocokkan dari singkatan dalam kurung di `nama_prodi`, misalnya `(TRPL)`.
- **Migration tidak bisa di-rollback.** `2026_12_11_224523_remove_tempat_tanggal_lahir_from_form_fields` menghapus field Tempat/Tanggal Lahir secara permanen. Field yang sudah berisi isian mahasiswa hanya di-soft delete.
- **Path dokumen lama.** Dokumen pengajuan lama yang masih tersimpan di disk public bisa dipindahkan ke disk private dengan `php artisan dokumen:pindahkan-ke-private`.

## Known Issues dan Catatan Teknis

- Status pengajuan dan BA sebagian sudah berupa konstanta di model, tetapi sebagian masih berupa string literal di controller dan service.
- Beberapa Policy di `app/Policies` masih berupa scaffold yang belum dipakai. Otorisasi saat ini lewat middleware `role` dan pengecekan di controller atau service.
- Tautan ke dokumen kode requirement belum tersedia.

## Notifikasi WhatsApp belum selesai

Provider WhatsApp belum ditentukan, sehingga notifikasi saat ini hanya terkirim lewat email. Kerangkanya sudah ada, tinggal dilanjutkan:

- `app/Services/KanalWhatsApp.php`: isi method `kirim()` dengan pemanggilan API provider. Saat ini method itu sengaja melempar exception.
- `.env`: ubah `NOTIFIKASI_WHATSAPP_ENABLED=true` dan tambahkan kredensial provider (daftarkan juga di `config/notifikasi.php`).
- Nomor tujuan diambil dari isian No. WA di pengajuan mahasiswa (`PengirimNotifikasi`).
- Pencatatan ke `notification_logs`, antrean (`KirimNotifikasiJob`), dan percobaan ulang sudah berjalan untuk kanal WhatsApp juga. Selama masih nonaktif, notifikasi WhatsApp dicatat dengan status `dilewati`.

## Pengelola

Tim PMLD 2026 - SIYUDIS

Backend:

- [@mirnanodes](https://github.com/mirnanodes)
- [@VICKY3824D](https://github.com/VICKY3824D)
