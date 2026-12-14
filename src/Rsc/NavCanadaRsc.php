<?php

declare(strict_types=1);

namespace AtisGenerator\Rsc;

use AtisGenerator\Http\Cache;
use AtisGenerator\Http\Fetch;

/**
 * RSC from NAV CANADA's flight planning NOTAM service (CFPS), fetched per
 * aerodrome on demand and cached briefly.
 *
 * CFPS returns the aerodrome's NOTAMs as JSON; each item's "text" is itself
 * JSON with the ICAO NOTAM under "raw". The runway surface condition is a
 * NOTAM whose E) starts with "RSC" (one per aerodrome, replaced as conditions
 * change). Only its English part and only the per-runway lines are used:
 * the French part (after "FR:") and everything from "ADDN NON-GRF/TALPA INFO:"
 * (CRFI, taxiway and apron remarks) are dropped.
 *
 * A line is kept for each runway in use, matched on the runway designator the
 * line starts with: "RSC 23 5/5/5 100 PCT WET, ... VALID DEC 14 1344 - DEC 14 2144."
 */
final class NavCanadaRsc implements RscProvider
{
    public const URL = 'https://plan.navcanada.ca/weather/api/alpha/?alpha=notam&site=';

    /** @var callable(string):(?string) */
    private $fetch;

    /**
     * @param callable(string):(?string)|null $fetch  returns the CFPS body for an ICAO; for tests
     */
    public function __construct(
        private Cache $cache,
        private int $ttlSeconds = 300,
        ?callable $fetch = null,
        private ?\DateTimeImmutable $now = null,
    ) {
        $this->fetch = $fetch ?? fn (string $icao): ?string => Fetch::get(self::URL . rawurlencode($icao), 10);
    }

    public function lines(string $icao, array $runways): array
    {
        $icao = strtoupper($icao);
        if (! preg_match('/^[A-Z]{4}$/', $icao) || ! $runways) return [];
        $body = $this->cache->remember("cfps-$icao.json", $this->ttlSeconds, function () use ($icao): ?string {
            $b = ($this->fetch)($icao);
            return ($b !== null && is_array(json_decode($b, true))) ? $b : null;
        });
        if ($body === null) return [];

        $rsc = $this->current($icao, $body);
        if ($rsc === null) return [];
        $out = [];
        foreach ($runways as $rwy) {
            foreach ($rsc as $line) {
                if (preg_match('/^RSC ' . preg_quote($rwy, '/') . '\s/', $line)) $out[] = RscBrief::line($line);
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Runway lines of the newest RSC NOTAM still in force for the aerodrome.
     *
     * @return string[]|null
     */
    public function current(string $icao, string $cfpsBody): ?array
    {
        $now = $this->now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $best = null;
        foreach ((json_decode($cfpsBody, true)['data'] ?? []) as $item) {
            if (($item['type'] ?? '') !== 'notam') continue;
            $t = json_decode((string) ($item['text'] ?? ''), true);
            $raw = is_array($t) ? ($t['raw'] ?? null) : null;
            if (! is_string($raw)) continue;
            $n = self::parse(self::englishOnly(str_replace(["\r\n", "\r"], "\n", $raw)));
            if ($n === null || strtoupper((string) $n['A']) !== $icao || ! str_starts_with($n['E'], 'RSC ')) continue;
            $end = self::time($n['C']);
            if ($end !== null && $end <= $now) continue;
            if ($best === null || strcmp((string) $n['B'], (string) $best['B']) > 0) $best = $n;
        }
        return $best === null ? null : self::runwayLines($best['E']);
    }

    /**
     * Drop the French part of a bilingual NOTAM and, for RSC, everything from
     * "ADDN NON-GRF/TALPA INFO:" to the end of E).
     */
    public static function englishOnly(string $raw): string
    {
        $raw = preg_replace('/\n\s*FR:\s*\n.*?(?=\n[FG]\)\s|\)\s*$)/s', '', $raw) ?? $raw;
        $raw = preg_replace('/\n\s*ADDN NON-GRF\/TALPA INFO:.*?(?=\n[FG]\)\s|\)\s*$)/s', '', $raw) ?? $raw;
        return preg_replace('/\s+\)\s*$/', ')', $raw) ?? $raw;
    }

    /** @return array{id:string,A:?string,B:?string,C:?string,E:string}|null */
    public static function parse(string $raw): ?array
    {
        if (! preg_match('/^\(?\s*([A-Z]\d{4}\/\d{2})\s+NOTAM[NRC]/', $raw, $h)) return null;
        $body = preg_replace('/\)\s*$/', '', $raw);
        $items = [];
        if (preg_match_all('/(?:^|\s)([A-G])\)\s/', $body, $m, PREG_OFFSET_CAPTURE)) {
            $cnt = count($m[1]);
            for ($i = 0; $i < $cnt; $i++) {
                $start = $m[0][$i][1] + strlen($m[0][$i][0]);
                $end = $i + 1 < $cnt ? $m[0][$i + 1][1] : strlen($body);
                $items[$m[1][$i][0]] ??= trim(substr($body, $start, $end - $start));
            }
        }
        $e = trim(preg_split('/\n\s*FR:\s*\n/', $items['E'] ?? '')[0]);
        return ['id' => $h[1], 'A' => $items['A'] ?? null, 'B' => $items['B'] ?? null, 'C' => $items['C'] ?? null, 'E' => $e];
    }

    /**
     * One line per runway from an RSC E) item. Paragraphs are separated by
     * blank lines; a per-runway "CRFI nn ..." line or an "RMK:" is cut off,
     * an inline "CRFI N/R." inside the runway text stays.
     *
     * @return string[]
     */
    public static function runwayLines(string $e): array
    {
        $out = [];
        foreach (preg_split('/\n\s*\n/', $e) as $para) {
            $para = trim(preg_replace('/\s+/', ' ', $para));
            if (! str_starts_with($para, 'RSC ')) continue;
            $line = trim(preg_split('/(?=CRFI \d{2}[LCR]?(?:\/\d{2}[LCR]?)? )|(?=RMK: )/', $para)[0]);
            $out[] = rtrim($line, '. ') . '.';
        }
        return $out;
    }

    private static function time(?string $s): ?\DateTimeImmutable
    {
        if ($s === null || ! preg_match('/^(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})/', $s, $m)) return null;
        $dt = \DateTimeImmutable::createFromFormat('!y-m-d H:i', "$m[1]-$m[2]-$m[3] $m[4]:$m[5]", new \DateTimeZone('UTC'));
        return $dt ?: null;
    }
}
