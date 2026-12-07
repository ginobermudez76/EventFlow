<?php

namespace App\Exceptions;

/**
 * Represents HTTP 409 Conflict business rule violations.
 */
class ConflictException extends DomainException
{
    public function __construct(
        string $message,
        string $slug = 'conflict',
        string $title = 'Conflict',
    ) {
        parent::__construct($message, $slug, $title, 409);
    }
}
