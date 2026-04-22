<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

trait ApiResponse
{
    protected function responseJson($status = null, $message = '', $errorCode = null, $data = null, $httpCode = null): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'errorCode' => $errorCode,
            'message' => $message,
            'result' => $data,
        ], $httpCode);
    }

}
