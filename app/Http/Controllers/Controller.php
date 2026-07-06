<?php

namespace App\Http\Controllers;

abstract class Controller
{
    protected function ok(mixed $payload, int $status = 200): \Illuminate\Http\JsonResponse
    {
        return response()->json(['status' => true, 'payload' => $payload], $status);
    }
}
