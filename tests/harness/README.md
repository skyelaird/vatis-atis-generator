# vATIS reference harness

A small .NET console program that runs **vATIS's own ATIS builder** without its
user interface. It is how this project proves it produces what vATIS produces,
and how the reference files in `tests/parity/` were made.

It runs in two modes on the same profile and METARs:

- **internal**: vATIS builds the ATIS itself from the profile, as a controller's
  vATIS would;
- **external** (`EXT_BASE` set): the preset is switched to vATIS's external
  generator pointing at this project, so the output is what vATIS makes of *our*
  replies, after its own clean-up and speech formatting.

Identical output from both modes is the acceptance test for any change to the
generator.

## Build

Needs the .NET 10 SDK and a clone of vATIS. The port follows vATIS commit
`85bd461`; a later commit should work too, and comparing against it is the way
to find what changed.

```bash
git clone https://github.com/vatis-project/vatis ../vatis        # next to this repo
git -C ../vatis checkout 85bd461                                  # optional: the commit the port follows

# vATIS links a native audio library that is not needed here. On Linux an
# empty stand-in is enough for the build:
touch ../vatis/vATIS.Desktop/libNativeAudio.so

cd tests/harness
dotnet build -c Release                       # or -p:VatisDir=/path/to/vatis
```

The build is self-contained for `linux-x64`. On Windows or macOS change
`RuntimeIdentifier` in `Harness.csproj` (e.g. `win-x64`, `osx-arm64`).

## Run

```bash
H=tests/harness/bin/Release/net10.0/linux-x64/Harness

# vATIS building the ATIS itself
$H profiles/my-fir.json CYHZ "RWY 23" A tests/parity/metars.txt > internal.jsonl

# vATIS consuming this project (start a local server first, see docs/DEPLOYMENT.md)
EXT_BASE=http://127.0.0.1:8099 $H profiles/my-fir.json CYHZ "RWY 23" A tests/parity/metars.txt > external.jsonl

python3 tests/harness/compare.py internal.jsonl external.jsonl
```

Every preset of a profile in one go (starts its own local server):

```bash
tests/harness/parity.sh profiles/my-fir.json [metars.txt]
```

Each output line is `{"metar": ..., "text": ..., "voice": ...}`. Online
controllers are none and RSC is off in external mode, so both sides see the
same inputs.

## Refreshing the PHP parity references

`tests/run.php` checks text against `tests/parity/ref-*.json` without needing
.NET. To add a reference for another station or preset, run the harness in
internal mode and wrap its output:

```bash
$H tests/parity/moncton-fir-2027.json CYQX "RWY 03" B tests/parity/metars.txt > out.jsonl
python3 - <<'PY'
import json
cases = [json.loads(l) for l in open('out.jsonl') if l.strip()]
json.dump({'vatis_commit': '85bd461', 'profile': 'moncton-fir-2027.json', 'station': 'CYQX',
           'preset': 'RWY 03', 'letter': 'B', 'cases': cases},
          open('tests/parity/ref-CYQX-rwy-03.json', 'w'), indent=1, ensure_ascii=False)
PY
```

## Why voice parity is checked here and not in PHP

vATIS turns the voice script into speech text with its own formatter
(`AtisBuilder.FormatForTextToSpeech`: numbers to words, runway and frequency
rules, contractions, navaid names from its navigation data). An external
generator's voice reply goes through the same formatter, so this project only
has to produce the script *before* that step. Only vATIS itself can check the
result, which is what external mode does.

The harness is GPL-3.0-or-later like the rest of this project and links
against vATIS (GPLv3).
