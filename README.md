# vATIS ATIS generator

An external ATIS generator for [vATIS](https://github.com/vatis-project/vatis),
the ATIS client used on VATSIM. vATIS asks it for the ATIS text and voice script
each time it updates; it answers with **exactly what vATIS would have built from
the same profile**, plus what vATIS cannot do on its own:

- **Runway surface conditions (RSC)** for the runways in use, taken live from
  NAV CANADA's NOTAMs and voiced through the profile's own patterns;
- **online conditions evaluated against the live VATSIM feed**, so lines like
  "DATALINK PDC AVAILABLE FROM CZQM" appear only while that controller is on;
- **server-side tailoring**: switch off, on this server only, profile lines
  most controllers can't use;
- **one profile, maintained centrally**: the server can read the vACC's profile
  straight from its repository, so a wording change reaches every controller's
  ATIS without anyone re-importing a profile.

It started as the CZQM/CZQX (Moncton and Gander FIRs) ATIS service and is
published so other vACCs can run it for their own airports or port it further.

## How it fits together

```
vATIS (controller's PC)                     this server
-------------------------                   ---------------------------------------
fetches the METAR as usual
on each update, for a preset with           GET /api/v1/atis/CYHZ/text?preset=RWY 23
"Use external ATIS generator" ticked  --->      &metar=<METAR>&letter=<A-Z>
                                             1. finds CYHZ in the profile
                                             2. decodes the METAR, applies the
                                                preset template, conditions,
                                                contractions (vATIS rules)
                                             3. adds RSC for RWY 23 (NAV CANADA)
                                             4. checks who is online (VATSIM feed)
displays the text                     <---  text
GET .../voice (same parameters)       --->  voice script
formats it for speech and voices it   <---
with the station's voice and speed
```

Nothing is polled: the server only works when vATIS asks, two small requests
per ATIS update. Voice, speech rate and the decision to update stay in vATIS.

## Does it really match vATIS?

Yes, and that is tested, not assumed. The generator is a line-by-line PHP port
of the parts of vATIS that build an ATIS (see [docs/PORTING.md](docs/PORTING.md)).
A small harness runs **vATIS's own code** headless twice on the same METARs:
once building the ATIS itself, once consuming this server as its external
generator. For the Moncton FIR profile, every one of its 40 presets at 7
stations, on 403 real METARs each, came out identical in text and in voice.
The PHP test suite carries three of those references so every change is
checked without .NET.

The two deliberate differences: `[brackets]` in the text are sent as
`(parentheses)`, because vATIS strips brackets from an external reply; and runs
of stray full stops in the voice script are collapsed, which vATIS does on its
own voice but not on an external one.

## Scope

| | Status |
|---|---|
| METARs in statute miles and inHg (Canada, USA) | Ported, parity-tested |
| Wind, visibility, RVR, present and recent weather, cloud, temperature, dewpoint, altimeter | Ported |
| Airport conditions and NOTAM definitions with weather and online conditions | Ported |
| Contractions, patterns (`$runway()`, `$digits()`, ...), closing statement | Ported |
| RSC | NAV CANADA (any Canadian aerodrome); other providers can be added |
| Metric visibility, QNH in hPa, trends, windshear, runway state groups | Not yet ported (needed outside North America) |
| FAA-specific: transition level, density altitude, remarks wind | Not yet ported |

What is needed to cover more of the world is set out in
[docs/PORTING.md](docs/PORTING.md); running it for another FIR or nationally
is in [docs/ADAPTING.md](docs/ADAPTING.md).

## Quick start

Requirements: PHP 8.2 or newer with `mbstring` (and ideally `curl`). No
database, no framework, no composer step.

```bash
git clone https://github.com/skyelaird/vatis-atis-generator
cd vatis-atis-generator
php tests/run.php                       # should end with "OK"
php -S 127.0.0.1:8080 -t public public/index.php
```

Open <http://127.0.0.1:8080/>: the preview page lists the stations in
`profiles/`, fetches the current METAR and shows the text and voice script the
server would send, with the URLs to paste into vATIS.

For a real deployment (shared hosting, Apache, nginx) see
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Using it in vATIS

For each preset, in **ATIS Configuration → Presets**, tick
**Use external ATIS generator** and fill in:

| Field | Value |
|---|---|
| Text ATIS URL | `https://YOUR-SERVER/api/v1/atis/CYHZ/text?preset=RWY%2023&metar=$metar&letter=$atiscode&arr=$arrrwy&dep=$deprwy&arptcond=$arptcond&notams=$notams` |
| Voice ATIS URL | the same with `/voice` instead of `/text` |
| Arrival / Departure Runways | leave empty: RSC follows the runways in the preset name. Fill in to override. |

`preset=` names the profile preset whose template and conditions are used. The
preview page prints both URLs for any preset. Full walkthrough, including how
to generate a ready-to-import "beta" profile with every preset switched over:
[docs/VATIS-SETUP.md](docs/VATIS-SETUP.md).

## API

| Request | Returns |
|---|---|
| `GET /api/v1/atis/{ICAO}/text?preset=&metar=&letter=` | Text ATIS, as vATIS wants it |
| `GET /api/v1/atis/{ICAO}/voice?...` | Voice script (vATIS formats it for speech) |
| `GET /api/v1/atis/{ICAO}?...` | JSON: text, voice, runways and RSC used, controllers online |
| `GET /api/v1/stations` | Stations and presets this server answers for |
| `GET /api/v1/metar/{ICAO}` | Current METAR (VATSIM METAR service), for the preview page |
| `GET /api/v1/health` | Version and profiles loaded |

Optional parameters on the ATIS requests: `arr`, `dep` (runways for RSC),
`rsc=0` (no RSC), `plain=1` (preset text, weather and RSC only: no condition or NOTAM definitions), `profile=<key>` (when an airport is in more than one
profile), `online=CALLSIGN,...` (override the VATSIM feed, for previews and
tests).

## Limits worth knowing

- **Live free text is not sent.** In external mode vATIS does not pass the
  airport conditions or NOTAMs a controller types while connected. Wording comes
  from the profile on the server. For a one-off item the controller switches to
  a normal preset.
- **If the server is down, the ATIS fails to update.** Keep the normal
  (non-external) profile available as the fallback.
- **METAR timing is vATIS's.** vATIS checks for a new METAR every 5 minutes
  and sends it with each request; the server cannot make that faster.

## Project layout

```
src/                 the generator (PHP, no dependencies)
  VatisAtis.php        vATIS port: METAR -> text and voice script for one station
  Generator.php        one request: station, runways, RSC, online, build
  App.php              HTTP routes
  Profiles/            profile store (local files, remote URLs, server-side overrides)
  Rsc/                 RSC providers (NAV CANADA; add others here)
  Online/              VATSIM feed
  Metar/               METAR decoder (php-metar-decoder, vendored)
public/              index.php (front controller), index.html (preview page)
config/              config.example.php
profiles/            vATIS profiles served (Moncton FIR 2027 as the example)
tests/               run.php, parity references, RSC fixtures, vATIS harness
docs/                deployment, vATIS setup, adapting, porting
```

## Licence and credits

GPL-3.0-or-later. See [LICENSE](LICENSE).

- The ATIS logic is a port of **vATIS** (vatis-project/vatis, GPLv3), commit
  `85bd461`. All credit for the ATIS model, the profile format and the
  formatting rules goes to the vATIS developers. This project is not affiliated
  with or endorsed by them; please report problems here, not to vATIS.
- METAR decoding: **php-metar-decoder** by Safran Cassiopée (GPL-3.0-or-later),
  vendored in `src/Metar/`.
- NOTAM data: NAV CANADA's public flight planning service. For flight
  simulation use only. NAV CANADA's NOTAM service is covered by its [Terms of Use](https://www.navcanada.ca/en/terms-of-use.aspx), which reserve reuse to NAV CANADA's written permission: run the `navcanada` RSC provider only with NAV CANADA's agreement, otherwise set `rsc` to `none`.
- Built for the VATSIM CZQM/CZQX vACC. For flight simulation only; never for
  real-world navigation.
