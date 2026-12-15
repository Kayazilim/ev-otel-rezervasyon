<?php

declare(strict_types=1);

namespace App\Seed;

use App\Core\Container;
use App\Model\AuditLog;
use App\Model\BookableUnit;
use App\Model\BookingMode;
use App\Model\CalcMethod;
use App\Model\CalendarEntry;
use App\Model\CalendarStatus;
use App\Model\CancellationPolicy;
use App\Model\Complaint;
use App\Model\ComplaintStatus;
use App\Model\Favorite;
use App\Model\ModerationStatus;
use App\Model\Notification;
use App\Model\Payment;
use App\Model\PaymentStatus;
use App\Model\PriceRule;
use App\Model\PriceRuleType;
use App\Model\PricingRule;
use App\Model\PricingRuleType;
use App\Model\Property;
use App\Model\PropertyStatus;
use App\Model\PropertyType;
use App\Model\Reservation;
use App\Model\ReservationStatus;
use App\Model\Review;
use App\Model\Role;
use App\Model\RoomType;
use App\Model\UnitStatus;
use App\Model\User;
use App\Model\UserStatus;
use App\Model\ValueType;
use App\Support\DateRange;
use App\Support\Dates;
use DateTimeImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Büyük hacimli sentetik örnek veri: el yapımı demo verisinin (DemoSeeder) üstüne eklenir.
 *
 * Sabit tohumlu (Mt19937) üretici kullanılır; aynı gün aynı ayarla çalıştırıldığında aynı ilanlar, kişiler,
 * tarihler ve puanlar oluşur. Miktar config/app.php'deki demo_ek_ilan, demo_ek_musteri ve demo_ek_ilan_sahibi
 * değerlerinden, zaman aralığı demo_gecmis_gun / demo_gelecek_gun değerlerinden gelir (testlerde miktar 0).
 * Gerçekçilik: ilanlar geçmiş boyunca yavaş yavaş yayına girer (ilanın ilk rezervasyonu yayına girişinden
 * önce olmaz), müşteriler zamanla kaydolur (rezervasyonu kayıt tarihinden önce olmaz), yoğunluk bölgenin
 * mevsimine göre değişir (sahilde yaz, dağda kış, tarihi şehirde ilkbahar/sonbahar). Kurallar el yapımı veriyle aynıdır:
 *  - Her birimin rezervasyonları zaman çizelgesinde art arda dizilir; aynı birimde geceler hiç kesişmez (T-11).
 *  - Tutarlar PricingService ile hesaplanır; fiyat kalemleri ve toplam BR-23–26'ya uyar.
 *  - İptal iadesi RefundService ile iptal tarihine göre hesaplanır (BR-17, BR-29); ret ve süre dolumunda tam iade.
 *  - Engellemeyen durumdaki (tamamlandı, iptal, ret, süresi doldu) rezervasyonun geceleri bırakılır.
 *  - Yorum yalnızca tamamlanmış konaklamaya ve konaklayan müşteriden gelir (FR-24).
 *  - Fotoğraf üretilmez (ders kuralı: resim, ikon veya çizim dosyası hazırlanmaz).
 */
final class SyntheticDataSeeder
{
    /** Tohum değişirse üretilen veri de değişir; belgelerdeki sayılar bu tohumla alınmıştır. */
    public const SEED = 20261215;

    /** Senaryo adımında rezervasyonların bir seferde okunduğu birim sayısı (bellek içindir, veriyi etkilemez). */
    private const UNIT_CHUNK = 20;

    private Randomizer $rnd;
    private DateTimeImmutable $today;
    private DateTimeImmutable $now;

    /** @var list<User> */
    private array $owners = [];

    /** @var list<User> */
    private array $customers = [];

    /** @var array<string, true> */
    private array $usedEmails = [];

    /** @var array<int, Property> ilan id => ilan */
    private array $properties = [];

    /** @var list<BookableUnit> */
    private array $units = [];

    /** @var array<int, array<string, true>> birim id => gelecekte dolu geceler (takvim istisnası çakışmasın) */
    private array $busyNights = [];

    /** @var array<int, list<array{int, DateTimeImmutable}>> müşteri id => konakladığı [ilan id, çıkış günü] */
    private array $stayedAt = [];

    /** @var array<int, DateTimeImmutable> ilan id => yayına giriş günü (ER'de sütun yok; yalnızca üretim sırasında kullanılır) */
    private array $launchDay = [];

    /** @var list<string> müşterilerin kayıt günleri (Y-m-d), artan sıralı; $customers ile aynı sırada */
    private array $customerDays = [];

    private int $historyDays = 300;
    private int $futureDays = 150;

    /** @var array<string, int> */
    private array $stats = [
        'kullanıcı' => 0,
        'ilan' => 0,
        'oda/birim' => 0,
        'rezervasyon' => 0,
        'yorum' => 0,
        'ödeme' => 0,
        'favori' => 0,
        'bildirim' => 0,
        'şikâyet' => 0,
        'takvim' => 0,
    ];

    private const FIRST_NAMES = [
        'Ahmet', 'Mustafa', 'Hasan', 'Hüseyin', 'İbrahim', 'Murat', 'Ömer', 'Yusuf', 'Fatih', 'Serkan',
        'Onur', 'Barış', 'Cem', 'Tolga', 'Volkan', 'Kaan', 'Uğur', 'Erkan', 'Sinan', 'Tarık',
        'Berk', 'Arda', 'Eren', 'Doruk', 'Kerim', 'Levent', 'Mert', 'Oğuz', 'Halil', 'Gökhan',
        'Fatma', 'Emine', 'Hatice', 'Zehra', 'Esra', 'Büşra', 'Derya', 'Ebru', 'Pınar', 'Seda',
        'Tuğba', 'Gamze', 'Özge', 'Ceren', 'İrem', 'Melis', 'Defne', 'Ece', 'Nazlı', 'Sevgi',
        'Aslı', 'Burcu', 'Dilek', 'Gülşen', 'Hande', 'Neslihan', 'Şule', 'Yasemin', 'Cansu', 'Ilgın',
    ];

    private const LAST_NAMES = [
        'Yılmaz', 'Kaya', 'Demir', 'Şahin', 'Çelik', 'Yıldız', 'Yıldırım', 'Öztürk', 'Aydın', 'Özdemir',
        'Arslan', 'Doğan', 'Kılıç', 'Aslan', 'Çetin', 'Kara', 'Koç', 'Kurt', 'Özkan', 'Şimşek',
        'Polat', 'Erdoğan', 'Güneş', 'Tekin', 'Aksoy', 'Bulut', 'Korkmaz', 'Keskin', 'Ünal', 'Karaca',
        'Uçar', 'Bozkurt', 'Taş', 'Avcı', 'Sarı', 'Güler', 'Eren', 'Turan', 'Acar', 'Önal',
    ];

    /**
     * Şehir => [semtler, bölge niteliği]. Nitelik sezon kuralını ve ilan metnini belirler.
     * @var array<string, array{list<string>, string}>
     */
    private const CITIES = [
        'İstanbul' => [['Kadıköy', 'Beyoğlu', 'Üsküdar', 'Şişli', 'Sarıyer', 'Moda'], 'sehir'],
        'Ankara' => [['Çankaya', 'Kızılay', 'Ulus', 'Bahçelievler'], 'sehir'],
        'İzmir' => [['Alsancak', 'Karşıyaka', 'Urla', 'Çeşme', 'Foça'], 'sahil'],
        'Antalya' => [['Lara', 'Konyaaltı', 'Kemer', 'Side', 'Alanya'], 'sahil'],
        'Muğla' => [['Bodrum', 'Fethiye', 'Marmaris', 'Datça', 'Göcek'], 'sahil'],
        'Aydın' => [['Kuşadası', 'Didim'], 'sahil'],
        'Balıkesir' => [['Ayvalık', 'Cunda', 'Akçay'], 'sahil'],
        'Çanakkale' => [['Bozcaada', 'Assos', 'Kordon'], 'sahil'],
        'Bursa' => [['Uludağ', 'Cumalıkızık', 'Nilüfer'], 'dag'],
        'Bolu' => [['Abant', 'Gölcük', 'Kartalkaya'], 'dag'],
        'Rize' => [['Ayder', 'Fırtına Vadisi', 'Çamlıhemşin'], 'dag'],
        'Artvin' => [['Şavşat', 'Macahel'], 'dag'],
        'Trabzon' => [['Ortahisar', 'Akçaabat', 'Sümela yolu'], 'dag'],
        'Erzurum' => [['Palandöken', 'Yakutiye'], 'dag'],
        'Nevşehir' => [['Göreme', 'Uçhisar', 'Avanos'], 'tarih'],
        'Mardin' => [['Artuklu', 'Midyat'], 'tarih'],
        'Gaziantep' => [['Şahinbey', 'Bey Mahallesi'], 'tarih'],
        'Eskişehir' => [['Odunpazarı', 'Tepebaşı'], 'tarih'],
        'Konya' => [['Meram', 'Selçuklu'], 'tarih'],
        'Sakarya' => [['Sapanca', 'Kartepe yolu'], 'dag'],
        'Mersin' => [['Kızkalesi', 'Erdemli', 'Silifke'], 'sahil'],
        'Hatay' => [['Antakya', 'Samandağ'], 'tarih'],
        'Şanlıurfa' => [['Balıklıgöl', 'Eyyübiye'], 'tarih'],
        'Kayseri' => [['Erciyes', 'Talas'], 'dag'],
        'Karabük' => [['Safranbolu', 'Yenice'], 'tarih'],
        'Tekirdağ' => [['Şarköy', 'Mürefte', 'Barbaros'], 'sahil'],
        'Sinop' => [['Merkez', 'Gerze', 'Akliman'], 'sahil'],
        'Denizli' => [['Pamukkale', 'Karahayıt'], 'tarih'],
        'Edirne' => [['Selimiye', 'Karaağaç'], 'tarih'],
        'Kastamonu' => [['İnebolu', 'Küre', 'Daday'], 'dag'],
    ];

    /**
     * Bölge => ay (1–12) => boşluk çarpanı (yüzde). Küçük sayı = o ay yoğun (ardışık rezervasyonlar arası boşluk kısa),
     * büyük sayı = sakin. Yalnızca tarihten hesaplanır (rastgele sayı tüketmez).
     * @var array<string, array<int, int>>
     */
    private const SEASONALITY = [
        'sahil' => [1 => 220, 2 => 220, 3 => 180, 4 => 140, 5 => 100, 6 => 60, 7 => 40, 8 => 40, 9 => 70, 10 => 140, 11 => 200, 12 => 220],
        'dag' => [1 => 50, 2 => 50, 3 => 80, 4 => 160, 5 => 180, 6 => 150, 7 => 120, 8 => 120, 9 => 140, 10 => 140, 11 => 150, 12 => 60],
        'sehir' => [1 => 130, 2 => 120, 3 => 100, 4 => 90, 5 => 90, 6 => 100, 7 => 130, 8 => 150, 9 => 90, 10 => 80, 11 => 90, 12 => 110],
        'tarih' => [1 => 170, 2 => 150, 3 => 100, 4 => 60, 5 => 60, 6 => 100, 7 => 150, 8 => 150, 9 => 70, 10 => 60, 11 => 110, 12 => 160],
    ];

    /** @var array<string, array{list<string>, list<string>}> nitelik => [otel adı ekleri, ev adı ekleri] */
    private const NAME_PARTS = [
        'sahil' => [['Sahil Otel', 'Marina Otel', 'Mavi Koy Otel', 'Deniz Yıldızı Otel', 'Lagün Butik Otel'], ['Deniz Evi', 'Bahçeli Yazlık', 'Havuzlu Villa', 'Sahil Dairesi', 'Zeytinlik Evi']],
        'dag' => [['Dağ Oteli', 'Yayla Otel', 'Kayak Lodge', 'Orman Otel', 'Göl Kenarı Otel'], ['Ahşap Bungalov', 'Yayla Evi', 'Dağ Kulübesi', 'Şömineli Kır Evi', 'Orman Evi']],
        'sehir' => [['Şehir Oteli', 'Business Otel', 'Butik Otel', 'Park Otel', 'Rezidans Otel'], ['Merkez Dairesi', 'Loft Daire', 'Stüdyo Daire', 'Aile Dairesi', 'Teraslı Daire']],
        'tarih' => [['Konak Otel', 'Taş Otel', 'Kervansaray Otel', 'Tarihi Han Otel', 'Avlu Otel'], ['Taş Ev', 'Kemerli Ev', 'Avlulu Konak', 'Mağara Ev', 'Tarihi Ev']],
    ];

    /** @var array<string, list<string>> */
    private const DESCRIPTIONS = [
        'sahil' => [
            'Denize birkaç dakika yürüme mesafesinde, gün batımı manzaralı ve sakin bir konum.',
            'Plaja yakın, bahçesinde şezlonglar ve açık büfe kahvaltısı olan ferah bir tesis.',
            'Koya bakan terası ve havuzuyla yaz tatili için ideal; çarşıya da yürüyerek ulaşılır.',
        ],
        'dag' => [
            'Ormanın içinde, temiz havası ve şömineli salonuyla dört mevsim huzurlu bir kaçış.',
            'Yürüyüş parkurlarına ve göle yakın; kışın kayak merkezine servis vardır.',
            'Yayla manzaralı, ahşap mimarili ve yöresel kahvaltısıyla ünlü bir konaklama.',
        ],
        'sehir' => [
            'Metroya ve iş merkezlerine yakın, hızlı internetli ve sessiz odalara sahip.',
            'Şehrin merkezinde; müzelere, kafelere ve toplu taşımaya yürüme mesafesinde.',
            'İş ve kısa şehir gezileri için uygun, 7/24 resepsiyonlu ve temiz bir tesis.',
        ],
        'tarih' => [
            'Restore edilmiş tarihi bir yapıda, eski şehrin sokaklarının tam ortasında.',
            'Avlusunda kahvaltı servis edilen, taş duvarlı ve otantik dokulu bir konak.',
            'Tarihi yapılara yürüme mesafesinde; yöresel mutfağı ve sıcak ev sahipliğiyle bilinir.',
        ],
    ];

    /** @var array<string, list<string>> */
    private const AMENITIES_BY_REGION = [
        'sahil' => ['Wi-Fi', 'Klima', 'Havuz', 'Deniz manzarası', 'Kahvaltı', 'Otopark'],
        'dag' => ['Wi-Fi', 'Şömine', 'Kahvaltı', 'Otopark', 'Spa', 'Evcil hayvan kabul'],
        'sehir' => ['Wi-Fi', 'Klima', 'Kahvaltı', 'Otopark', 'Spa'],
        'tarih' => ['Wi-Fi', 'Kahvaltı', 'Klima', 'Şömine', 'Otopark'],
    ];

    /** @var array<int, list<string>> puan => yorumun açılış cümleleri */
    private const REVIEW_OPENINGS = [
        5 => ['Her şey beklediğimizden de güzeldi.', 'Kesinlikle tekrar geleceğiz.', 'Tatilimizin en güzel kısmı burada kalmaktı.', 'Fotoğraflarda gördüğümüzden de iyiydi.', 'Kusursuz bir konaklamaydı.'],
        4 => ['Genel olarak çok memnun kaldık.', 'Güzel bir konaklamaydı.', 'Fiyatına göre gayet iyi.', 'Rahat ve keyifli birkaç gün geçirdik.'],
        3 => ['İdare eder bir konaklamaydı.', 'Bazı eksikler vardı ama genel olarak fena değil.', 'Beklentimizin biraz altında kaldı.'],
        2 => ['Maalesef pek memnun kalmadık.', 'Fotoğraflardaki gibi değildi.'],
        1 => ['Hiç memnun kalmadık.', 'Bu fiyata hiç uygun değildi.'],
    ];

    /** @var array<string, array{list<string>, list<string>}> nitelik => [olumlu ayrıntılar, olumsuz ayrıntılar] */
    private const REVIEW_DETAILS = [
        'sahil' => [['Denize yürüyerek gittik, manzara harikaydı.', 'Havuz temizdi, çocuklar çok eğlendi.', 'Kahvaltı zengin ve tazeydi.', 'Gün batımını terastan izlemek unutulmazdı.'], ['Plaj sandığımızdan uzaktı.', 'Klima gürültülü çalışıyordu.', 'Havuz akşamları erken kapanıyordu.']],
        'dag' => [['Şömine başında çok keyifli akşamlar geçirdik.', 'Hava tertemiz, manzara muhteşemdi.', 'Yöresel kahvaltı çok lezzetliydi.', 'Yürüyüş parkurlarına çok yakındı.'], ['Yol biraz bozuktu, araçla çıkmak zor oldu.', 'Sıcak su zaman zaman kesildi.', 'İnternet çok yavaştı.']],
        'sehir' => [['Metroya çok yakın, her yere kolayca ulaştık.', 'Oda sessizdi, iyi uyuduk.', 'Personel çok ilgili ve güler yüzlüydü.', 'İnternet hızlıydı, rahat çalıştım.'], ['Oda beklediğimizden küçüktü.', 'Sokak tarafı gece gürültülüydü.', 'Otopark yeri bulmak zordu.']],
        'tarih' => [['Tarihi dokusu çok etkileyiciydi.', 'Avluda kahvaltı yapmak harikaydı.', 'Ev sahibi gezilecek yerler için çok yardımcı oldu.', 'Her yere yürüyerek ulaşabildik.'], ['Merdivenler bavullarla yorucuydu.', 'Banyo biraz küçüktü.', 'Isıtma geç açıldı.']],
    ];

    public function __construct(private readonly Container $c)
    {
        $this->rnd = new Randomizer(new Mt19937(self::SEED));
        $this->now = $c->clock->now();
        $this->today = $c->clock->today();
    }

    /**
     * @param array<string, int> $amenityIds olanak adı => id (DemoSeeder'ın oluşturduğu olanaklar)
     * @return array<string, int> eklenen kayıt sayıları
     */
    public function run(array $amenityIds, string $passwordHash): array
    {
        [$propertyCount, $customerCount, $ownerCount] = $this->c->settings->demoExtraVolume();
        if ($propertyCount === 0 && $customerCount === 0) {
            return [];
        }
        $this->historyDays = $this->c->settings->demoHistoryDays;
        $this->futureDays = $this->c->settings->demoFutureDays;
        $this->seedUsers(max(1, $ownerCount), max(1, $customerCount), $passwordHash);
        for ($i = 0; $i < $propertyCount; $i++) {
            $this->seedProperty($i, $amenityIds);
        }
        foreach ($this->units as $unit) {
            $this->seedTimeline($unit);
        }
        $this->seedCalendar();
        $this->seedFavorites();
        $this->seedComplaints();
        $this->seedScenarioHistory();

        return $this->stats;
    }

    /**
     * Yönetici ve ödeme senaryolarının izleri. Rastgele sayı tüketmez: önceki adımların ürettiği veri aynen kalır.
     *  - Kısıtlanan hesap, yorum denetimi ve şikâyet güncellemesi denetim kaydına yöneticinin işlemi olarak yazılır
     *    (uygulamadaki UserService, ReviewService ve ComplaintService ile aynı eylem adları); şikâyet sahibine bildirim gider.
     *  - Başarısız ödeme: süresi dolan taleplerin bir kısmında ödeme denemesi başarısız olmuş, yeniden denenmemiştir;
     *    bazı onaylı/tamamlanmış rezervasyonlarda ilk deneme başarısız, ikincisi başarılıdır (yeniden deneme senaryosu).
     *  - Yönetici bir ilanı gerçek servisle (PropertyService::removeByAdmin) kaldırır: ilan "kaldırıldı" olur,
     *    gelecekteki rezervasyonları %100 iadeyle iptal edilir, müşterilere ve ilan sahibine bildirim gider (FR-39).
     */
    private function seedScenarioHistory(): void
    {
        $adminId = $this->c->users()->findByEmail('yonetici@evotel.test')->id
            ?? throw new \RuntimeException('Senaryo verisi için DemoSeeder yönetici hesabı (yonetici@evotel.test) bulunamadı.');

        // Bellek: 28 bin rezervasyonun tamamı aynı anda tutulmaz. Birimler parçalar halinde okunur; her parçadan yalnızca
        // sonraki adımların ihtiyaç duyduğu küçük özetler (gizli kimlik kümesi, müşteri son işlemi, ödeme adayları,
        // ilan bayrakları) alınır ve parça atılır. Sonuç, tümünü tek seferde okumakla aynıdır.
        $unitProperty = [];
        foreach ($this->units as $unit) {
            $unitProperty[(int) $unit->id] = $unit->propertyId;
        }
        $syntheticReservation = [];
        $lastActivity = [];
        $touch = static function (int $customerId, DateTimeImmutable $at) use (&$lastActivity): void {
            $lastActivity[$customerId] = max($lastActivity[$customerId] ?? $at, $at);
        };
        $paymentCandidates = [];
        $hasFuture = [];
        $arrivesToday = [];
        $todayKey = $this->today->format('Y-m-d');
        foreach (array_chunk(array_keys($unitProperty), self::UNIT_CHUNK) as $chunk) {
            foreach ($this->c->reservations()->findByUnits($chunk) as $reservation) {
                $id = (int) $reservation->id;
                $syntheticReservation[$id] = true;
                $touch($reservation->customerId, $reservation->createdAt);
                if ($reservation->cancelledAt !== null) {
                    $touch($reservation->customerId, $reservation->cancelledAt);
                }
                // Başarısız ödeme: süresi dolan taleplerin yarısında tek, başarısız deneme; her 20. onaylı/tamamlanmış
                // rezervasyonda başarılı ödemeden (+2 dk) önce başarısız bir deneme (+1 dk) vardır.
                $retried = in_array($reservation->status, [ReservationStatus::Onaylandi, ReservationStatus::Tamamlandi], true) && $id % 20 === 0;
                if (($reservation->status === ReservationStatus::SuresiDoldu && $id % 2 === 0) || $retried) {
                    $paymentCandidates[$id] = [$reservation->totalPrice, $reservation->createdAt];
                }
                $propertyId = $unitProperty[$reservation->unitId];
                $blocking = in_array($reservation->status, [ReservationStatus::Beklemede, ReservationStatus::Onaylandi], true);
                if ($blocking && $reservation->checkIn->format('Y-m-d') === $todayKey) {
                    $arrivesToday[$propertyId] = true;
                }
                if ($reservation->status === ReservationStatus::Onaylandi && $reservation->checkIn > $this->today) {
                    $hasFuture[$propertyId] = true;
                }
            }
        }
        // Parçalar birim sırasıyla okunur; ödeme kayıtları eskisi gibi rezervasyon kimliği sırasıyla yazılsın diye sıralanır.
        ksort($paymentCandidates);
        $syntheticReviews = array_values(array_filter($this->c->reviews()->all(), static fn (Review $r): bool => isset($syntheticReservation[$r->reservationId])));
        $complaints = array_values(array_filter($this->c->complaints()->all(), fn (Complaint $c): bool => isset($this->properties[(int) $c->propertyId])));

        // Kısıtlama, müşterinin son işleminden (rezervasyon, kendi iptali, yorum, şikâyet) sonra yapılır:
        // kısıtlı hesap giriş yapamadığı için (AuthService) kısıtlamadan sonra müşteri işlemi olamaz.
        foreach ($syntheticReviews as $review) {
            $touch($review->customerId, $review->createdAt);
        }
        foreach ($complaints as $complaint) {
            $touch($complaint->senderId, $complaint->createdAt);
        }
        $restrictReasons = ['Ödeme yapılmayan tekrarlı rezervasyon talepleri', 'İlan sahiplerine uygunsuz mesajlar', 'Sahte yorum girişimi'];
        $restricted = 0;
        foreach ($this->customers as $customer) {
            if ($customer->status !== UserStatus::Kisitli) {
                continue;
            }
            $last = $lastActivity[(int) $customer->id] ?? null;
            $at = $last !== null ? min($last->modify('+1 day'), $this->now) : min($customer->createdAt->modify('+30 days'), $this->now->modify('-1 day'));
            $reason = $restrictReasons[$restricted++ % count($restrictReasons)];
            $this->c->auditLogs()->add(new AuditLog(null, $adminId, 'user', (int) $customer->id, 'hesap_durumu', UserStatus::Aktif->value, UserStatus::Kisitli->value, $reason, $at));
        }

        // Yorum denetimi: en az bir gizlenmiş yorum bulunur (küçük hacimde olasılığa bırakılmaz; büyük hacimde zaten vardır).
        $hidden = array_filter($syntheticReviews, static fn (Review $r): bool => $r->moderationStatus === ModerationStatus::Gizlendi);
        if ($hidden === [] && $syntheticReviews !== []) {
            $low = array_values(array_filter($syntheticReviews, static fn (Review $r): bool => $r->rating <= 2));
            $target = $low[0] ?? $syntheticReviews[0];
            $target->moderationStatus = ModerationStatus::Gizlendi;
            $this->c->reviews()->save($target);
        }
        foreach ($syntheticReviews as $review) {
            if ($review->moderationStatus === ModerationStatus::Yayinda) {
                continue;
            }
            $reason = $review->moderationStatus === ModerationStatus::Gizlendi
                ? 'Yorumda kişisel bilgi ve hakaret içeren ifadeler var.'
                : 'İlan sahibi yorumu şikâyet etti; açıklaması bekleniyor.';
            $at = min($review->createdAt->modify('+1 day'), $this->now);
            $this->c->auditLogs()->add(new AuditLog(null, $adminId, 'review', (int) $review->id, 'yorum_denetimi', ModerationStatus::Yayinda->value, $review->moderationStatus->value, $reason, $at));
        }

        foreach ($complaints as $complaint) {
            if ($complaint->status === ComplaintStatus::Yeni) {
                continue;
            }
            $at = min($complaint->createdAt->modify('+2 days'), $this->now);
            $this->c->auditLogs()->add(new AuditLog(null, $adminId, 'complaint', (int) $complaint->id, 'sikayet_guncellendi', ComplaintStatus::Yeni->value, $complaint->status->value, $complaint->adminNote, $at));
            $this->notify($complaint->senderId, 'sikayet', sprintf('Şikâyetiniz #%d güncellendi: %s.%s', $complaint->id, $complaint->status->label(), $complaint->adminNote !== null ? ' Yönetici notu: ' . $complaint->adminNote : ''), $at, true);
        }

        // Başarısız ödeme denemeleri (adaylar yukarıda, rezervasyonlar okunurken belirlendi).
        foreach ($paymentCandidates as $id => [$totalPrice, $createdAt]) {
            $ref = 'SIM-SYNF' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
            $this->c->payments()->save(new Payment(null, $id, $ref, $totalPrice, 0, 'TRY', PaymentStatus::Basarisiz, $createdAt->modify('+1 minute')));
            $this->stats['ödeme']++;
        }

        // Kaldırılacak ilan: gelecekte onaylı rezervasyonu olan, bugün girişi olan engelleyen rezervasyonu
        // olmayan ilk aktif sentetik ilan (giriş günü iptal yapılmaz, BR-17).
        foreach ($this->properties as $propertyId => $property) {
            if ($property->status !== PropertyStatus::Aktif || !isset($hasFuture[$propertyId]) || isset($arrivesToday[$propertyId])) {
                continue;
            }
            $cancelled = $this->c->propertyService()->removeByAdmin($adminId, $propertyId, 'İşletme belgesinin süresi doldu; ilan sahibi belgeyi yenileyene kadar yayından kaldırıldı.');
            $property->status = PropertyStatus::Kaldirildi;
            $this->stats['bildirim'] += $cancelled + 1;
            break;
        }
    }

    private function seedUsers(int $ownerCount, int $customerCount, string $hash): void
    {
        // İlan sahipleri geçmiş aralığının başlangıcından önce kayıtlıdır (ilanlar sonradan yayına girer).
        for ($i = 0; $i < $ownerCount; $i++) {
            $this->owners[] = $this->newUser(Role::IlanSahibi, UserStatus::Aktif, $hash, $this->rnd->getInt($this->historyDays + 10, $this->historyDays + 500));
        }
        // Müşteriler zamanla kaydolur: üçte biri geçmiş aralığından önce, kalanı aralık boyunca (yeniye doğru artan yoğunlukla).
        // Kayıt sırası = kimlik sırası; böylece rezervasyonu için yalnızca o tarihte kayıtlı müşteriler seçilebilir.
        $base = max(1, intdiv($customerCount, 3));
        $daysAgo = [];
        for ($i = 0; $i < $customerCount; $i++) {
            $daysAgo[] = $i < $base
                ? $this->rnd->getInt($this->historyDays + 60, $this->historyDays + 400)
                : 3 + (int) round(($this->historyDays + 55) * (1 - sqrt($this->rnd->getInt(0, 10000) / 10000)));
        }
        rsort($daysAgo);
        foreach ($daysAgo as $i => $days) {
            // Her 40 müşteriden biri yönetici tarafından kısıtlanmış (FR-41) olarak gelir.
            $status = $i % 40 === 7 ? UserStatus::Kisitli : UserStatus::Aktif;
            $user = $this->newUser(Role::Musteri, $status, $hash, $days);
            $this->customers[] = $user;
            $this->customerDays[] = $user->createdAt->format('Y-m-d');
        }
    }

    /** Rastgele ad kullanılır ama parola tektir: demo parolası README'de yazılıdır. */
    private function newUser(Role $role, UserStatus $status, string $hash, int $registeredDaysAgo): User
    {
        $first = self::FIRST_NAMES[$this->rnd->getInt(0, count(self::FIRST_NAMES) - 1)];
        $last = self::LAST_NAMES[$this->rnd->getInt(0, count(self::LAST_NAMES) - 1)];
        $base = $this->ascii($first) . '.' . $this->ascii($last);
        $email = $base . '@evotel.test';
        for ($n = 2; isset($this->usedEmails[$email]); $n++) {
            $email = $base . $n . '@evotel.test';
        }
        $this->usedEmails[$email] = true;
        $createdAt = $this->now->modify('-' . $registeredDaysAgo . ' days')->setTime($this->rnd->getInt(8, 22), $this->rnd->getInt(0, 59));
        $this->stats['kullanıcı']++;

        return $this->c->users()->save(new User(null, $first, $last, $email, $hash, $role, $status, $createdAt));
    }

    /** @param array<string, int> $amenityIds */
    private function seedProperty(int $index, array $amenityIds): void
    {
        $cityNames = array_keys(self::CITIES);
        $city = $cityNames[$index % count($cityNames)];
        [$districts, $region] = self::CITIES[$city];
        $district = $districts[intdiv($index, count($cityNames)) % count($districts)];
        $isHotel = $this->roll() <= 55;
        $type = $isHotel ? PropertyType::Otel : PropertyType::KiralikEv;
        $suffixes = self::NAME_PARTS[$region][$isHotel ? 0 : 1];
        $name = $district . ' ' . $suffixes[$this->rnd->getInt(0, count($suffixes) - 1)];
        $descriptions = self::DESCRIPTIONS[$region];
        $description = $descriptions[$this->rnd->getInt(0, count($descriptions) - 1)]
            . ($isHotel ? ' Odalarda klima, minibar ve günlük temizlik vardır.' : ' Ev tam donanımlı mutfağa sahiptir; giriş ve çıkış ev sahibiyle planlanır.');
        $address = $district . ' Mahallesi, ' . $this->pick(['Cumhuriyet', 'Atatürk', 'İstiklal', 'Gazi', 'Çınar', 'Lale', 'Menekşe', 'Liman']) . ' Sokak No: ' . $this->rnd->getInt(1, 120);
        $mode = $this->roll() <= ($isHotel ? 75 : 45) ? BookingMode::Aninda : BookingMode::Onayli;
        $policy = $this->pick([CancellationPolicy::Esnek, CancellationPolicy::Orta, CancellationPolicy::Orta, CancellationPolicy::Kati]);
        // Çoğu ilan yayında; birkaçı taslak veya pasif (ilan sahibinin panelinde görünür, aramada görünmez).
        $status = match (true) {
            $index % 25 === 24 => PropertyStatus::Taslak,
            $index % 17 === 16 => PropertyStatus::Pasif,
            default => PropertyStatus::Aktif,
        };
        $owner = $this->owners[$index % count($this->owners)];
        // Yayına giriş: ilanların ~%40'ı geçmiş aralığının başında zaten yayındadır, kalanı aralık boyunca sırayla eklenir.
        $launchAgo = $this->rnd->getInt(30, max(30, $this->historyDays));
        if ($index % 5 < 2) {
            $launchAgo = $this->historyDays;
        }

        $property = $this->c->properties()->save(new Property(null, (int) $owner->id, $name, $type, $description, $address, $city, $mode, $policy, $status));
        $propertyId = (int) $property->id;
        $this->properties[$propertyId] = $property;
        $this->launchDay[$propertyId] = $this->today->modify('-' . $launchAgo . ' days');
        $this->stats['ilan']++;

        $names = self::AMENITIES_BY_REGION[$region];
        if (!$isHotel) {
            $names[] = 'Mutfak';
        }
        $chosen = array_values(array_filter($names, fn (string $n): bool => $n === 'Wi-Fi' || $this->roll() <= 65));
        $this->c->properties()->setAmenities($propertyId, array_map(fn (string $n): int => $amenityIds[$n], $chosen));

        $priceFactor = match ($region) {
            'sahil' => 1.35,
            'tarih' => 1.15,
            'dag' => 1.1,
            default => 1.0,
        } * ($city === 'İstanbul' ? 1.25 : 1.0);
        foreach ($this->unitPlan($isHotel) as $k => [$unitName, $roomType, $capacity, $basePrice]) {
            $price = (int) (round($basePrice * $priceFactor * $this->rnd->getInt(85, 120) / 100 / 50) * 50);
            // Her 30 birimden biri pasif (bakımda): aramada çıkmaz, rezervasyon almaz.
            $unitStatus = ($index * 7 + $k) % 30 === 29 ? UnitStatus::Pasif : UnitStatus::Aktif;
            $unit = $this->c->units()->save(new BookableUnit(null, $propertyId, $unitName, $roomType, $capacity, $price * 100, $unitStatus));
            $this->stats['oda/birim']++;
            if ($status !== PropertyStatus::Taslak && $unitStatus === UnitStatus::Aktif) {
                $this->units[] = $unit;
            }
        }
        $this->seedPricing($property, $region);
    }

    /** @return list<array{string, RoomType, int, int}> [ad, oda tipi, kapasite, temel gecelik fiyat TL] */
    private function unitPlan(bool $isHotel): array
    {
        if (!$isHotel) {
            return $this->roll() <= 55
                ? [['Müstakil ev', RoomType::MustakilEv, $this->rnd->getInt(4, 8), 3000]]
                : [['Daire ' . $this->pick(['1+1', '2+1', '3+1']), RoomType::Daire, $this->rnd->getInt(2, 6), 2200]];
        }
        $catalog = [
            [RoomType::TekKisilik, 'Tek kişilik oda', 1, 950],
            [RoomType::CiftKisilik, 'Çift kişilik oda', 2, 1400],
            [RoomType::CiftKisilik, 'Deniz/Bahçe manzaralı çift', 2, 1650],
            [RoomType::Aile, 'Aile odası', 4, 2100],
            [RoomType::Suit, 'Süit', 3, 2900],
        ];
        $units = [];
        $floor = $this->rnd->getInt(1, 3);
        $count = $this->rnd->getInt(3, 7);
        for ($i = 0; $i < $count; $i++) {
            [$roomType, $label, $capacity, $price] = $catalog[$i < 2 ? $i + 1 : $this->rnd->getInt(0, count($catalog) - 1)];
            $units[] = [($floor * 100 + $i + 1) . ' · ' . $label, $roomType, $capacity, $price];
        }

        return $units;
    }

    private function seedPricing(Property $property, string $region): void
    {
        $id = (int) $property->id;
        // Sezon kuralları geçmiş ve gelecek aralığındaki her yılı kapsar (bir önceki yıl dahil: kış sezonu yıl aşar).
        $firstYear = (int) $this->today->modify('-' . $this->historyDays . ' days')->format('Y') - 1;
        $lastYear = (int) $this->today->modify('+' . $this->futureDays . ' days')->format('Y');
        $this->c->priceRules()->save(new PriceRule(null, $id, null, PriceRuleType::HaftaSonu, 'Hafta sonu', null, null, null, $this->pick([1000, 1500, 2000, 2500]), ValueType::Yuzde, 1));
        for ($y = $firstYear; $y <= $lastYear; $y++) {
            if ($region === 'sahil' || $region === 'tarih') {
                $this->c->priceRules()->save(new PriceRule(null, $id, null, PriceRuleType::Sezon, 'Yaz sezonu ' . $y, new DateTimeImmutable("$y-06-15"), new DateTimeImmutable("$y-09-15"), null, $this->pick([2500, 3000, 4000]), ValueType::Yuzde, 1));
            }
            if ($region === 'dag') {
                $this->c->priceRules()->save(new PriceRule(null, $id, null, PriceRuleType::Sezon, 'Kış sezonu ' . $y, new DateTimeImmutable("$y-12-15"), new DateTimeImmutable(($y + 1) . '-03-01'), null, $this->pick([2000, 3000]), ValueType::Yuzde, 1));
            }
        }
        $this->c->priceRules()->save(new PriceRule(null, $id, null, PriceRuleType::UzunKonaklama, 'Haftalık konaklama', null, null, 7, $this->pick([500, 1000]), ValueType::Yuzde, 1));
        if ($this->roll() <= 40) {
            $this->c->priceRules()->save(new PriceRule(null, $id, null, PriceRuleType::UzunKonaklama, 'Aylık konaklama', null, null, 28, 2000, ValueType::Yuzde, 1));
        }
        $this->c->pricingRules()->save(new PricingRule(null, $id, 'KDV', PricingRuleType::Vergi, CalcMethod::Yuzde, 1000));
        if ($property->type === PropertyType::KiralikEv) {
            $this->c->pricingRules()->save(new PricingRule(null, $id, 'Temizlik ücreti', PricingRuleType::EkUcret, CalcMethod::RezervasyonBasinaSabit, $this->pick([20000, 25000, 35000])));
        } elseif ($this->roll() <= 30) {
            $this->c->pricingRules()->save(new PricingRule(null, $id, 'Konaklama vergisi', PricingRuleType::EkUcret, CalcMethod::GecelikSabit, 3000));
        }
    }

    /**
     * Birimin rezervasyonlarını ilanın yayına girişinden (en geç demo_gecmis_gun gün öncesinden) demo_gelecek_gun gün
     * sonrasına kadar art arda dizer. Sıradaki giriş her zaman bir öncekinin çıkışına eşit veya sonrasıdır:
     * [giriş, çıkış) aralıkları kesişmez. Araya giren boşluk bölgenin mevsimine göre kısalır veya uzar.
     */
    private function seedTimeline(BookableUnit $unit): void
    {
        $property = $this->properties[$unit->propertyId];
        $isHouse = $property->type === PropertyType::KiralikEv;
        $region = self::CITIES[$property->city][1];
        $season = self::SEASONALITY[$region];
        $popularity = $this->rnd->getInt(1, 3); // 1 çok rağbet gören, 3 sakin ilan
        $cursor = $this->launchDay[$unit->propertyId]->modify('+' . $this->rnd->getInt(0, 7) . ' days');
        $end = $this->today->modify('+' . $this->futureDays . ' days');
        while (true) {
            $gap = intdiv($this->rnd->getInt(0, 6 * $popularity) * $season[(int) $cursor->format('n')], 100);
            $cursor = $cursor->modify('+' . $gap . ' days');
            $nights = $isHouse
                ? $this->pick([2, 3, 3, 4, 5, 7, 7, 10, 14])
                : $this->pick([1, 1, 2, 2, 2, 3, 3, 4, 5, 7]);
            $checkOut = $cursor->modify('+' . $nights . ' days');
            if ($checkOut > $end) {
                break;
            }
            $this->seedReservation($unit, $property, new DateRange($cursor, $checkOut));
            $cursor = $checkOut;
        }
    }

    private function seedReservation(BookableUnit $unit, Property $property, DateRange $range): void
    {
        $approval = $property->bookingMode === BookingMode::Onayli;
        $past = $range->checkOut <= $this->today;
        $ongoing = !$past && $range->checkIn <= $this->today;
        $roll = $this->roll();
        $daysAhead = Dates::daysBetween($this->today, $range->checkIn);
        $status = match (true) {
            $ongoing => ReservationStatus::Onaylandi,
            $past => match (true) {
                $roll <= 86 => ReservationStatus::Tamamlandi,
                $roll <= 95 => ReservationStatus::IptalEdildi,
                $roll <= 98 && $approval => ReservationStatus::Reddedildi,
                default => ReservationStatus::SuresiDoldu,
            },
            default => match (true) {
                $roll <= 8 && $approval && $daysAhead <= 60 => ReservationStatus::Beklemede,
                $roll <= 72 => ReservationStatus::Onaylandi,
                $roll <= 86 => ReservationStatus::IptalEdildi,
                $roll <= 91 && $approval => ReservationStatus::Reddedildi,
                $roll <= 95 => ReservationStatus::SuresiDoldu,
                default => ReservationStatus::Onaylandi,
            },
        };

        // Oluşturma anı: geçmiş konaklamada girişten 2–45 gün önce; gelecektekilerde son 60 gün içinde (bugünü geçmez).
        if ($status === ReservationStatus::Beklemede) {
            $createdAt = $this->now->modify('-' . $this->rnd->getInt(1, 20) . ' hours');
        } else {
            // İlan yayına girmeden talep alınamaz: önceden rezervasyon süresi yayına girişten itibaren kısalır.
            $lead = min($this->rnd->getInt(2, 45), max(0, Dates::daysBetween($this->launchDay[$unit->propertyId], $range->checkIn)));
            $createdAt = $range->checkIn->modify('-' . $lead . ' days')->setTime($this->rnd->getInt(8, 23), $this->rnd->getInt(0, 59));
            // Karar gün sınırına bağlı (saate değil): rastgele sayı tüketimi kurulum saatine göre değişirse akış kayar (H-11).
            if ($createdAt >= $this->today) {
                $redrawn = $this->now->modify('-' . $this->rnd->getInt(1, 60) . ' days')->setTime($this->rnd->getInt(8, 23), $this->rnd->getInt(0, 59));
                // Yeniden çekilen an ilanın yayına girişinden eski olamaz (rastgele sayı tüketimi değişmez).
                $createdAt = max($this->launchDay[$unit->propertyId], $redrawn);
            }
        }
        $holdMinutes = $approval ? $this->c->settings->holdHoursApproval * 60 : $this->c->settings->holdMinutesInstant;
        $expires = $createdAt->modify('+' . $holdMinutes . ' minutes');
        if ($status === ReservationStatus::SuresiDoldu && $expires >= $this->today) {
            // Süresi dolmuş bekletmenin expires_at değeri geçmişte olmalı (lazy expiry ile tutarlı).
            $createdAt = $this->now->modify('-' . $this->rnd->getInt(2, 30) . ' days')->setTime($this->rnd->getInt(8, 23), $this->rnd->getInt(0, 59));
            $expires = $createdAt->modify('+' . $holdMinutes . ' minutes');
        }
        // Müşteri: talep gününden önce kayıtlı olanlardan. Havuz yalnızca takvim gününe bağlıdır (kurulum saatine değil):
        // bekleyen talep "bugün" oluşturulmuş sayılır, havuz dünün sonuna göre alınır (H-11).
        $poolDay = ($status === ReservationStatus::Beklemede ? $this->today->modify('-1 day') : $createdAt)->format('Y-m-d');
        $customer = $this->customers[$this->rnd->getInt(0, $this->registeredBefore($poolDay) - 1)];
        $customerId = (int) $customer->id;
        $guests = $this->rnd->getInt(1, $unit->capacity);
        $quote = $this->c->pricingService()->quote($unit, $range);
        $paid = $status !== ReservationStatus::SuresiDoldu;

        $reservation = $this->c->reservations()->createWithNights(new Reservation(
            null,
            $this->reservationNumber($createdAt),
            $customerId,
            (int) $unit->id,
            $range->checkIn,
            $range->checkOut,
            $guests,
            ReservationStatus::Beklemede,
            $expires,
            $quote->total,
            $property->cancellationPolicy,
            bin2hex(random_bytes(16)),
            $customer->fullName(),
            sprintf('05%02d %03d %02d %02d', $this->rnd->getInt(30, 59), $this->rnd->getInt(100, 999), $this->rnd->getInt(10, 99), $this->rnd->getInt(10, 99)),
            $this->roll() <= 15 ? $this->pick(['Geç saatte giriş yapacağız.', 'Bebek yatağı rica ediyoruz.', 'Sessiz bir oda tercih ederiz.', 'Evcil hayvanımızla geleceğiz.', 'Yıldönümümüz için geliyoruz.']) : null,
            null,
            null,
            0,
            $createdAt,
            $createdAt,
        ), $quote->toCharges(), $range->nightDates());
        $id = (int) $reservation->id;
        $this->stats['rezervasyon']++;
        $this->audit($customerId, $id, null, 'beklemede', 'Rezervasyon oluşturuldu (sentetik veri)', $createdAt);

        if ($paid) {
            $this->c->payments()->save(new Payment(null, $id, 'SIM-SYN' . str_pad((string) $id, 6, '0', STR_PAD_LEFT), $quote->total, 0, 'TRY', PaymentStatus::Basarili, $createdAt->modify('+2 minutes')));
            $this->stats['ödeme']++;
        }

        $ownerId = $property->ownerId;
        $decidedAt = min($createdAt->modify($approval ? '+' . $this->rnd->getInt(20, 600) . ' minutes' : '+3 minutes'), $this->now);
        switch ($status) {
            case ReservationStatus::Beklemede:
                $this->notify($ownerId, 'yeni_talep', $property->name . ' için yeni rezervasyon talebi var; 24 saat içinde yanıtlayın.', $createdAt, false);
                break;
            case ReservationStatus::Onaylandi:
                $this->transition($id, ReservationStatus::Beklemede, ReservationStatus::Onaylandi, [], $approval ? $ownerId : null, $decidedAt);
                $this->keepBusy($unit, $range);
                if ($range->checkIn > $this->today && $this->roll() <= 40) {
                    $this->notify($customerId, 'onaylandi', $property->name . ' rezervasyonunuz onaylandı (' . $range->checkIn->format('d.m.Y') . ').', $decidedAt, $this->roll() <= 60);
                }
                break;
            case ReservationStatus::Tamamlandi:
                $this->transition($id, ReservationStatus::Beklemede, ReservationStatus::Onaylandi, [], $approval ? $ownerId : null, $decidedAt);
                $this->transition($id, ReservationStatus::Onaylandi, ReservationStatus::Tamamlandi, [], null, min($range->checkOut->setTime(12, 5), $this->now));
                $this->stayedAt[$customerId][] = [(int) $property->id, $range->checkOut];
                $this->maybeReview($id, $customerId, $property, $range);
                break;
            case ReservationStatus::IptalEdildi:
                // İptal girişten önce ve bugünden sonra olamaz; iade o günkü kalan güne göre (BR-17).
                $latest = min($range->checkIn->modify('-1 day'), $this->today);
                $span = max(0, Dates::daysBetween($createdAt->setTime(0, 0), $latest));
                $cancelDay = $createdAt->setTime(0, 0)->modify('+' . $this->rnd->getInt(0, $span) . ' days');
                $refund = $this->c->refundService()->quoteCustomerCancellation($reservation, $quote->total, $cancelDay)->refund;
                $cancelledAt = max($createdAt->modify('+5 minutes'), $cancelDay->setTime($this->rnd->getInt(8, 22), $this->rnd->getInt(0, 59)));
                $cancelledAt = min($cancelledAt, $this->now);
                $reason = $this->pick(['Planlarım değişti', 'Tarihlerimiz kaydı', 'Başka bir yerde kalmaya karar verdik', 'Sağlık sorunu nedeniyle', 'İş seyahatim iptal oldu']);
                $this->transition($id, ReservationStatus::Beklemede, ReservationStatus::IptalEdildi, ['cancel_reason' => $reason, 'cancelled_at' => $cancelledAt, 'refund_amount' => $refund], $customerId, $cancelledAt);
                $this->c->paymentService()->refund($id, $refund);
                $this->notify($ownerId, 'iptal', $property->name . ' için ' . $range->checkIn->format('d.m.Y') . ' girişli rezervasyon iptal edildi.', $cancelledAt, true);
                break;
            case ReservationStatus::Reddedildi:
                $reason = $this->pick(['Bu tarihlerde tesiste bakım var', 'Kişi sayısı evin kurallarına uymuyor', 'Bu tarihler başka bir kanaldan doldu']);
                $this->transition($id, ReservationStatus::Beklemede, ReservationStatus::Reddedildi, ['cancel_reason' => $reason, 'refund_amount' => $quote->total], $ownerId, $decidedAt);
                $this->c->paymentService()->refund($id, $quote->total);
                $this->notify($customerId, 'reddedildi', $property->name . ' talebiniz reddedildi; ödemenizin tamamı iade edildi.', $decidedAt, true);
                break;
            case ReservationStatus::SuresiDoldu:
                $this->transition($id, ReservationStatus::Beklemede, ReservationStatus::SuresiDoldu, [], null, min($expires->modify('+1 minute'), $this->now));
                break;
        }
        if (!in_array($status, [ReservationStatus::Beklemede, ReservationStatus::Onaylandi], true)) {
            $this->c->reservations()->releaseNights($id);
        } elseif ($status === ReservationStatus::Beklemede) {
            $this->keepBusy($unit, $range);
        }
    }

    /**
     * 1–100 arası yeni bir zar atışı (yüzde olasılıklar için). Her çağrı yeni sayı üretir.
     *
     * @phpstan-impure
     */
    private function roll(): int
    {
        return $this->rnd->getInt(1, 100);
    }

    /** @param array<string, mixed> $changes */
    private function transition(int $id, ReservationStatus $from, ReservationStatus $to, array $changes, ?int $actorId, DateTimeImmutable $at): void
    {
        $this->c->reservations()->updateStatusIf($id, $from, $to, $changes + ['updated_at' => $at]);
        $this->audit($actorId, $id, $from->value, $to->value, 'Sentetik veri durumu', $at);
    }

    private function maybeReview(int $reservationId, int $customerId, Property $property, DateRange $range): void
    {
        if ($this->roll() > 68) {
            return;
        }
        $roll = $this->roll();
        $rating = match (true) {
            $roll <= 46 => 5,
            $roll <= 80 => 4,
            $roll <= 92 => 3,
            $roll <= 97 => 2,
            default => 1,
        };
        $region = self::CITIES[$property->city][1] ?? 'sehir';
        [$positive, $negative] = self::REVIEW_DETAILS[$region];
        $parts = [$this->pick(self::REVIEW_OPENINGS[$rating])];
        if ($rating >= 3) {
            $parts[] = $this->pick($positive);
        }
        if ($rating <= 4) {
            $parts[] = $this->pick($negative);
        }
        if ($rating === 5 && $this->rnd->getInt(1, 2) === 1) {
            $parts[] = $this->pick($positive);
        }
        $parts = array_values(array_unique($parts));
        $moderation = match (true) {
            $rating <= 2 && $this->roll() <= 25 => ModerationStatus::Incelemede,
            $this->roll() <= 2 => ModerationStatus::Gizlendi,
            default => ModerationStatus::Yayinda,
        };
        $createdAt = min($range->checkOut->modify('+' . $this->rnd->getInt(0, 6) . ' days')->setTime($this->rnd->getInt(9, 22), $this->rnd->getInt(0, 59)), $this->now->modify('-1 hour'));
        $this->c->reviews()->save(new Review(null, $reservationId, $customerId, $rating, implode(' ', $parts), $moderation, $createdAt));
        $this->stats['yorum']++;
    }

    /** İlan sahibinin takvim istisnaları: gelecekte boş gecelerde bakım kapanışı veya özel fiyat. */
    private function seedCalendar(): void
    {
        foreach ($this->units as $i => $unit) {
            if ($i % 3 !== 0) {
                continue;
            }
            $busy = $this->busyNights[(int) $unit->id] ?? [];
            $added = 0;
            for ($day = $this->rnd->getInt(3, 20); $day < 140 && $added < 4; $day += $this->rnd->getInt(4, 15)) {
                $date = $this->today->modify('+' . $day . ' days');
                if (isset($busy[$date->format('Y-m-d')])) {
                    continue;
                }
                $closed = $this->roll() <= 45;
                $special = $closed ? null : (int) (round($unit->basePrice * $this->pick([80, 90, 125, 150]) / 100 / 5000) * 5000);
                $this->c->calendar()->upsert(new CalendarEntry(null, (int) $unit->id, $date, $closed ? CalendarStatus::Kapali : CalendarStatus::Acik, $special));
                $this->stats['takvim']++;
                $added++;
            }
        }
    }

    private function seedFavorites(): void
    {
        $active = array_values(array_filter($this->properties, fn (Property $p): bool => $p->status === PropertyStatus::Aktif));
        if ($active === []) {
            return;
        }
        foreach ($this->customers as $customer) {
            $picked = [];
            $stayed = $this->stayedAt[(int) $customer->id] ?? [];
            if ($stayed !== [] && $this->roll() <= 50) {
                $picked[$stayed[0][0]] = true;
            }
            $extra = $this->rnd->getInt(0, 4);
            for ($k = 0; $k < $extra; $k++) {
                $picked[(int) $active[$this->rnd->getInt(0, count($active) - 1)]->id] = true;
            }
            foreach (array_keys($picked) as $propertyId) {
                // Favori, müşteri kaydolduktan ve ilan yayına girdikten sonra eklenir.
                $addedAt = max($customer->createdAt, $this->launchDay[$propertyId], $this->now->modify('-' . $this->rnd->getInt(1, $this->historyDays) . ' days'));
                $this->c->favorites()->add(new Favorite((int) $customer->id, $propertyId, $addedAt));
                $this->stats['favori']++;
            }
        }
    }

    private function seedComplaints(): void
    {
        $texts = [
            'Odada temizlik yetersizdi, havlular değiştirilmedi.',
            'İlandaki havuz konaklamamız boyunca kapalıydı.',
            'Giriş saatinde ev sahibine ulaşamadık, bir saat bekledik.',
            'Fiyata eklenen temizlik ücreti ilanda açıkça yazmıyordu.',
            'Klima çalışmıyordu, resepsiyon ilgilenmedi.',
            'Fotoğraflardaki manzara gerçekte yoktu.',
        ];
        $notes = [
            ComplaintStatus::Cozuldu->value => 'İlan sahibiyle görüşüldü; eksiklik giderildi ve müşteriye bilgi verildi.',
            ComplaintStatus::Reddedildi->value => 'İnceleme sonucunda ilan açıklamasıyla çelişki bulunmadı.',
            ComplaintStatus::Inceleniyor->value => 'İlan sahibinden açıklama istendi.',
        ];
        $statuses = [ComplaintStatus::Yeni, ComplaintStatus::Inceleniyor, ComplaintStatus::Cozuldu, ComplaintStatus::Cozuldu, ComplaintStatus::Reddedildi];
        // Her ~150 tamamlanan konaklamaya bir şikâyet (en az 2; biri "Yeni" dışında olur: yönetici güncellemesi).
        $stayCount = array_sum(array_map('count', $this->stayedAt));
        $count = max(2, intdiv($stayCount, 150));
        $customers = array_keys($this->stayedAt);
        for ($i = 0; $i < $count && $customers !== []; $i++) {
            $senderId = $customers[$this->rnd->getInt(0, count($customers) - 1)];
            $senderStays = $this->stayedAt[$senderId];
            [$propertyId, $checkOut] = $senderStays[$this->rnd->getInt(0, count($senderStays) - 1)];
            $status = $statuses[$i % count($statuses)];
            // Şikâyet konaklamadan 1–14 gün sonra gelir; bugüne denk gelirse dün yazılmış sayılır (gün bazlı, saate bağlı değil).
            $day = $checkOut->modify('+' . $this->rnd->getInt(1, 14) . ' days');
            if ($day >= $this->today) {
                $day = $this->today->modify('-1 day');
            }
            $createdAt = $day->setTime($this->rnd->getInt(9, 21), $this->rnd->getInt(0, 59));
            $this->c->complaints()->save(new Complaint(null, $senderId, $propertyId, null, $this->pick($texts), $status, $notes[$status->value] ?? null, $createdAt));
            $this->stats['şikâyet']++;
        }
    }

    /** Takvim istisnası yalnızca gelecekte boş gecelere konur; geçmiş geceleri tutmak belleği gereksiz şişirir. */
    private function keepBusy(BookableUnit $unit, DateRange $range): void
    {
        if ($range->checkOut <= $this->today) {
            return;
        }
        foreach ($range->nightDates() as $night) {
            $this->busyNights[(int) $unit->id][$night->format('Y-m-d')] = true;
        }
    }

    private function notify(int $userId, string $type, string $message, DateTimeImmutable $at, bool $read): void
    {
        $this->c->notifications()->save(new Notification(null, $userId, $type, $message, $read, min($at, $this->now)));
        $this->stats['bildirim']++;
    }

    private function audit(?int $actorId, int $reservationId, ?string $old, string $new, string $reason, DateTimeImmutable $at): void
    {
        $this->c->auditLogs()->add(new AuditLog(null, $actorId, 'reservation', $reservationId, 'durum_gecisi', $old, $new, $reason, $at));
    }

    private function reservationNumber(DateTimeImmutable $createdAt): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        $suffix = '';
        for ($i = 0; $i < 6; $i++) {
            $suffix .= $alphabet[$this->rnd->getInt(0, strlen($alphabet) - 1)];
        }

        return 'RZ-' . $createdAt->format('Ymd') . '-' . $suffix;
    }

    /**
     * @template T
     * @param list<T> $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        return $items[$this->rnd->getInt(0, count($items) - 1)];
    }

    /** Kayıt günü $day'den (Y-m-d) önce olan müşteri sayısı (en az 1); $customerDays artan sıralıdır. */
    private function registeredBefore(string $day): int
    {
        $low = 0;
        $high = count($this->customerDays);
        while ($low < $high) {
            $mid = intdiv($low + $high, 2);
            if ($this->customerDays[$mid] < $day) {
                $low = $mid + 1;
            } else {
                $high = $mid;
            }
        }

        return max(1, $low);
    }

    private function ascii(string $text): string
    {
        return strtolower(strtr($text, ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'İ' => 'i', 'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u']));
    }
}
