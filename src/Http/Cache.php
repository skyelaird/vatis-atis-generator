<?php

declare(strict_types=1);

namespace AtisGenerator\Http;

/**
 * Small file cache for upstream fetches (NOTAMs, VATSIM feed, remote profiles).
 *
 * remember() returns the cached value while it is fresh, otherwise calls the
 * producer; if the producer fails (returns null or throws), the stale value is
 * returned when there is one. Writes are atomic (temp file + rename).
 */
final class Cache
{
    public function __construct(private string $dir)
    {
    }

    public static function defaultDir(): string
    {
        return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'vatis-atis-generator';
    }

    /**
     * @param callable():(?string) $produce
     */
    public function remember(string $key, int $ttlSeconds, callable $produce): ?string
    {
        $file = $this->path($key);
        $age = is_file($file) ? time() - (int) filemtime($file) : null;
        if ($age !== null && $age < $ttlSeconds) {
            $v = @file_get_contents($file);
            if ($v !== false) return $v;
        }
        try {
            $fresh = $produce();
        } catch (\Throwable) {
            $fresh = null;
        }
        if ($fresh !== null) {
            $this->put($file, $fresh);
            return $fresh;
        }
        if ($age !== null) {
            $v = @file_get_contents($file);
            return $v === false ? null : $v; // stale beats nothing
        }
        return null;
    }

    private function path(string $key): string
    {
        return rtrim($this->dir, '/\\') . DIRECTORY_SEPARATOR . preg_replace('/[^A-Za-z0-9._-]/', '_', $key);
    }

    private function put(string $file, string $value): void
    {
        $dir = dirname($file);
        if (! is_dir($dir)) @mkdir($dir, 0775, true);
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $value) !== false) {
            @rename($tmp, $file);
        }
    }
}
