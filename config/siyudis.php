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
    | Jumlah baris per halaman bila request tidak mengirim parameter `limit`.
    |
    */

    'per_page' => 15,

];
