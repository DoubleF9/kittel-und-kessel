<?php
declare(strict_types=1);

namespace KK;

/** Fehler, der als JSON {"error": code, "message": …} mit HTTP-Status zurückgeht. */
final class ApiError extends \RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $errorCode,
        string $message = '',
        public readonly ?string $field = null,
    ) {
        parent::__construct($message !== '' ? $message : $errorCode);
    }
}
