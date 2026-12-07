<?php

namespace App\Domain\Integrations;

use RuntimeException;

class ProviderRequestException extends RuntimeException
{
    public function __construct(
        public readonly string $provider,
        public readonly string $operation,
        public readonly ?int $httpStatus = null
    ) {
        parent::__construct($provider.' '.$operation.' failed'.($httpStatus ? ' with HTTP '.$httpStatus.'.' : '.'));
    }
}
