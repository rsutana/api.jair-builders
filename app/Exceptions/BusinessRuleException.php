<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request that is well formed but breaks a store rule (stock below zero, credit limit, missing PIN).
 */
class BusinessRuleException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        public readonly int $status = Response::HTTP_UNPROCESSABLE_ENTITY,
        public readonly array $meta = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function locked(string $message, int $retryAfterSeconds, array $meta = []): self
    {
        return new self($message, [], Response::HTTP_LOCKED, ['retry_after' => $retryAfterSeconds, ...$meta]);
    }

    public function render(): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'errors' => $this->errors ?: null,
            ...$this->meta,
        ], fn (mixed $value): bool => $value !== null), $this->status);
    }
}
