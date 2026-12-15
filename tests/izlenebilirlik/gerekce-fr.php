<?php

declare(strict_types=1);

// Gereksinim (FR) bazında uygunluk gerekçesi: hangi testin hangi durumu kurup neyi doğruladığı. Elle yazılır.
return [
    'FR-01' => 'AuthServiceTest::testRegisterStoresPasswordHashNotPlainText geçerli kayıtta e-postayı küçük harfe çevirip hesabı '
        . 'oluşturur, password_verify başarılı olur ve ham depoda düz metin parola geçmez. '
        . 'testRegisterValidationAndUniqueEmail boş ad, geçersiz e-posta ve kısa parolada ad/eposta/parola alanlarını '
        . 'işaretleyen hata verir; aynı e-posta (büyük harfle) ikinci kez kaydedilince ValidationException alır. '
        . 'testAdminAccountCannotBeSelfRegistered kendi kendine yönetici kaydını reddeder; '
        . 'MySqlSchemaErTest::testDuplicateUserEmailIsRejectedWith1062 aynı kuralı MySQL UNIQUE (1062) ile sınar.',
    'FR-02' => 'AuthServiceTest::testFiveFailedLoginsLockForFifteenMinutes 5 yanlış girişten sonra doğru parolanın bile '
        . 'reddedildiğini (mesajda "dakika"), +16 dakika sonra girişin açıldığını doğrular. '
        . 'testRestrictedAccountCannotLogIn kısıtlı hesabın doğru parolayla giremediğini sınar. Geçersiz e-posta/parola '
        . 'çiftinin reddi bu iki testte dolaylıdır; oturum kimliğinin yenilenmesi (session_regenerate_id) için ayrı otomatik '
        . 'test okunmadı, kod incelemesi ve elle test kapsamındadır.',
    'FR-03' => 'WebTest::testLogoutEndsTheSession giriş yapılmış kullanıcıyla /rezervasyonlarim 200 verir, GET /cikis 405 alır '
        . '(çıkış yalnızca POST + CSRF), POST /cikis 303 döner, $_SESSION içinde user_id kalmaz ve korumalı sayfa yine 303 '
        . 'ile girişe yönlendirir; ölçüt birebir doğrulanır.',
    'FR-04' => 'AuthServiceTest::testResetTokenIsSingleUseAndExpiresAfter60Minutes 64 karakterlik jetonun depoda ham değil özet olarak '
        . 'saklandığını, ikinci kullanımın ValidationException aldığını ve 61 dakika sonra kullanılan jetonun '
        . 'reddedildiğini sınar. PasswordResetWebTest::testResetLinkFromTheMailboxSetsANewPassword uçtan uca akışı doğrular: '
        . 'e-postadaki bağlantıyla yeni parola belirlenir, aynı bağlantı ikinci kez 410 alır. '
        . 'testChangingThePasswordInvalidatesOpenResetLinks (H-09) parola değişince açık bağlantıların geçersiz olduğunu '
        . 'gösterir.',
    'FR-05' => 'WebTest::testRolesAreEnforcedOnTheServer müşteri için /panel ve /yonetim 403, ilan sahibi için /yonetim 403 (/panel '
        . '200), yönetici için /yonetim 200 verdiğini sınar; arayüz gizlemesine bağlı değildir. '
        . 'testGuestIsRedirectedToLoginKeepingTheTarget oturumsuz isteği /giris?donus=... adresine 303 ile yönlendirir; '
        . 'testGuestBackgroundRequestGets401InsteadOfARedirect arka plan isteğinde 401 döner. '
        . 'AuthServiceTest::testAdminAccountCannotBeSelfRegistered yönetici rolünün kayıtla alınamadığını gösterir.',
    'FR-06' => 'ReservationFlowTest::testT08SearchAndReservationUseTheSameRule bir birimi dolu, diğerini kapalı yapınca ilanın '
        . 'aramada çıkmadığını (toplam 0), boş aralıkta ilanın çıktığını ve aramada çıkan birimin rezervasyonda '
        . 'Onaylandı olduğunu, arama fiyatının rezervasyon fiyatına eşit olduğunu doğrular. '
        . 'WebTest::testSearchListsAvailablePropertiesAndValidatesDates /ara sonucunu ve ters tarihte "Çıkış tarihi giriş '
        . 'tarihinden sonra olmalıdır" hatasını sınar. Arama sonuçlarının %95\'inin 3 saniyede gelmesi (NFR-01) bu kartın '
        . 'otomatik testinde ölçülmez.',
    'FR-07' => 'ManagementFeaturesTest::testSearchFiltersByTypeRoomAmenityAndPriceAndSorts üç ilanlı kurguda konaklama türü '
        . '(yalnızca kiralık ev), oda tipi (yalnızca Suit), olanak (yalnızca Havuz), fiyat aralığı (1.000-2.000 TL: '
        . 'yalnızca ev) ve kapasite (5 kişi: yalnızca ev) filtrelerinin yalnızca ölçütü sağlayan ilanı '
        . 'döndürdüğünü, ters fiyat aralığında "fiyat" hatası çıktığını doğrular; filtresiz çağrı üç ilanı '
        . 'da getirir. Puan filtresi için ayrı otomatik test bulunmuyor.',
    'FR-08' => 'ManagementFeaturesTest::testSearchFiltersByTypeRoomAmenityAndPriceAndSorts varsayılan (fiyata göre artan) ve '
        . 'fiyat_azalan sıralamada ilan sırasının sırasıyla [ucuz, ev, pahalı] ve tersi olduğunu doğrular. Puana göre '
        . 'azalan sıralama için otomatik test yok; "uygunluk" ölçütü SRS Bölüm 11.5\'te açık karardır, formülü '
        . 'olmadığından test yazılmamıştır.',
    'FR-09' => 'WebTest::testPropertyDetailShowsUnitsPolicyAndBookingMode /ilan/1 sayfasında ad, şehir, iptal politikası etiketi, '
        . 'tüm birim adları ve /api/musaitlik uç noktasının bulunduğunu; '
        . 'testPropertyPageShowsRatingDistributionAndEveryReview 5 satırlı puan dağılımını ve her yorumu doğrular. Sekiz '
        . 'öğenin (açıklama, fotoğraf, olanak, kapasite, rezervasyon modu vb.) hepsi tek testte sınanmaz; fotoğraf yerine '
        . 'emoji kullanıldığı DemoSeederTest ile doğrulanır. Kısmi kapsam.',
    'FR-10' => 'BookingConflictServiceTest::testNightStatusesForCalendar kasım takviminde 10-11 Kasım gecelerinin dolu, çıkış '
        . 'günü 12 Kasım\'ın müsait, 20 Kasım\'ın kapalı olduğunu ve 30 günlük durum üretildiğini sınar. '
        . 'WebTest::testCalendarFragmentIsPartialHtml /parca/takvim kısmını (tam sayfa değil, bugün hücresi) ve '
        . 'testHostCalendarShowsThisMonthForAnInvalidMonth ay parametresiyle gezinmeyi (Ocak 2027) doğrular. '
        . 'WebTest::testUnavailableAnswerNamesTheTakenNights (H-01) dolu geceleri listeler, çıkış gününü listelemez. Takvim '
        . 'ile rezervasyon kararının aynı kuraldan çıktığı ReservationFlowTest::testT08SearchAndReservationUseTheSameRule '
        . 'ile sınanır.',
    'FR-11' => 'ReservationFlowTest::testCs04StalePreviewIsRejectedAtConfirmation önizleme alındıktan sonra başka müşteri aynı '
        . 'geceleri alınca onay isteğinin ConflictException ile reddedildiğini sınar. '
        . 'BookingConflictServiceTest::testDateRulesBr01Br02Br14 (aynı gün, ters, dün, 30 gece, 365 gün), '
        . 'testCapacityInactivePropertyAndOwnListing (kapasite aşımı, kendi ilanı, pasif ilan) ve '
        . 'testAssertAvailableExpiresStaleHoldsAndRejectsRealConflicts yeniden doğrulama kurallarını; MySQL testleri '
        . '(MySqlStorageTest::testLockUnitHoldsARowLockUntilTheTransactionEnds, MySqlConcurrencyTest) birim satır kilidinin '
        . 'COMMIT\'e kadar tutulduğunu gösterir.',
    'FR-12' => 'ReservationFlowTest::testCreateStoresPendingHoldWithNightsChargesAndNumber yeni kaydın Beklemede olduğunu, '
        . 'expires_at\'ın anında modda oluşturma anından 10 dakika sonra olduğunu, 3 gece kaydı ve kalemlerin toplamının '
        . 'toplam fiyata eşit olduğunu doğrular; testApprovalModeHoldsFor24Hours onaylı modda +24 saati sınar.',
    'FR-13' => 'ReservationFlowTest::testCreateStoresPendingHoldWithNightsChargesAndNumber numaranın /^RZ-\\d{8}-[A-Z0-9]{6}$/ biçimine '
        . 'uyduğunu doğrular; benzersizlik MySQL/JSON UNIQUE kısıtına dayanır. Üretilen numara çakışırsa yeniden üretme '
        . 'davranışı (ReservationService içinde) için otomatik test yok; yalnızca kod incelemesiyle doğrulandı.',
    'FR-14' => 'PricingServiceTest::testAc23SeasonAndWeekendNightlyBreakdown 9-12 Temmuz 2027 için gecelik 1.560,00 + 1.560,00 + '
        . '1.300,00 TL ve konaklama toplamı 4.420,00 TL\'yi; testAc24LongStayDiscountAndTax 7 gecede %10 indirim (-962,00) ve '
        . 'vergili toplam 9.523,80 TL\'yi doğrular. testHigherPrioritySeasonWins, testCalendarExceptionOverridesSeasonAndWeekend, '
        . 'testRoundingIsPerNightAndLinesSumToTotal (kalemler toplamı = toplam) ve '
        . 'ReservationFlowTest::testPriceChangeRequiresReconfirmation (kural değişince PriceChangedException, kayıt yok) kalan '
        . 'ölçütleri sınar. Kural bozma deneyi: hafta-sonu bozulunca 5, uzun-konaklama bozulunca testLongStayThresholds '
        . 'kırılır. Rezervasyon sonrası kural değişikliğinin tutarı değiştirmediği için ayrı test yok.',
    'FR-15' => 'ReservationStateTest::testTransitionTable tüm durum çiftlerini (6x6) SRS tablosuyla karşılaştırır; '
        . 'testFinalStatesHaveNoExit son durumların çıkışı olmadığını doğrular. '
        . 'ReservationFlowTest::testInvalidTransitionFromFinalStateIsRejected İptal Edildi kaydını Onaylandı yapma denemesinde '
        . 'InvalidTransitionException verir ve durum değişmez; '
        . 'ReservationServiceRulesTest::testInvalidTransitionFromInconsistentDataIsRejectedAndAudited Beklemede -> Tamamlandı '
        . 'denemesini reddeder ve gecersiz_gecis denetim kaydı yazar. Koşullu UPDATE: '
        . 'ReservationRepositoryContractTest::testConditionalUpdateOnlyChangesTheExpectedStatus ve MySqlConcurrencyTest (ikinci '
        . 'yazan 0 satır etkiler). Kural bozma deneyi kosullu-guncelleme bu testi kırar.',
    'FR-16' => 'ReservationServiceRulesTest::testCustomerListSeparatesUpcomingAndPastReservations üç rezervasyonlu müşteride '
        . 'yaklaşanların giriş tarihine göre sıralı, iptal edilenin geçmiş listesinde olduğunu doğrular. '
        . 'ReservationFlowTest::testCustomerSeesOnlyOwnReservations başka bir müşterinin rezervasyonuna erişimin '
        . 'ForbiddenException aldığını, ilgili ilan sahibinin ise görebildiğini sınar.',
    'FR-17' => 'ReservationFlowTest::testT02CancelReleasesNightsAndDatesBecomeBookableAgain Orta politikada 19 gün kala iptal '
        . 'teklifinin %100 olduğunu, iptalden sonra gece kayıtlarının silindiğini ve aynı tarihlerin başka müşteri '
        . 'tarafından Onaylandı olarak yeniden alınabildiğini doğrular (AC-16). testCancellationOnCheckInDayIsRejected giriş '
        . 'günü iptali reddeder; ReservationServiceRulesTest::testCancellingAnExpiredHoldMarksItExpiredInsteadOfCancelled süresi '
        . 'dolmuş kaydın İptal yerine Süresi Doldu olduğunu sınar. Hata durumunda önceki durumda kalma (CS-07) ayrı bir '
        . 'testle doğrulanmaz; MySqlConcurrencyTest::testHostApprovalVersusCustomerCancellationOnlyOneWins eşzamanlı '
        . 'onay/iptalde tek kazananı gösterir.',
    'FR-18' => 'ParallelReservationTest::testT05FiftyParallelRequestsCreateExactlyOneReservation 50 paralel süreçte tam 1 başarı, 49 '
        . 'çakışma, 1 rezervasyon, 3 gece kaydı ve boş tutarlılık denetimi bekler; '
        . 'testT05bWithAppChecksDisabledTheUniqueConstraintAloneAllowsOnlyOne uygulama kontrolleri kapalıyken yalnızca UNIQUE ile '
        . '1 başarı ve 49 UNIQUE reddi (eszamanlilik grubunda, varsayılan koşuda hariç). '
        . 'testT06PartialOverlapOneWinsBackToBackBothWin kısmi kesişmede 1, ardışık aralıkta 2 başarı bekler. '
        . 'ReservationRepositoryContractTest::testSameNightCannotBeStoredTwice ve JsonDatabaseTest::testUniqueUnitNightIsEnforced '
        . 'aynı gecenin ikinci kez yazılamadığını sınar. Kural bozma deneyleri: gece-benzersizligi 3 test, yari-acik-aralik '
        . '2 test kırar.',
    'FR-19' => 'ManagementFeaturesTest::testFavoritesCanBeAddedAndRemoved toggle ile ilanın favorilere girdiğini (true), tekrar '
        . 'çağrıda çıktığını (false) ve listenin boşaldığını sınar; WebTest::testFavoriteIsToggledWithoutPageReload '
        . 'aynı işlemi sayfa yenilenmeden yalnızca düğme HTML\'i dönerek doğrular. Aynı ilanın ikinci kez eklenmemesi '
        . '(bileşik anahtar) için ayrı bir veritabanı testi okunmadı.',
    'FR-20' => 'ManagementFeaturesTest::testHostCreatesPropertyWithUnitsBookingModeAndPolicy ilan sahibi rolündeki kullanıcının ilan '
        . 've birim oluşturabildiğini doğrular. Müşteri rolünün aynı isteğinin reddi (AC-07) bu testte değil, '
        . 'WebTest::testRolesAreEnforcedOnTheServer içinde yalnızca /panel için 403 olarak sınanır; POST ilan oluşturma yolu '
        . 'için ayrı test yok.',
    'FR-21' => 'ManagementFeaturesTest::testHostCanEditAndDeleteOnlyOwnProperty başkasının ilanını düzenleme ve silme girişiminin '
        . 'ForbiddenException aldığını, ilan adının değişmediğini ve sahibin güncellemesinin geçtiğini doğrular. '
        . 'Pasife alınan ilanda mevcut rezervasyonların değişmemesi ve gelecekte Onaylandı rezervasyonu olan ilanın '
        . 'silinmesinin reddi için otomatik test okunmadı; yalnızca sahiplik kısmı sınanır (zayıf kapsam).',
    'FR-22' => 'ReservationFlowTest::testT09HostCannotCloseReservedNights rezervasyonlu geceleri kapatma isteğinin ValidationException '
        . 'ile ve mesajda "RZ-" numarasıyla reddedildiğini, boş 12-14 Kasım geceleri için 3 kapalı gece oluştuğunu ve bu '
        . 'gecelerin müsait olmadığını sınar. BookingConflictServiceTest::testClosedNightsBlockBookingButNotOtherUnits '
        . 'kapalı gecenin yalnızca o birimi engellediğini; PricingServiceTest::testCalendarExceptionOverridesSeasonAndWeekend '
        . 'özel fiyatın (2.000 TL) sezon ve hafta sonu farkını ezdiğini doğrular. '
        . 'WebTest::testUnknownChoiceValuesAreRejectedInsteadOfDefaulted (H-08) geçersiz takvim durumunun kaydı '
        . 'değiştirmediğini gösterir.',
    'FR-23' => 'ReservationFlowTest::testHostApproveAndRejectWithFullRefund onaylı modda ödenen talebin onaylanıp Onaylandı '
        . 'olduğunu, reddedilenin Reddedildi olduğunu, gecelerinin serbest kaldığını ve tutarın tamamının iade edildiğini '
        . 'sınar. testCs10HostCannotApproveAfter24Hours +25 saat sonra onayın "süresi doldu" hatası verdiğini ve kaydın '
        . 'Süresi Doldu olduğunu doğrular. ReservationServiceRulesTest::testHostApprovalRules ve testHostRejectionRules anında '
        . 'moddaki, ödemesiz veya süresi dolmuş taleplerin işlem kurallarını sınar. Başka sahibin rezervasyonunu yönetme '
        . 'reddi (AC-07) için bu testlerde ayrı doğrulama okunmadı.',
    'FR-24' => 'ReservationFlowTest::testReviewOnlyForCompletedStayAndOnlyOnce Tamamlanmamış konaklamaya yorumun reddedildiğini, '
        . 'zamanlanmış görev sonrası kabul edildiğini ve aynı rezervasyona ikinci yorumun ValidationException aldığını '
        . 'doğrular. MySqlSchemaErTest::testReviewRatingOutsideOneToFiveIsRejectedWith3819 puan 0 ve 6\'nın veritabanında '
        . 'reddedildiğini, 5\'in kabul edildiğini sınar (yalnızca MySQL kipinde). '
        . 'DemoSeederTest::testEveryPropertyHasSeveralReviewsFromCompletedStays örnek verideki her yorumun Tamamlandı '
        . 'rezervasyona ve aynı müşteriye bağlı olduğunu gösterir.',
    'FR-25' => 'ManagementFeaturesTest::testAdminModerationHidesReviewAndRecordsTheReason yöneticinin yorumu Gizlendi yaptığını, '
        . 'yorumun ilanda artık görünmediğini ve denetim kaydında actor_id = yönetici ile nedenin ("Kişisel bilgi '
        . 'içeriyor") yazıldığını doğrular. Yönetici dışı rollerin işlemi yapamaması bu testte sınanmaz (rota '
        . 'erişimi FR-05 testleriyle).',
    'FR-26' => 'ManagementFeaturesTest::testImportantEventsCreateNotificationsForBothSides rezervasyon oluşturulunca müşteri ve ilan '
        . 'sahibi için birer okunmamış bildirim, ret sonrası müşteriye ikinci bildirim olduğunu ve markAllRead sonrası '
        . 'sayının 0 olduğunu doğrular. ComplaintFlowTest::testComplaintLandsInTheAdminInboxAndNotifiesEveryActiveAdmin '
        . 'şikâyette her aktif yönetici için bildirim oluştuğunu; '
        . 'testAdminAnswerReachesTheSenderAndMyComplaintsShowsOnlyOwnComplaints yönetici yanıtının göndericiye ulaştığını '
        . 'sınar. Tüm olay türleri (onay, iptal, süre dolumu) tek tek sınanmaz.',
    'FR-27' => 'ComplaintFlowTest::testComplaintLandsInTheAdminInboxAndNotifiesEveryActiveAdmin şikâyetin Yeni durumuyla yönetici '
        . 'kutusunda listelendiğini, testComplaintMustNameAPropertyOrReservation ilan/rezervasyon belirtilmeyen şikâyetin "ilan" '
        . 'hatası aldığını, testPropertyMustMatchTheReservation (H-10) uyuşmayan ilanın reddedilip kayıt oluşmadığını '
        . 'doğrular. ManagementFeaturesTest::testComplaintIsCreatedAndResolvedByAdmin kısa metnin reddini ve yöneticinin '
        . 'çözüldü + not kaydını sınar; testSubmittingFromTheWebRedirectsToMyComplaints web akışını kapsar.',
    'FR-28' => 'ReservationFlowTest::testCs11AdminRemovalCancelsFutureReservationsWithFullRefund yöneticinin nedenle (Kural ihlali '
        . 'tespit edildi) ilanı kaldırdığını, ilan durumunun Kaldırıldı olduğunu ve kaldırılan ilana yeni rezervasyonun '
        . 'ValidationException aldığını doğrular. Nedensiz kaldırmanın reddi ve ilanın aramada çıkmaması için ayrı '
        . 'otomatik test okunmadı (kısmi).',
    'FR-29' => 'ManagementFeaturesTest::testAdminRestrictsAccountOnlyWithAReason nedensiz ("yok") kısıtlamanın reddedildiğini, '
        . 'nedenli kısıtlamanın hesabı Kısıtlı yaptığını ve denetim kaydına nedenin yazıldığını; '
        . 'AuthServiceTest::testRestrictedAccountCannotLogIn kısıtlı hesabın giremediğini sınar. Yönetici olmayan rolün '
        . 'işlemi yapamaması WebTest::testRolesAreEnforcedOnTheServer içinde yalnızca /yonetim erişimi olarak sınanır.',
    'FR-30' => 'ReportServiceTest::testOccupancyAndNetRevenueMatchManualCalculation elle hesaplanmış kasım verisinde doluluğu 8/60 '
        . 'gece = %13,33 (1333 baz puan), net geliri 10.000,00 TL, rezervasyon sayısını 4, ilan sahibi için tek ilan, yönetici '
        . 'için 18 dolu gece ve 2 ilan olarak doğrular. testReportRowsJoinReservationsWithTheirPayments JOIN\'li reportRows '
        . 'sorgusunun ödeme/iade (3.000, 2.000/2.000 TL, LEFT JOIN ile ödemesiz satır) ve sahip süzgecini sınar. '
        . 'MySqlQueryIndexTest::testReportSqlFileComputesHandCalculatedOccupancyAndNetRevenue SQL dosyasını aynı elle hesapla '
        . '(A: 10 gece, 10.000 TL; B: 6.500 TL) ve ...MatchesRepositoryReportRowsAndReportService depo/servis sonucuyla '
        . 'karşılaştırır; WebTest::testAdminCanExportReportAsCsv CSV dışa aktarımını sınar.',
    'FR-31' => 'ManagementFeaturesTest::testUserUpdatesOwnProfile ad ve soyad güncellemesini ve boş adın reddini; '
        . 'AuthServiceTest::testChangePasswordRequiresCurrentPassword yanlış mevcut parolanın reddini ve doğru parolayla '
        . 'değişimi doğrular. Rol alanı güncelleme imzasında yer almaz (yalnızca ad/soyad); rol değiştirme isteğinin '
        . 'reddi için ayrı otomatik test yok.',
    'FR-32' => 'ReservationFlowTest::testCustomerSeesOnlyOwnReservations rezervasyonu müşteri ve ilgili ilan sahibinin '
        . 'görebildiğini, başka müşterinin ForbiddenException aldığını sınar. '
        . 'WebTest::testReservationStatusIsServedAsJsonToAllowedUsersOnly durum JSON ucunda oturumsuz 401, başka müşteri 403 '
        . '(yanıtta rezervasyon numarası geçmez), olmayan numara 404 olduğunu doğrular. Başka ilanın sahibinin erişimi '
        . 'ayrıca sınanmaz.',
    'FR-33' => 'ReservationFlowTest::testT07FailureWhileWritingNightsRollsBackEverything gece yazımında UNIQUE ihlali oluşturulunca '
        . 'yeni rezervasyonun geri alındığını (yalnızca hayalet kayıt kalır), kalemlerin ve gecelerin yazılmadığını '
        . 'doğrular; JsonDatabaseTest::testExceptionRollsBackTheWholeTransaction JSON\'da hata sonrası hiçbir dosyanın '
        . 'yazılmadığını, MySqlConcurrencyTest::testUniqueViolationDuringNightWriteRollsBackReservationNightsAndCharges '
        . 'MySQL\'de rezervasyon, gece ve ücret kalemlerinin hepsinin geri alındığını sınar. MySQL kilit ve transaction '
        . 'testleri (MySqlStorageTest::testLockUnitOutsideATransactionIsAProgrammingError, '
        . 'testLockWaitTimeoutIsRetriedTwiceThenReportedAsBusy) yalnızca MySQL kipinde çalışır.',
    'FR-34' => 'ReservationFlowTest::testT03LazyExpiryFreesNightsForNewRequest 11 dakika sonra zamanlanmış görev çalışmadan aynı '
        . 'gecelere yeni isteğin Beklemede kabul edildiğini, eski kaydın Süresi Doldu olduğunu ve gecelerinin silindiğini '
        . 'doğrular. testFr40ScheduledTaskCompletesStaysAndExpiresHolds görevin 1 süresi dolan bekletmeyi işlediğini; '
        . 'testPaymentAfterExpiryIsRejectedAndHoldExpires süre sonrası ödemenin reddini sınar. '
        . 'LoggingAndAuditTest::testHoldExpiresExactlyAtServerTime expires_at\'tan 1 sn önce geçerli, 1 sn sonra dolmuş olduğunu '
        . 'gösterir. Kural bozma deneyi suresi-dolan-bekletme 7 testi kırar.',
    'FR-35' => 'ReservationFlowTest::testT04SameIdempotencyKeyCreatesOneReservation aynı anahtarla ikinci isteğin duplicate = true ile '
        . 'aynı rezervasyon numarasını döndürdüğünü ve toplam kayıt sayısının 1 kaldığını doğrular. '
        . 'ReservationServiceRulesTest::testSameFormKeyFromAnotherCustomerIsForbidden başka müşterinin aynı anahtarı '
        . 'kullanmasının ForbiddenException aldığını sınar.',
    'FR-36' => 'ReservationFlowTest::testConflictIsRejectedWithAlternativesAndNoRecord çakışmada ConflictException, en çok 3 '
        . 'alternatif, mesajda başka müşterinin e-postasının bulunmaması ve kayıt sayısının değişmemesini doğrular. '
        . 'BookingConflictServiceTest::testAlternativesHaveSameLengthAndAreFree tam 3 alternatifin aynı uzunlukta ve boş '
        . 'olduğunu; WebTest::testAvailabilityApiOffersAlternativesForBookedDates API\'nin en çok 3 alternatif döndürdüğünü, '
        . 'testUnavailableAnswerNamesTheTakenNights dolu geceleri listelediğini sınar.',
    'FR-37' => 'ReservationFlowTest::testCs09FailedPaymentKeepsPendingThenRetryConfirms başarısız ödemeden sonra durumun Beklemede '
        . 'kaldığını, yeniden denemede Onaylandı olduğunu; testPaymentAfterExpiryIsRejectedAndHoldExpires süre dolunca '
        . 'ödemenin reddedildiğini ve kaydın Süresi Doldu olduğunu doğrular. '
        . 'ReservationServiceRulesTest::testPaymentIsTakenOnlyOnceAndOnlyForPendingReservations ikinci ödemenin reddini ve 2 '
        . 'Payment kaydı olduğunu sınar; MySqlSchemaErTest::testPaymentRefundGreaterThanAmountIsRejectedWith3819 iade > tutar '
        . 'durumunu veritabanında reddeder. Kart numarası sütunu olmadığı şema tasarımıyla sağlanır, bunu doğrudan '
        . 'sınayan ayrı bir test yok.',
    'FR-38' => 'ManagementFeaturesTest::testHostCreatesPropertyWithUnitsBookingModeAndPolicy ilan sahibinin Onaylı mod ve Katı '
        . 'politikayı seçtiğini, ilan detayında bu değerlerin ve "Katı" politika metninin göründüğünü doğrular. '
        . 'RefundServiceTest::testSnapshotPolicyIsUsedNotTheCurrentPropertyPolicy iade hesabının rezervasyon anındaki '
        . 'politikayla (Esnek, %100) yapıldığını göstererek sonradan değişen politikanın mevcut rezervasyonu '
        . 'etkilemediğini sınar.',
    'FR-39' => 'ReservationFlowTest::testCs11AdminRemovalCancelsFutureReservationsWithFullRefund gelecek rezervasyonun İptal Edildi '
        . 'olduğunu, iade tutarının toplam fiyata eşit (%100) olduğunu, iptal sayısının 1 olduğunu ve kaldırma sonrası '
        . 'yeni rezervasyon isteğinin reddedildiğini doğrular. '
        . 'ReservationServiceRulesTest::testAdminRemovalSkipsPastStaysAndExpiresStaleHolds girişi geçmiş konaklamaya '
        . 'dokunulmadığını, süresi dolmuş bekletmenin Süresi Doldu olduğunu sınar. Etkilenen müşterilere bildirim '
        . 'oluştuğu bu testlerde ayrıca doğrulanmaz; '
        . 'SyntheticDataSeederTest::testRolesAndAdminAndPaymentScenariosAreRepresented örnek verideki kaldırılmış ilanın '
        . 'gelecek rezervasyonlarının kalmadığını ve yönetici iptallerinde iadenin ödenene eşit olduğunu sınar.',
    'FR-40' => 'ReservationFlowTest::testFr40ScheduledTaskCompletesStaysAndExpiresHolds çıkışı geçmiş Onaylandı kaydın görev '
        . 'sonrası Tamamlandı olduğunu, gece kayıtlarının silindiğini ve sonuç olarak completed = 1, expired = 1 '
        . 'döndüğünü doğrular. Çıkış tarihi gelmemiş kayıtların değişmediği bu testte ayrıca iddia edilmez; '
        . 'ReservationServiceRulesTest::testInvalidTransitionFromInconsistentDataIsRejectedAndAudited tamamlama yolunun geçersiz '
        . 'geçişi reddettiğini gösterir.',
    'FR-41' => 'ManagementFeaturesTest::testAdminModerationHidesReviewAndRecordsTheReason denetim kaydında işlemi yapanın, nedenin '
        . '(BR-10) yazıldığını; ReservationServiceRulesTest::testInvalidTransitionFromInconsistentDataIsRejectedAndAudited '
        . 'reddedilen geçiş denemesinin gecersiz_gecis olarak kaydedildiğini; '
        . 'MySqlConcurrencyTest::testHostApprovalVersusCustomerCancellationOnlyOneWins yalnızca bir durum geçişi kaydı '
        . 'kaldığını doğrular. SyntheticDataSeederTest::testRolesAndAdminAndPaymentScenariosAreRepresented örnek veride hesap '
        . 'durumu, yorum denetimi, şikâyet ve ilan kaldırma denetim kayıtlarının yönetici kimliğiyle var olduğunu sınar. '
        . 'Sistem işlemlerinde boş işlemi yapan alanı için ayrı iddia okunmadı.',
    'FR-42' => 'ManagementFeaturesTest::testHostCreatesPropertyWithUnitsBookingModeAndPolicy iki birimin (Çift Kişilik, Aile) eklenip '
        . 'ilanda 2 birim ve en düşük fiyat 1.500,00 TL olarak göründüğünü, aynı adlı (101), kapasitesiz ve fiyatsız '
        . 'birimin ad/kapasite/fiyat hatalarıyla reddedildiğini doğrular. '
        . 'MySqlSchemaErTest::testSampleDataHasEnoughUnitsRoomTypesAndCompletedReviewedReservations örnek veride en az 10 birim ve '
        . '3 oda tipi olduğunu sınar (yalnızca MySQL); oda tipine göre arama FR-07 testindedir.',
    'FR-43' => 'PriceRuleServiceTest::testSameTaxCannotBeAddedTwice aynı vergi adının (boşluk/büyük harf farkıyla) ikinci kez '
        . 'eklenemediğini ve toplamın %10 KDV ile 1.100,00 TL kaldığını, testSameLongStayThresholdCannotBeAddedTwice aynı '
        . 'gece eşiğinin reddini sınar. PricingServiceTest::testHigherPrioritySeasonWins çakışan sezonda yüksek öncelikli '
        . 'kuralı (%50) uyguladığını, testCalendarExceptionOverridesSeasonAndWeekend istisna gecede sezon ve hafta sonunun '
        . 'uygulanmadığını doğrular. Önceliği eşit iki sezon kuralının tanımlanırken hata vermesi için ayrı test '
        . 'okunmadı.',
    'FR-44' => 'PricingServiceTest::testAc23SeasonAndWeekendNightlyBreakdown ve testAc24LongStayDiscountAndTax döküm ve toplamları '
        . '(4.420,00 TL konaklama, 9.523,80 TL), testRoundingIsPerNightAndLinesSumToTotal kalemler toplamı = toplam ve aynı '
        . 'girdinin aynı sonucu verdiğini sınar. WebTest::testAvailabilityApiReturnsNightlyBreakdownAsJson API toplamının '
        . 'PricingService::quote ile eşit ve 3 gecelik dökümlü olduğunu, '
        . 'ReservationFlowTest::testT08SearchAndReservationUseTheSameRule arama fiyatının rezervasyon fiyatına eşit olduğunu '
        . 'doğrular. Kural bozma deneyi hafta-sonu fiyat testlerini kırar.',
    'FR-45' => 'RefundServiceTest::testSrsExampleAmounts ödenen 9.523,80 TL\'de Orta politikada 3 gün kala iade 4.761,90 + kesinti '
        . '4.761,90 TL, Katı 10 gün kala iade 0 olduğunu; testThresholdDays Katı 14 gün %50, 13 gün %0, Orta 5 gün %100, 4 '
        . 've 1 gün %50, Esnek 1 ve 2 gün %100 ve iadenin ödenen tutarı aşmadığını sınar. '
        . 'testSnapshotPolicyIsUsedNotTheCurrentPropertyPolicy anlık politikayı, testFullRefundForHostRejectAdminCancelAndExpiry '
        . '%100 iadeyi, testUnpaidPendingCancellationHasNoRefundOrDeduction ödemesiz iptalde 0 iade/kesinti olduğunu doğrular; '
        . 'giriş günü iptali ReservationFlowTest::testCancellationOnCheckInDayIsRejected ile reddedilir. Kural bozma deneyi '
        . 'iade-orani "Orta 4 gün: %50" testini kırar.',
    'FR-46' => 'PhotoServiceTest::testValidPngIsStoredWithRandomName geçerli PNG\'nin 32 hex rastgele adla image/png olarak '
        . 'saklandığını; testFakeExtensionIsRejected (PNG içeriği .jpg), testFileLargerThanTwoMegabytesIsRejected (2 MB '
        . 'üstü) ve testScriptDisguisedAsImageIsRejected (.png adlı PHP betiği) reddini; '
        . 'testUploadToSomeoneElsesPropertyIsRejected başkasının ilanına yüklemenin ForbiddenException aldığını sınar. '
        . 'testUploadedPhotoIsServedThroughTheFrontController dosyanın web kökü dışından 200 ve doğru Content-Type ile '
        . 'sunulduğunu, olmayan fotoğrafın 404 verdiğini gösterir. Sıralama ve silme için ayrı test okunmadı.',
    'FR-47' => 'AnalyticsRepositoryTest küçük kurguda şehir performansında Trabzon 8 gece/10.000,00 TL sıra 1, Rize sıra 2 ve '
        . 'eşit gelirli Artvin/Ordu sıra 3 (RANK) olduğunu; trendde boş ayların 0 olduğunu, ilk ayın LAG değerinin null '
        . 'olduğunu; iptal oranında en az rezervasyon eşiğinin (3 ve 4) ilanları elediğini; müşteri segmentinde harcama '
        . 'sırasını, NTILE çeyreklerini ve çeyreğin LIMIT\'ten önce hesaplandığını doğrular. AnalyticsServiceTest '
        . 'değişimi baz puan olarak (+%50 = 5000, önceki ay 0 ise null), iptal oranı sıralamasını (oran, sonra iptal '
        . 'sayısı, sonra ilan kimliği, en çok 3) ve dönem doğrulamasını sınar. '
        . 'MySqlAnalyticsTest::testJsonAndMySqlRepositoriesReturnTheSameResultsOnSeededData üç dönemde JSON ve MySQL '
        . 'sonuçlarının eşit olduğunu, testSqlFilesProduceTheSameRowsAsTheRepositoryQueries database/sorgular/analiz-*.sql '
        . 'dosyalarının depo sorgularıyla aynı satırları verdiğini, testQueriesUseJoinsGroupByAndWindowFunctions '
        . 'RANK/LAG/NTILE, JOIN, GROUP BY ve EXPLAIN\'de indeks kullanımını doğrular (yalnızca MySQL kipinde). '
        . 'AnalyticsWebTest::testAdminReportShowsAllFourAnalyses dört bölümün sayfada olduğunu ve @evotel.test e-postasının '
        . 'görünmediğini, testCustomerAndHostCannotOpenAdminReport müşteri ve ilan sahibi için /yonetim/rapor 403 olduğunu '
        . 'gösterir. Eşiklerin config\'ten (analiz_*) geldiği AnalyticsServiceTest\'te sahte depoya iletilen değerlerle (en az 3, '
        . 'ilk 3) dolaylı sınanır.',
];
