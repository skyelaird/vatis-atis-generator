<?php

declare(strict_types=1);

namespace AtisGenerator\Online;

use AtisGenerator\Http\Cache;
use AtisGenerator\Http\Fetch;

/**
 * Callsigns of the controllers online on VATSIM, for the profile's online
 * conditions ("CZQM_*CTR AND NOT CYHZ_TWR"). Read from the public data feed,
 * cached for 60 s (the feed itself refreshes about every 15 s).
 */
final class VatsimOnline
{
    public const FEED = 'https://data.vatsim.net/v3/vatsim-data.json';

    /** @var callable():(?string) */
    private $fetch;

    /** @param callable():(?string)|null $fetch for tests */
    public function __construct(private Cache $cache, private int $ttlSeconds = 60, ?callable $fetch = null)
    {
        $this->fetch = $fetch ?? fn (): ?string => Fetch::get(self::FEED, 8);
    }

    /** @return string[] */
    public function callsigns(): array
    {
        $raw = $this->cache->remember('vatsim-controllers.json', $this->ttlSeconds, function (): ?string {
            $d = json_decode((string) ($this->fetch)(), true);
            if (! is_array($d) || ! isset($d['controllers'])) return null;
            $cs = [];
            foreach ($d['controllers'] as $c) {
                // facility 0 = observer
                if ((int) ($c['facility'] ?? 0) > 0) $cs[] = strtoupper((string) $c['callsign']);
            }
            return json_encode($cs);
        });
        $list = $raw === null ? null : json_decode($raw, true);
        return is_array($list) ? $list : [];
    }
}
