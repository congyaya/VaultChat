<?php

namespace App\Support;

use RuntimeException;

// Domain-level exception carrying an HTTP status. Thrown by services when a
// business rule is violated (e.g. caps exceeded, invalid state transition).
class DomainException extends RuntimeException
{
    public function __construct(string $message, private readonly int $statusCode = 422)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->statusCode;
    }

    public static function unprocessable(string $message): self
    {
        return new self($message, 422);
    }

    public static function forbidden(string $message): self
    {
        return new self($message, 403);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }
}
