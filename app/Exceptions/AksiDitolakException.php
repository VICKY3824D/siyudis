<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Aksi ditolak karena aturan bisnis (409/422/403), bukan error server.
 */
class AksiDitolakException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $data  Data tambahan yang ikut di respons, misalnya missing_prodi.
     */
    public function __construct(string $message, private int $statusCode = 409, private array $data = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $this->getMessage(),
            ...$this->data,
        ], $this->statusCode);
    }

    public function report(): void {}
}
