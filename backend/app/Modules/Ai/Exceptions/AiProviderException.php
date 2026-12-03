<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;

class AiProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'AI_PROVIDER_UNAVAILABLE',
        public readonly int $httpStatus = 503,
        public readonly bool $retryable = true
    ) {
        parent::__construct($message, $httpStatus);
    }
}
