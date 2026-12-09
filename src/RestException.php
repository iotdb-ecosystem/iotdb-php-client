<?php

declare(strict_types=1);

namespace IoTDB\Client;

use RuntimeException;
use Throwable;

final class RestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $serverCode = null,
        public readonly array $payload = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $serverCode ?? 0, $previous);
    }
}
