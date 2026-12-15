<?php

declare(strict_types=1);

// NFR ve BR kodları için "Neden bu testler?" gerekçeleri (docs/izlenebilirlik.md ve izlenebilirlik-mysql.md kaynağı).
return [
    'BR-01' => 'BookingConflictServiceTest::testDateRulesBr01Br02Br14 aynı gün (10-10) ve çıkışı girişten önce olan aralığı (12-10) reddeder, her '
        . 'ikisinde de cikis alanı hata verir; DateRangeTest::testInvalidDateFormatIsRejected 2026-02-30 gibi var olmayan tarihte '
        . 'InvalidArgumentException bekler. Veritabanı düzeyinde MySqlSchemaErTest::testReservationCheckOutNotAfterCheckInIsRejectedWith3819 '
        . 've MySqlStorageTest::testCheckConstraintRejectsCheckOutBeforeCheckIn, check_out <= check_in satırını CHECK kısıtıyla (hata 3819) '
        . 'geri çevirir; bir gecelik konaklama kabul edilir. Bu, geçersiz aralığın hem uygulamada hem veri katmanında kabul edilmediği '
        . 'ölçütünü karşılar.',
    'BR-02' => 'DateRangeTest::testNightsAreHalfOpen 10-12 Kasım aralığı için nights() değerinin 2, gecelerin 10 ve 11 Kasım olduğunu ve çıkış '
        . 'gününün gece sayılmadığını doğrular; BookingConflictServiceTest::testDateRulesBr01Br02Br14 aynı gün giriş-çıkışı geçersiz sayar. '
        . 'Süre = çıkış - giriş formülü ve aynı gün reddi böylece kanıtlanır.',
    'BR-03' => 'BookingConflictServiceTest::testCapacityInactivePropertyAndOwnListing, kapasiteyi aşan 3 kişilik isteği ValidationException ile '
        . 'reddeder ve hata kisi alanında çıkar. Kapasiteyi tam dolduran istek için ayrı bir sınır testi yoktur; kural yalnızca aşım yönünde '
        . 'ölçülür.',
    'BR-04' => 'BookingConflictServiceTest::testClosedNightsBlockBookingButNotOtherUnits, bir birimin 11 Kasım gecesi kapatılınca o birimin 10-12 '
        . 'aralığının dolu, aynı ilandaki 2 numaralı birimin aynı aralığının müsait olduğunu doğrular. '
        . 'ReservationRepositoryContractTest::testOverlapQueryUsesHalfOpenInterval da başka birimin kaydının sorguya karışmadığını (boş küme) '
        . 'iki depoda ölçer; müsaitlik oda tipine değil tekil birime bağlıdır.',
    'BR-05' => 'ReservationFlowTest::testCs09FailedPaymentKeepsPendingThenRetryConfirms anında modda başarısız ödemenin rezervasyonu Beklemede '
        . 'bıraktığını, başarılı ödemeden sonra Onaylandı olduğunu gösterir. '
        . 'ReservationServiceRulesTest::testPaymentIsTakenOnlyOnceAndOnlyForPendingReservations onaylı modda ödemeden sonra durumun Beklemede '
        . '(ilan sahibi onayı bekler) kaldığını, ikinci ödemenin reddedildiğini ve toplam 2 ödeme kaydı olduğunu doğrular; '
        . 'ReservationFlowTest::testApprovalModeHoldsFor24Hours onaylı modda 24 saatlik bekletmeyi ölçer.',
    'BR-06' => 'ManagementFeaturesTest::testHostCreatesPropertyWithUnitsBookingModeAndPolicy ilan detayında Katı politika metninin (policyText) '
        . 'üretildiğini, WebTest::testPropertyDetailShowsUnitsPolicyAndBookingMode ise /ilan/1 sayfasının HTML çıktısında iptal politikası '
        . 'etiketinin ve birimlerin göründüğünü doğrular. Rezervasyon onay adımında (önizleme sayfası) iptal koşulunun gösterimi için ayrı '
        . 'bir otomatik test bulunmaz; availability API yanıtının iptal_kosulu alanı BR-07 testinde dolu doğrulanır.',
    'BR-07' => 'WebTest::testAvailabilityApiReturnsNightlyBreakdownAsJson 3 gecelik sorguda geceler dizisinde 3 kalem ve toplam tutarın '
        . 'PricingService hesabıyla aynı olduğunu doğrular; ReservationFlowTest::testPriceChangeRequiresReconfirmation, onay ekranından sonra '
        . 'kural değişirse PriceChangedException ile yeni dökümün istendiğini ve hiç kayıt oluşmadığını ölçer. Böylece toplam kalemleriyle '
        . 'gösterilir ve değişince yeniden onay alınır.',
    'BR-08' => 'ManagementFeaturesTest::testHostCanEditAndDeleteOnlyOwnProperty başka bir ilan sahibinin düzenleme ve silme girişiminin '
        . 'ForbiddenException aldığını, ilan adının değişmediğini gösterir; ReservationFlowTest::testOtherHostCannotManageReservation, başka '
        . 'ilan sahibinin onay denemesini ForbiddenException ile reddeder. Sahiplik kuralı hem ilan hem rezervasyon yönetiminde sunucuda '
        . 'ölçülür.',
    'BR-09' => 'ReservationFlowTest::testReviewOnlyForCompletedStayAndOnlyOnce, tamamlanmamış konaklamaya yorumu ValidationException ile reddeder; '
        . 'saat 4 Kasım 13:00 yapılıp zamanlanmış görev çalışınca (Tamamlandı) yorum kabul edilir. Doğrulanmış (ödenmiş) rezervasyon koşulu '
        . 'bu testte kuruludur.',
    'BR-10' => 'ManagementFeaturesTest::testAdminRestrictsAccountOnlyWithAReason, 3 harflik gerekçeyle hesap kısıtlamasının reddedildiğini, '
        . 'geçerli gerekçenin denetim kaydında reason olarak saklandığını; testAdminModerationHidesReviewAndRecordsTheReason yorum gizlemede '
        . 'yönetici kimliği ve gerekçenin denetim kaydına yazıldığını doğrular. testComplaintIsCreatedAndResolvedByAdmin şikayetin çözümünde '
        . 'yönetici notunun saklandığını ölçer.',
    'BR-11' => 'DateRangeTest::testSrsOverlapTable SRS çakışma tablosunun 8 satırını (12-14 ve 08-10 çakışmaz; 09-11, 11-13, 10-12, 09-13, 10-11 '
        . 'çakışır; 12-12 geçersiz) iki yönlü doğrular. ReservationRepositoryContractTest::testOverlapQueryUsesHalfOpenInterval aynı kuralı '
        . 'JSON ve MySQL depolarında sınar; ReservationFlowTest::testConflictIsRejectedWithAlternativesAndNoRecord kesişen istekte '
        . 'ConflictException, en çok 3 alternatif ve değişmeyen kayıt sayısı gösterir. docs/kural-bozma-deneyi.md yari-acik-aralik deneyinde '
        . 'kuralı bozmak bu testlerden ikisini kırar.',
    'BR-12' => 'ReservationRepositoryContractTest::testOnlyPendingAndConfirmedReservationsAreReturned İptal, Ret, Süresi Doldu ve Tamamlandı '
        . 'kayıtlarının çakışma sorgusunda boş döndüğünü, Beklemede kaydın bulunduğunu; '
        . 'BookingConflictServiceTest::testCancelledReservationDoesNotBlock aynı dört durumun müsaitliği engellemediğini ve '
        . 'ReservationStateTest::testOnlyPendingAndConfirmedHoldNights tüm durumlar için holdsNights() sonucunun yalnızca Beklemede ve '
        . 'Onaylandı için true olduğunu doğrular. testExpiredHoldDoesNotBlockEvenBeforeCleanup expires_at - 1 sn engeller, +1 sn engellemez; '
        . 'kural-bozma deneyi suresi-dolan-bekletme kuralı bozulunca 7 test kırılır.',
    'BR-13' => 'ReservationFlowTest::testBackToBackStaysAreAllowed 10-12 Kasım dolu birimde 12-14 ve 08-10 rezervasyonlarının Onaylandı olarak '
        . 'alındığını; BookingConflictServiceTest::testCheckOutDayIsFreeForTheNextGuest aynı durumda 12-14 ve 08-10 müsait, 11-13 dolu '
        . 'olduğunu gösterir. ParallelReservationTest::testT06PartialOverlapOneWinsBackToBackBothWin eşzamanlı isteklerde arka arkaya iki '
        . 'rezervasyonun ikisinin de kazandığını (2 OK) ölçer (eszamanlilik grubu, varsayılan çalıştırmada hariç). Kural-bozma deneyi '
        . 'yari-acik-aralik bu kuralı bozunca 2 test kırar.',
    'BR-14' => 'BookingConflictServiceTest::testDateRulesBr01Br02Br14 dün için girişi reddeder, bugün için kabul eder, 1 Kasım - 2 Aralık (31 '
        . 'gece) aralığını ve 2027-11-02 girişini (365 günden ileri) reddeder; SettingsTest::testConfiguredNumbersMatchTheSrs '
        . 'yapılandırmadaki 30 gece ve 365 gün değerlerini SRS ile eşler. '
        . 'SyntheticDataSeederTest::testAmountsStatusesAndTimestampsFollowTheBusinessRules örnek verideki her rezervasyonun en çok 30 gece '
        . 'olduğunu denetler.',
    'BR-15' => 'ReservationFlowTest::testCreateStoresPendingHoldWithNightsChargesAndNumber anında modda expires_at değerinin kayıt anı + 10 '
        . 'dakika, testApprovalModeHoldsFor24Hours onaylı modda + 24 saat olduğunu doğrular; '
        . 'LoggingAndAuditTest::testHoldExpiresExactlyAtServerTime bitişin 10:10:00 olduğunu, +9 dk 59 sn de engellediğini, +10 dk 1 sn sonra '
        . 'engellemediğini ölçer. testPaymentAfterExpiryIsRejectedAndHoldExpires ve testCs10HostCannotApproveAfter24Hours süre dolunca ödeme '
        . 've onayın reddedildiğini, durumun Süresi Doldu olduğunu gösterir; SettingsTest 10 dakika ve 24 saat ayarlarını SRS ile eşler. '
        . 'Kural-bozma deneyi suresi-dolan-bekletme 7 testi kırar.',
    'BR-16' => 'ReservationFlowTest::testCreateStoresPendingHoldWithNightsChargesAndNumber kalemler toplamının rezervasyon toplam fiyatına eşit '
        . 'olduğunu; testPriceChangeRequiresReconfirmation (BR-07 altında) kural değişince yeni döküm istendiğini; '
        . 'SyntheticDataSeederTest::testAmountsStatusesAndTimestampsFollowTheBusinessRules tüm sentetik rezervasyonlarda toplam = kalemler '
        . 'toplamı olduğunu doğrular. MySqlAdvancedObjectsTest::testReservationPriceTriggerRejectsTotalPriceChange, total_price değerini +1 '
        . 'değiştiren UPDATE komutunun tetikleyiciyle reddedildiğini ve not alanının güncellenebildiğini gösterir. Kuralın sonradan '
        . 'değişmesinin mevcut rezervasyon tutarını etkilemediği için ayrı bir uçtan uca test yoktur; saklı kalemler ve tetikleyici dolaylı '
        . 'kanıttır.',
    'BR-17' => 'RefundServiceTest::testThresholdDays veri sağlayıcısıyla Esnek 1 ve 2 gün %100, Orta 5 gün %100, 4 ve 1 gün %50, Katı 14 gün %50 '
        . 've 13 gün %0 eşiklerini, iade + kesinti = ödenen ve iade <= ödenen koşullarıyla doğrular. testSrsExampleAmounts 9.523,80 TL için '
        . 'Orta 3 gün kala iade 4.761,90, kesinti 4.761,90 verir. Kural-bozma deneyi iade-orani eşiği bir gün kaydırınca (Orta 4 gün) testi '
        . 'kırar; sentetik veri testi iptallerin girişten önce olduğunu da denetler.',
    'BR-18' => 'ReservationFlowTest::testCancellationOnCheckInDayIsRejected, giriş günü (3 Kasım 09:00) iptali ValidationException ile reddeder; '
        . 'RefundServiceTest::testCheckInDayAndFinalStatesCannotBeCancelled giriş günü, giriş sonrası ve Tamamlandı durumunda izin '
        . 'verilmediğini (allowed = false) doğrular. ReservationServiceRulesTest::testCancellingAnExpiredHoldMarksItExpiredInsteadOfCancelled '
        . 'süresi dolmuş bekletmenin iptal yerine Süresi Doldu olduğunu gösterir. Bekletme süresi içindeki ödemesiz Beklemede kaydın iadesiz '
        . 'iptali için ayrı bir test yoktur.',
    'BR-19' => 'BookingConflictServiceTest::testCapacityInactivePropertyAndOwnListing, ilan sahibinin kendi ilanına rezervasyonunu '
        . 'ValidationException ile reddeder ve hata ilan alanında çıkar. Testin doğruladığı tek durum budur; sahibin farklı ilana müşteri '
        . 'olarak rezervasyonu ayrıca sınanmamıştır.',
    'BR-20' => 'ReservationFlowTest::testCreateStoresPendingHoldWithNightsChargesAndNumber 3 gecelik rezervasyonun 3 gece kaydı olduğunu ve tüm '
        . 'gece kayıtlarının tek bir unit_id taşıdığını doğrular. Sepet veya çok odalı rezervasyon uç noktası yoktur; bu yüzden olumsuz bir '
        . 'test bulunmaz.',
    'BR-21' => 'ReservationFlowTest::testReviewOnlyForCompletedStayAndOnlyOnce, aynı rezervasyon için ikinci yorumu ValidationException ile '
        . 'reddeder (ilk yorum kabul edilmiştir). 1-5 aralığı dışındaki puanların reddi bu testte sınanmaz; veritabanında '
        . 'uq_reviews_reservation tekilliği ayrıca sağlar.',
    'BR-22' => 'ReservationFlowTest::testT09HostCannotCloseReservedNights, rezervasyonlu 10-12 Kasım geceleri kapsayan 11-15 Kasım kapatma '
        . 'isteğini ValidationException (mesajda RZ- numarası) ile reddeder, rezervasyonsuz 12-14 Kasım aralığını kapatır (3 kayıt) ve '
        . 'kapatılan gecenin artık müsait olmadığını gösterir. BookingConflictServiceTest::testClosedNightsBlockBookingButNotOtherUnits ve '
        . 'testUnavailableNightsNameOnlyTheTakenNights kapalı gecenin yeni rezervasyonu engellediğini ve dolu gece listesine girdiğini '
        . 'doğrular.',
    'BR-23' => 'PricingServiceTest::testAc23SeasonAndWeekendNightlyBreakdown 9-12 Temmuz 2027 için Cuma ve Cumartesi geceleri 1.560,00, Pazar '
        . 'gecesi 1.300,00 TL ve konaklama toplamı 4.420,00 TL (AC-23) verdiğini doğrular. testBaseOnlyWeekendOnlyAndSeasonOnly, '
        . 'testSeasonBoundaryNightsAreInclusive ve testCalendarExceptionOverridesSeasonAndWeekend yalnız temel, yalnız hafta sonu, yalnız '
        . 'sezon, sezon sınır geceleri ve takvim istisnasının kesin fiyat olması durumlarını ayrı ayrı sınar. Kural-bozma deneyi hafta-sonu '
        . '(Cuma-Cumartesi yerine Cumartesi-Pazar) 5 testi kırar.',
    'BR-24' => 'PricingServiceTest::testAc24LongStayDiscountAndTax 12-19 Temmuz 2027 için konaklama 9.620,00, indirim -962,00 (ayrı eksi kalem, '
        . '%10), vergi 865,80 (indirimli tutar üzerinden) ve toplam 9.523,80 TL (AC-24) verdiğini doğrular. testLongStayThresholds 6 gecede '
        . 'indirim yok, 7 gecede %10, 28 gecede en yüksek eşik %20 olduğunu; '
        . 'PriceRuleServiceTest::testSameLongStayThresholdCannotBeAddedTwice aynı eşiğin ikinci kez eklenemeyeceğini gösterir. Kural-bozma '
        . 'deneyi uzun-konaklama (en düşük eşik seçimi) 28 gecelik testi kırar.',
    'BR-25' => 'PricingServiceTest::testRoundingIsPerNightAndLinesSumToTotal, 333,33 TL x 1,3 x 1,2 için Cuma gecesinin 519,99 TL (kuruşa '
        . 'yuvarlanmış) olduğunu, kalemler toplamının toplam fiyata ve gece toplamlarının konaklama tutarına eşit olduğunu ve aynı girdinin '
        . 'aynı sonucu verdiğini doğrular. MoneyTest yarıdan yukarı yuvarlamayı (5/2 = 3, 9/4 = 2, -5/2 = -3), 12,345 gibi geçersiz ondalığın '
        . 'reddini ve metin dönüşümünü (9.523,80 TL) sınar. Kural-bozma deneyi hafta-sonu bu hesabı bozunca ilgili testi kırar.',
    'BR-26' => 'PricingServiceTest::testHigherPrioritySeasonWins, 12 Temmuz için iki sezonun (Yaz %30 öncelik 1, Festival %50 öncelik 2) kapsadığı '
        . 'gecede 1.500,00 TL (yüksek öncelik), 13 Temmuzda 1.300,00 TL verdiğini doğrular. Eşit öncelikte ilan sahibine hata gösterilmesi '
        . 'kodda (PriceRuleService) vardır ancak bunu sınayan otomatik test yoktur.',
    'BR-27' => 'RefundServiceTest::testSrsExampleAmounts, 9.523,80 TL ödemede Orta politika ve 3 gün kala iade 4.761,90 ve kesinti 4.761,90; Katı '
        . 'politika ve 10 gün kala iade 0 ve kesinti 9.523,80 sonucunu doğrular; testThresholdDays her eşikte iade + kesinti = ödenen ve iade '
        . '<= ödenen koşulunu, kalan günün giriş - iptal tarihi olduğunu (daysLeft) denetler.',
    'BR-28' => 'RefundServiceTest::testFullRefundForHostRejectAdminCancelAndExpiry tam iadenin ödenen tutara eşit ve kesintinin 0 olduğunu; '
        . 'ReservationFlowTest::testHostApproveAndRejectWithFullRefund ilan sahibi reddinde iade edilen tutarın toplam fiyata eşit ve '
        . 'gecelerin serbest olduğunu; testCs11AdminRemovalCancelsFutureReservationsWithFullRefund yönetici ilan kaldırmada gelecekteki '
        . 'rezervasyonun iptal edildiğini ve %100 iade yapıldığını; testCs10HostCannotApproveAfter24Hours süre dolumunda refundAmount '
        . 'değerinin toplam fiyata eşit olduğunu doğrular.',
    'BR-29' => 'ReservationFlowTest::testCreateStoresPendingHoldWithNightsChargesAndNumber, rezervasyonun cancellationPolicy alanında oluşturma '
        . 'anındaki politikanın (Orta) saklandığını; RefundServiceTest::testSnapshotPolicyIsUsedNotTheCurrentPropertyPolicy iade hesabının '
        . 'rezervasyondaki Esnek anlık görüntüyle (%100) yapıldığını doğrular. İlan politikası sonradan değiştirilince mevcut rezervasyonun '
        . 'etkilenmediğini uçtan uca gösteren test yoktur; iade servisi ilan politikasını hiç okumaz.',
    'BR-30' => 'ReportServiceTest::testOccupancyAndNetRevenueMatchManualCalculation Kasım 2026 için (8 dolu gece) / (2 birim x 30 gece) = %13,33, '
        . 'net gelir 5.000 + 5.000 + 2.000 - 2.000 iade = 10.000 TL, 4 rezervasyon ve ilan sahibinin yalnız kendi ilanını görmesi sonucunu '
        . 'elle hesapla eşler; testReportRowsJoinReservationsWithTheirPayments JOIN sorgusunda ödemesiz kaydın da (LEFT JOIN) geldiğini '
        . 'gösterir. MySqlQueryIndexTest::testReportSqlFileComputesHandCalculatedOccupancyAndNetRevenue SQL dosyasının dolu gece 10, net '
        . 'gelir 10.000 TL ve 6.500 TL sonuçlarını, testReportSqlFileMatchesRepositoryReportRowsAndReportService dosya, depo ve servisin aynı '
        . 'değerleri (%22,22 toplam doluluk) verdiğini doğrular; MySqlAdvancedObjectsTest saklı yordamın reportRows sonucuyla eşitliğini ve '
        . 'DateRangeTest::testOverlapNightsForReports dönemle kesişen gece sayısını (2 ve 0) sınar.',
    'NFR-01' => 'ParallelReservationTest::testNfr01FiftyConcurrentSearchesStayUnderThreeSecondsAtP95, örnek veriyi yükleyip 50 paralel süreçle '
        . 'arama yapar, her aramada en az 1 müsait ilan bulunduğunu ve %95. yüzdelik süresinin 3000 ms altında olduğunu doğrular; test '
        . 'eszamanlilik grubundadır, varsayılan phpunit çalıştırmasında hariçtir ve yerel makinede ölçer. SRS yük testi ölçütünü (50 '
        . 'eşzamanlı kullanıcı, p95 < 3 sn) doğrudan karşılar.',
    'NFR-02' => 'AuthServiceTest::testRegisterStoresPasswordHashNotPlainText parolanın password_verify ile doğrulanan özet olarak saklandığını ve '
        . 'ham depo içeriğinde düz metin parola bulunmadığını; testResetTokenIsSingleUseAndExpiresAfter60Minutes sıfırlama jetonunun 64 '
        . 'karakter, depoda yalnız özet olarak saklandığını, ikinci kullanımda ve 61 dakika sonra reddedildiğini; '
        . 'LoggingAndAuditTest::testPasswordsAndResetTokensNeverReachTheLog günlükte parola ve jeton bulunmadığını doğrular. Kod incelemesi '
        . 'ölçütü (password_hash kullanımı) testlerle desteklenir.',
    'NFR-03' => 'WebTest::testRolesAreEnforcedOnTheServer müşterinin /panel ve /yonetim, ilan sahibinin /yonetim sayfasında 403 aldığını, yetkili '
        . 'rolün 200 aldığını; testGuestBackgroundRequestGets401InsteadOfARedirect oturumsuz arka plan isteğinde 401, normal formda /giris '
        . 'yönlendirmesi olduğunu; ReservationFlowTest::testOtherHostCannotManageReservation ve '
        . 'WebTest::testReservationStatusIsServedAsJsonToAllowedUsersOnly başka kullanıcının rezervasyonuna işlemin ForbiddenException ve 403 '
        . 'ile reddedildiğini gösterir. Üç rol ve kayıt sahipliği sunucuda ölçülür.',
    'NFR-04' => 'ReservationFlowTest::testCustomerSeesOnlyOwnReservations, ilgili ilan sahibinin rezervasyonu görüp başka bir kullanıcının '
        . 'ForbiddenException aldığını; testConflictIsRejectedWithAlternativesAndNoRecord çakışma mesajında önceki müşterinin e-postasının '
        . 'bulunmadığını; LoggingAndAuditTest::testConflictsExpiriesAndTransitionsAreLoggedWithoutPersonalData günlükte e-posta, ad, telefon '
        . 've rezervasyon numarası bulunmadığını; ReservationServiceRulesTest::testSameFormKeyFromAnotherCustomerIsForbidden başka müşterinin '
        . 'form anahtarıyla erişimin 403 olduğunu doğrular.',
    'NFR-05' => 'ParallelReservationTest::testT05FiftyParallelRequestsCreateExactlyOneReservation 50 paralel istekte tam 1 başarı, 49 çakışma, 1 '
        . 'rezervasyon, 3 gece kaydı ve boş tutarlılık denetimi sonucunu; testT05b uygulama kontrolleri kapalıyken yalnız UNIQUE kısıtıyla 1 '
        . 'başarı ve 49 UNIQUE hatası sonucunu doğrular (eszamanlilik grubu, varsayılan çalıştırmada hariç). MySQL tarafında '
        . 'MySqlStorageTest::testUniqueUnitNightConstraintStopsDoubleBookingEvenWithoutAppRules ikinci kaydın tümüyle geri alındığını, '
        . 'MySqlConcurrencyTest::testHostApprovalVersusCustomerCancellationOnlyOneWins ilan sahibi onayı ile müşteri iptali yarışında yalnız '
        . 'birinin kazandığını, JsonDatabaseTest::testUniqueUnitNightIsEnforced JSON deposunda aynı kısıtı doğrular. Kural-bozma deneyleri '
        . 'gece-benzersizligi 3 testi, kosullu-guncelleme 1 testi kırar.',
    'NFR-06' => 'WebTest::testFormErrorsKeepTheValuesTheUserTyped hatalı formlarda 422 ve girilen değerlerin korunduğunu, '
        . 'AuthServiceTest::testRegisterValidationAndUniqueEmail ad, eposta ve parola hatalarının ilgili alan anahtarlarıyla (ad, eposta, '
        . 'parola) döndüğünü, ReservationServiceRulesTest::testCreateValidatesContactFieldsAndFormKey hatalı iletişim alanlarının alan '
        . 'anahtarıyla bildirildiğini ve kayıt oluşmadığını doğrular; testUnknownChoiceValuesAreRejectedInsteadOfDefaulted geçersiz seçim '
        . 'için Listeden geçerli bir seçenek seçin mesajını ölçer. SRS ölçütündeki 5 kullanıcılı kullanılabilirlik denemesi otomatik test '
        . 'değildir; yalnızca hata mesajı ve alan belirtme kısmı otomatik doğrulanır.',
    'NFR-07' => 'Otomatik test yok. docs/tarayici-test-raporu.md yalnızca Google Chrome ile elle yapılan tarayıcı denemesini kayıt altına alır; '
        . 'Firefox, Edge, Safari ve mobil tarayıcılarda doğrulama yapıldığına dair kayıt yoktur, bu nedenle ölçüt kısmen karşılanmıştır.',
    'NFR-08' => 'ArchitectureTest controller katmanının depo sınıflarını ve Database çağrılarını kullanmadığını, servislerin yalnız depo '
        . 'arayüzlerine bağlı olduğunu ve HTTP katmanını bilmediğini, PDO kullanımının yalnızca src/Repository/MySql içinde olduğunu, her '
        . 'depo arayüzünün hem Json hem MySql uygulamasına sahip olduğunu ve framework kullanılmadığını doğrular. Böylece kod incelemesi '
        . 'ölçütü ve depo değişince yalnızca depo sınıflarının değişmesi koşulu otomatik denetlenir.',
    'NFR-09' => 'BackupServiceTest, yedekten geri yüklemenin tüm tabloları yedekteki satır sayısına döndürdüğünü ve sonradan eklenen kullanıcının '
        . 'silindiğini; 9 yedek alındığında yalnız en yeni 7 yedeğin kaldığını; günlük yedeğin aynı gün ikinci kez alınmadığını, ertesi gün '
        . 'alındığını; değiştirilmiş yedeğin geri yüklenmediğini doğrular (iki depoda). docs/yedekleme.md içindeki Geri yükleme denemesi '
        . 'kaydı bölümü, dönem boyunca en az bir geri yükleme denemesi ölçütünün belge kanıtıdır.',
    'NFR-10' => 'LoggingAndAuditTest::testInjectedServerErrorIsLoggedWithTypeAndShownGenerically, depoyu bozarak enjekte edilen hatada 500 yanıtı, '
        . 'Bir sorun oluştu mesajı ve günlükte zaman damgalı HATA beklenmeyen_hata satırı (tur alanıyla) bulunduğunu, kullanıcıya sınıf adı '
        . 'veya yığın izi gösterilmediğini; testPasswordsAndResetTokensNeverReachTheLog günlükte parola, jeton ve e-posta bulunmadığını '
        . 'doğrular. KernelTest uyarıların istisnaya dönüştüğünü, JsonDatabaseTest::testCorruptedFileIsReportedNotSilentlyIgnored bozuk '
        . 'dosyanın sessizce yutulmayıp PersistenceException verdiğini gösterir. LogRotationAndAlertTest (H-14) günlüğün boyuta göre '
        . 'döndürüldüğünü ve en eski dosyanın silindiğini, son penceredeki HATA sayısı eşiği aşınca etkin yöneticilere kişisel veri '
        . 'içermeyen tek bildirim yazıldığını, eşikte ve aynı pencerede yeniden bildirim üretilmediğini sınar.',
    'NFR-11' => 'ParallelReservationTest::testNfr01FiftyConcurrentSearchesStayUnderThreeSecondsAtP95 (NFR-11 grubuyla) 50 paralel aramanın p95 < 3 '
        . 'sn olduğunu, ArchitectureTest katmanlı ve değiştirilebilir yapıyı doğrular '
        . '(testServicesDoNoDirectFileOrDatabaseIo servislerde doğrudan dosya/PDO G/Ç olmadığını, '
        . 'testSqlTextLivesOnlyInTheMySqlLayer SQL metninin yalnız MySql katmanında bulunduğunu denetler). İndeks ölçütü MySQL kipinde MySqlQueryIndexTest ile '
        . 'ölçülür (MySqlQueryIndexTest EXPLAIN testleri VT-06 ve NFR-11 gruplarıyla etiketlidir): testFindOverlappingUsesTheOverlapIndex çakışma sorgusunun '
        . 'ix_reservations_overlap, testNightUniquenessLookupUsesTheUniqueNightIndex gece sorgusunun uq_nights_unit_night indeksini (type '
        . 'const) kullandığını EXPLAIN ile, testEveryMigrationIndexExistsInTheDatabaseAndIsDocumentedWithItsReason her indeksin '
        . 'docs/veritabani.md içinde gerekçeli olduğunu doğrular.',
    'NFR-12' => 'WebTest::testFormFieldsAreLabelled ana sayfa, giriş, arama, ilan, parola sıfırlama ve ilan oluşturma sayfalarında her giriş '
        . 'alanının label for, aria-label veya sarmalayan label ile etiketli olduğunu, testSelectsDoNotSubmitOnChange arama, ilan ve takvim '
        . 'sayfalarında onchange ile otomatik gönderilen select bulunmadığını doğrular. Lighthouse veya axe denetimi, 4,5:1 kontrast ölçümü '
        . 've klavye ile akış otomatik test edilmez; kontrast ve klavye kısmı elle denetime bağlıdır.',
    'NFR-13' => 'MySqlConcurrencyTest::testSessionUsesReadCommittedAndFiveSecondLockWaitTimeout oturumun READ-COMMITTED ve kilit zaman aşımının 5 '
        . 'sn olduğunu; MySqlStorageTest::testLockWaitTimeoutIsRetriedTwiceThenReportedAsBusy kilit alınamayınca 3 deneme (ilk + 2 yeniden '
        . 'deneme) sonrası BusyException ve yoğunluk mesajı verildiğini; '
        . 'testSecondConnectionWaitsOnSameUnitLockButNotOnAnotherUnitAndGetsLockAfterCommit aynı birim kilidinin beklediğini, başka birimin '
        . 'beklemediğini ve commit sonrası alındığını doğrular. SettingsTest 5 sn ve 2 yeniden deneme ayarlarını SRS ile eşler. Rezervasyon '
        . 'oluşturmanın p95 < 2 sn başarım ölçümü otomatik olarak sınanmaz.',
    'NFR-14' => 'WebTest::testPostWithoutCsrfTokenIsRejected jetonsuz POST isteğinin 419 aldığını, testUserInputIsEscapedInOutput ad alanına '
        . 'girilen script etiketinin profil sayfasında kaçışlı metin olarak göründüğünü (etiket çalışmaz) doğrular. SQL parametreleri için '
        . 'ArchitectureTest::testOnlyTheMySqlLayerUsesPdo SQL kullanımını yalnızca MySql depo katmanına sınırlar; tüm ifadelerin hazırlanmış '
        . 'olduğu ise otomatik değil, kod incelemesiyle doğrulanır.',
    'NFR-15' => 'AuthServiceTest::testFiveFailedLoginsLockForFifteenMinutes, 5 hatalı girişten sonra doğru parolanın da reddedildiğini (mesajda '
        . 'dakika), 16 dakika sonra girişin açıldığını; SettingsTest 5 deneme ve 15 dakika ayarlarını doğrular. '
        . 'WebTest::testIdleSessionTimesOut 61 dakika etkinsizlikte yönlendirme, testPolledFragmentDoesNotKeepTheSessionAlive 60. dakikada '
        . 'açık, 61. dakikada 401 olduğunu gösterir. RateLimitTest (H-13) giriş, kayıt, parola sıfırlama ve rezervasyon POST\'larında '
        . 'IP başına sınır aşılınca 429 ve Retry-After döndüğünü, pencere bitince iznin döndüğünü, IP\'lerin ve kovaların bağımsız '
        . 'olduğunu, GET isteklerinin sınırlanmadığını ve depoda ham IP yerine SHA-256 özeti bulunduğunu sınar; Host düzeltmesi '
        . '(H-12) FR-04 altında sınanır. Girişte oturum kimliği yenilenmesi ve HttpOnly/Secure çerez bayrakları için otomatik '
        . 'test yoktur; yalnızca kod incelemesiyle (Session ve Auth sınıfları) doğrulanır.',
    'NFR-16' => 'ReservationServiceRulesTest::testInvalidTransitionFromInconsistentDataIsRejectedAndAudited, sahte (stub) depo ile Beklemede - '
        . 'Tamamlandı geçişinin InvalidTransitionException ile reddedildiğini ve 1 gecersiz_gecis denetim kaydı bırakıldığını gösterir; '
        . 'çekirdek servis birim testleri gerçek veritabanı olmadan bellek içi depolarla çalışır. %90 satır kapsamı bir test iddiası değil '
        . 'ölçümdür: composer izlenebilirlik Xdebug ile kapsamı üretir ve docs/test-raporu.md dört serviste %96,4, %99,7, %98,4 ve '
        . '%96,8 değerini kaydeder.',
    'NFR-17' => 'LoggingAndAuditTest::testHoldExpiresExactlyAtServerTime sabit saatle bitişin 10:10:00 olduğunu, bir saniye önce geçerli, bir '
        . 'saniye sonra süresi dolmuş sayıldığını; BookingConflictServiceTest::testExpiredHoldDoesNotBlockEvenBeforeCleanup expires_at - 1 sn '
        . 've + 1 sn sınırını; testDateRulesBr01Br02Br14 giriş tarihinin bugün için kabul, dün için reddedildiğini; '
        . 'SettingsTest::testServerTimezoneIsIstanbul saat diliminin Europe/Istanbul olduğunu doğrular. İstemciden gelen tarih değerinin '
        . 'kararı etkilemediğini sınayan ayrı bir test yoktur.',
    'NFR-18' => 'LoggingAndAuditTest::testConflictsExpiriesAndTransitionsAreLoggedWithoutPersonalData günlükte rezervasyon_olusturuldu, '
        . 'cakisma_reddi ve beklemede - suresi_doldu durum geçişi satırlarının bulunduğunu, e-posta, ad, telefon ve rezervasyon numarasının '
        . 'bulunmadığını; testConsistencyAuditFindsADeliberateDoubleBooking sağlıklı veride denetim sorgusunun boş küme döndürdüğünü, '
        . 'bilinçli oluşturulan çift engelleyen kaydın bulunduğunu doğrular. '
        . 'MySqlSchemaErTest::testSampleDataHasNoDoubleBookedNightsOrOverlappingBlockingReservations örnek veride çift gece ve kesişen '
        . 'engelleyen kayıt olmadığını SQL ile ölçer.',
    'NFR-19' => 'PhotoServiceTest, geçerli PNG dosyasının image/png olarak ve 32 onaltılık karakter + .png biçiminde rastgele adla saklandığını, '
        . 'uzantısı .jpg olan PNG içeriğinin, PNG adlı PHP betiğinin ve 2 MB üstü dosyanın ValidationException ile reddedildiğini, başkasının '
        . 'ilanına yüklemenin ForbiddenException aldığını doğrular; SettingsTest 2 MB sınırını SRS ile eşler. Yükleme klasöründe betiğin '
        . 'çalıştırılmaması otomatik test edilmez; dosyalar web kökü dışındaki storage/uploads içinde tutulur ve yalnızca ön denetleyici '
        . 'üzerinden sunulur.',
    'NFR-20' => 'MySqlAdvancedObjectsTest (yalnız MySQL kipinde): testReservationStatusTriggerRejectsLeavingFinalStates iptal, ret, süre dolumu ve '
        . 'tamamlanma gibi son durumlardan her çıkışın tetikleyiciyle reddedildiğini, '
        . 'testReservationStatusTriggerRejectsTransitionsMissingFromTable Onaylandı - Beklemede, Reddedildi, Süresi Doldu geçişlerinin '
        . 'reddedilip geçerli geçişlerin (Onaylandı - Tamamlandı) yapılabildiğini, testReservationPriceTriggerRejectsTotalPriceChange '
        . 'total_price değişikliğinin reddedildiğini, testPropertyDeleteTriggerBlocksPhysicalDeleteButNotMaintenance ilanın fiziksel '
        . 'silinmesinin engellendiğini ve bakım temizliğinin (truncateAll) çalıştığını doğrular. Görünümler (v_rezervasyon_detay, '
        . 'v_odeme_ozet, v_ilan_ozet) ayrı testlerle, testReportProcedureMatchesRepositoryReportRows ve '
        . 'testReportProcedureEqualsSqlFileQueries saklı yordamın reportRows ve SQL dosyasıyla eşitliğini, '
        . 'testCleanupEventBodyDeletesOnlyStaleRows ev_temizlik olayının yalnızca süresi geçmiş veya kullanılmış jeton ve eski giriş '
        . 'kilitlerini sildiğini, testCleanupEventDoesNotTouchReservations rezervasyonlara dokunmadığını gösterir. MigratorSplitTest '
        . 'DELIMITER bloklarının bölünmesini, 005 dosyasının 3 görünüm, 1 yordam, 3 tetikleyici ve 1 olay ürettiğini, 001-004 dosyalarının '
        . 'eski bölücüyle aynı sonucu verdiğini ölçer; 006 analiz indeksi '
        . 'MySqlQueryIndexTest::testEveryMigrationIndexExistsInTheDatabaseAndIsDocumentedWithItsReason ile denetlenir. Tetikleyiciler ek '
        . 'katmandır; uygulama düzeyindeki durum kuralı ReservationStateTest ile ayrıca sınanır.',
    'NFR-21' => 'SyntheticDataSeederTest::testSeedResultDoesNotDependOnTheTimeOfDay, aynı gün 00:30, 04:28, 12:04 ve 23:50 kurulumlarının '
        . 'kullanıcı, ilan, rezervasyon, gece, ödeme, yorum, şikayet ve denetim sayılarını, durum dağılımlarını, toplam tutarı, tarihleri, '
        . 'kullanıcı listesini ve kaldırılan ilan adını birebir aynı ürettiğini (H-11 regresyonu); '
        . 'testTheSameSeedProducesTheSameListingsAndStays sabit tohumla iki kurulumun aynı özet değerini verdiğini doğrular. '
        . 'testSyntheticDataIsAddedOnTopOfTheDemoDataAndStaysConsistent 15+30+3 kullanıcı, 8+6 ilan ve boş tutarlılık denetimi, '
        . 'testRolesAndAdminAndPaymentScenariosAreRepresented üç rol, kısıtlı hesap, yönetici işlemleri, başarısız ve yeniden denenen ödeme '
        . 'ile kaldırılan ilan senaryolarını, testThreeYearHistoryIsRealisticAndConsistent yaklaşık 3 yıllık geçmişi ve mevsimselliği, '
        . 'MySqlSchemaErTest::testSampleDataHasNoDoubleBookedNightsOrOverlappingBlockingReservations schema.sql + ornek-veri.sql yolunun 0 '
        . 'ihlal verdiğini doğrular. SampleDataDumpEquivalenceTest::testDumpImportGivesTheSameDataAsMigrateFresh (yavaş test, yalnızca '
        . 'EVOTEL_TEST_SLOW=1 ile, composer test:mysql:yavas) tam hacimde DemoSeeder yolunu ornek-veri.sql başlığındaki üretim gününe '
        . '(2026-12-15 12:00) dondurulmuş saatle çalıştırıp parmak izini (sayılar, durum dağılımları, toplam tutar, rezervasyon başına '
        . 'birim/giriş/çıkış/durum/tutar, kullanıcı e-posta ve durumu, kaldırılan ilan; zaman damgaları hariç) alır, tabloları boşaltıp '
        . 'ornek-veri.sql içe aktarılınca aynı parmak izinin çıktığını ve her kullanıcı rolü ile her durum/tür değerinin (rezervasyon, ilan, '
        . 'birim, ödeme, yorum denetimi, şikayet, takvim, fiyat kuralı ve ek fiyat kuralı türü) en az bir kayıtla bulunduğunu doğrular. '
        . 'Tek bilinçli istisna ödeme durumu beklemede: simüle ödeme eşzamanlı sonuçlandığı için uygulama bu durumu hiç oluşturmaz, ENUM '
        . 'değeri gerçek sağlayıcı için ayrılmıştır; örnek veride üretmek uygulamanın asla oluşturmadığı kayıt uydurmak olurdu. '
        . 'Normal composer test:mysql bu yavaş testi atlar. Yalnızca MySQL kipinde çalışır.',
];
