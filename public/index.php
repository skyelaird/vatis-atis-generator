<?php

declare(strict_types=1);

// Front controller. Works at the web root or in a sub-folder, with or without
// URL rewriting (/index.php/api/v1/... also works).

// php -S: let the built-in server serve real files (the preview page).
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))) {
    return false;
}

$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
} else {
    require $root . '/src/bootstrap.php';
}

$config = is_file($root . '/config/config.php') ? require $root . '/config/config.php' : [];

$uri  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if ($base !== '' && str_starts_with($uri, $base)) $uri = substr($uri, strlen($base));
if (str_starts_with($uri, '/index.php')) $uri = substr($uri, strlen('/index.php'));

// The preview page, for servers that don't map "/" to index.html themselves.
if (($uri === '/' || $uri === '') && is_file(__DIR__ . '/index.html')) {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/index.html');
    return;
}

[$status, $headers, $body] = (new AtisGenerator\App($config))->handle(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $uri,
    array_map('strval', array_filter($_GET, 'is_scalar')),
);

http_response_code($status);
foreach ($headers as $k => $v) header("$k: $v");
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo $body;
