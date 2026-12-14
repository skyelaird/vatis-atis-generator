# Adapting it to your FIR, or running it nationally

This guide is for a vACC (or a division) that wants the same thing CZQM/CZQX
have: vATIS presets whose ATIS is built by a server that adds RSC, evaluates
online conditions against the live network, and reads one centrally maintained
profile.

Three situations, from least to most work:

| You are | What you need to do | Code changes |
|---|---|---|
| **A Canadian FIR** | Your vATIS profile on a server (yours or a shared one) | None |
| **A whole division** (e.g. VATCAN) | One server, every FIR's profile, a few decisions | None |
| **Outside Canada** | As above, plus the METAR groups and an RSC source for your country | Yes, see [PORTING.md](PORTING.md) |

---

## 1. A single Canadian FIR

Everything is already in place for any Canadian aerodrome: Canadian METARs are
fully ported, and the NAV CANADA RSC provider fetches any aerodrome's NOTAMs on
demand.

### Step 1: check your profile against the generator

1. Export your vATIS profile (vATIS: Profiles → Export).
2. Put it in `profiles/` (e.g. `profiles/czul.json`; the file name without
   `.json` becomes the profile key).
3. Run the server locally and open the preview page
   (`php -S 127.0.0.1:8080 -t public public/index.php`, then
   <http://127.0.0.1:8080/>). Pick each station and preset and read the result.

For a formal check, run the vATIS harness over every preset of your profile:

```bash
tests/harness/parity.sh profiles/czul.json
```

It builds every preset twice with vATIS's own code on 403 real METARs, once
internally and once through this server, and reports any difference. If your
profile uses something not yet ported (rare for Canadian profiles: see the
scope table in the README), this is where it shows.

### Step 2: review the profile for server use

A profile written for controllers' own vATIS often contains things that don't
make sense once one server answers for everyone:

- **Frequencies or wording tied to one setup** ("CONTACT 119.2 WHEN AIRBORNE",
  local-tool notices). Prefer generic wording ("INFORM ATC").
- **Lines about tools most controllers don't run.** Switch them off on the server
  only, without editing the profile, with `disable_definitions` in
  `config/config.php`:

  ```php
  'disable_definitions' => ['/XPGUARD/i', '/AIR TRAFFIC FLOW MANAGEMENT/i'],
  ```

- **Weather conditions with bare numbers.** In vATIS, `rvr <= 1200` means
  1200 **metres**. Canadian RVR is reported in feet, so write `rvr <= 1200ft`.
  (This is a vATIS rule; the server follows it faithfully, so a wrong unit
  shows up the same way in both.)
- **Online conditions** become live: a line conditioned on `CZUL_*CTR` appears
  only while such a controller is on. Check that each condition says what you
  mean.
- **RSC lines.** The server appends RSC to the NOTAMs section. Add patterns
  so the voice reads it properly. The Moncton profile uses:

  | Pattern | Text | Voice |
  |---|---|---|
  | `RSC (\d{1,2}[LCR]?) ([0-6])/([0-6])/([0-6])` | `$0` | `RSC $runway($1) $2. $3. $4.` |
  | `VALID ([A-Za-z]{3}) ([0-9]{1,2}) ([0-9]{4}) - ([A-Za-z]{3}) ([0-9]{1,2}) ([0-9]{4})` | `$0` | `VALID $1 $2 at $3 until $4 $5 at $6.` |

  plus a contraction `RSC` with voice "RUNWAY SURFACE CONDITION", and `PCT`
  with voice "PERCENT". The voice script then starts "RUNWAY SURFACE CONDITION
  TWO THREE 5. 5. 5. 100 PERCENT WET ...", which vATIS speaks digit by digit.

- **Units inside RSC text.** NOTAMs write units straight after numbers
  ("1/8IN", "160FT"), which vATIS's speech formatter reads as "ONE/EIGHTIN",
  "ONE SIX ZEROFT". Patterns that split them fix the voice without touching
  the text, for example:

  | Pattern | Text | Voice |
  |---|---|---|
  | `\b(\d+)/(\d+)IN\b` | `$0` | `$1/$2 INCH` |
  | `\b(\d+)IN\b` | `$0` | `$1 INCHES` |
  | `\b(\d+)FT\b` | `$0` | `$1 FEET` |

  Check the result in the vATIS Sandbox with a real RSC; the exact wording is
  yours to choose.

### Step 3: host it

Any PHP 8.2 web hosting will do; see [DEPLOYMENT.md](DEPLOYMENT.md). If your
vACC keeps its profile in a repository, point the server at it instead of
copying the file:

```php
'remote_profiles' => [
    ['key' => 'czul', 'url' => 'https://raw.githubusercontent.com/YOUR-ORG/YOUR-REPO/main/vATIS/CZUL.json', 'ttl' => 600],
],
```

The server re-reads it every `ttl` seconds and keeps the last good copy if the
fetch fails. From then on, a merged change to the profile reaches every ATIS
within ten minutes, with no re-import by controllers.

### Step 4: give controllers a profile that uses the server

```bash
php bin/make-external-profile.php profiles/czul.json https://YOUR-SERVER "CZUL beta.json" --name "Montreal FIR beta"
```

This writes a copy of the profile with every preset switched to the server and
new ids, so controllers can import it **next to** the normal profile and switch
between them. Keep the normal profile as the fallback for when the server is
unreachable. Details and screenshots of the vATIS side:
[VATIS-SETUP.md](VATIS-SETUP.md).

---

## 2. A whole division (national)

One server can answer for every FIR. The code needs no change; the decisions
are organisational.

### Profiles

List every FIR's profile, ideally straight from each vACC's repository so each
vACC keeps ownership of its wording:

```php
'remote_profiles' => [
    ['key' => 'czqm', 'url' => 'https://raw.githubusercontent.com/.../CZQM.json', 'ttl' => 600],
    ['key' => 'czul', 'url' => 'https://raw.githubusercontent.com/.../CZUL.json', 'ttl' => 600],
    ['key' => 'czyz', 'url' => 'https://raw.githubusercontent.com/.../CZYZ.json', 'ttl' => 600],
    ['key' => 'czwg', 'url' => 'https://raw.githubusercontent.com/.../CZWG.json', 'ttl' => 600],
    ['key' => 'czeg', 'url' => 'https://raw.githubusercontent.com/.../CZEG.json', 'ttl' => 600],
    ['key' => 'czvr', 'url' => 'https://raw.githubusercontent.com/.../CZVR.json', 'ttl' => 600],
],
```

### Airports in two profiles

When two profiles both have a station for the same airport, the first source
listed answers unless the request says which one. Generate each FIR's external
profile with `--profile-key` so its URLs carry `&profile=<key>`:

```bash
php bin/make-external-profile.php CZQM.json https://atis.example.ca "CZQM beta.json" --profile-key czqm
```

`GET /api/v1/stations` lists every station with its profile key, which makes
duplicates easy to spot.

### `disable_definitions` is server-wide

The patterns apply to every profile on the server. Keep them to lines that
should never appear anywhere, or ask each vACC to fix its own profile instead.

### RSC

NAV CANADA's NOTAM service is covered by its [Terms of Use](https://www.navcanada.ca/en/terms-of-use.aspx), which reserve reuse to NAV CANADA's written permission: run the `navcanada` RSC provider only with NAV CANADA's agreement, otherwise set `rsc` to `none`.

NAV CANADA's NOTAM service covers every Canadian aerodrome, so RSC works
nationally as is, technically. Each aerodrome's NOTAMs are fetched only when an ATIS for it
is built, and cached for `rsc_ttl` seconds (default 300), so load grows with
the number of active ATIS stations, not with the number of airports.

### Load

Each ATIS update is two requests, triggered by vATIS (on connect, new METAR,
letter or preset change). Upstream calls are cached: VATSIM feed 60 s, RSC
5 min per aerodrome, remote profiles 10 min. A national evening with 30 ATIS
stations online is a few hundred requests an hour, well within ordinary shared
hosting.

### Operating it

Once several vACCs depend on it, decide:

- **who owns the server and the domain**, and who else has access, so it
  doesn't depend on one person's personal hosting;
- **who may change `config.php`** (it affects every FIR);
- **the fallback**: every controller keeps the normal profile installed;
- **how vATIS updates are tracked**: the port follows vATIS commit `85bd461`.
  When vATIS changes how it builds an ATIS, run `tests/harness/parity.sh`
  against the new vATIS and port the differences (see [PORTING.md](PORTING.md)).

`GET /api/v1/health` returns the version and the profiles loaded, which is
enough for an uptime monitor.

---

## 3. Outside Canada

The parts that are Canadian-specific are small and isolated:

1. **METAR groups.** Statute-mile visibility and inHg altimeter are ported
   (Canada, USA). Europe and most other regions need metric visibility,
   CAVOK, QNH in hPa, trends, windshear and runway state groups. These are
   ports of existing vATIS nodes; [PORTING.md](PORTING.md) lists the source
   files and how to check each against vATIS.
2. **RSC source.** Write a class implementing `Rsc\RscProvider` (one method:
   runway lines for an aerodrome and its runways in use) for your country's
   NOTAM or runway-condition source, and select it in `App.php`. The US FAA
   publishes field conditions (FICON) NOTAMs in a different format; Europe uses
   the ICAO GRF runway condition report (in SNOWTAM form).
3. **US-style ATIS items** (transition level, density altitude, remarks wind)
   are vATIS nodes not yet ported.

Until those are done, a non-Canadian vACC can still use the server for
stations whose METARs it already decodes, and for online conditions and
central profile management, with `rsc => 'none'`.
