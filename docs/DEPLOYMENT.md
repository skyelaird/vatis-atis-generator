# Deployment

Requirements: PHP 8.2 or newer with `json` and `mbstring`; `curl` recommended
(PHP streams are used without it). Outbound HTTPS to:

- `plan.navcanada.ca` (RSC, when `rsc` is `navcanada`);
- `data.vatsim.net` (online conditions, when `online` is on);
- `metar.vatsim.net` (preview page only);
- wherever your `remote_profiles` live (e.g. `raw.githubusercontent.com`).

No database. The only writable folder is the cache (system temp folder by
default; set `cache_dir` to a folder of your own on shared hosting).

## Files

Only `public/` should be reachable from the web. The rest (`src/`, `config/`,
`profiles/`, `tests/`) sits beside it:

```
/home/you/vatis-atis-generator/          <- clone here
    config/config.php                    <- copy of config.example.php
    profiles/*.json
    public/                              <- web root (document root or a sub-domain)
    src/
```

```bash
git clone https://github.com/skyelaird/vatis-atis-generator
cd vatis-atis-generator
cp config/config.example.php config/config.php      # then edit
php tests/run.php                                   # "OK" expected
```

No composer step is needed: `public/index.php` uses `vendor/autoload.php` if
it exists, else the bundled autoloader.

## Shared hosting (cPanel and similar)

1. Create a sub-domain (e.g. `atis.example.org`) whose document root is the
   repository's `public/` folder.
2. Make sure PHP 8.2+ is selected for it (cPanel: *MultiPHP Manager*).
3. `public/.htaccess` routes every request to `index.php`; nothing else to set.
   Check that `index.html` comes before `index.php` in the directory index
   (the default on most hosts), so `/` shows the preview page.
4. Set `cache_dir` in `config/config.php` to a folder outside `public/`, e.g.
   `__DIR__ . '/../cache'`.
5. Open `https://atis.example.org/api/v1/health`: it should list your profiles.

Updating: `git pull` in the clone. No build, no migration.

If the document root cannot be pointed at `public/`, put the repository
outside the web root and copy `public/index.php`, `public/index.html` and
`public/.htaccess` into the web folder, changing `$root` in `index.php` to the
repository's path.

## Apache (own server)

```apache
<VirtualHost *:443>
    ServerName atis.example.org
    DocumentRoot /srv/vatis-atis-generator/public
    <Directory /srv/vatis-atis-generator/public>
        AllowOverride All
        Require all granted
    </Directory>
    # TLS settings as usual
</VirtualHost>
```

## nginx + PHP-FPM

```nginx
server {
    server_name atis.example.org;
    root /srv/vatis-atis-generator/public;
    index index.html index.php;

    location / {
        try_files $uri /index.php$is_args$args;
    }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    # TLS settings as usual
}
```

## As a sub-folder of an existing site

It works under a path (e.g. `https://example.org/atis/`) as long as that
folder is `public/` (or a copy of it): the front controller strips its own
folder from the request path. The vATIS URLs then become
`https://example.org/atis/api/v1/atis/...`.

## Local / development

```bash
php -S 127.0.0.1:8080 -t public public/index.php
```

## HTTPS

vATIS fetches the URLs you give it; use HTTPS in production. The endpoints
are read-only and take no credentials.

## Monitoring

`GET /api/v1/health` returns `{"version": ..., "vatis": "85bd461", "profiles": [...]}`.
An empty profile list means the profiles folder or remote sources are not
being read.

Errors are written with PHP's `error_log` (your host's error log); callers
only see "Internal error."
