<?php

/**
 * Copy to config/config.php and adjust. Every key is optional; these are the
 * defaults. See docs/DEPLOYMENT.md and docs/ADAPTING.md.
 */
return [
    // Local vATIS profiles: every *.json here is served. The file name without
    // ".json" is the profile key (?profile=<key> when an airport is in two profiles).
    'profiles_dir' => __DIR__ . '/../profiles',

    // Profiles read from a URL (e.g. the vACC's repository, "raw" file link),
    // re-read every `ttl` seconds. A remote source wins over a local file with
    // the same key. Order matters when an airport appears in several profiles.
    'remote_profiles' => [
        // ['key' => 'czqm', 'url' => 'https://raw.githubusercontent.com/OWNER/REPO/main/vATIS/profile.json', 'ttl' => 600],
    ],

    // Switch off, on this server only, airport-condition / NOTAM definitions
    // whose text matches any of these regular expressions.
    'disable_definitions' => [
        // '/XPGUARD/i',
    ],

    // Runway surface conditions added to the NOTAMs: 'navcanada' (Canadian
    // aerodromes, from NAV CANADA's NOTAM service) or 'none'.
    // NAV CANADA's Terms of Use reserve reuse of its data to its written
    // permission: use 'navcanada' only with NAV CANADA's agreement.
    'rsc'     => 'navcanada',
    'rsc_ttl' => 300,

    // Read the VATSIM data feed for the profile's online conditions.
    'online'     => true,
    'online_ttl' => 60,

    // Cache folder for upstream fetches; null = system temp folder.
    'cache_dir' => null,
];
