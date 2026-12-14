<?php

namespace App\Exceptions;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A business rule stopped the operation (e.g. "the listing must be approved before payment").
 *
 * Services throw it instead of building HTTP responses; Laravel renders it as
 * the standard error response (see ApiResponse) with the given status.
 */
class ServiceException extends RuntimeException
{
    /**
     * @param  string  $message  already translated message for the user
     * @param  int  $status  HTTP status of the response
     */
    public function __construct(string $message, private readonly int $status = 422)
    {
        parent::__construct($message);
    }

    /**
     * HTTP status of the response.
     *
     * @return int
     */
    public function status(): int
    {
        return $this->status;
    }

    /**
     * Expected outcome, not an error: it is not written to the log.
     *
     * @return void
     */
    public function report(): void
    {
    }

    /**
     * Renders the exception as a JSON response.
     *
     * @return JsonResponse
     */
    public function render(): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), $this->status);
    }
}
