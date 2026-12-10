<?php

namespace App\Domain\Integrations;

use RuntimeException;

class ProviderRequestException extends RuntimeException
{
    public function __construct(
        public readonly string $provider,
        public readonly string $operation,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfter = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $detail = null
    ) {
        parent::__construct(
            $provider.' '.$operation.' failed'.($httpStatus ? ' with HTTP '.$httpStatus.'.' : '.')
            .($detail ? ' '.$detail : '')
        );
    }

    /** A 429 or a transient 5xx is worth retrying; a 400/403 needs an operator. */
    public function retryable(): bool
    {
        return $this->httpStatus === 429 || ($this->httpStatus !== null && $this->httpStatus >= 500);
    }
}
