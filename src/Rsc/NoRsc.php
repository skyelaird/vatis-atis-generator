<?php

declare(strict_types=1);

namespace AtisGenerator\Rsc;

/** RSC switched off. */
final class NoRsc implements RscProvider
{
    public function lines(string $icao, array $runways): array
    {
        return [];
    }
}
