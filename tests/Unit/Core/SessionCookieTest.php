<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Session;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** Oturum çerezi güvenliği: HttpOnly, SameSite (config'den), Secure yalnızca HTTPS'te, yol "/". */
final class SessionCookieTest extends TestCase
{
    #[Group('NFR-14')]
    #[Group('NFR-15')]
    public function testCookieParamsAreHardened(): void
    {
        $p = (new Session(60, 'Lax'))->cookieParams(false);

        self::assertTrue($p['httponly']);
        self::assertSame('Lax', $p['samesite']);
        self::assertSame('/', $p['path']);
        self::assertSame(0, $p['lifetime']);
        self::assertFalse($p['secure'], 'HTTP isteğinde Secure yok');
        self::assertTrue((new Session())->cookieParams(true)['secure'], 'HTTPS isteğinde Secure var');
    }

    #[Group('NFR-14')]
    #[Group('NFR-15')]
    public function testSameSiteComesFromTheConstructor(): void
    {
        self::assertSame('Strict', (new Session(60, 'Strict'))->cookieParams(true)['samesite']);
    }

    #[Group('NFR-14')]
    #[Group('NFR-15')]
    public function testStartIsSafeWhenHeadersAreAlreadySent(): void
    {
        (new Session())->start(true);
        self::assertNotSame(PHP_SESSION_ACTIVE, session_status(), 'CLI/başlık gönderilmiş durumda sessizce atlanır');
    }
}
