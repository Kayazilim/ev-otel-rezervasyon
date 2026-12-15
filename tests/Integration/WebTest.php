<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use Tests\Support\AppTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Ön denetleyici üzerinden: CSRF (NFR-14), rol bazlı yetki (FR-05, NFR-03), XSS kaçışı,
 * oturum zaman aşımı (bonus), kısmi yenileme parçası, arka plan isteklerinin (sayfa bölümü,
 * JSON uç noktası, fetch ile gönderilen form) oturum ve hata yanıtları, CSV dışa aktarma.
 * Veri klasörü boş olduğundan ilk istekte örnek veri yüklenir.
 */
final class WebTest extends AppTestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->kernel = new Kernel($this->c);
        $this->get('/'); // örnek veriyi yükle
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    /** @param array<string, mixed> $query */
    private function get(string $path, array $query = []): Response
    {
        return $this->kernel->handle(new Request('GET', $path, $query));
    }

    /** @param array<string, mixed> $post */
    private function post(string $path, array $post, bool $withCsrf = true): Response
    {
        if ($withCsrf) {
            $post['_csrf'] = $_SESSION['_csrf'] ?? '';
        }

        return $this->kernel->handle(new Request('POST', $path, [], $post));
    }

    /**
     * Sayfa yenilenmeden, fetch ile gönderilen form (favori düğmesi): yanıtı tarayıcı değil betik okur.
     *
     * @param array<string, mixed> $post
     */
    private function fetchPost(string $path, array $post): Response
    {
        $post['_csrf'] = $_SESSION['_csrf'] ?? '';

        return $this->kernel->handle(new Request('POST', $path, [], $post, [], ['HTTP_X_REQUESTED_WITH' => 'fetch']));
    }

    private function loginAs(string $email): void
    {
        $user = $this->c->users()->findByEmail($email);
        self::assertNotNull($user);
        $_SESSION['user_id'] = $user->id;
        $_SESSION['_last_activity'] = $this->clock->now()->getTimestamp();
        $this->c = new \App\Core\Container($this->settings(), $this->clock);
        $this->kernel = new Kernel($this->c);
    }

    #[Group('AC-29')]
    public function testHomePageListsSeededProperties(): void
    {
        $response = $this->get('/');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Konaklamanızı bulun', $response->body);
        self::assertStringContainsString('Öne çıkan konaklamalar', $response->body);
        self::assertStringContainsString('/assets/bootstrap.min.css', $response->body);
        self::assertStringContainsString('/assets/bootstrap.bundle.min.js', $response->body);
        self::assertStringContainsString('<link rel="icon" href="data:,">', $response->body);
        self::assertStringNotContainsString('https://cdn.jsdelivr.net', $response->body);
        self::assertStringNotContainsString('https://fonts.googleapis.com', $response->body);
        self::assertFileExists(dirname(__DIR__, 2) . '/public/assets/bootstrap.min.css');
        self::assertFileExists(dirname(__DIR__, 2) . '/public/assets/bootstrap.bundle.min.js');
        self::assertGreaterThanOrEqual(10, count($this->c->units()->all()), 'AC-29: en az 10 birim');
    }

    #[Group('NFR-14')]
    public function testSecurityHeadersAreSent(): void
    {
        $response = $this->get('/');

        self::assertSame('nosniff', $response->headers['X-Content-Type-Options'] ?? null);
        self::assertSame('DENY', $response->headers['X-Frame-Options'] ?? null);
        self::assertSame('same-origin', $response->headers['Referrer-Policy'] ?? null);
    }

    #[Group('NFR-14')]
    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $response = $this->post('/giris', ['eposta' => 'ali@evotel.test', 'parola' => 'x'], false);

        self::assertSame(419, $response->status);
    }

    #[Group('FR-05')]
    #[Group('NFR-03')]
    public function testGuestIsRedirectedToLoginKeepingTheTarget(): void
    {
        $response = $this->get('/rezervasyon/onizleme', ['birim' => '1', 'giris' => '2026-11-20', 'cikis' => '2026-11-22', 'kisi' => '1']);

        self::assertSame(303, $response->status);
        self::assertStringStartsWith('/giris?donus=', $response->headers['Location']);
        self::assertStringContainsString('2026-11-20', urldecode($response->headers['Location']));
    }

    #[Group('FR-03')]
    public function testLogoutEndsTheSession(): void
    {
        $this->loginAs('ali@evotel.test');
        self::assertSame(200, $this->get('/rezervasyonlarim')->status);

        self::assertSame(405, $this->get('/cikis')->status, 'Çıkış yalnızca POST + CSRF ile yapılır');
        $response = $this->post('/cikis', []);
        self::assertSame(303, $response->status);
        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertSame(303, $this->get('/rezervasyonlarim')->status, 'Çıkıştan sonra korumalı sayfa girişe yönlendirir');
    }

    #[Group('FR-09')]
    #[Group('FR-10')]
    #[Group('BR-06')]
    public function testPropertyDetailShowsUnitsPolicyAndBookingMode(): void
    {
        $property = $this->c->properties()->findById(1);
        self::assertNotNull($property);

        $html = $this->get('/ilan/1')->body;

        self::assertStringContainsString(e($property->name), $html);
        self::assertStringContainsString(e($property->city), $html);
        self::assertStringContainsString($property->cancellationPolicy->label(), $html, 'BR-06: iptal koşulu rezervasyondan önce görünür');
        foreach ($this->c->units()->findByProperty(1) as $unit) {
            self::assertStringContainsString(e($unit->name), $html, 'Birimler listelenir');
        }
        self::assertStringContainsString('/api/musaitlik', $html, 'Fiyat ve müsaitlik sayfa yenilenmeden JSON uç noktasından gelir');
    }

    #[Group('FR-09')]
    #[Group('FR-24')]
    public function testPropertyPageShowsRatingDistributionAndEveryReview(): void
    {
        $detail = $this->c->propertyService()->detail(1, null);
        self::assertGreaterThanOrEqual(4, $detail->reviewCount, 'Örnek veride ilan başına birden çok yorum');

        $html = $this->get('/ilan/1')->body;

        self::assertStringContainsString($detail->reviewCount . ' değerlendirme', $html);
        self::assertSame(5, substr_count($html, 'class="puan-satiri"'), "5'ten 1'e puan dağılımı");
        self::assertSame($detail->reviewCount, substr_count($html, 'class="yorum"'), 'Yayındaki yorumların hepsi listelenir');
        self::assertSame($detail->reviewCount, array_sum($detail->ratingDistribution));
    }

    /** NFR-12: form alanlarının her biri bir <label for> veya aria-label ile etiketlidir (ekran okuyucu). */
    #[Group('NFR-12')]
    public function testFormFieldsAreLabelled(): void
    {
        $pages = ['/', '/giris', '/ara?sehir=Trabzon', '/ilan/1', '/parola-sifirla'];
        $this->loginAs('ayse@evotel.test');
        $pages[] = '/panel/ilan/yeni';
        $unlabelled = [];
        foreach ($pages as $page) {
            [$path, $query] = array_pad(explode('?', $page, 2), 2, '');
            parse_str($query, $params);
            $html = $this->get($path, $params)->body;
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $xpath = new \DOMXPath($dom);
            $labelled = [];
            foreach ($xpath->query('//label[@for]') ?: [] as $label) {
                if ($label instanceof \DOMElement) {
                    $labelled[$label->getAttribute('for')] = true;
                }
            }
            foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | //select | //textarea') ?: [] as $field) {
                if (!$field instanceof \DOMElement) {
                    continue;
                }
                $id = $field->getAttribute('id');
                $wrapped = $field->parentNode instanceof \DOMElement && $field->parentNode->nodeName === 'label';
                if (!($id !== '' && isset($labelled[$id])) && $field->getAttribute('aria-label') === '' && !$wrapped) {
                    $unlabelled[] = $page . ' -> ' . $field->nodeName . '[name=' . $field->getAttribute('name') . ']';
                }
            }
        }

        self::assertSame([], $unlabelled, 'Etiketsiz form alanları');
    }

    /**
     * NFR-12 (WCAG 2.1 AA, 3.2.2): seçim listesinde değer değişince form kendiliğinden gönderilmez.
     * Klavyede ok tuşu her basışta değeri değiştirir; otomatik gönderim sayfayı her seferinde yeniden yükler.
     * Seçim, yanındaki düğmeyle gönderilir.
     */
    #[Group('NFR-12')]
    public function testSelectsDoNotSubmitOnChange(): void
    {
        $pages = [
            '/ara' => ['giris' => '2026-12-10', 'cikis' => '2026-12-13', 'kisi' => '2'],
            '/ilan/1' => [],
        ];
        $found = [];
        foreach ($pages as $path => $params) {
            $html = $this->get($path, $params)->body;
            if (preg_match('/<select[^>]*\bonchange=/i', $html) === 1) {
                $found[] = $path;
            }
        }
        $this->loginAs('ayse@evotel.test');
        $html = $this->get('/panel/takvim')->body;
        self::assertStringContainsString('<select class="form-select" id="birim"', $html);
        if (preg_match('/<select[^>]*\bonchange=/i', $html) === 1) {
            $found[] = '/panel/takvim';
        }

        self::assertSame([], $found, 'Kendiliğinden gönderilen seçim listesi');
    }

    #[Group('FR-05')]
    #[Group('NFR-03')]
    #[Group('AC-07')]
    public function testRolesAreEnforcedOnTheServer(): void
    {
        $this->loginAs('ali@evotel.test');
        self::assertSame(403, $this->get('/panel')->status, 'Müşteri ilan sahibi paneline giremez');
        self::assertSame(403, $this->get('/yonetim')->status, 'Müşteri yönetici paneline giremez');

        $this->loginAs('ayse@evotel.test');
        self::assertSame(200, $this->get('/panel')->status);
        self::assertSame(403, $this->get('/yonetim')->status, 'İlan sahibi yönetici paneline giremez');

        $this->loginAs('yonetici@evotel.test');
        self::assertSame(200, $this->get('/yonetim')->status);
    }

    #[Group('NFR-14')]
    public function testUserInputIsEscapedInOutput(): void
    {
        $this->get('/giris');
        $response = $this->post('/kayit', [
            'ad' => '<script>alert(1)</script>',
            'soyad' => 'Test',
            'eposta' => 'xss@example.com',
            'parola' => 'Parola1234',
            'rol' => 'musteri',
        ]);
        self::assertSame(303, $response->status);

        $profile = $this->get('/profil');
        self::assertStringNotContainsString('<script>alert(1)</script>', $profile->body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $profile->body);
    }

    #[Group('FR-10')]
    #[Group('AC-32')]
    public function testCalendarFragmentIsPartialHtml(): void
    {
        $response = $this->get('/parca/takvim', ['birim' => '1', 'ay' => '2026-11']);

        self::assertSame(200, $response->status);
        self::assertStringContainsString('class="takvim"', $response->body);
        self::assertStringNotContainsString('<html', $response->body, 'Parça tam sayfa değildir');
        self::assertStringContainsString('⟳ 10:00:00', $response->body, 'Saat ClockInterface üzerinden gelir');
        self::assertStringContainsString('bugun" role="gridcell" title="01.11.2026', $response->body);

        // Takvim kısmi yenileme adresleri JS içinde &amp; ile çift kaçışlanmaz
        $detailPage = $this->get('/ilan/1', ['birim' => '1', 'ay' => '2026-12']);
        self::assertSame(200, $detailPage->status);
        self::assertStringContainsString('"/parca/takvim?birim=1&ay=2026-12"', $detailPage->body);
        self::assertStringNotContainsString('/parca/takvim?birim=1&amp;ay=', $detailPage->body);

        $this->loginAs('ayse@evotel.test');
        $hostCalPage = $this->get('/panel/takvim', ['ilan' => '1', 'birim' => '1', 'ay' => '2026-12']);
        self::assertSame(200, $hostCalPage->status);
        self::assertStringContainsString('"/parca/takvim?birim=1&ay=2026-12&fiyat=1"', $hostCalPage->body);
        self::assertStringNotContainsString('&amp;fiyat=1', $hostCalPage->body);
    }

    #[Group('FR-06')]
    #[Group('AC-02')]
    #[Group('AC-03')]
    #[Group('UC-01')]
    public function testSearchListsAvailablePropertiesAndValidatesDates(): void
    {
        $ok = $this->get('/ara', ['konum' => 'Trabzon', 'giris' => '2026-11-20', 'cikis' => '2026-11-22', 'kisi' => '2']);
        self::assertStringContainsString('Karadeniz Otel', $ok->body);

        $bad = $this->get('/ara', ['konum' => 'Trabzon', 'giris' => '2026-11-22', 'cikis' => '2026-11-20']);
        self::assertStringContainsString('Çıkış tarihi giriş tarihinden sonra olmalıdır', $bad->body);
    }

    #[Group('FR-30')]
    public function testAdminCanExportReportAsCsv(): void
    {
        $this->loginAs('yonetici@evotel.test');
        $response = $this->get('/yonetim/rapor', ['csv' => '1']);

        self::assertSame(200, $response->status);
        self::assertStringStartsWith('text/csv', $response->headers['Content-Type']);
        self::assertStringContainsString('Doluluk', $response->body);
    }

    #[Group('NFR-15')]
    public function testIdleSessionTimesOut(): void
    {
        $this->loginAs('ali@evotel.test');
        $_SESSION['_last_activity'] = $this->clock->now()->modify('-61 minutes')->getTimestamp();

        $response = $this->get('/rezervasyonlarim');

        self::assertSame(303, $response->status);
        self::assertSame('/giris', $response->headers['Location']);
    }

    /**
     * Bonus (oturum zaman aşımı): kendiliğinden yenilenen sayfa bölümü kullanıcı işlemi sayılmaz.
     * Sayılsaydı açık bırakılan sekme birkaç saniyede bir istek gönderdiği için oturum hiç kapanmazdı.
     */
    #[Group('NFR-15')]
    public function testPolledFragmentDoesNotKeepTheSessionAlive(): void
    {
        $this->loginAs('ali@evotel.test');
        $lastAction = $this->clock->now()->getTimestamp();

        // Sekme açık kalır: bildirim sayacı kendiliğinden yenilenir, kullanıcı hiçbir şey yapmaz.
        foreach ([10, 20, 30, 40, 50, 60] as $minute) {
            $this->clock->advance('+10 minutes');
            self::assertSame(200, $this->get('/parca/bildirim-sayaci')->status, $minute . '. dakikada oturum henüz açık');
            self::assertSame($lastAction, $_SESSION['_last_activity'], 'Sayfa bölümü isteği süreyi uzatmaz');
        }
        $this->clock->advance('+1 minute');
        self::assertSame(401, $this->get('/parca/bildirim-sayaci')->status, '61. dakikada oturum kapanır');
        self::assertArrayNotHasKey('user_id', $_SESSION);

        // Kullanıcının kendi açtığı sayfa ise süreyi yeniler.
        $this->loginAs('ali@evotel.test');
        $this->clock->advance('+20 minutes');
        self::assertSame(200, $this->get('/rezervasyonlarim')->status);
        self::assertSame($this->clock->now()->getTimestamp(), $_SESSION['_last_activity']);
    }

    /**
     * Zaman aşımına uğrayan oturumda arka plan isteği giriş sayfasına yönlendirilmez (yanıt bölümün içine
     * basılacağı için); 401 alır. Uyarı, kullanıcının açacağı ilk sayfada gösterilir.
     */
    #[Group('NFR-15')]
    public function testTimedOutBackgroundRequestGets401InsteadOfTheLoginPage(): void
    {
        $this->loginAs('ali@evotel.test');
        $_SESSION['_last_activity'] = $this->clock->now()->modify('-61 minutes')->getTimestamp();
        $fragment = $this->get('/parca/bildirim-sayaci');
        self::assertSame(401, $fragment->status);
        self::assertSame('Oturum gerekli.', $fragment->body, 'Bölümün içine giriş sayfası basılmaz');
        self::assertArrayNotHasKey('Location', $fragment->headers);
        self::assertArrayNotHasKey('user_id', $_SESSION, 'Oturum yine de kapatılır');
        self::assertStringContainsString('Oturumunuz uzun süre işlem yapılmadığı için kapatıldı', $this->get('/giris')->body);

        $this->loginAs('ali@evotel.test');
        $_SESSION['_last_activity'] = $this->clock->now()->modify('-61 minutes')->getTimestamp();
        $api = $this->get('/api/musaitlik', ['birim' => '1', 'giris' => '2027-05-19', 'cikis' => '2027-05-22', 'kisi' => '1']);
        self::assertSame(401, $api->status);
        self::assertSame('Oturum gerekli.', $this->json($api)['hata'], 'JSON uç noktası hatayı JSON olarak verir');

        $this->loginAs('ali@evotel.test');
        $_SESSION['_last_activity'] = $this->clock->now()->modify('-61 minutes')->getTimestamp();
        $fetch = $this->fetchPost('/favori/1', ['donus' => '/ilan/1']);
        self::assertSame(401, $fetch->status);
        self::assertArrayNotHasKey('Location', $fetch->headers);
    }

    /** Oturumu olmayan arka plan isteği de 401 alır; normal sayfa ve form istekleri girişe yönlendirilmeye devam eder. */
    #[Group('FR-05')]
    #[Group('NFR-03')]
    public function testGuestBackgroundRequestGets401InsteadOfARedirect(): void
    {
        $fragment = $this->get('/parca/bildirim-sayaci');
        self::assertSame(401, $fragment->status);
        self::assertSame('Oturum gerekli.', $fragment->body);

        $viaFetch = $this->fetchPost('/favori/1', ['donus' => '/ilan/1']);
        self::assertSame(401, $viaFetch->status);
        self::assertArrayNotHasKey('Location', $viaFetch->headers);

        $viaForm = $this->post('/favori/1', ['donus' => '/ilan/1']);
        self::assertSame(303, $viaForm->status);
        self::assertStringStartsWith('/giris', $viaForm->headers['Location']);
    }

    /** Bonus: favori formu sayfa yenilenmeden gönderilir; yanıt yalnızca düğmenin yeni HTML'idir. */
    #[Group('FR-19')]
    public function testFavoriteIsToggledWithoutPageReload(): void
    {
        $this->loginAs('ali@evotel.test');
        $ali = $this->c->users()->findByEmail('ali@evotel.test');
        self::assertNotNull($ali);
        $wasFavorite = in_array(1, $this->c->favoriteService()->propertyIds((int) $ali->id), true);

        $response = $this->fetchPost('/favori/1', ['donus' => '/ilan/1']);

        self::assertSame(200, $response->status);
        self::assertStringNotContainsString('<html', $response->body, 'Yanıt tam sayfa değil, yalnızca düğmedir');
        self::assertStringContainsString('data-favori', $response->body);
        self::assertStringContainsString($wasFavorite ? '♡ Favori' : '♥ Favoride', $response->body);
        self::assertStringContainsString('name="donus" value="/ilan/1"', $response->body, 'Yeni düğme de aynı sayfaya döner');
        self::assertSame(!$wasFavorite, in_array(1, $this->c->favoriteService()->propertyIds((int) $ali->id), true));
    }

    /** Canlı arama parçalarındaki formlar dönüş adresi olarak parça yolunu değil gerçek sayfa yolunu taşır. */
    #[Group('FR-06')]
    #[Group('FR-19')]
    #[Group('FR-29')]
    #[Group('NFR-06')]
    public function testLiveSearchFragmentsKeepPageReturnUrls(): void
    {
        $this->loginAs('ali@evotel.test');
        $searchFragment = $this->get('/parca/arama', ['konum' => 'Trabzon']);
        self::assertSame(200, $searchFragment->status);
        self::assertStringContainsString('name="donus" value="/ara"', $searchFragment->body);
        self::assertStringNotContainsString('/parca/arama', $searchFragment->body);

        $favoriteRedirect = $this->post('/favori/1', ['donus' => '/parca/arama?konum=Trabzon']);
        self::assertSame(303, $favoriteRedirect->status);
        self::assertSame('/favoriler', $favoriteRedirect->headers['Location']);

        $this->loginAs('yonetici@evotel.test');
        $usersFragment = $this->get('/parca/kullanicilar', ['q' => 'can']);
        self::assertSame(200, $usersFragment->status);
        self::assertStringContainsString('name="donus" value="/yonetim/kullanicilar?q=can"', $usersFragment->body);
        self::assertStringNotContainsString('/parca/kullanicilar', $usersFragment->body);
    }

    /** Sayfa bölümü hatayı da bölüm olarak döndürür; tam hata sayfası (menü, alt bilgi) bölümün içine basılmaz. */
    #[Group('NFR-06')]
    public function testFragmentErrorsAreShortFragmentsNotFullPages(): void
    {
        $missing = $this->get('/parca/takvim', ['birim' => '999999', 'ay' => '2026-11']);
        self::assertSame(404, $missing->status);
        self::assertStringContainsString('Oda bulunamadı.', $missing->body);
        self::assertStringNotContainsString('<html', $missing->body);

        $this->loginAs('ali@evotel.test');
        $forbidden = $this->get('/parca/panel-rezervasyonlar');
        self::assertSame(403, $forbidden->status, 'Parça da yetki denetiminden geçer');
        self::assertStringContainsString('Bu sayfaya erişim yetkiniz yok.', $forbidden->body);
        self::assertStringNotContainsString('<html', $forbidden->body);
    }

    /** Bozuk kodlanmış (UTF-8 olmayan) girdi JSON dosyasına yazılamaz; "beklenmeyen hata" yerine anlaşılır mesajla reddedilir. */
    #[Group('NFR-06')]
    public function testInputWithInvalidEncodingIsRejectedWithAClearMessage(): void
    {
        $this->get('/giris');
        $userCount = count($this->c->users()->all());

        $response = $this->post('/kayit', [
            'ad' => "Ay\xFFe",
            'soyad' => 'Test',
            'eposta' => 'bozuk@example.com',
            'parola' => 'Parola1234',
            'rol' => 'musteri',
        ]);

        self::assertSame(400, $response->status);
        self::assertStringContainsString('okunamayan karakterler', $response->body);
        self::assertCount($userCount, $this->c->users()->all(), 'Kayıt oluşturulmaz');
        self::assertSame(400, $this->get('/ara', ['konum' => "\xC3\x28"])->status);
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        self::assertStringStartsWith('application/json', $response->headers['Content-Type'] ?? '');
        $data = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /** Etkileşim standardı: JSON döndüren AJAX uç noktası (ilan sayfası sayfa yenilenmeden çağırır). */
    #[Group('FR-10')]
    #[Group('FR-44')]
    #[Group('AC-08')]
    #[Group('BR-07')]
    public function testAvailabilityApiReturnsNightlyBreakdownAsJson(): void
    {
        $unit = $this->c->units()->findById(1);
        self::assertNotNull($unit);
        $query = ['birim' => '1', 'giris' => '2027-05-19', 'cikis' => '2027-05-22', 'kisi' => '1'];

        $data = $this->json($response = $this->get('/api/musaitlik', $query));

        self::assertSame(200, $response->status);
        self::assertTrue($data['basarili']);
        self::assertTrue($data['musait']);
        self::assertSame(3, $data['gece']);
        self::assertCount(3, $data['geceler']);
        $quote = $this->c->pricingService()->quote($unit, $this->range('2027-05-19', '2027-05-22'));
        self::assertSame(\App\Support\Decimal::fromInt($quote->total), $data['toplam']['tutar'], 'API ile rezervasyon aynı fiyat hesabını kullanır');
        self::assertNotSame('', $data['iptal_kosulu']);
    }

    #[Group('NFR-06')]
    #[Group('AC-03')]
    public function testAvailabilityApiReportsErrorsAsJson(): void
    {
        $invalid = $this->get('/api/musaitlik', ['birim' => '1', 'giris' => '2027-05-22', 'cikis' => '2027-05-19', 'kisi' => '1']);
        $data = $this->json($invalid);
        self::assertSame(422, $invalid->status);
        self::assertFalse($data['basarili']);
        self::assertSame('Çıkış tarihi giriş tarihinden sonra olmalıdır.', $data['hatalar']['cikis']);

        $missing = $this->get('/api/musaitlik', ['birim' => '999999', 'giris' => '2027-05-19', 'cikis' => '2027-05-22', 'kisi' => '1']);
        self::assertSame(404, $missing->status);
        self::assertFalse($this->json($missing)['basarili'], 'API hataları da JSON döner, HTML sayfa değil');
    }

    #[Group('FR-36')]
    #[Group('AC-12')]
    public function testAvailabilityApiOffersAlternativesForBookedDates(): void
    {
        $booked = null;
        foreach ($this->c->reservations()->all() as $reservation) {
            if ($reservation->status === \App\Model\ReservationStatus::Onaylandi && $reservation->checkIn >= $this->clock->today()) {
                $booked = $reservation;
                break;
            }
        }
        self::assertNotNull($booked, 'Örnek veride gelecekte onaylı rezervasyon var');

        $data = $this->json($this->get('/api/musaitlik', [
            'birim' => (string) $booked->unitId,
            'giris' => $booked->checkIn->format('Y-m-d'),
            'cikis' => $booked->checkOut->format('Y-m-d'),
            'kisi' => '1',
        ]));

        self::assertTrue($data['basarili']);
        self::assertFalse($data['musait']);
        self::assertNotEmpty($data['alternatifler']);
        self::assertLessThanOrEqual(3, count($data['alternatifler']), 'FR-36: en çok 3 alternatif');
        foreach ($data['alternatifler'] as $alternative) {
            self::assertSame($booked->nights(), $this->range($alternative['giris'], $alternative['cikis'])->nights(), 'Aynı uzunlukta');
        }
    }

    /**
     * Hata kaydı H-01 (docs/hata-kayitlari.md): "müsait değil" yanıtı hangi gecelerin dolu olduğunu söyler;
     * dolu bir konaklamanın çıkış günü listede yer almaz (yeni girişe açıktır). JSON ucu ve önizleme sayfası.
     */
    #[Group('BR-13')]
    #[Group('FR-10')]
    #[Group('FR-36')]
    public function testUnavailableAnswerNamesTheTakenNights(): void
    {
        $booked = null;
        foreach ($this->c->reservations()->all() as $reservation) {
            if ($reservation->status === \App\Model\ReservationStatus::Onaylandi && $reservation->checkIn > $this->clock->today() && $reservation->nights() >= 2) {
                $booked = $reservation;
                break;
            }
        }
        self::assertNotNull($booked, 'Örnek veride gelecekte en az 2 gecelik onaylı rezervasyon var');
        $in = $booked->checkIn->modify('+1 day');
        $out = $booked->checkOut->modify('+1 day');
        $expected = [];
        for ($night = $in; $night < $booked->checkOut; $night = $night->modify('+1 day')) {
            $expected[] = $night->format('Y-m-d');
        }
        $query = ['birim' => (string) $booked->unitId, 'giris' => $in->format('Y-m-d'), 'cikis' => $out->format('Y-m-d'), 'kisi' => '1'];

        $data = $this->json($this->get('/api/musaitlik', $query));
        self::assertFalse($data['musait']);
        self::assertSame($expected, array_column($data['dolu_geceler'], 'tarih'));
        self::assertNotContains($booked->checkOut->format('Y-m-d'), array_column($data['dolu_geceler'], 'tarih'), 'Çıkış günü dolu sayılmaz');

        $this->loginAs('selin@evotel.test');
        $page = $this->get('/rezervasyon/onizleme', $query);
        self::assertStringContainsString('Dolu gece', $page->body);
        self::assertStringContainsString($in->format('d.m.Y'), $page->body);
    }

    private function customerReservationNumber(string $email): string
    {
        $user = $this->c->users()->findByEmail($email);
        self::assertNotNull($user);
        $list = $this->c->reservations()->findByCustomer((int) $user->id);
        self::assertNotEmpty($list, 'Örnek veride müşterinin rezervasyonu var');

        return $list[0]->number;
    }

    /**
     * Kısmi yenileme (ödev 5. bölüm): rezervasyon durumu JSON olarak alınır. Yalnızca müşterisi, ilgili ilan
     * sahibi ve yönetici görebilir; hata durumları da JSON döner ki sayfa anlaşılır bir uyarı gösterebilsin.
     * Bu istekler kullanıcı işlemi sayılmaz (oturum zaman aşımını ertelemez).
     */
    #[Group('FR-32')]
    #[Group('FR-34')]
    #[Group('NFR-03')]
    #[Group('NFR-15')]
    public function testReservationStatusIsServedAsJsonToAllowedUsersOnly(): void
    {
        $number = $this->customerReservationNumber('ali@evotel.test');
        $path = '/api/rezervasyon/' . $number . '/durum';

        self::assertSame(401, $this->get($path)->status, 'Oturum yoksa 401');
        self::assertFalse($this->json($this->get($path))['basarili']);

        $this->loginAs('ali@evotel.test');
        $before = $_SESSION['_last_activity'];
        $this->clock->advance('+5 minutes');
        $data = $this->json($this->get($path));
        self::assertTrue($data['basarili']);
        foreach (['durum', 'etiket', 'rozet', 'kalan_saniye', 'kalan_metin', 'bitis', 'mesaj', 'saat'] as $key) {
            self::assertArrayHasKey($key, $data);
        }
        self::assertSame($before, $_SESSION['_last_activity'], 'Kendiliğinden yenilenen JSON isteği oturum süresini uzatmaz');

        $missing = $this->get('/api/rezervasyon/RZ-YOK-000000/durum');
        self::assertSame(404, $missing->status);
        self::assertFalse($this->json($missing)['basarili']);

        $this->loginAs('can@evotel.test');
        $other = $this->get($path);
        self::assertSame(403, $other->status, 'Başka müşterinin rezervasyonu görülemez');
        self::assertFalse($this->json($other)['basarili']);
        self::assertStringNotContainsString($number, (string) $this->json($other)['hata']);
    }

    /** Rezervasyon sayfası durum bölümünü ilk açılışta HTML olarak basar, sonra JSON ucunu çağırır. */
    #[Group('FR-32')]
    public function testReservationPageRendersStatusAndPollsTheJsonEndpoint(): void
    {
        $number = $this->customerReservationNumber('ali@evotel.test');
        $this->loginAs('ali@evotel.test');

        $html = $this->get('/rezervasyon/' . $number)->body;

        self::assertStringContainsString('id="durum-bolumu"', $html);
        self::assertStringContainsString('data-alan="etiket"', $html);
        self::assertStringContainsString('/api/rezervasyon/' . $number . '/durum', $html);
        self::assertStringContainsString('jsonIstegi(', $html);
        self::assertStringNotContainsString('Yükleniyor...</div>', $html, 'İlk durum sunucuda basılır');
    }

    /**
     * Ödev 1. bölüm: formda hata olunca anlaşılır mesaj gösterilir ve daha önce girilen geçerli değerler korunur.
     * Tek formlu sayfalar 422 ile girilen değerlerle yeniden gösterilir.
     */
    #[Group('NFR-06')]
    public function testFormErrorsKeepTheValuesTheUserTyped(): void
    {
        $forgot = $this->post('/parola-sifirla', ['eposta' => 'adres-degil']);
        self::assertSame(422, $forgot->status);
        self::assertStringContainsString('value="adres-degil"', $forgot->body);
        self::assertStringContainsString('Geçerli bir e-posta adresi girin.', $forgot->body);

        $this->loginAs('ali@evotel.test');
        $profile = $this->post('/profil', ['ad' => 'Yeniad', 'soyad' => '']);
        self::assertSame(422, $profile->status);
        self::assertStringContainsString('value="Yeniad"', $profile->body, 'Geçerli girilen ad korunur');

        $confirm = $this->post('/rezervasyon', [
            'birim' => '1',
            'giris' => '2027-06-01',
            'cikis' => '2027-06-03',
            'kisi' => '1',
            'anahtar' => 'test-anahtar-123',
            'beklenen_toplam' => '1980.00',
            'iletisim_ad' => 'Ali Test',
            'iletisim_telefon' => 'gecersiz',
            'not' => 'Pencere kenarı olsun',
            'odeme_sonucu' => 'basarisiz',
            'kosullar' => '1',
        ]);
        self::assertSame(422, $confirm->status);
        self::assertStringContainsString('value="Ali Test"', $confirm->body);
        self::assertStringContainsString('value="Pencere kenarı olsun"', $confirm->body);
        self::assertStringContainsString('<option value="basarisiz" selected>', $confirm->body);
        self::assertStringContainsString('id="kosullar" name="kosullar" checked', $confirm->body);

        $this->loginAs('ayse@evotel.test');
        $host = $this->c->users()->findByEmail('ayse@evotel.test');
        self::assertNotNull($host);
        $property = array_values(array_filter($this->c->properties()->all(), static fn ($p): bool => $p->ownerId === $host->id))[0];
        $units = $this->c->units()->findByProperty((int) $property->id);
        $unitId = (string) $units[0]->id;

        $pricing = $this->post('/panel/ilan/' . $property->id . '/fiyat', [
            'islem' => 'sezon',
            'ad' => 'Kış tatili',
            'baslangic' => '2027-03-10',
            'bitis' => '2027-03-01',
            'yuzde' => '25',
            'oncelik' => '3',
            'birim' => $unitId,
        ]);
        self::assertSame(422, $pricing->status);
        self::assertStringContainsString('value="Kış tatili"', $pricing->body);
        self::assertStringContainsString('value="2027-03-10"', $pricing->body);
        self::assertStringContainsString('value="2027-03-01"', $pricing->body);
        self::assertStringContainsString('value="25"', $pricing->body);
        self::assertStringContainsString('value="3"', $pricing->body);
        self::assertStringContainsString('<option value="' . $unitId . '" selected>', $pricing->body);

        $photo = $this->post('/panel/ilan/' . $property->id . '/fotograflar', ['islem' => 'yukle', 'birim' => $unitId]);
        self::assertSame(422, $photo->status);
        self::assertStringContainsString('<option value="' . $unitId . '" selected>', $photo->body);

        $report = $this->get('/panel/rapor', ['baslangic' => '2026-11-20', 'bitis' => '2026-11-10']);
        self::assertSame(200, $report->status);
        self::assertStringContainsString('Bitiş tarihi başlangıçtan önce olamaz.', $report->body);
        self::assertStringContainsString('value="2026-11-20"', $report->body);
        self::assertStringContainsString('value="2026-11-10"', $report->body);
    }

    /**
     * Satır içi formlar (yönetici listeleri, ret ve iptal nedeni): hata olunca POST-Redirect-GET bozulmaz.
     * Yanıt yönlendirmedir; formun bulunduğu sayfada girilen değer ve alan hatası gösterilir. Sayfa yenilenince
     * işlem tekrarlanmaz ve eski değer kaybolur (tek seferlik).
     */
    #[Group('NFR-06')]
    #[Group('BR-10')]
    public function testInlineFormErrorRedirectsBackKeepingTheTypedValue(): void
    {
        $this->loginAs('yonetici@evotel.test');
        $customer = $this->c->users()->findByEmail('can@evotel.test');
        self::assertNotNull($customer);
        $back = '/yonetim/kullanicilar?q=can';

        $response = $this->post('/yonetim/kullanici/' . $customer->id . '/durum', ['durum' => 'kisitli', 'neden' => 'kısa', 'donus' => $back]);

        self::assertSame(303, $response->status, 'Hatada da yönlendirme (PRG)');
        self::assertStringEndsWith($back, $response->headers['Location']);
        $page = $this->get('/yonetim/kullanicilar', ['q' => 'can'])->body;
        self::assertStringContainsString('value="kısa"', $page, 'Girilen neden korunur');
        self::assertStringContainsString('Neden 5-500 karakter olmalıdır.', $page);
        self::assertStringContainsString('is-invalid', $page);
        self::assertSame(\App\Model\UserStatus::Aktif, $this->c->users()->findById((int) $customer->id)?->status, 'Kayıt değişmez');

        $again = $this->get('/yonetim/kullanicilar', ['q' => 'can'])->body;
        self::assertStringNotContainsString('value="kısa"', $again, 'Değer yalnızca bir kez gösterilir');

        $fragmentBack = $this->post('/yonetim/kullanici/' . $customer->id . '/durum', ['durum' => 'kisitli', 'neden' => 'kısa', 'donus' => '/parca/kullanicilar?q=can']);
        self::assertStringEndsWith('/yonetim/kullanicilar', $fragmentBack->headers['Location'], 'Parça adresi dönüş adresi olamaz');
        $this->get('/yonetim/kullanicilar'); // oturumdaki tek seferlik form hatasını tüket

        $invalidStatus = $this->post('/yonetim/kullanici/' . $customer->id . '/durum', ['durum' => 'yasakli', 'neden' => 'Geçerli bir neden', 'donus' => $back]);
        self::assertSame(303, $invalidStatus->status);
        $statusPage = $this->get('/yonetim/kullanicilar', ['q' => 'can'])->body;
        self::assertStringContainsString('Geçersiz durum.', $statusPage);
        self::assertStringContainsString('<select name="durum" class="form-select is-invalid"', $statusPage);
    }

    /** İptal nedeni hatalıysa iptal formuna dönülür ve yazılan neden korunur; rezervasyon iptal edilmez. */
    #[Group('NFR-06')]
    #[Group('FR-17')]
    public function testCancelFormKeepsTheReasonOnError(): void
    {
        $guest = $this->c->users()->findByEmail('ali@evotel.test');
        self::assertNotNull($guest);
        $unit = $this->c->units()->all()[0];
        $reservation = $this->bookAndPay((int) $guest->id, $unit, '2027-09-14', '2027-09-16');
        $this->loginAs('ali@evotel.test');
        $reason = str_repeat('a', 501);

        $response = $this->post('/rezervasyon/' . $reservation->number . '/iptal', ['neden' => $reason]);

        self::assertSame(303, $response->status);
        self::assertStringEndsWith('/rezervasyon/' . $reservation->number . '/iptal', $response->headers['Location']);
        $page = $this->get('/rezervasyon/' . $reservation->number . '/iptal')->body;
        self::assertStringContainsString('value="' . $reason . '"', $page);
        self::assertStringContainsString('İptal nedeni en çok 500 karakter olabilir.', $page);
        self::assertSame(\App\Model\ReservationStatus::Onaylandi, $this->c->reservations()->findByNumber($reservation->number)?->status);
    }

    /**
     * Hata kaydı H-05: adres çubuğunda dizi biçimli bir değer (ör. ?puan[]=1) sayfaya "Array to string conversion"
     * uyarısını dosya yoluyla basıyordu. Artık sayfa normal açılır, seçeneklerden hiçbiri seçili gelmez.
     */
    #[Group('NFR-10')]
    #[Group('NFR-06')]
    public function testArrayValuesInTheQueryStringDoNotLeakWarnings(): void
    {
        $search = $this->get('/ara', ['puan' => ['1'], 'tur' => ['a' => ['b' => '1']], 'sirala' => ['x']]);
        self::assertSame(200, $search->status);
        self::assertStringNotContainsString('Array to string', $search->body);

        $this->loginAs('yonetici@evotel.test');
        foreach (['/yonetim/kullanicilar' => ['rol' => ['1'], 'durum' => ['1']], '/yonetim/ilanlar' => ['durum' => ['1']]] as $path => $query) {
            $page = $this->get($path, $query);
            self::assertSame(200, $page->status, $path);
            self::assertStringNotContainsString('Array to string', $page->body, $path);
        }
    }

    /** Hata kaydı H-06: ilan sahibinin takviminde geçersiz ay (2026-00, 2026-13) sunucu hatası vermez; bu ay gösterilir. */
    #[Group('FR-22')]
    public function testHostCalendarShowsThisMonthForAnInvalidMonth(): void
    {
        $this->loginAs('ayse@evotel.test');
        foreach (['2026-00', '2026-13', '2026-99'] as $month) {
            $page = $this->get('/panel/takvim', ['ay' => $month]);
            self::assertSame(200, $page->status, $month);
            self::assertStringContainsString('Kasım 2026', $page->body, $month);
        }
        self::assertStringContainsString('Ocak 2027', $this->get('/panel/takvim', ['ay' => '2027-01'])->body);
    }

    /**
     * Hata kaydı H-08: listede olmayan bir seçim değeri sessizce varsayılana dönüyordu; takvimde geçersiz durum
     * gönderilince kapatılan geceler açılıyordu. Artık hata verilir ve kayıt değişmez.
     */
    #[Group('FR-22')]
    #[Group('NFR-06')]
    public function testUnknownChoiceValuesAreRejectedInsteadOfDefaulted(): void
    {
        $this->loginAs('ayse@evotel.test');
        $host = $this->c->users()->findByEmail('ayse@evotel.test');
        self::assertNotNull($host);
        $property = array_values(array_filter($this->c->properties()->all(), static fn ($p): bool => $p->ownerId === $host->id))[0];
        $unit = $this->c->units()->findByProperty((int) $property->id)[0];
        $form = ['ilan' => (string) $property->id, 'birim' => (string) $unit->id, 'baslangic' => '2027-02-01', 'bitis' => '2027-02-03', 'fiyat' => ''];
        self::assertSame(303, $this->post('/panel/takvim', ['durum' => 'kapali'] + $form)->status);
        $closed = $this->rawTable('calendar_entries');

        $response = $this->post('/panel/takvim', ['durum' => 'herkese-acik'] + $form);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Listeden geçerli bir seçenek seçin.', $response->body);
        self::assertSame($closed, $this->rawTable('calendar_entries'), 'Kapatılan geceler açılmaz');

        $tax = $this->post('/panel/ilan/' . $property->id . '/fiyat', ['islem' => 'vergi', 'ad' => 'Konaklama vergisi', 'tur' => 'bagis', 'hesap' => 'yuzde', 'deger' => '2']);
        self::assertSame(422, $tax->status);
        self::assertStringContainsString('Listeden geçerli bir seçenek seçin.', $tax->body);
        $unitForm = $this->post('/panel/ilan/' . $property->id . '/odalar', [
            'birim_id' => (string) $unit->id,
            'ad' => $unit->name,
            'oda_tipi' => $unit->roomType->value,
            'kapasite' => (string) $unit->capacity,
            'fiyat' => '1000',
            'durum' => 'gizli',
        ]);
        self::assertSame(422, $unitForm->status);
        self::assertStringContainsString('Listeden geçerli bir seçenek seçin.', $unitForm->body);
    }

    /**
     * Bonus (oturum zaman aşımı, 60 dakika): sayfanın altındaki sayaç kalan süreyi gösterir. Sayfa yenilenince ve
     * sayfada tıklanınca (POST /api/oturum) süre yeniden başlar; GET /api/oturum yalnızca kalan süreyi söyler,
     * süreyi uzatmaz. Sayaç sıfıra indiğinde sunucu da oturumu kapatır.
     */
    #[Group('NFR-15')]
    public function testSessionCounterShowsTheTimeLeftAndAClickRestartsIt(): void
    {
        self::assertStringNotContainsString('id="oturum-sayaci"', $this->get('/')->body, 'Misafirde sayaç yok');
        $this->loginAs('ali@evotel.test');
        $page = $this->get('/rezervasyonlarim')->body;
        self::assertStringContainsString('data-kalan="3600"', $page);
        self::assertStringContainsString('60:00', $page);

        $this->clock->advance('+20 minutes');
        $status = $this->get('/api/oturum');
        self::assertSame(2400, $this->json($status)['kalan_saniye'], 'Sorgu süreyi uzatmaz');

        $click = $this->post('/api/oturum', []);
        self::assertSame(200, $click->status);
        self::assertSame(3600, $this->json($click)['kalan_saniye'], 'Tıklama süreyi yeniden başlatır');
        self::assertSame($this->clock->now()->getTimestamp(), $_SESSION['_last_activity']);
        self::assertSame(419, $this->post('/api/oturum', [], false)->status, 'Jetonsuz istek süreyi uzatamaz');

        // Sınır: 60. dakikada açık, 61. dakikada kapalı
        $this->clock->advance('+60 minutes');
        self::assertSame(0, $this->json($this->get('/api/oturum'))['kalan_saniye']);
        $this->clock->advance('+1 minute');
        self::assertSame(401, $this->get('/api/oturum')->status);
        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertStringContainsString('Oturumunuz uzun süre işlem yapılmadığı için kapatıldı', $this->get('/giris')->body);
    }
}
