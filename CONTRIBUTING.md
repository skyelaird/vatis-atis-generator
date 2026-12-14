# Contributing

Issues and pull requests are welcome, particularly ports of the vATIS pieces
listed under "Not ported yet" in [docs/PORTING.md](docs/PORTING.md) and RSC
providers for other countries.

## The rule

**Output must match vATIS.** A change to how the ATIS is built is accepted when
it is shown, with the vATIS harness, to produce what vATIS produces. Please
include in the pull request:

- the vATIS source file(s) and commit you followed;
- the profile and METARs you tested on (add a `tests/parity/ref-*.json`
  reference when the change affects text);
- the result of `tests/harness/parity.sh` for an affected profile.

Additions vATIS does not have (RSC providers, profile sources, server-side
options) don't need parity, but must not change the output for requests that
don't use them.

## Before opening a pull request

```bash
php tests/run.php          # must end with OK
```

If you intentionally changed the voice script, refresh the snapshot with
`php tests/run.php --update-voice-snapshot` and say why in the pull request.

## Style

PHP 8.2, `declare(strict_types=1)`, no runtime dependencies, PSR-12-ish
formatting. Comments say why, and name the vATIS file a piece follows.

## Reporting a wrong ATIS

Open an issue with the station, preset, METAR, what the server produced and
what vATIS produces for the same preset (vATIS Sandbox, with "Use external
ATIS generator" unticked). That pair is usually enough to find the cause.

Problems with this project are not vATIS's: please don't report them to the
vATIS developers.
