# Setting up vATIS to use the server

Two ways: hand controllers a ready-made profile (recommended), or switch
individual presets by hand.

## Recommended: an "external" copy of the profile

```bash
php bin/make-external-profile.php profiles/my-fir.json https://YOUR-SERVER "My FIR beta.json" --name "My FIR beta"
```

Controllers import `My FIR beta.json` in vATIS (**Profiles → Import**). It has
its own id, so it sits next to the normal profile, and switching between the
two is a profile change in vATIS. Every preset in it asks the server for the
ATIS of the preset with the same name.

Everything that vATIS handles itself still comes from the imported profile:
**voice, speech rate (WPM), METAR source, frequencies, the ATIS letter**. Change
those in the profile as usual. Everything that goes into the wording (templates,
airport conditions, NOTAMs, contractions, patterns) comes from the **server's**
copy of the profile.

## By hand, for one preset

1. **ATIS Configuration**, select the station, **Presets** tab, pick the preset.
2. Tick **Use external ATIS generator (e.g. UniATIS)**. The External ATIS
   Generator box appears.
3. **Text ATIS URL**:
   `https://YOUR-SERVER/api/v1/atis/CYHZ/text?preset=RWY%2023&metar=$metar&letter=$atiscode&arr=$arrrwy&dep=$deprwy&arptcond=$arptcond&notams=$notams`
4. **Voice ATIS URL**: the same with `/voice` instead of `/text`.
5. Leave **Arrival Runways** and **Departure Runways** empty unless the
   preset's runways for RSC differ from the numbers in its name. Approaches In
   Use and Remarks are not used by the server.
6. **Test in Sandbox**, then **Save & Close**.

The preview page on the server prints both URLs for any preset.

### The URL parameters

| Parameter | Meaning |
|---|---|
| `preset` | Name of the preset in the server's profile whose wording to use (URL-encoded: space = `%20`, `/` = `%2F`) |
| `metar=$metar` | Filled by vATIS with the current METAR |
| `letter=$atiscode` | Filled by vATIS with the ATIS letter |
| `arr=$arrrwy`, `dep=$deprwy` | Filled from the preset's Arrival/Departure Runways fields; used to pick RSC runways when not empty |
| `arptcond=$arptcond`, `notams=$notams` | The airport conditions and NOTAMs the controller has selected in vATIS (free text plus ticked definitions). Used instead of the server's copy when vATIS fills them in; a vATIS without these variables sends the literal text, which is ignored. Proposed to vATIS in Dec 2026; not in a release yet. |
| `profile` | Only when the server has the airport in more than one profile |
| `rsc=0` | Leave RSC out for this preset |
| `plain=1` | No airport condition or NOTAM definitions: the preset's own text, the weather and the RSC only. Nothing is published that the controller can't see in the vATIS window. |

## What controllers will notice

- **RSC** for the preset's runways appears in the NOTAMs part of the ATIS and
  updates by itself as NAV CANADA issues new reports.
- **Conditional lines follow who is online** (e.g. a PDC line only while the
  centre that issues PDCs is connected). This updates at the next ATIS update,
  not instantly.
- **Typed free text is not used.** vATIS does not send what a controller types
  into airport conditions or NOTAMs to an external generator. For a one-off
  item, switch to the normal profile for that session.
- **`[brackets]` show as `(parentheses)`**: vATIS removes brackets from an
  external generator's text, so the server sends parentheses.
- **If the server cannot be reached**, vATIS reports that it failed to
  generate the ATIS. Switch to the normal profile.
- **"Automatically fetch D-ATIS"** in vATIS user settings has nothing to do with
  this: it copies a real-world digital ATIS, published for US airports only.
