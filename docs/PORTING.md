# Porting notes: how the code maps to vATIS, and how to extend it

The generator is a port, not a re-implementation: each piece follows a specific
vATIS source file, and correctness is defined as "vATIS produces the same thing".
Port reference: **vatis-project/vatis commit `85bd461`** (2026-12-03),
`vATIS.Desktop/` folder.

## Map

| This project | vATIS source | Notes |
|---|---|---|
| `VatisAtis::text()` | `Atis/AtisBuilder.cs` `CreateTextAtis` | template variables, empty-line removal, auto closing statement, `RemoveTextParsingCharacters` |
| `VatisAtis::voice()` | `AtisBuilder.cs` `BuildVoiceText` (before `FormatForTextToSpeech`) | vATIS applies `FormatForTextToSpeech` to an external reply itself |
| `VatisAtis::variables()` | `AtisBuilder.cs` `ParseNodesFromMetar` | the variable list and aliases (`[ATIS_CODE]`, `[FULL_WX_STRING]`, ...) |
| `VatisAtis::decode()` | `Weather/Decoder/*` (afonsoft metar-decoder) | uses `src/Metar` plus the three vATIS conventions (cloud base in hundreds, altimeter x100, CLR as a layer, max 4 layers) |
| `windText` / `windVoice` | `Atis/Nodes/SurfaceWindNode.cs` | magnetic variation, calm, gust, variable direction |
| `visText` / `visVoice` | `Atis/Nodes/PrevailingVisibilityNode.cs` | **statute miles only**; fractions via `fractionVoice` |
| `rvrText` / `rvrVoice` | `Atis/Nodes/RunwayVisualRangeNode.cs` | tendencies, variable, less/more than |
| `wxText` + present weather voice | `Atis/Nodes/PresentWeatherNode.cs`, `RecentWeatherNode.cs` | |
| `cloudsText` / `cloudsVoice`, `ceilingLayer` | `Atis/Nodes/CloudNode.cs`, `GetCeilingLayer` | undetermined layers, CB/TCU, ceiling prefix |
| `signed`, `tempVoice` | `Atis/Nodes/TemperatureNode.cs`, `DewpointNode.cs`, `Extensions/SignedValueFormatter.cs` | |
| `altimeterText`, altimeter voice | `Atis/Nodes/AltimeterSettingNode.cs` | **inHg**; hPa formulas present for `{altimeter|hpa}` text only |
| observation time | `Atis/Nodes/ObservationTimeNode.cs` | special/SPECI |
| `activeDefinitions` | `Atis/Extensions/StaticDefinitionFilter.cs` | no forced/hidden overrides (UI-only state) |
| `join`, `combine`, `finish`, `cleanUp` | `Atis/Extensions/StaticDefinitionJoiner.cs` | separators, spacers, free-text order |
| `WeatherCondition` | `Atis/Extensions/WeatherExpression.cs`, `WeatherRuleEvaluator.cs` | fields: rvr, visibility, ceiling, cloudbase, wind, gust, winddir, temperature, dewpoint |
| `OnlineCondition` | `Atis/Extensions/StationExpression.cs` | no time ranges |
| `PatternMatcher` | `Atis/PatternMatcher.cs` | `$digits()`, `$runway()`, `$group()`, `$spell()`, `$phonetic()` |
| `Speech` | `Atis/Extensions/NumberFormatExtensions.cs` | `ToWordString`, `ToSerialFormat`, `ToGroupForm` |

## Not ported yet

| vATIS piece | Needed for |
|---|---|
| Metric visibility and `VisibilityFormatRule` rules in `PrevailingVisibilityNode.cs` | Europe and most of the world |
| hPa / QNH voice and text paths in `AltimeterSettingNode.cs`; QFE (`ReplaceQfeVariables`) | Europe |
| `TrendNode.cs` (+ `Extensions/TrendForecastDecoder.cs`) | METARs with TEMPO/BECMG/NOSIG |
| `WindShearNode.cs` | WS groups |
| `RunwayConditionNode.cs` | runway state groups in METARs (Europe) |
| `RemarkWindNode.cs`, `DensityAltitudeNode.cs` | US-style ATIS |
| `Extensions/TransitionLevelFormatter.cs` (`[TL]`) | stations with a transition-level table |
| `DatisTextProcessor.cs` | D-ATIS presets (US real-world ATIS import) |
| `[TREND]`, `[WS]`, `[RWY_COND]`, `[RMK_WIND]`, `[DENSITY_ALT]`, `[TL]` variables | currently always empty |

## How to port a missing piece

1. **Find a profile that uses it** and METARs that exercise it (aviationweather.gov
   serves recent METARs per station).
2. **Make references with vATIS itself**: build the harness
   ([tests/harness/README.md](../tests/harness/README.md)) and run it in internal
   mode on that profile and those METARs.
3. **Port the node** into `VatisAtis.php`, following the C# line by line,
   including its quirks (they are what parity means). Keep the text path and
   the voice path separate, as vATIS does.
4. **Check text** with `tests/run.php` after adding a `tests/parity/ref-*.json`
   reference, and **check voice** with `tests/harness/parity.sh`. The voice
   script can only be checked through vATIS, because vATIS formats it for
   speech itself.
5. If the METAR decoder in `src/Metar` decodes a group differently from vATIS's
   decoder, adjust in `VatisAtis::decode()`, not in the vendored decoder, and
   note it in `src/Metar/README.md`.

## Adding an RSC provider

Implement `AtisGenerator\Rsc\RscProvider`:

```php
public function lines(string $icao, array $runways): array;
```

Return one line per runway in use, in the order given, ready to append to the
ATIS NOTAMs; `[]` when nothing is current. It must not throw: an ATIS without
RSC is better than none. Use `Http\Cache` for anything fetched. Then select it
in `App::__construct()` from a new `rsc` config value. `NavCanadaRsc` is the
example: fetch per aerodrome on demand, pick the newest report in force, keep
the English runway lines only.

Keep in mind that whatever the provider returns is spoken through the
profile's patterns and contractions, so a provider for a new format usually
goes with a pattern in the profile (see [ADAPTING.md](ADAPTING.md)).

## Following vATIS updates

When vATIS releases a version that changes ATIS building:

1. Clone it at the new commit and build the harness against it.
2. Run `tests/harness/parity.sh` on each profile served.
3. For every difference, read the vATIS change (`git log -p` on the files in
   the map above) and port it.
4. Update `Version::VATIS_COMMIT`, the references in `tests/parity/`, and this
   file.
