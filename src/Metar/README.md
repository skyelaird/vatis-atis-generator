# METAR decoder

[safran-cassiopee/php-metar-decoder](https://github.com/SafranCassiopee/php-metar-decoder)
v0.8 (GPL-3.0-or-later, see `LICENSE` in this folder), vendored under the
`AtisGenerator\Metar` namespace so the package has no runtime dependencies.
Only the namespace lines were changed.

vATIS uses a different decoder (afonsoft/metar-decoder, C#). On 403 real
Canadian METARs both decode identically once three vATIS conventions are applied,
which `VatisAtis::decode()` does:

- cloud base is kept in hundreds of feet and the altimeter as inHg x 100;
- CLR/SKC is recorded as a cloud layer;
- at most four cloud layers are kept.
