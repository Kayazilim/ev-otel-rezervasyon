<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Role;
use App\Model\UserStatus;
use App\Repository\UserRepositoryInterface;
use App\Support\ClockInterface;
use App\Support\LogAlertState;
use App\Support\Logger;

/**
 * Günlük olay uyarısı (NFR-10, OWASP A09): son N dakikadaki HATA kaydı sayısı eşiği aşarsa
 * etkin yöneticilere tek bildirim yazılır; aynı pencere içinde yeniden bildirim üretilmez.
 * Bildirim metni yalnızca sayıları içerir (parola, jeton, kişisel veri yok).
 */
final class LogAlertService
{
    public function __construct(
        private readonly Logger $logger,
        private readonly UserRepositoryInterface $users,
        private readonly NotificationService $notifications,
        private readonly ClockInterface $clock,
        private readonly LogAlertState $state,
        private readonly int $windowMinutes,
        private readonly int $threshold,
    ) {
    }

    /** @return int bildirim gönderilen yönetici sayısı (0: uyarı yok) */
    public function check(): int
    {
        return $this->state->exclusive(fn (): int => $this->checkLocked());
    }

    private function checkLocked(): int
    {
        $now = $this->clock->now();
        $since = $now->modify(sprintf('-%d minutes', $this->windowMinutes));

        $last = $this->state->lastAlertAt();
        if ($last !== null && $last > $since) {
            return 0; // bu pencere için zaten bildirildi
        }
        $count = $this->logger->countErrorsSince($since);
        if ($count <= $this->threshold) {
            return 0;
        }

        $message = sprintf(
            'Son %d dakikada %d hata kaydı oluştu (eşik %d). Sunucu günlüğünü inceleyin.',
            $this->windowMinutes,
            $count,
            $this->threshold
        );
        $sent = 0;
        foreach ($this->users->all() as $user) {
            if ($user->role === Role::Yonetici && $user->status === UserStatus::Aktif && $user->id !== null) {
                $this->notifications->notify($user->id, 'gunluk_uyari', $message);
                $sent++;
            }
        }
        $this->state->markAlert($now);
        $this->logger->warning('gunluk_uyari_gonderildi', ['hata_sayisi' => $count, 'yonetici' => $sent]);

        return $sent;
    }
}
