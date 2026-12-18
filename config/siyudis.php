<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Domain Email Login
    |--------------------------------------------------------------------------
    |
    | Login Google hanya diterima untuk akun dengan domain email berikut.
    |
    */

    'email_domains' => ['ugm.ac.id', 'mail.ugm.ac.id'],

    /*
    |--------------------------------------------------------------------------
    | Batas Upload
    |--------------------------------------------------------------------------
    |
    | Ukuran maksimal dalam kilobyte dan ekstensi yang diizinkan per jenis file.
    | Dokumen pengajuan maksimal 5 MB (K-27).
    |
    */

    'upload' => [
        'dokumen' => [
            'max_kb' => 5120,
            'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
        ],
        'tanda_tangan' => [
            'max_kb' => 5120,
            'mimes' => ['jpg', 'jpeg', 'png'],
        ],
        'panduan' => [
            'max_kb' => 10240,
            'mimes' => ['pdf'],
        ],
        'avatar' => [
            'max_kb' => 2048,
            'mimes' => ['jpeg', 'png', 'jpg', 'webp'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Paginasi
    |--------------------------------------------------------------------------
    |
    | `per_page` dipakai bila request tidak mengirim parameter `limit`.
    | `max_per_page` adalah batas atas `limit`; frontend saat ini meminta
    | hingga 500 baris (riwayat perubahan) sekaligus.
    |
    */

    'per_page' => 15,

    'max_per_page' => 500,

];
