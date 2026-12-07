<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kanal WhatsApp
    |--------------------------------------------------------------------------
    |
    | Provider WhatsApp belum ditentukan (T-26). Selama nonaktif, notifikasi
    | WhatsApp tetap dicatat di notification_logs dengan status "dilewati".
    |
    */

    'whatsapp' => [
        'enabled' => (bool) env('NOTIFIKASI_WHATSAPP_ENABLED', false),
    ],

    /*
    | Percobaan otomatis per notifikasi dan jeda antar percobaan (detik).
    */

    'percobaan' => 3,

    'jeda' => [60, 300],

];
