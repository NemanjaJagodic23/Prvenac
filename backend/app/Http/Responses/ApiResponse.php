<?php

namespace App\Http\Responses;

use App\Support\ServiceResult;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

/**
 * The single shape of every API response.
 *
 * Success:
 *     { "success": true,  "message": string|null, "data": mixed, "meta": object }
 * Error:
 *     { "success": false, "message": string, "errors": object|null }
 *
 * - data:   the requested resource, list or result of the action (null if there is none)
 * - meta:   extra information; for paginated lists current_page, last_page, per_page and total
 * - errors: validation errors per field ({ "email": ["..."] }), null for other errors
 */
final class ApiResponse
{
    /**
     * A successful response.
     *
     * @param  mixed  $data  array, model, JsonResource or ResourceCollection (a paginated one adds pagination to meta)
     * @param  string|null  $message  translated message for the user
     * @param  array<string, mixed>  $meta
     * @param  int  $status
     * @return JsonResponse
     */
    public static function success(mixed $data = null, ?string $message = null, array $meta = [], int $status = 200): JsonResponse
    {
        if ($data instanceof ResourceCollection && $data->resource instanceof LengthAwarePaginator) {
            $meta = [...self::pagination($data->resource), ...$meta];
        }

        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data'    => $data,
            'meta'    => (object) $meta,
        ], $status);
    }

    /**
     * A successful response with status 201 Created.
     *
     * @param  mixed  $data
     * @param  string|null  $message
     * @param  array<string, mixed>  $meta
     * @return JsonResponse
     */
    public static function created(mixed $data = null, ?string $message = null, array $meta = []): JsonResponse
    {
        return self::success($data, $message, $meta, 201);
    }

    /**
     * A successful response from a service result. The data is wrapped in the resource class,
     * as a collection when it is a Collection or a paginator.
     *
     * @param  ServiceResult  $result
     * @param  class-string<JsonResource>|null  $resource
     * @param  int  $status
     * @return JsonResponse
     */
    public static function fromResult(ServiceResult $result, ?string $resource = null, int $status = 200): JsonResponse
    {
        $data = $result->data;

        if ($resource !== null && $data !== null) {
            $data = $data instanceof Collection || $data instanceof LengthAwarePaginator
                ? $resource::collection($data)
                : new $resource($data);
        }

        return self::success($data, $result->message, $result->meta, $status);
    }

    /**
     * An error response.
     *
     * @param  string  $message  translated message for the user
     * @param  int  $status
     * @param  array<string, list<string>>|null  $errors  validation errors per field
     * @param  array<string, string>  $headers  e.g. Retry-After for 429
     * @return JsonResponse
     */
    public static function error(string $message, int $status, ?array $errors = null, array $headers = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors'  => $errors,
        ], $status, $headers);
    }

    /**
     * Pagination data for meta.
     *
     * @param  LengthAwarePaginator  $paginator
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    private static function pagination(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page'    => $paginator->lastPage(),
            'per_page'     => $paginator->perPage(),
            'total'        => $paginator->total(),
        ];
    }
}
