<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\ResponseFactory;

/**
 * response()->json() that never fails on text with invalid UTF-8 (from an
 * email, an uploaded file name, an old database row): those bytes become
 * U+FFFD instead of the whole request ending in "Server error".
 */
class SafeJsonResponseFactory extends ResponseFactory
{
    public function json($data = [], $status = 200, array $headers = [], $options = 0)
    {
        return new JsonResponse($data, $status, $headers, $options | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
