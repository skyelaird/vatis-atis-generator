# Profiles

Every `*.json` vATIS profile in this folder is served. The file name without
`.json` is the profile key (used with `?profile=<key>` when an airport is in
more than one profile). Profiles can also be read from a URL instead; see
`remote_profiles` in `config/config.example.php`.

Export a profile from vATIS with **Profiles → Export** and drop it here
unchanged. vATIS writes CRLF line endings and `\uXXXX` escapes; leave them as
they are.

## Included example

`moncton-fir-2027.json`: the CZQM/CZQX vACC's "Moncton FIR 2027" profile
(Halifax, Moncton, Fredericton, Greenwood, St. John's, Gander, Goose Bay), the
profile this project was built and parity-tested on. Its wording is the
vACC's; use it as a reference for patterns (RSC, CYR areas), generic
contractions and condition syntax, not as a profile for another FIR.

Remove it (or set `profiles_dir` elsewhere) when you serve your own.
