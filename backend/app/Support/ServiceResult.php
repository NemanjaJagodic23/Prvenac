<?php

namespace App\Support;

/**
 * What a service returns for an action whose message or extra information
 * depends on the outcome (e.g. "saved" vs "saved and sent to moderation").
 */
final class ServiceResult
{
    /**
     * @param  mixed  $data  model, collection, paginator, array or null
     * @param  string|null  $message  translated message for the user
     * @param  array<string, mixed>  $meta  extra information for the response meta
     */
    public function __construct(
        public readonly mixed $data = null,
        public readonly ?string $message = null,
        public readonly array $meta = [],
    ) {
    }
}
