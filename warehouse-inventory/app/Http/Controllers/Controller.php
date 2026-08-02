<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as BaseController;
use Throwable;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * Build a JSON error response from a thrown exception.
     */
    protected function errorResponse(Throwable $e, int $status = 400): JsonResponse
    {
        return response()->json([
            'message' => $e->getMessage(),
        ], $status);
    }
}
