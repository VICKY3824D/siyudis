<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Jumlah baris per halaman dari parameter `limit`, dibatasi antara 1 dan `siyudis.max_per_page`.
     */
    protected function perPage(Request $request): int
    {
        $limit = $request->integer('limit', config('siyudis.per_page'));

        return min(max($limit, 1), config('siyudis.max_per_page'));
    }
}
