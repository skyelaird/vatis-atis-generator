<?php

declare(strict_types=1);

namespace AtisGenerator\Http;

/**
 * Minimal HTTP GET with a timeout and a User-Agent. Uses curl when available,
 * otherwise PHP streams. Returns null on any failure or non-2xx status.
 */
final class Fetch
{
    public const USER_AGENT = 'vatis-atis-generator (+https://github.com/skyelaird/vatis-atis-generator)';

    public static function get(string $url, int $timeoutSeconds = 10): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_CONNECTTIMEOUT => min(5, $timeoutSeconds),
                CURLOPT_TIMEOUT        => $timeoutSeconds,
                CURLOPT_USERAGENT      => self::USER_AGENT,
                CURLOPT_HTTPHEADER     => ['Accept: application/json, text/plain, */*'],
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return (is_string($body) && $code >= 200 && $code < 300) ? $body : null;
        }
        $ctx = stream_context_create(['http' => [
            'timeout'       => $timeoutSeconds,
            'user_agent'    => self::USER_AGENT,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) return null;
        $status = $http_response_header[0] ?? '';
        return preg_match('/\s2\d\d\s/', $status . ' ') ? $body : null;
    }
}
