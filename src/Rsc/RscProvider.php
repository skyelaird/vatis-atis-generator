<?php

declare(strict_types=1);

namespace AtisGenerator\Rsc;

/**
 * Source of runway surface condition text for an ATIS.
 *
 * Implementations return one line per runway in use, in the order the runways
 * were given, ready to append to the ATIS NOTAMs. Return [] when there is
 * nothing current. Must not throw: an ATIS without RSC beats no ATIS.
 */
interface RscProvider
{
    /**
     * @param string[] $runways runway designators in use, e.g. ["23"] or ["05", "32"]
     * @return string[]
     */
    public function lines(string $icao, array $runways): array;
}
