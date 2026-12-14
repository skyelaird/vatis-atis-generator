<?php

declare(strict_types=1);

/**
 * Autoloader for installs without composer (typical shared hosting):
 * AtisGenerator\Foo\Bar -> src/Foo/Bar.php. With composer, vendor/autoload.php
 * does the same and this file is not needed.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'AtisGenerator\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) return;
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) require $file;
});
