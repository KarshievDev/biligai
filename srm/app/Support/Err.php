<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;

final class Err
{
    /** API xatosi: {error:{code,message}} */
    public static function fail(string $code, string $message, int $status = 422): never
    {
        throw new HttpResponseException(response()->json(['error' => ['code' => $code, 'message' => $message]], $status));
    }
}
