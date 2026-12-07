<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Base exception for domain rule violations mapped to RFC 9457 Problem Details.
 */
class DomainException extends RuntimeException
{
    private const BASE_TYPE_URI = 'https://api.eventflow.example/problems/';

    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        string $message,
        private readonly string $slug = 'domain-error',
        private readonly string $problemTitle = 'Domain error',
        private readonly int $status = 422,
        private readonly array $errors = [],
    ) {
        parent::__construct($message, $status);
    }

    public function problemType(): string
    {
        return self::BASE_TYPE_URI.$this->slug;
    }

    public function title(): string
    {
        return $this->problemTitle;
    }

    public function statusCode(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
