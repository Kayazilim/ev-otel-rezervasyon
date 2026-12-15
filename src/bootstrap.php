<?php

declare(strict_types=1);

/*
 * Ortak önyükleme: Composer kuruluysa vendor/autoload.php, değilse src/autoload.php yüklenir.
 * Giriş noktalarında (public/index.php, bin/*.php) tekrarı önlemek için tek dosya.
 */

$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';

require is_file($composerAutoload) ? $composerAutoload : __DIR__ . '/autoload.php';
