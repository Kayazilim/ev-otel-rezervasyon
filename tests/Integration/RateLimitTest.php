<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Exception\TooManyRequestsException;
use App\Service\RateLimiter;
use App\Support\FileRateLimitStore;
use App\Support\Settings;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;
use Tests\Support\TestSettings;

/**
 * NFR-15 / OWASP A04-A07: IP bazlı sabit pencere hız sınırı (girişteki e-posta kilidine ek).
 * Kernel üzerinden uçtan uca: aşımda 429 + Retry-After, pencere geçince yeniden izin, IP'ler bağımsız.
 */
#[Group('NFR-15')]
final class RateLimitTest extends AppTestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->kernel = new Kernel($this->c);
        $this->send('GET', '/', [], '10.0.0.1'); // oturum + CSRF jetonu + örnek veri
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    protected function settings(): Settings
    {
        return TestSettings::create($this->dir, rateLimits: [
            'giris' => [3, 900],
            'kayit' => [2, 3600],
            'sifre_sifirlama' => [2, 3600],
            'rezervasyon' => [2, 3600],
        ]);
    }

    /** @param array<string, string> $post */
    private function send(string $method, string $path, array $post, string $ip): Response
    {
        if ($method === 'POST') {
            $post['_csrf'] = $_SESSION['_csrf'] ?? '';
        }

        return $this->kernel->handle(new Request($method, $path, [], $post, [], ['REMOTE_ADDR' => $ip]));
    }

    private function login(string $ip): Response
    {
        return $this->send('POST', '/giris', ['eposta' => 'yok@ornek.test', 'parola' => 'YanlisParola1'], $ip);
    }

    public function testLoginIsBlockedWithRetryAfterAfterTheLimit(): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::assertSame(422, $this->login('203.0.113.7')->status, 'sınır içinde normal doğrulama yanıtı');
        }
        $blocked = $this->login('203.0.113.7');

        self::assertSame(429, $blocked->status);
        self::assertSame('900', $blocked->headers['Retry-After']);
        self::assertStringContainsString('Çok fazla istek', $blocked->body);
        self::assertStringContainsString('15 dakika', $blocked->body);
        self::assertStringNotContainsString('ratelimit', $blocked->body, 'teknik ayrıntı gösterilmez');
    }

    public function testLimitAppliesAgainAfterTheWindowPasses(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->login('203.0.113.7');
        }
        self::assertSame(429, $this->login('203.0.113.7')->status);

        $this->clock->advance('+899 seconds');
        self::assertSame(429, $this->login('203.0.113.7')->status, 'pencere bitmeden hâlâ engelli');

        $this->clock->advance('+1 second');
        self::assertSame(422, $this->login('203.0.113.7')->status, 'pencere geçti: yeniden izin');
    }

    public function testDifferentIpsAreIndependent(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->login('203.0.113.7');
        }
        self::assertSame(429, $this->login('203.0.113.7')->status);
        self::assertSame(422, $this->login('203.0.113.8')->status);
    }

    public function testBucketsAreIndependent(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->login('203.0.113.7');
        }
        // giriş kovası dolu; kayıt kovası etkilenmez (boş alanlar doğrulamada 422)
        self::assertSame(422, $this->send('POST', '/kayit', [], '203.0.113.7')->status);
    }

    public function testRegistrationPasswordResetAndReservationPostsAreLimited(): void
    {
        foreach (['/kayit', '/parola-sifirla', '/rezervasyon'] as $path) {
            $statuses = [];
            for ($i = 0; $i < 3; $i++) {
                $statuses[] = $this->send('POST', $path, [], '198.51.100.9')->status;
            }
            self::assertSame(429, $statuses[2], $path . ' üçüncü istekte engellenmeli');
            self::assertNotSame(429, $statuses[1], $path . ' sınır içinde engellenmemeli');
        }
    }

    public function testGetRequestsAreNeverLimited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(200, $this->send('GET', '/giris', [], '203.0.113.7')->status);
        }
    }

    private function key(string $ip): string
    {
        return hash_hmac('sha256', RateLimiter::normalizeIp($ip), (new FileRateLimitStore($this->dir . '/ratelimit'))->secret());
    }

    public function testUnlimitedApiPathIsNotCounted(): void
    {
        // /api/ altında sınırlı POST yolu yoktur; 429 JSON/Retry-After dalı bugün tetiklenmez (yalnızca kodla doğrulanır).
        $response = $this->send('GET', '/api/oturum', [], '203.0.113.7');
        self::assertNotSame(429, $response->status);
    }

    public function testRawIpIsNeverWrittenToTheStore(): void
    {
        $this->login('203.0.113.77');
        $raw = (string) file_get_contents($this->dir . '/ratelimit/giris.json');

        self::assertStringNotContainsString('203.0.113.77', $raw);
        self::assertStringContainsString($this->key('203.0.113.77'), $raw);
    }

    public function testExpiredCountersArePurgedOnNextWrite(): void
    {
        $this->login('203.0.113.7');
        $this->clock->advance('+901 seconds');
        $this->login('203.0.113.8');
        $raw = (string) file_get_contents($this->dir . '/ratelimit/giris.json');

        self::assertStringNotContainsString($this->key('203.0.113.7'), $raw);
        self::assertStringContainsString($this->key('203.0.113.8'), $raw);
    }

    public function testLimiterThrowsTooManyRequestsWithRemainingSeconds(): void
    {
        $limiter = $this->c->rateLimiter();
        for ($i = 0; $i < 3; $i++) {
            $limiter->hit('giris', '192.0.2.1');
        }
        $this->clock->advance('+100 seconds');
        try {
            $limiter->hit('giris', '192.0.2.1');
            self::fail('429 bekleniyordu');
        } catch (TooManyRequestsException $e) {
            self::assertSame(800, $e->retryAfterSeconds);
        }
    }

    public function testForwardedForHeaderIsIgnored(): void
    {
        $send = fn (string $forwarded): Response => $this->kernel->handle(new Request('POST', '/giris', [], [
            'eposta' => 'yok@ornek.test',
            'parola' => 'Yanlis1',
            '_csrf' => $_SESSION['_csrf'] ?? '',
        ], [], [
            'REMOTE_ADDR' => '203.0.113.50',
            'HTTP_X_FORWARDED_FOR' => $forwarded,
        ]));
        for ($i = 0; $i < 3; $i++) {
            $send('198.51.100.' . $i);
        }

        self::assertSame(429, $send('192.0.2.200')->status, 'Sahte X-Forwarded-For sınırı atlatamaz');
    }

    public function testKeyIsSaltedHmacNotPlainSha256(): void
    {
        $this->login('203.0.113.77');
        $raw = (string) file_get_contents($this->dir . '/ratelimit/giris.json');

        self::assertStringNotContainsString(hash('sha256', '203.0.113.77'), $raw, 'tuzsuz özet geri çözülebilir');
        self::assertFileExists($this->dir . '/ratelimit/tuz.key');
    }

    public function testIpv6AddressesInTheSame64PrefixShareOneCounter(): void
    {
        self::assertSame(RateLimiter::normalizeIp('2001:db8:1:2::1'), RateLimiter::normalizeIp('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        self::assertNotSame(RateLimiter::normalizeIp('2001:db8:1:2::1'), RateLimiter::normalizeIp('2001:db8:1:3::1'));
        self::assertSame('203.0.113.9', RateLimiter::normalizeIp('::ffff:203.0.113.9'));
        self::assertSame('bilinmiyor', RateLimiter::normalizeIp('bilinmiyor'));

        for ($i = 0; $i < 3; $i++) {
            $this->login('2001:db8:1:2::' . dechex($i + 1));
        }
        self::assertSame(429, $this->login('2001:db8:1:2:ffff::9')->status, 'Aynı /64 içinde adres değiştirmek sınırı atlatmaz');
    }

    public function testBucketEntryCountIsCappedAndAtomicWriteLeavesNoTempFile(): void
    {
        $store = new FileRateLimitStore($this->dir . '/ratelimit-tavan', 3);
        $now = $this->clock->now()->getTimestamp();
        foreach (['a', 'b', 'c', 'd', 'e'] as $k => $hash) {
            $store->hit('giris', $hash, 100 + $k, $now);
        }
        $data = json_decode((string) file_get_contents($this->dir . '/ratelimit-tavan/giris.json'), true);

        self::assertIsArray($data);
        self::assertCount(3, $data);
        self::assertArrayHasKey('e', $data, 'geçerli kayıt korunur');
        self::assertArrayNotHasKey('a', $data, 'en erken biten atılır');
        self::assertSame([], glob($this->dir . '/ratelimit-tavan/*.tmp'));
    }

    public function testPurgeRemovesExpiredCountersEvenWithoutNewRequests(): void
    {
        $this->login('203.0.113.7');
        $store = new FileRateLimitStore($this->dir . '/ratelimit');
        $now = $this->clock->now()->getTimestamp();

        self::assertSame(0, $store->purge($now));
        self::assertSame(1, $store->purge($now + 901));
        self::assertStringNotContainsString($this->key('203.0.113.7'), (string) file_get_contents($this->dir . '/ratelimit/giris.json'));
    }

    public function testUnknownBucketIsNotLimited(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->c->rateLimiter()->hit('tanimsiz', '192.0.2.1');
        }
        $this->addToAssertionCount(1);
    }
}
