<?php

declare(strict_types=1);

namespace AtisGenerator;

use AtisGenerator\Http\Cache;
use AtisGenerator\Online\VatsimOnline;
use AtisGenerator\Profiles\ProfileStore;
use AtisGenerator\Rsc\NavCanadaRsc;
use AtisGenerator\Rsc\NoRsc;

/**
 * HTTP front end, framework-free.
 *
 *   GET /api/v1/atis/{ICAO}/text?preset=..&metar=..&letter=..   text for vATIS
 *   GET /api/v1/atis/{ICAO}/voice?...                           voice script for vATIS
 *   GET /api/v1/atis/{ICAO}?...                                 JSON (both, plus RSC and runways used)
 *   GET /api/v1/stations                                        stations and presets served
 *   GET /api/v1/metar/{ICAO}                                    current METAR (VATSIM's METAR service), for the preview page
 *   GET /api/v1/health                                          version, profiles loaded
 */
final class App
{
    private ProfileStore $profiles;
    private Generator $generator;
    private Cache $cache;

    /** @param array<string,mixed> $config */
    public function __construct(array $config = [])
    {
        $cache = $this->cache = new Cache((string) ($config['cache_dir'] ?? '') ?: Cache::defaultDir());
        $this->profiles = new ProfileStore(
            (string) ($config['profiles_dir'] ?? dirname(__DIR__) . '/profiles'),
            (array) ($config['remote_profiles'] ?? []),
            $cache,
            (array) ($config['disable_definitions'] ?? []),
        );
        $rsc = ($config['rsc'] ?? 'navcanada') === 'navcanada'
            ? new NavCanadaRsc($cache, (int) ($config['rsc_ttl'] ?? 300))
            : new NoRsc();
        $online = ($config['online'] ?? true) ? new VatsimOnline($cache, (int) ($config['online_ttl'] ?? 60)) : null;
        $this->generator = new Generator($this->profiles, $rsc, $online);
    }

    /**
     * @param array<string,string> $query
     * @return array{0:int,1:array<string,string>,2:string} status, headers, body
     */
    public function handle(string $method, string $path, array $query): array
    {
        $path = '/' . trim($path, '/');
        if ($method !== 'GET' && $method !== 'HEAD') return self::text(405, 'GET only.');

        try {
            if ($path === '/api/v1/health') {
                return self::json(200, [
                    'version'  => Version::VERSION,
                    'vatis'    => Version::VATIS_COMMIT,
                    'profiles' => array_keys($this->profiles->all()),
                ]);
            }
            if ($path === '/api/v1/stations') {
                return self::json(200, $this->profiles->listStations());
            }
            if (preg_match('#^/api/v1/metar/([A-Za-z0-9]{4})$#', $path, $m)) {
                $icao = strtoupper($m[1]);
                $metar = $this->cache->remember("metar-$icao.txt", 60,
                    fn (): ?string => Http\Fetch::get('https://metar.vatsim.net/' . $icao, 8));
                $metar = trim((string) $metar);
                return $metar === '' ? self::text(404, "No METAR for $icao.") : self::text(200, $metar);
            }
            if (preg_match('#^/api/v1/atis/([A-Za-z0-9]{3,4})(?:/(text|voice))?$#', $path, $m)) {
                $out = $this->generator->build($m[1], $query);
                return match ($m[2] ?? '') {
                    'text'  => self::text(200, Generator::forVatisText($out['text'])),
                    'voice' => self::text(200, $out['voice']),
                    default => self::json(200, $out),
                };
            }
            return self::text(404, 'Not found. See /api/v1/health and the README.');
        } catch (RequestError $e) {
            return self::text($e->status(), $e->getMessage());
        } catch (\Throwable $e) {
            error_log('vatis-atis-generator: ' . $e);
            return self::text(500, 'Internal error.');
        }
    }

    /** @return array{0:int,1:array<string,string>,2:string} */
    private static function text(int $status, string $body): array
    {
        return [$status, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'], $body];
    }

    /** @return array{0:int,1:array<string,string>,2:string} */
    private static function json(int $status, mixed $data): array
    {
        return [$status, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
            'Access-Control-Allow-Origin' => '*',
        ], (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
    }
}
