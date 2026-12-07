<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Aksi ditolak karena aturan bisnis (409/422/403), bukan error server.
 */
class AksiDitolakException extends RuntimeException
{
    public function __construct(string $message, private int $statusCode = 409)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $this->getMessage(),
        ], $this->statusCode);
    }

    public function report(): void {}
}
