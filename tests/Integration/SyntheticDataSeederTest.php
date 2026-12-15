<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Model\ModerationStatus;
use App\Model\PaymentStatus;
use App\Model\PropertyStatus;
use App\Model\ReservationStatus;
use App\Model\UserStatus;
use App\Seed\DemoSeeder;
use App\Service\State\ReservationState;
use App\Support\Settings;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;
use Tests\Support\TestSettings;

/**
 * Büyük hacimli sentetik örnek veri (SyntheticDataSeeder): el yapımı demo verisinin üstüne eklenir ve
 * aynı iş kurallarına uyar. Yalnızca MySQL deposunda üretilir (JSON deposu el yapımı demo verisiyle kalır);
 * bu yüzden üretim testleri composer test:mysql ile çalışır, JSON kipinde atlanır. Testte hacim küçük tutulur
 * (6 ilan, 30 müşteri, 3 ilan sahibi).
 */
#[Group('AC-29')]
final class SyntheticDataSeederTest extends AppTestCase
{
    protected function settings(): Settings
    {
        return TestSettings::create($this->dir, demoExtra: [6, 30, 3]);
    }

    /** @return array<string, int> */
    private function seed(): array
    {
        if (!$this->usesMySql()) {
            self::markTestSkipped('Sentetik veri yalnızca MySQL deposunda: composer test:mysql (EVOTEL_TEST_STORAGE=mysql).');
        }

        return (new DemoSeeder($this->c))->run();
    }

    #[Group('mysql')]
    #[Group('VT-04')]
    #[Group('T-11')]
    #[Group('FR-24')]
    #[Group('NFR-21')]
    public function testSyntheticDataIsAddedOnTopOfTheDemoDataAndStaysConsistent(): void
    {
        $summary = $this->seed();

        self::assertSame(15 + 30 + 3, $summary['kullanıcı'], 'el yapımı 15 kullanıcı + sentetik müşteri ve ilan sahipleri');
        self::assertSame(8 + 6, $summary['ilan']);
        self::assertGreaterThan(54 + 100, $summary['rezervasyon'], 'el yapımı 54 rezervasyonun üstüne yüzlerce sentetik rezervasyon');
        self::assertSame(count($this->c->reservations()->all()), $summary['rezervasyon']);
        self::assertSame([], $this->c->consistencyAuditService()->violations(), 'T-11: aynı birimde kesişen engelleyen rezervasyon yok');

        foreach ($this->c->reviews()->all() as $review) {
            $reservation = $this->c->reservations()->findById($review->reservationId);
            self::assertNotNull($reservation);
            self::assertSame(ReservationStatus::Tamamlandi, $reservation->status, 'FR-24: yorum yalnızca tamamlanmış konaklamadan');
            self::assertSame($review->customerId, $reservation->customerId, 'Yorumu konaklayan müşteri yazar');
            self::assertGreaterThanOrEqual(1, $review->rating);
            self::assertLessThanOrEqual(5, $review->rating);
        }
    }

    #[Group('mysql')]
    #[Group('VT-04')]
    #[Group('BR-16')]
    #[Group('BR-17')]
    #[Group('NFR-21')]
    public function testAmountsStatusesAndTimestampsFollowTheBusinessRules(): void
    {
        $this->seed();
        $now = $this->clock->now();
        $seen = [];
        $withNights = [];
        foreach ($this->c->reservations()->allNights() as $night) {
            $withNights[$night->reservationId] = true;
        }

        foreach ($this->c->reservations()->all() as $reservation) {
            $seen[$reservation->status->value] = true;
            $id = (int) $reservation->id;
            $charges = array_sum(array_map(static fn ($ch): int => $ch->amount, $this->c->reservations()->chargesOf($id)));
            self::assertSame($reservation->totalPrice, $charges, $reservation->number . ': toplam = kalemlerin toplamı (BR-16)');
            self::assertLessThanOrEqual($now, $reservation->createdAt, $reservation->number . ': gelecekte oluşturulmuş kayıt yok');
            self::assertLessThanOrEqual($now, $reservation->updatedAt, $reservation->number);
            self::assertLessThanOrEqual(30, $reservation->nights(), 'BR-14: en çok 30 gece');
            self::assertMatchesRegularExpression('/^RZ-\d{8}-[A-Z2-9]{6}$/', $reservation->number);

            $paid = $this->c->paymentService()->paidAmount($id);
            $refunded = $this->c->paymentService()->refundedAmount($id);
            self::assertLessThanOrEqual($paid, $refunded, 'İade ödenen tutarı aşamaz');
            self::assertSame($reservation->refundAmount, $refunded, $reservation->number . ': iade tutarı ödeme kaydıyla aynı');
            if ($reservation->status === ReservationStatus::Reddedildi) {
                self::assertSame($paid, $refunded, 'Ret: tam iade (BR-28)');
            }
            if ($reservation->status === ReservationStatus::IptalEdildi) {
                self::assertNotNull($reservation->cancelledAt);
                self::assertLessThan($reservation->checkIn, $reservation->cancelledAt, 'Giriş günü ve sonrasında iptal yok (BR-17)');
            }
            if ($reservation->status === ReservationStatus::Beklemede) {
                self::assertGreaterThan($now, $reservation->expiresAt, 'Bekleyen talebin süresi henüz dolmamış');
            }
            if ($reservation->status === ReservationStatus::SuresiDoldu) {
                self::assertLessThan($now, $reservation->expiresAt);
            }
            if ($reservation->status === ReservationStatus::Tamamlandi) {
                self::assertLessThanOrEqual($this->clock->today(), $reservation->checkOut, 'Tamamlanan konaklama geçmişte');
            }
            self::assertSame(ReservationState::of($reservation->status)->holdsNights(), isset($withNights[$id]), $reservation->number . ': gece kaydı durumla uyumlu');
        }
        foreach (ReservationStatus::cases() as $status) {
            self::assertArrayHasKey($status->value, $seen, 'Her durumdan örnek var: ' . $status->value);
        }
    }

    /**
     * Rol ve senaryo kapsamı: her rol, kısıtlı hesap, yöneticinin denetim izleri, başarısız ödeme (yeniden deneme)
     * ve yöneticinin kaldırdığı ilan (gelecek rezervasyonlar %100 iadeyle iptal) örnek veride görünür.
     */
    #[Group('mysql')]
    #[Group('VT-04')]
    #[Group('FR-39')]
    #[Group('FR-41')]
    #[Group('NFR-21')]
    public function testRolesAndAdminAndPaymentScenariosAreRepresented(): void
    {
        $this->seed();
        $today = $this->clock->today();

        $roles = array_count_values(array_map(static fn ($u): string => $u->role->value, $this->c->users()->all()));
        foreach (['musteri', 'ilan_sahibi', 'yonetici'] as $role) {
            self::assertGreaterThan(0, $roles[$role] ?? 0, 'Rol örneği: ' . $role);
        }
        $restricted = array_filter($this->c->users()->all(), static fn ($u): bool => $u->status === UserStatus::Kisitli);
        self::assertNotSame([], $restricted, 'FR-41: kısıtlanmış hesap örneği');

        $actions = [];
        foreach ($this->c->auditLogs()->all() as $log) {
            $actions[$log->action][] = $log;
        }
        foreach (['durum_gecisi', 'hesap_durumu', 'yorum_denetimi', 'sikayet_guncellendi', 'ilan_kaldirildi'] as $action) {
            self::assertArrayHasKey($action, $actions, 'Denetim kaydında yöneticinin/sistemin işlemi: ' . $action);
        }
        self::assertCount(count($restricted), $actions['hesap_durumu'], 'Her kısıtlamanın denetim kaydı var');
        $adminId = $this->c->users()->findByEmail('yonetici@evotel.test')?->id;
        foreach (['hesap_durumu', 'yorum_denetimi', 'sikayet_guncellendi', 'ilan_kaldirildi'] as $action) {
            foreach ($actions[$action] as $log) {
                self::assertSame($adminId, $log->actorId, $action . ': işlemi yönetici yapar');
                self::assertLessThanOrEqual($this->clock->now(), $log->createdAt);
            }
        }
        // Kısıtlı hesap giriş yapamaz: kısıtlamadan sonra müşterinin kendi işlemi (rezervasyon, yorum, şikâyet) olamaz.
        foreach ($actions['hesap_durumu'] as $log) {
            foreach ($this->c->reservations()->findByCustomer($log->entityId) as $reservation) {
                self::assertLessThanOrEqual($log->createdAt, $reservation->createdAt, $reservation->number . ': kısıtlamadan sonra rezervasyon yok');
            }
            foreach ($this->c->reviews()->all() as $review) {
                if ($review->customerId === $log->entityId) {
                    self::assertLessThanOrEqual($log->createdAt, $review->createdAt, 'Kısıtlamadan sonra yorum yok');
                }
            }
            foreach ($this->c->complaints()->all() as $complaint) {
                if ($complaint->senderId === $log->entityId) {
                    self::assertLessThanOrEqual($log->createdAt, $complaint->createdAt, 'Kısıtlamadan sonra şikâyet yok');
                }
            }
        }

        $failed = array_filter($this->c->payments()->all(), static fn ($p): bool => $p->status === PaymentStatus::Basarisiz);
        self::assertNotSame([], $failed, 'Başarısız ödeme denemesi örneği');
        $retried = false;
        foreach ($failed as $payment) {
            self::assertSame(0, $payment->refundAmount, 'Başarısız ödemeden iade olmaz');
            foreach ($this->c->payments()->findByReservation($payment->reservationId) as $other) {
                if ($other->isCaptured()) {
                    $retried = true;
                    self::assertLessThan($other->createdAt, $payment->createdAt, 'Başarısız deneme başarılı ödemeden önce');
                }
            }
        }
        self::assertTrue($retried, 'İlk denemesi başarısız, ikincisi başarılı rezervasyon (yeniden deneme)');

        $removed = array_values(array_filter($this->c->properties()->all(), static fn ($p): bool => $p->status === PropertyStatus::Kaldirildi));
        self::assertCount(1, $removed, 'Yöneticinin kaldırdığı bir ilan');
        $unitIds = array_map(static fn ($u): int => (int) $u->id, $this->c->units()->findByProperty((int) $removed[0]->id));
        $cancelledByAdmin = 0;
        foreach ($this->c->reservations()->findByUnits($unitIds) as $reservation) {
            if ($reservation->checkIn >= $today) {
                self::assertNotContains($reservation->status, [ReservationStatus::Beklemede, ReservationStatus::Onaylandi], 'FR-39: kaldırılan ilanın gelecek rezervasyonu kalmaz');
            }
            if (str_starts_with((string) $reservation->cancelReason, 'Yönetici:')) {
                $cancelledByAdmin++;
                self::assertLessThan($reservation->checkIn, $reservation->cancelledAt, 'Giriş günü iptal yok (BR-17)');
                self::assertSame($this->c->paymentService()->paidAmount((int) $reservation->id), $reservation->refundAmount, 'Yönetici iptalinde %100 iade');
            }
        }
        self::assertGreaterThan(0, $cancelledByAdmin);
        self::assertSame([], $this->c->consistencyAuditService()->violations());
    }

    #[Group('mysql')]
    #[Group('VT-04')]
    #[Group('FR-09')]
    public function testOwnersCustomersAndListingsAreVariedButShipNoPictures(): void
    {
        $this->seed();

        $emails = array_map(static fn ($u): string => $u->email, $this->c->users()->all());
        self::assertSame(count($emails), count(array_unique($emails)), 'E-postalar benzersiz');
        foreach ($emails as $email) {
            self::assertStringEndsWith('@evotel.test', $email, 'Demo hesapları yalnızca @evotel.test');
        }
        $cities = array_unique(array_map(static fn ($p): string => $p->city, $this->c->properties()->all()));
        self::assertGreaterThan(5, count($cities), 'Farklı şehirlerde ilanlar');
        self::assertNotSame([], array_filter($this->c->properties()->all(), static fn ($p): bool => $p->status === PropertyStatus::Aktif));
        foreach ($this->c->properties()->all() as $property) {
            self::assertSame([], $this->c->photos()->findByProperty((int) $property->id), 'Ders kuralı: fotoğraf üretilmez');
        }
        $published = array_filter($this->c->reviews()->all(), static fn ($r): bool => $r->moderationStatus === ModerationStatus::Yayinda);
        self::assertNotSame([], $published);
    }

    /** Web isteğiyle tetiklenen otomatik yükleme yalnızca el yapımı veriyi yükler: büyük hacim bir isteğe sığmaz. */
    public function testWebAutoLoadSeedsOnlyTheHandMadeDemoData(): void
    {
        $page = (new \App\Core\Kernel($this->c))->handle(new \App\Core\Request('GET', '/'));

        self::assertSame(200, $page->status);
        self::assertCount(8, $this->c->properties()->all(), 'Otomatik yükleme: yalnızca 8 el yapımı ilan');
        self::assertCount(54, $this->c->reservations()->all());
        $_SESSION = [];
    }

    public function testSyntheticVolumeIsMySqlOnlyAndJsonStaysAsItWas(): void
    {
        $config = ['demo_ek_ilan' => 60, 'demo_ek_musteri' => 180, 'demo_ek_ilan_sahibi' => 20];

        self::assertSame([60, 180, 20], Settings::fromArray($config + ['storage' => 'mysql'])->demoExtraVolume());
        self::assertSame([0, 0, 0], Settings::fromArray($config + ['storage' => 'json'])->demoExtraVolume(), 'JSON deposuna sentetik veri eklenmez');
        self::assertSame([0, 0, 0], Settings::fromArray(['storage' => 'mysql'])->demoExtraVolume(), 'Varsayılan: sentetik veri yok');
        self::assertStringContainsString('yalnızca MySQL', DemoSeeder::volumeNote(Settings::fromArray($config + ['storage' => 'json'])));
        self::assertStringContainsString('60 ilan', DemoSeeder::volumeNote(Settings::fromArray($config + ['storage' => 'mysql'])));
    }

    /** JSON deposunda composer seed yalnızca el yapımı demo verisini yükler (8 ilan, 54 rezervasyon). */
    public function testJsonSeedLoadsOnlyTheHandMadeDemoData(): void
    {
        if ($this->usesMySql()) {
            self::markTestSkipped('JSON deposuna özgü.');
        }
        $summary = (new DemoSeeder($this->c))->run();

        self::assertSame(8, $summary['ilan']);
        self::assertSame(54, $summary['rezervasyon']);
        self::assertSame(15, $summary['kullanıcı']);
    }

    /**
     * Uzun geçmiş: ilanlar yavaş yavaş yayına girer, müşteriler zamanla kaydolur, yoğunluk mevsime göre değişir.
     * Küçük hacim (6 ilan) ama ~3 yıllık aralık; her şey iş kurallarına ve ConsistencyAuditService'e uymalı.
     */
    #[Group('mysql')]
    #[Group('VT-04')]
    #[Group('T-11')]
    #[Group('NFR-21')]
    public function testThreeYearHistoryIsRealisticAndConsistent(): void
    {
        if (!$this->usesMySql()) {
            self::markTestSkipped('Sentetik veri yalnızca MySQL deposunda: composer test:mysql (EVOTEL_TEST_STORAGE=mysql).');
        }
        $base = $this->settings();
        $long = new Settings(
            dataDir: $base->dataDir,
            uploadDir: $base->uploadDir,
            mailDir: $base->mailDir,
            viewsDir: $base->viewsDir,
            storage: $base->storage,
            dbHost: $base->dbHost,
            dbPort: $base->dbPort,
            dbName: $base->dbName,
            dbUser: $base->dbUser,
            dbPassword: $base->dbPassword,
            backupDir: $base->backupDir,
            migrationsDir: $base->migrationsDir,
            demoExtraProperties: 6,
            demoExtraCustomers: 30,
            demoExtraOwners: 3,
            demoHistoryDays: 1095,
            demoFutureDays: 180,
        );
        $c = new \App\Core\Container($long, $this->clock);
        $c->resetStorage();
        (new DemoSeeder($c))->run();
        $today = $this->clock->today();

        $customers = [];
        foreach ($c->users()->all() as $user) {
            $customers[(int) $user->id] = $user;
        }
        $units = [];
        foreach ($c->units()->all() as $unit) {
            $units[(int) $unit->id] = $unit;
        }
        $properties = [];
        foreach ($c->properties()->all() as $property) {
            $properties[(int) $property->id] = $property;
        }
        $earliest = $today;
        $summer = 0;
        $winter = 0;
        $firstStay = [];
        foreach ($c->reservations()->all() as $reservation) {
            $earliest = min($earliest, $reservation->checkIn);
            self::assertLessThan(
                $reservation->createdAt->format('Y-m-d'),
                $customers[$reservation->customerId]->createdAt->format('Y-m-d'),
                $reservation->number . ': müşteri kayıt gününden önce rezervasyon yok',
            );
            $propertyId = $units[$reservation->unitId]->propertyId;
            $firstStay[$propertyId] = min($firstStay[$propertyId] ?? $reservation->checkIn, $reservation->checkIn);
            if (in_array($properties[$propertyId]->city, ['Antalya', 'Muğla', 'İzmir'], true) && $reservation->checkIn < $today) {
                $month = (int) $reservation->checkIn->format('n');
                $summer += in_array($month, [6, 7, 8, 9], true) ? $reservation->nights() : 0;
                $winter += in_array($month, [12, 1, 2, 3], true) ? $reservation->nights() : 0;
            }
        }
        self::assertGreaterThan(900, \App\Support\Dates::daysBetween($earliest, $today), 'Yaklaşık 3 yıllık geçmiş');
        self::assertGreaterThan($winter, $summer, 'Sahil ilanlarında yaz geceleri kıştan yoğun (mevsimsellik)');
        $starts = array_values(array_map(static fn (\DateTimeImmutable $d): string => $d->format('Y-m'), $firstStay));
        self::assertGreaterThan(1, count(array_unique($starts)), 'İlanlar aynı anda değil, zamanla yayına girer');
        self::assertSame([], $c->consistencyAuditService()->violations(), 'T-11: 3 yıllık veride kesişme yok');
    }

    #[Group('mysql')]
    #[Group('VT-04')]
    #[Group('NFR-21')]
    public function testTheSameSeedProducesTheSameListingsAndStays(): void
    {
        $fingerprint = function (): string {
            $this->seed();
            $parts = [];
            foreach ($this->c->properties()->all() as $p) {
                $parts[] = $p->name . '|' . $p->city;
            }
            foreach ($this->c->reservations()->all() as $r) {
                $parts[] = $r->unitId . '|' . $r->checkIn->format('Y-m-d') . '|' . $r->status->value . '|' . $r->totalPrice;
            }

            return hash('sha256', implode("\n", $parts));
        };

        self::assertSame($fingerprint(), $fingerprint(), 'Sabit tohum: aynı gün aynı veri');
    }

    /**
     * H-11: aynı gün içinde kurulum saati değişince veri (kayıt sayıları, durumlar, tarihler, tutarlar) değişmemeli.
     * Saate bağlı koşullar içinde rastgele sayı çekilirse Mt19937 akışı kayar ve sonraki tüm veri farklılaşır.
     * Zaman damgaları (createdAt vb.) saate göreli olduğundan parmak izine girmez.
     */
    #[Group('mysql')]
    #[Group('VT-04')]
    #[Group('NFR-21')]
    public function testSeedResultDoesNotDependOnTheTimeOfDay(): void
    {
        if (!$this->usesMySql()) {
            self::markTestSkipped('Sentetik veri yalnızca MySQL deposunda: composer test:mysql (EVOTEL_TEST_STORAGE=mysql).');
        }
        $fingerprint = function (string $at): array {
            $c = new \App\Core\Container($this->settings(), new \App\Support\FrozenClock($at));
            $c->resetStorage();
            (new DemoSeeder($c))->run();

            $reservations = $c->reservations()->all();
            $payments = $c->payments()->all();
            $removed = array_values(array_map(
                static fn ($p): string => $p->name,
                array_filter($c->properties()->all(), static fn ($p): bool => $p->status === PropertyStatus::Kaldirildi),
            ));

            return [
                'sayilar' => [
                    'kullanici' => count($c->users()->all()),
                    'ilan' => count($c->properties()->all()),
                    'birim' => count($c->units()->all()),
                    'rezervasyon' => count($reservations),
                    'gece' => count($c->reservations()->allNights()),
                    'odeme' => count($payments),
                    'yorum' => count($c->reviews()->all()),
                    'sikayet' => count($c->complaints()->all()),
                    'denetim' => count($c->auditLogs()->all()),
                ],
                'rezervasyon_durum' => array_count_values(array_map(static fn ($r): string => $r->status->value, $reservations)),
                'odeme_durum' => array_count_values(array_map(static fn ($p): string => $p->status->value, $payments)),
                'toplam_tutar' => array_sum(array_map(static fn ($r): int => $r->totalPrice, $reservations)),
                'tarihler' => array_map(static fn ($r): string => $r->unitId . '|' . $r->checkIn->format('Y-m-d') . '|' . $r->checkOut->format('Y-m-d'), $reservations),
                'kullanicilar' => array_map(static fn ($u): string => $u->email . '|' . $u->status->value, $c->users()->all()),
                'kaldirilan_ilan' => $removed,
            ];
        };

        $reference = $fingerprint('2026-12-15 00:30:00');
        foreach (['2026-12-15 04:28:00', '2026-12-15 12:04:00', '2026-12-15 23:50:00'] as $at) {
            self::assertSame($reference, $fingerprint($at), 'Aynı gün ' . $at . ' kurulumu 00:30 kurulumuyla aynı veriyi üretmeli');
        }
    }
}
