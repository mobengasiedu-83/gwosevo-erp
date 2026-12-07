<?php

namespace App\Domain\Integrations;

use InvalidArgumentException;

class CalendarProviderFactory
{
    public function make(string $provider): CalendarProviderAdapter
    {
        return match ($provider) {
            'google' => app(GoogleCalendarAdapter::class),
            'microsoft' => app(MicrosoftCalendarAdapter::class),
            default => throw new InvalidArgumentException('Unsupported calendar provider.'),
        };
    }
}
