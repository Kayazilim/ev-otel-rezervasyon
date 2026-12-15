<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Oturum yönetimi (NFR-15): çerez HttpOnly ve SameSite=Lax, HTTPS'te Secure;
 * girişte kimlik yenilenir. Bonus: işlem yapılmadan geçen süre dolunca oturum kapanır.
 */
final class Session
{
    private const FLASH = '_flash';
    private const LAST_ACTIVITY = '_last_activity';
    private const FORM = '_form';

    public function __construct(private readonly int $timeoutMinutes = 60, private readonly string $sameSite = 'Lax')
    {
    }

    /**
     * Çerez parametreleri. SameSite Lax: e-postadaki sıfırlama bağlantısı ve dış bağlantıyla gelişte
     * oturum kaybolmaz (Strict olsaydı kaybolurdu); çapraz site POST'ları yine çerez taşımaz.
     * Secure yalnızca HTTPS isteğinde (yerel http geliştirmede çerez çalışsın).
     *
     * @return array{lifetime: int, path: string, httponly: bool, samesite: string, secure: bool}
     */
    public function cookieParams(bool $secure): array
    {
        return [
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => $this->sameSite,
            'secure' => $secure,
        ];
    }

    public function start(bool $secure = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('EVOTELSID');
        session_set_cookie_params($this->cookieParams($secure));
        session_start();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Session fixation saldırısına karşı girişte kimlik yenilenir. */
    public function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Kısmi yenileme parçalarında oturum okunduktan hemen sonra çağrılır: PHP aynı oturumdaki
     * istekleri sıraya soktuğu için bu çağrı olmazsa sayfa donmuş gibi davranır.
     */
    public function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public function isTimedOut(int $now): bool
    {
        $last = $this->get(self::LAST_ACTIVITY);

        return is_int($last) && ($now - $last) > $this->timeoutMinutes * 60;
    }

    /**
     * Oturumun kapanmasına kalan süre (saniye). Sayfanın altındaki sayaç bunu gösterir; son işlem zamanı
     * yoksa (ör. yeni giriş) tam süre döner.
     */
    public function remainingSeconds(int $now): int
    {
        $last = $this->get(self::LAST_ACTIVITY);
        $limit = $this->timeoutMinutes * 60;

        return is_int($last) ? max(0, $limit - ($now - $last)) : $limit;
    }

    public function timeoutSeconds(): int
    {
        return $this->timeoutMinutes * 60;
    }

    public function touch(int $now): void
    {
        $this->set(self::LAST_ACTIVITY, $now);
    }

    public function flash(string $type, string $message): void
    {
        $list = $this->get(self::FLASH, []);
        $list = is_array($list) ? $list : [];
        $list[] = ['type' => $type, 'message' => $message];
        $this->set(self::FLASH, $list);
    }

    /**
     * Hatalı formun girilen değerleri ve alan hataları, yönlendirmeden sonraki ilk sayfada gösterilmek üzere
     * saklanır. Böylece POST-Redirect-GET bozulmadan "girilen geçerli değerler korunur" şartı karşılanır.
     *
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    public function flashForm(string $key, array $old, array $errors): void
    {
        $this->set(self::FORM, ['key' => $key, 'old' => $old, 'errors' => $errors]);
    }

    /** @return array{key: string, old: array<string, string>, errors: array<string, string>}|null */
    public function takeForm(): ?array
    {
        $form = $this->get(self::FORM);
        $this->remove(self::FORM);
        if (!is_array($form) || !is_string($form['key'] ?? null)) {
            return null;
        }
        $strings = static function (mixed $list): array {
            $result = [];
            foreach (is_array($list) ? $list : [] as $name => $value) {
                if (is_string($name) && is_string($value)) {
                    $result[$name] = $value;
                }
            }

            return $result;
        };

        return ['key' => $form['key'], 'old' => $strings($form['old'] ?? null), 'errors' => $strings($form['errors'] ?? null)];
    }

    /** @return list<array{type: string, message: string}> */
    public function takeFlashes(): array
    {
        $list = $this->get(self::FLASH, []);
        $this->remove(self::FLASH);
        $result = [];
        foreach (is_array($list) ? $list : [] as $item) {
            if (is_array($item) && is_string($item['type'] ?? null) && is_string($item['message'] ?? null)) {
                $result[] = ['type' => $item['type'], 'message' => $item['message']];
            }
        }

        return $result;
    }
}
