<?php

declare(strict_types=1);

namespace AtisGenerator\Profiles;

use AtisGenerator\Http\Cache;
use AtisGenerator\Http\Fetch;

/**
 * The vATIS profiles the server answers for.
 *
 * Sources are local files (every *.json in the profiles folder) and remote
 * URLs, typically a vACC's own repository ("raw" file URL), re-read every
 * `ttl` seconds so a profile change published by the vACC reaches the server
 * without anyone copying files. A remote profile that cannot be fetched keeps
 * its last good copy.
 *
 * Each profile has a key: the local file name without ".json", or the `key`
 * given for a remote source. An airport that appears in more than one profile
 * is resolved with ?profile=<key>; without it the first source listed wins.
 *
 * `disable` lists regular expressions; any airport-condition or NOTAM
 * definition whose text matches one is switched off on this server only
 * (e.g. lines about a tool most controllers don't run).
 */
final class ProfileStore
{
    /** @var array<string,array<string,mixed>>|null key => decoded profile */
    private ?array $profiles = null;

    /**
     * @param array<int,array{key:string,url:string,ttl?:int}> $remote
     * @param string[] $disable regexes matched against definition text
     */
    public function __construct(
        private string $dir,
        private array $remote,
        private Cache $cache,
        private array $disable = [],
    ) {
    }

    /** @return array<string,array<string,mixed>> */
    public function all(): array
    {
        if ($this->profiles !== null) return $this->profiles;
        $out = [];
        foreach ($this->remote as $r) {
            $key = (string) $r['key'];
            $body = $this->cache->remember('profile-' . $key . '.json', (int) ($r['ttl'] ?? 600), function () use ($r): ?string {
                $b = Fetch::get((string) $r['url'], 15);
                return ($b !== null && is_array(json_decode($b, true)['stations'] ?? null)) ? $b : null;
            });
            $p = $body === null ? null : json_decode($body, true);
            if (is_array($p)) $out[$key] = $p;
        }
        foreach (glob(rtrim($this->dir, '/\\') . '/*.json') ?: [] as $f) {
            $key = basename($f, '.json');
            if (isset($out[$key])) continue;
            $p = json_decode((string) file_get_contents($f), true);
            if (is_array($p) && isset($p['stations'])) $out[$key] = $p;
        }
        return $this->profiles = $out;
    }

    /**
     * The station for an airport, with the server's `disable` rules applied.
     *
     * @return array{station:array<string,mixed>,profile:string}|null
     */
    public function station(string $icao, ?string $profileKey = null): ?array
    {
        $icao = strtoupper($icao);
        foreach ($this->all() as $key => $p) {
            if ($profileKey !== null && $profileKey !== '' && strcasecmp($key, $profileKey) !== 0) continue;
            foreach ($p['stations'] ?? [] as $s) {
                if (strtoupper((string) ($s['identifier'] ?? '')) !== $icao) continue;
                // A departure-only ATIS station is not what an arrival/combined preset asks for.
                if (($s['atisType'] ?? 'Combined') === 'Departure') continue;
                return ['station' => $this->applyDisable($s), 'profile' => (string) $key];
            }
        }
        return null;
    }

    /** @return array<int,array{profile:string,icao:string,name:string,presets:string[]}> */
    public function listStations(): array
    {
        $out = [];
        foreach ($this->all() as $key => $p) {
            foreach ($p['stations'] ?? [] as $s) {
                $out[] = [
                    'profile' => (string) $key,
                    'icao'    => (string) ($s['identifier'] ?? ''),
                    'name'    => (string) ($s['name'] ?? ''),
                    'presets' => array_map(fn ($x) => (string) $x['name'], $s['presets'] ?? []),
                ];
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $s */
    private function applyDisable(array $s): array
    {
        if (! $this->disable) return $s;
        foreach (['airportConditionDefinitions', 'notamDefinitions'] as $kind) {
            foreach ($s[$kind] ?? [] as $i => $d) {
                foreach ($this->disable as $re) {
                    if (@preg_match($re, (string) ($d['text'] ?? '')) === 1) {
                        $s[$kind][$i]['enabled'] = false;
                        break;
                    }
                }
            }
        }
        return $s;
    }
}
