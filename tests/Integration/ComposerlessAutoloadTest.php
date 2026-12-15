<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Uygulama Composer (vendor) olmadan yalnızca src/autoload.php ile yüklenebilmelidir. */
final class ComposerlessAutoloadTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
    }

    /** @return array{0: string, 1: int} */
    private function altSurec(string $code): array
    {
        $cmd = [PHP_BINARY, '-d', 'display_errors=1', '-r', $code];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, self::$root);
        self::assertIsResource($proc);
        $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [$out, proc_close($proc)];
    }

    #[Group('NFR-14')]
    public function testEverySrcSymbolLoadsWithoutVendor(): void
    {
        $names = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$root . '/src', RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen(self::$root . '/src') + 1);
            $rel = str_replace('\\', '/', $rel);
            if (substr($rel, -4) === '.php' && !in_array($rel, ['autoload.php', 'bootstrap.php', 'helpers.php'], true)) {
                $names[] = 'App\\' . str_replace('/', '\\', substr($rel, 0, -4));
            }
        }
        self::assertNotEmpty($names);
        $code = 'require "src/autoload.php"; $bad = [];'
            . 'foreach (json_decode($argv[1] ?? "[]", true) ?: ' . var_export($names, true) . ' as $n) {'
            . ' if (!class_exists($n) && !interface_exists($n) && !enum_exists($n) && !trait_exists($n)) { $bad[] = $n; } }'
            . 'echo $bad === [] ? "TAMAM" : "EKSIK: " . implode(",", $bad);';
        [$out, $exit] = $this->altSurec($code);

        self::assertSame('TAMAM', trim($out), $out);
        self::assertSame(0, $exit);
    }

    #[Group('NFR-14')]
    public function testComposerFilesEntriesAreRequired(): void
    {
        $composer = json_decode((string) file_get_contents(self::$root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertSame(['src/helpers.php'], $composer['autoload']['files'] ?? [], 'composer.json files değişti: src/autoload.php güncellenmeli');

        [$out, $exit] = $this->altSurec('require "src/autoload.php"; echo function_exists("e") ? "TAMAM" : "YOK";');
        self::assertSame('TAMAM', trim($out), $out);
        self::assertSame(0, $exit);
    }
}
