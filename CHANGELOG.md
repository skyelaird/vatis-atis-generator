# Changelog

## 0.1.0 (2026-12-14)

First public release, extracted from the CZQM/CZQX vACC's atfm-tools, where it
has served the "Moncton FIR 2027 beta" vATIS profile since 2026-12-13.

- Port of vATIS ATIS building (commit `85bd461`): text and voice script for
  METARs in statute miles and inHg, airport-condition and NOTAM definitions
  with weather and online conditions, contractions, patterns, closing statement.
- Text identical to vATIS on 403 real METARs for each of three presets
  (references in `tests/parity/`); text and voice identical, through vATIS's
  own external-generator path, for all 40 presets of the Moncton FIR profile.
- RSC from NAV CANADA NOTAMs, fetched per aerodrome on demand (5-minute cache):
  English runway lines only, newest report in force, for the runways in use.
- Online conditions against the VATSIM data feed (60-second cache).
- Profiles from local files or remote URLs; server-side `disable_definitions`.
- Framework-free front end (`/api/v1/atis/{ICAO}/text|voice`, JSON, stations,
  METAR, health) and a preview page.
- `bin/make-external-profile.php`: a ready-to-import copy of a profile with
  every preset using the server.
- Tests without dependencies (`php tests/run.php`) and a .NET harness that runs
  vATIS itself for end-to-end parity.
