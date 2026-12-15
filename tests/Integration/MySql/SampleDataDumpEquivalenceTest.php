<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use App\Core\Container;
use App\Model\CalendarStatus;
use App\Model\ComplaintStatus;
use App\Model\ModerationStatus;
use App\Model\PaymentStatus;
use App\Model\PriceRuleType;
use App\Model\PricingRuleType;
use App\Model\PropertyStatus;
use App\Model\ReservationStatus;
use App\Model\Role;
use App\Model\UnitStatus;
use App\Model\UserStatus;
use App\Seed\DemoSeeder;
use App\Support\FrozenClock;
use App\Support\Settings;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;
use Tests\Support\TestSettings;

/**
 * SRS NFR-21 uygunluk ölçütü (4): database/ornek-veri.sql içe aktarımı, composer migrate:fresh (DemoSeeder +
 * SyntheticDataSeeder, tam hacim) ile aynı veriyi verir. Tam hacimli tohumlama yaklaşık 3,5 dakika sürdüğü
 * için test yalnızca EVOTEL_TEST_SLOW=1 ile çalışır (composer test:mysql:yavas).
 */
#[Group('mysql')]
#[Group('VT-04')]
#[Group('NFR-21')]
#[Group('yavas')]
final class SampleDataDumpEquivalenceTest extends AppTestCase
{
    /** Tam hacim ayarları (config/app.php); veritabanı ve klasörler test ortamından gelir. */
    protected function settings(): Settings
    {
        $base = TestSettings::create($this->dir);
        $config = require dirname(__DIR__, 3) . '/config/app.php';
        $int = static fn (string $key, int $default): int => is_array($config) && isset($config[$key]) && is_int($config[$key]) ? $config[$key] : $default;
        $memory = is_array($config) && isset($config['seed_memory_limit']) && is_string($config['seed_memory_limit']) ? $config['seed_memory_limit'] : '1G';

        return new Settings(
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
            demoExtraProperties: $int('demo_ek_ilan', 0),
            demoExtraCustomers: $int('demo_ek_musteri', 0),
            demoExtraOwners: $int('demo_ek_ilan_sahibi', 0),
            demoHistoryDays: $int('demo_gecmis_gun', 300),
            demoFutureDays: $int('demo_gelecek_gun', 180),
            seedMemoryLimit: $memory,
        );
    }

    public function testDumpImportGivesTheSameDataAsMigrateFresh(): void
    {
        if (!$this->usesMySql()) {
            self::markTestSkipped('Yalnızca MySQL deposunda: composer test:mysql:yavas (EVOTEL_TEST_STORAGE=mysql).');
        }
        if (getenv('EVOTEL_TEST_SLOW') !== '1') {
            self::markTestSkipped('Tam hacimli tohumlama ~3,5 dk sürer; çalıştırmak için EVOTEL_TEST_SLOW=1 verin (composer test:mysql:yavas).');
        }
        ini_set('memory_limit', $this->c->settings->seedMemoryLimit);
        $file = dirname(__DIR__, 3) . '/database/ornek-veri.sql';
        $head = (string) file_get_contents($file, false, null, 0, 2000);
        self::assertSame(1, preg_match('/Tarihler dosyanın üretildiği güne göredir \((\d{4}-\d{2}-\d{2})\)/u', $head, $m), 'Başlıkta üretim tarihi var');
        $at = $m[1] . ' 12:00:00';

        // (b) migrate:fresh yolu: tam hacimli DemoSeeder, dosyanın üretildiği günün saatiyle.
        $fresh = new Container($this->settings(), new FrozenClock($at));
        $fresh->resetStorage();
        (new DemoSeeder($fresh))->run();
        $expected = $this->fingerprint($fresh);
        self::assertGreaterThan(20000, $expected['sayilar']['rezervasyon'], 'Tam hacim: onbinlerce rezervasyon');

        // (c) tabloları boşalt, dökümü içe aktar.
        $fresh->resetStorage();
        $imported = new Container($this->settings(), new FrozenClock($at));
        $this->importDump($imported, $file);
        $actual = $this->fingerprint($imported);

        // (d)
        self::assertSame($expected, $actual, 'ornek-veri.sql içe aktarımı migrate:fresh ile aynı veriyi vermeli');
        // NFR-21 (4): teslim edilen veride her rol ve her durum/tür değeri en az bir kayıtla bulunur.
        self::assertSame([], $this->missingValues($imported), 'NFR-21 (4): örnek veride temsil edilmeyen değer');
        fwrite(STDERR, "\nNFR-21 parmak izi sayıları: " . json_encode($actual['sayilar']) . "\n");
    }

    /** mysql istemcisi gibi: satır satır okur, ';' ile biten satırda ifadeyi çalıştırır; USE satırını atlar. */
    private function importDump(Container $c, string $file): void
    {
        $db = $c->mysqlDatabase();
        $handle = fopen($file, 'rb');
        self::assertNotFalse($handle);
        $buffer = '';
        while (($line = fgets($handle)) !== false) {
            if ($buffer === '' && (trim($line) === '' || str_starts_with($line, '--') || str_starts_with($line, 'USE '))) {
                continue;
            }
            $buffer .= $line;
            if (str_ends_with(rtrim($line), ';')) {
                $db->exec($buffer);
                $buffer = '';
            }
        }
        fclose($handle);
        self::assertSame('', trim($buffer), 'Dökümün sonunda yarım ifade kalmadı');
    }

    /**
     * Saate göreli zaman damgaları (created_at vb.) dışarıda bırakılır.
     *
     * @return array<string, mixed>
     */
    private function fingerprint(Container $c): array
    {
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
            'tarihler' => array_map(
                static fn ($r): string => $r->unitId . '|' . $r->checkIn->format('Y-m-d') . '|' . $r->checkOut->format('Y-m-d') . '|' . $r->status->value . '|' . $r->totalPrice,
                $reservations,
            ),
            'kullanicilar' => array_map(static fn ($u): string => $u->email . '|' . $u->status->value, $c->users()->all()),
            'kaldirilan_ilan' => $removed,
        ];
    }

    /**
     * NFR-21 (4): her rol ve şemadaki her durum/tür değeri en az bir kayıtla temsil edilmeli.
     * İstisna: ödeme durumu "beklemede". Simüle ödeme eşzamanlı sonuçlanır ve uygulama bu durumu hiç
     * yazmaz; ENUM değeri gerçek ödeme sağlayıcısı için ayrılmıştır. Örnek veride üretmek, uygulamanın
     * asla oluşturmadığı bir kayıt uydurmak olurdu (SRS NFR-21 kartı).
     *
     * @return list<string>
     */
    private function missingValues(Container $c): array
    {
        $calendar = [];
        $from = new \DateTimeImmutable('2020-01-01');
        $to = new \DateTimeImmutable('2032-01-01');
        foreach ($c->units()->all() as $unit) {
            foreach ($c->calendar()->findForUnit((int) $unit->id, $from, $to) as $entry) {
                $calendar[] = $entry->status->value;
            }
        }
        $priceRules = [];
        $pricingRules = [];
        foreach ($c->properties()->all() as $property) {
            foreach ($c->priceRules()->findByProperty((int) $property->id) as $rule) {
                $priceRules[] = $rule->type->value;
            }
            foreach ($c->pricingRules()->findByProperty((int) $property->id) as $rule) {
                $pricingRules[] = $rule->type->value;
            }
        }
        $users = $c->users()->all();
        $payments = array_filter(PaymentStatus::cases(), static fn (PaymentStatus $s): bool => $s !== PaymentStatus::Beklemede);
        $groups = [
            'kullanıcı rolü' => [Role::cases(), array_map(static fn ($u): string => $u->role->value, $users)],
            'kullanıcı durumu' => [UserStatus::cases(), array_map(static fn ($u): string => $u->status->value, $users)],
            'rezervasyon durumu' => [
                ReservationStatus::cases(),
                array_map(static fn ($r): string => $r->status->value, $c->reservations()->all()),
            ],
            'ilan durumu' => [PropertyStatus::cases(), array_map(static fn ($p): string => $p->status->value, $c->properties()->all())],
            'birim durumu' => [UnitStatus::cases(), array_map(static fn ($u): string => $u->status->value, $c->units()->all())],
            'ödeme durumu' => [$payments, array_map(static fn ($p): string => $p->status->value, $c->payments()->all())],
            'yorum denetim durumu' => [
                ModerationStatus::cases(),
                array_map(static fn ($r): string => $r->moderationStatus->value, $c->reviews()->all()),
            ],
            'şikâyet durumu' => [ComplaintStatus::cases(), array_map(static fn ($x): string => $x->status->value, $c->complaints()->all())],
            'takvim durumu' => [CalendarStatus::cases(), $calendar],
            'fiyat kuralı türü' => [PriceRuleType::cases(), $priceRules],
            'ek fiyat kuralı türü' => [PricingRuleType::cases(), $pricingRules],
        ];
        $missing = [];
        foreach ($groups as $label => [$cases, $values]) {
            $present = array_flip($values);
            foreach ($cases as $case) {
                if (!isset($present[$case->value])) {
                    $missing[] = $label . ': ' . $case->value;
                }
            }
        }

        return $missing;
    }
}
