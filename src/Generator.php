<?php

declare(strict_types=1);

namespace AtisGenerator;

use AtisGenerator\Online\VatsimOnline;
use AtisGenerator\Profiles\ProfileStore;
use AtisGenerator\Rsc\RscProvider;

/**
 * One ATIS request: find the station, work out the runways in use, add RSC
 * and the controllers online, build text and voice.
 */
final class Generator
{
    public function __construct(
        private ProfileStore $profiles,
        private RscProvider $rsc,
        private ?VatsimOnline $online,
    ) {
    }

    /**
     * Runways the RSC is wanted for: vATIS's Arrival/Departure Runways fields
     * when filled, else the runway numbers in the preset name
     * ("RWY 05 / 32" -> 05, 32; "RWY 24D / 29A" -> 24, 29).
     *
     * @return string[]
     */
    public static function runways(string $preset, string $arr = '', string $dep = ''): array
    {
        $src = trim($arr . ' ' . $dep) !== '' ? "$arr $dep" : $preset;
        preg_match_all('/(?<![\d])(0[1-9]|[12]\d|3[0-6])([LCR])?(?![\d])/', strtoupper($src), $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) $out[$x[1] . ($x[2] ?? '')] = true;
        return array_map('strval', array_keys($out)); // numeric-string keys come back as int
    }

    /**
     * @param array<string,string> $q  preset, metar, letter, and optionally arr, dep,
     *                                 rsc (0|1), online (comma list overriding the feed), profile
     * @return array{text:string,voice:string,station:string,profile:string,preset:string,letter:string,runways:string[],rsc:string[],online:string[]}
     */
    public function build(string $icao, array $q): array
    {
        $icao = strtoupper(trim($icao));
        $found = $this->profiles->station($icao, $q['profile'] ?? null)
            ?? throw new RequestError("No profile on this server has a station for $icao.", 404);
        $gen = new VatisAtis($found['station']);

        $preset = (string) ($q['preset'] ?? '');
        if ($gen->preset($preset) === null) {
            $names = array_map(fn ($p) => $p['name'], $found['station']['presets'] ?? []);
            throw new RequestError("Preset '$preset' not found for $icao. Presets: " . implode(', ', $names), 404);
        }
        $metar = trim((string) ($q['metar'] ?? ''));
        if ($metar === '' || str_contains($metar, '$metar')) {
            throw new RequestError('metar missing (vATIS fills it from $metar in the URL).', 400);
        }
        $letter = strtoupper(substr(trim((string) ($q['letter'] ?? 'A')), 0, 1));
        if (! preg_match('/^[A-Z]$/', $letter)) $letter = 'A';

        $runways = self::runways($preset, self::field($q, 'arr'), self::field($q, 'dep'));
        $rsc = (($q['rsc'] ?? '1') !== '0') ? $this->rsc->lines($icao, $runways) : [];
        $online = array_key_exists('online', $q)
            ? array_values(array_filter(array_map('trim', explode(',', strtoupper((string) $q['online'])))))
            : ($this->online?->callsigns() ?? []);

        $opt = ['notams' => implode(' ', $rsc), 'online' => $online, 'plain' => ($q['plain'] ?? '0') === '1'];
        // vATIS fills $arptcond / $notams with the controller's airport conditions
        // and NOTAMs where it supports them; an older vATIS leaves the literal.
        foreach (['arptcond' => 'composedAirportConditions', 'notams' => 'composedNotams'] as $param => $key) {
            if (array_key_exists($param, $q) && ! str_starts_with((string) $q[$param], '$')) {
                $opt[$key] = (string) $q[$param];
            }
        }
        return [
            'text'    => $gen->text($metar, $preset, $letter, $opt),
            'voice'   => $gen->voice($metar, $preset, $letter, $opt),
            'station' => $icao,
            'profile' => $found['profile'],
            'preset'  => $preset,
            'letter'  => $letter,
            'runways' => $runways,
            'rsc'     => $rsc,
            'online'  => $online,
        ];
    }

    /**
     * vATIS rewrites an external generator's reply: "[x]" becomes " x " and all
     * whitespace, line breaks included, collapses to one space unless sent as
     * <br>. So brackets go out as parentheses and line breaks as <br>.
     */
    public static function forVatisText(string $text): string
    {
        return str_replace(["\r\n", "\n", '[', ']'], ['<br>', '<br>', '(', ')'], $text);
    }

    /** A query field vATIS did not fill (literal "$arrrwy") counts as empty. */
    private static function field(array $q, string $k): string
    {
        $v = trim((string) ($q[$k] ?? ''));
        return str_starts_with($v, '$') ? '' : $v;
    }
}
