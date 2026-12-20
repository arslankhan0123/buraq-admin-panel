<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * One response shape for the whole mobile API:
 *
 *   { "status": "Success", "message": "...", "data": { ... } }
 *   { "status": "Error",   "message": "...", "code": "...", "errors": { ... } }
 */
class ApiResponse
{
    public static function success(string $message, array $data = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'status' => 'Success',
            'message' => $message,
            'data' => (object) $data,
        ], $status);
    }

    /** A list: data = { count, <key>: [...], pagination: {...} } */
    public static function list(string $message, string $key, iterable $items, ?LengthAwarePaginator $page = null, array $extra = []): JsonResponse
    {
        $items = collect($items)->values();

        $data = ['count' => $page ? $page->total() : $items->count(), $key => $items] + $extra;

        if ($page) {
            $data['pagination'] = [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ];
        }

        return self::success($message, $data);
    }

    public static function error(string $message, ?string $code = null, int $status = 400, ?array $errors = null): JsonResponse
    {
        return response()->json(array_filter([
            'status' => 'Error',
            'message' => $message,
            'code' => $code,
            'errors' => $errors,
        ], fn ($v) => $v !== null), $status);
    }
}
