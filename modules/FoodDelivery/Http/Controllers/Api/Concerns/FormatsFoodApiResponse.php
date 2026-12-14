<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * @group Food-Api-Response-Format
 *
 * Shared JSON success envelope and pagination meta for Food Delivery APIs.
 */
trait FormatsFoodApiResponse
{
    /**
     * Build a standard `{ success, data?, meta? }` JSON response.
     */
    protected function success(mixed $data = null, array $meta = [], int $status = 200): JsonResponse
    {
        $payload = ['success' => true];

        if ($data !== null) {
            $payload['data'] = $data;
        }

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /**
     * Build pagination meta for LengthAwarePaginator responses.
     *
     * @return array{current_page: int, last_page: int, per_page: int, total: int, has_more: bool}
     */
    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'has_more' => $paginator->hasMorePages(),
        ];
    }
}
