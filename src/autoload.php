<?php

declare(strict_types=1);

/*
 * Composer'sız yükleyici: composer.json "autoload" ile aynı davranış (App\ -> src/ PSR-4 + src/helpers.php).
 * Yalnızca uygulamayı çalıştırmak içindir; PHPUnit/PHPStan için Composer yine gerekir.
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require_once __DIR__ . '/helpers.php';
