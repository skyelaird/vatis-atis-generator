<?php

declare(strict_types=1);

/**
 * Make a copy of a vATIS profile in which every preset uses this server as
 * its external generator - a profile controllers can import next to the normal
 * one and switch between.
 *
 *   php bin/make-external-profile.php <in.json> <server-base-url> <out.json> [--name "My FIR beta"] [--profile-key KEY]
 *
 *   php bin/make-external-profile.php profiles/moncton-fir-2027.json \
 *       https://atis.example.org "Moncton FIR 2027 beta.json" --name "Moncton FIR 2027 beta"
 *
 * - New ids for the profile, stations and presets, so vATIS treats it as a
 *   separate profile (both can be installed side by side).
 * - Each preset asks the server for itself (preset=<its own name>), so the
 *   server must hold the original profile (profiles/ or remote_profiles).
 * - Everything else (templates, conditions, voice, speech rate) is kept, so
 *   unticking "Use external ATIS generator" on a preset makes it behave exactly
 *   like the original.
 * - --profile-key adds &profile=KEY to every URL, needed only when the server
 *   has the same airport in more than one profile.
 * - Line endings and ASCII escaping follow vATIS's own export (CRLF, \uXXXX).
 */

if ($argc < 4) {
    fwrite(STDERR, "usage: php bin/make-external-profile.php <in.json> <server-base-url> <out.json> [--name NAME] [--profile-key KEY]\n");
    exit(2);
}
[$_, $in, $base, $out] = $argv;
$opts = ['name' => null, 'profile-key' => null];
for ($i = 4; $i < $argc; $i++) {
    $k = ltrim($argv[$i], '-');
    if (array_key_exists($k, $opts) && isset($argv[$i + 1])) $opts[$k] = $argv[++$i];
}

$raw = file_get_contents($in);
// Decode to objects, not arrays, so empty JSON objects ({}) stay objects.
$p = json_decode((string) $raw);
if (! is_object($p) || ! isset($p->stations) || ! is_array($p->stations)) {
    fwrite(STDERR, "$in is not a vATIS profile\n");
    exit(1);
}
$crlf = str_contains((string) $raw, "\r\n");

$uuid = static function (): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
};

$base = rtrim($base, '/');
$p->id = $uuid();
$p->name = $opts['name'] ?? (($p->name ?? 'Profile') . ' (external)');
$count = 0;
foreach ($p->stations as $s) {
    $s->id = $uuid();
    $icao = rawurlencode((string) $s->identifier);
    foreach ($s->presets as $pr) {
        $pr->id = $uuid();
        $q = '?preset=' . rawurlencode((string) $pr->name)
            . '&metar=$metar&letter=$atiscode&arr=$arrrwy&dep=$deprwy&arptcond=$arptcond&notams=$notams'
            . ($opts['profile-key'] ? '&profile=' . rawurlencode($opts['profile-key']) : '');
        $gen = (isset($pr->externalGenerator) && is_object($pr->externalGenerator)) ? $pr->externalGenerator : new stdClass();
        $gen->enabled = true;
        $gen->textUrl = "$base/api/v1/atis/$icao/text$q";
        $gen->voiceUrl = "$base/api/v1/atis/$icao/voice$q";
        $pr->externalGenerator = $gen;
        $count++;
    }
}

$json = json_encode($p, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
// vATIS indents with two spaces; only leading indentation is touched.
$json = preg_replace_callback('/^( +)/m', fn ($m) => str_repeat(' ', intdiv(strlen($m[1]), 2)), $json);
if ($crlf) $json = str_replace("\n", "\r\n", $json);
file_put_contents($out, $json);
printf("%s: %d stations, %d presets switched to %s\n", $out, count($p->stations), $count, $base);
