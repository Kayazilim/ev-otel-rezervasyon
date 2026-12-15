# İzlenebilirlik: MySQL Veri Tabanı (VT-01..VT-08) → Test

> Bu dosya `php bin/izlenebilirlik-mysql.php` ile **otomatik üretilir**; elle düzenlemeyin. Yeniden üretmek için (MySQL açıkken): `composer test:mysql:izlenebilirlik`.
> Gerekçeler tests/izlenebilirlik/gerekce-*.php dosyalarından gelir ("Neden bu testler?" sütunu).
> Sonuç sütunundaki `a/b` değerinde `b`, bağlı testlerin çalıştırma sayısıdır (veri setli her satır ayrı sayılır); bu yüzden test metodu sayısından büyük olabilir.
> Gerekçe metni, kodun "Testler" sütununda listelenmeyen ama konuyu tamamlayan testleri de anabilir; bunlar ilgili koda `#[Group]` ile bağlı değildir. Testi olmayan kodlarda gerekçe nedenini açıklar.
> Kaynaklar: testlerdeki `#[Group('VT-01')]`, `#[Group('mysql')]` ve SRS kodu öznitelikleri; MySQL junit sonucu. Bir şartın testlerini çalıştırmak için: `EVOTEL_TEST_STORAGE=mysql vendor/bin/phpunit --group VT-07`.

Üretilme (MySQL junit dosyasının zamanı): 15.12.2026 18:58.
Sunucu / bağlantı: junit dosyası sunucu bilgisi taşımaz; `--surum="MySQL x.y, host:port, root, utf8mb4, InnoDB"` ile eklenebilir.

## A. Ders şartı → test (MySQL sonucu)

| Kod | Şart | Testler | Sonuç | Neden bu testler? |
| --- | --- | --- | --- | --- |
| **VT-01** | MySQL bağlantısı (root, boş şifre, utf8mb4, InnoDB) | `MySqlConcurrencyTest::testSessionUsesReadCommittedAndFiveSecondLockWaitTimeout` ✓ geçti<br>`MySqlSchemaErTest::testAllTablesAreInnoDbUtf8mb4AndConnectionIsUtf8mb4` ✓ geçti<br>`MySqlStorageTest::testMigrationsCreateEveryTableOnInnoDb` ✓ geçti | 3 test: 3 geçti, 0 kaldı, 0 atlandı | Yalnızca MySQL kipinde (EVOTEL_TEST_STORAGE=mysql) koşan 3 test (JSON kipinde atlanır): MySqlConcurrencyTest::testSessionUsesReadCommittedAndFiveSecondLockWaitTimeout oturumun READ-COMMITTED ve innodb_lock_wait_timeout = 5 olduğunu ve başka bağlantıda commit edilen satırın açık işlemde görüldüğünü; MySqlSchemaErTest::testAllTablesAreInnoDbUtf8mb4AndConnectionIsUtf8mb4 tüm tabloların InnoDB ve utf8mb4 olduğunu ve Türkçe karakterlerin bozulmadan gidip geldiğini; MySqlStorageTest::testMigrationsCreateEveryTableOnInnoDb her tablonun InnoDB oluştuğunu doğrular. Root ve boş parolayla bağlantı testlerin kurulumunda kullanılır, ayrıca assertion edilmez. |
| **VT-02** | 3NF tablolar ve ER diyagramına uyum (docs/tasarim.md Bölüm 3); PK/FK/UK/CHECK kısıtları | `MySqlAdvancedObjectsTest::testCleanupEventBodyDeletesOnlyStaleRows` ✓ geçti<br>`MySqlAdvancedObjectsTest::testCleanupEventDoesNotTouchReservations` ✓ geçti<br>`MySqlAdvancedObjectsTest::testCleanupEventIsDefinedDaily` ✓ geçti<br>`MySqlAdvancedObjectsTest::testPaymentRefundRangeIsGuardedByCheckConstraintNotTrigger` ✓ geçti<br>`MySqlAdvancedObjectsTest::testPropertyDeleteTriggerBlocksPhysicalDeleteButNotMaintenance` ✓ geçti<br>`MySqlAdvancedObjectsTest::testReservationDetailViewJoinsUnitPropertyAndCustomer` ✓ geçti<br>`MySqlAdvancedObjectsTest::testReservationPriceTriggerRejectsTotalPriceChange` ✓ geçti<br>`MySqlAdvancedObjectsTest::testReservationStatusTriggerRejectsLeavingFinalStates` ✓ geçti<br>`MySqlAdvancedObjectsTest::testReservationStatusTriggerRejectsTransitionsMissingFromTable` ✓ geçti<br>`MySqlAdvancedObjectsTest::testTriggersAreRegisteredWithExpectedTimings` ✓ geçti<br>`MySqlAdvancedObjectsTest::testViewsExistAndAreNotCountedAsTables` ✓ geçti<br>`MySqlSchemaErTest::testDuplicateUserEmailIsRejectedWith1062` ✓ geçti<br>`MySqlSchemaErTest::testErColumnTypesAndNullabilityMatchDatabase` ✓ geçti<br>`MySqlSchemaErTest::testErDiagramTablesAndColumnsExistInDatabase` ✓ geçti<br>`MySqlSchemaErTest::testErEnumValuesMatchDatabaseEnums` ✓ geçti<br>`MySqlSchemaErTest::testErForeignKeyColumnsHaveRealForeignKeys` ✓ geçti<br>`MySqlSchemaErTest::testErParserReadsKnownDefinitions` ✓ geçti<br>`MySqlSchemaErTest::testErPrimaryKeysMatchDatabase` ✓ geçti<br>`MySqlSchemaErTest::testErUniqueKeysAndCompositeUniquesHaveUniqueIndexes` ✓ geçti<br>`MySqlSchemaErTest::testOrphanForeignKeyIsRejectedWith1452` ✓ geçti<br>`MySqlSchemaErTest::testPaymentRefundGreaterThanAmountIsRejectedWith3819` ✓ geçti<br>`MySqlSchemaErTest::testReservationCheckOutNotAfterCheckInIsRejectedWith3819` ✓ geçti<br>`MySqlSchemaErTest::testReviewRatingOutsideOneToFiveIsRejectedWith3819` ✓ geçti<br>`MySqlSchemaErTest::testSampleDataHasNoOrphanRowsForAnyForeignKey` ✓ geçti<br>`MySqlSchemaErTest::testSchemaSqlFileMatchesErDiagramColumns` ✓ geçti<br>`MySqlSchemaErTest::testUnitCapacityBelowOneIsRejectedWith3819` ✓ geçti<br>`MySqlStorageTest::testCheckConstraintRejectsCheckOutBeforeCheckIn` ✓ geçti<br>`MySqlStorageTest::testMigrationsCreateEveryTableOnInnoDb` ✓ geçti<br>`MySqlStorageTest::testUniqueUnitNightConstraintStopsDoubleBookingEvenWithoutAppRules` ✓ geçti | 29 test: 29 geçti, 0 kaldı, 0 atlandı | MySQL kipinde 29 test: MySqlSchemaErTest ER diyagramını tasarim.md içinden okuyup veritabanıyla karşılaştırır (20 tablonun sütunları, tipler ve null durumu, PK, FK, UK dahil UNIQUE(unit_id, night_date), ENUM değerleri, CHECK kısıtı, yetim satır olmaması); MySqlStorageTest CHECK (çıkış > giriş) ve UNIQUE ihlalini, MySqlAdvancedObjectsTest tetikleyicileri (son durumdan çıkış yok, total_price değişmezliği, fiziksel ilan silme engeli) ve CHECK kısıtını doğrular. ER değişirse MySqlSchemaErTest kırılır. Normalizasyonun (3NF) kendisi otomatik sınanmaz; gerekçesi docs/tasarim.md Bölüm 3 içindedir. |
| **VT-03** | Tabloları oluşturan SQL dosyası (database/migrations/*.sql, database/schema.sql) | `MigratorSplitTest::testDelimiterBlockKeepsInnerSemicolonsAndHidesDelimiterLines` ✓ geçti<br>`MigratorSplitTest::testDelimiterIsCaseInsensitiveAndWorksWithCrLf` ✓ geçti<br>`MigratorSplitTest::testDelimiterLineMayCarryTrailingComment` ✓ geçti<br>`MigratorSplitTest::testDocumentedLimitDelimiterInsideStatementIsNotRecognised` ✓ geçti<br>`MigratorSplitTest::testDocumentedLimitHashAndBlockCommentsAreNotRecognised` ✓ geçti<br>`MigratorSplitTest::testDocumentedLimitMultilineStringLiteralIsNotTracked` ✓ geçti<br>`MigratorSplitTest::testDocumentedLimitTrailingCommentAfterDelimiterKeepsStatementOpen` ✓ geçti<br>`MigratorSplitTest::testExistingMigrationsSplitExactlyLikeTheOldRegexSplitter` ✓ geçti<br>`MigratorSplitTest::testGelismisMigrationSplitsIntoExpectedObjects` ✓ geçti<br>`MigratorSplitTest::testKeepsLastStatementWithoutTrailingSemicolon` ✓ geçti<br>`MigratorSplitTest::testSplitsOnSemicolonAtLineEndAndSkipsComments` ✓ geçti<br>`MySqlAdvancedObjectsTest::testFreshDropsAndRecreatesAllObjects` ✓ geçti<br>`MySqlAdvancedObjectsTest::testViewsExistAndAreNotCountedAsTables` ✓ geçti<br>`MySqlQueryIndexTest::testEveryMigrationIndexExistsInTheDatabaseAndIsDocumentedWithItsReason` ✓ geçti<br>`MySqlSchemaErTest::testCleanupEventIsEnabledInFreshSqlFileDatabase` ✓ geçti<br>`MySqlSchemaErTest::testSchemaSqlFileCreatesTwentyTablesPlusMigrationsTable` ✓ geçti<br>`MySqlSchemaErTest::testSchemaSqlFileMatchesErDiagramColumns` ✓ geçti<br>`MySqlStorageTest::testMigrationsCreateEveryTableOnInnoDb` ✓ geçti | 18 test: 18 geçti, 0 kaldı, 0 atlandı | MySQL kipinde 18 test: MigratorSplitTest (veritabanı gerektirmez) SQL dosyalarını DELIMITER ve açıklamalarla doğru bölen splitStatements işlevini ve 005_gelismis.sql içindeki 3 görünüm, 1 yordam, 3 tetikleyici, 1 olay ayrımını sınar; MySqlSchemaErTest::testSchemaSqlFileCreatesTwentyTablesPlusMigrationsTable schema.sql ile 20 tablo + schema_migrations (21 tablo) kurulduğunu, 001-006 migrationlarının kayıtlı olduğunu ve bekleyen migration kalmadığını; MySqlSchemaErTest::testSchemaSqlFileMatchesErDiagramColumns sütunların ER ile aynı olduğunu; MySqlAdvancedObjectsTest::testFreshDropsAndRecreatesAllObjects migrate:fresh akışını doğrular. |
| **VT-04** | Örnek veri dosyası (database/ornek-veri.sql) | `MySqlSchemaErTest::testSampleDataHasEnoughUnitsRoomTypesAndCompletedReviewedReservations` ✓ geçti<br>`MySqlSchemaErTest::testSampleDataHasNoDoubleBookedNightsOrOverlappingBlockingReservations` ✓ geçti<br>`MySqlSchemaErTest::testSampleDataHasNoOrphanRowsForAnyForeignKey` ✓ geçti<br>`SampleDataDumpEquivalenceTest::testDumpImportGivesTheSameDataAsMigrateFresh` atlandı<br>`SyntheticDataSeederTest::testAmountsStatusesAndTimestampsFollowTheBusinessRules` ✓ geçti<br>`SyntheticDataSeederTest::testOwnersCustomersAndListingsAreVariedButShipNoPictures` ✓ geçti<br>`SyntheticDataSeederTest::testRolesAndAdminAndPaymentScenariosAreRepresented` ✓ geçti<br>`SyntheticDataSeederTest::testSeedResultDoesNotDependOnTheTimeOfDay` ✓ geçti<br>`SyntheticDataSeederTest::testSyntheticDataIsAddedOnTopOfTheDemoDataAndStaysConsistent` ✓ geçti<br>`SyntheticDataSeederTest::testTheSameSeedProducesTheSameListingsAndStays` ✓ geçti<br>`SyntheticDataSeederTest::testThreeYearHistoryIsRealisticAndConsistent` ✓ geçti | 11 test: 10 geçti, 0 kaldı, 1 atlandı | MySQL kipinde başlıca testler: MySqlSchemaErTest::testSampleDataHasEnoughUnitsRoomTypesAndCompletedReviewedReservations ornek-veri.sql içe aktarılınca en az 10 birim, en az 3 oda tipi, yorumların Tamamlandı rezervasyona bağlı olması, her ana tabloda veri ve en az bir yönetici sınar; MySqlSchemaErTest::testSampleDataHasNoDoubleBookedNightsOrOverlappingBlockingReservations çift gece ve kesişen engelleyen kayıt olmadığını; MySqlSchemaErTest::testSampleDataHasNoOrphanRowsForAnyForeignKey tüm FK için yetim satır olmadığını sınar; SyntheticDataSeederTest (sabit tohum, günün saatinden bağımsız sonuç, 3 yıllık tutarlılık, rol kapsamı) NFR-21 beklentilerini sınar. SampleDataDumpEquivalenceTest (yavaş test, EVOTEL_TEST_SLOW=1, composer test:mysql:yavas) ornek-veri.sql içe aktarımının migrate:fresh ile aynı veriyi verdiğini ve her durum değerinin (ödeme beklemede hariç) temsil edildiğini tam hacimde sınar. |
| **VT-05** | En az bir JOIN'li sorgu (database/sorgular/doluluk-gelir-raporu.sql, reportRows) | `AnalyticsRepositoryTest::testCancellationCountsRespectMinimumReservations` ✓ geçti<br>`AnalyticsRepositoryTest::testCitiesDifferingOnlyByCaseOrAccentAreSeparateRows` ✓ geçti<br>`AnalyticsRepositoryTest::testCityNetRevenueSumsToReportTotalNetRevenue` ✓ geçti<br>`AnalyticsRepositoryTest::testCityPerformanceHasRevenueRankingWithTies` ✓ geçti<br>`AnalyticsRepositoryTest::testCustomerSegmentsAreRankedBySpendWithQuartiles` ✓ geçti<br>`AnalyticsRepositoryTest::testMonthlyTrendHasZeroMonthsAndLagStartsWithNull` ✓ geçti<br>`AnalyticsRepositoryTest::testMonthlyTrendWithoutMonthsIsEmptyAndFirstMonthIsNormalized` ✓ geçti<br>`AnalyticsRepositoryTest::testServiceBuildsFullReportFromRealRepository` ✓ geçti<br>`MySqlAdvancedObjectsTest::testPaymentSummaryViewCountsOnlyCapturedPayments` ✓ geçti<br>`MySqlAdvancedObjectsTest::testPropertySummaryViewCountsUnitsReservationsReviewsAndRevenue` ✓ geçti<br>`MySqlAdvancedObjectsTest::testPropertySummaryViewKeepsPropertyWithoutUnitsOrReservations` ✓ geçti<br>`MySqlAdvancedObjectsTest::testReportProcedureEqualsSqlFileQueries` ✓ geçti<br>`MySqlAdvancedObjectsTest::testReportProcedureMatchesRepositoryReportRows` ✓ geçti<br>`MySqlAdvancedObjectsTest::testReportProcedureRejectsInvalidPeriod` ✓ geçti<br>`MySqlAdvancedObjectsTest::testReservationDetailViewJoinsUnitPropertyAndCustomer` ✓ geçti<br>`MySqlAnalyticsTest::testJsonAndMySqlRepositoriesReturnTheSameResultsOnSeededData` ✓ geçti<br>`MySqlAnalyticsTest::testQueriesUseJoinsGroupByAndWindowFunctions` ✓ geçti<br>`MySqlAnalyticsTest::testSqlFilesProduceTheSameRowsAsTheRepositoryQueries` ✓ geçti<br>`MySqlQueryIndexTest::testReportQueriesReallyUseJoins` ✓ geçti<br>`MySqlQueryIndexTest::testReportRowsJoinUsesIndexesOnEveryJoinedTable` ✓ geçti<br>`MySqlQueryIndexTest::testReportSqlFileComputesHandCalculatedOccupancyAndNetRevenue` ✓ geçti<br>`MySqlQueryIndexTest::testReportSqlFileMatchesRepositoryReportRowsAndReportService` ✓ geçti | 22 test: 22 geçti, 0 kaldı, 0 atlandı | MySQL kipinde 22 test: reportRows ve database/sorgular/doluluk-gelir-raporu.sql için MySqlQueryIndexTest::testReportSqlFileComputesHandCalculatedOccupancyAndNetRevenue elle hesapla (10 dolu gece, 1.000.000 kuruş net gelir), MySqlQueryIndexTest::testReportSqlFileMatchesRepositoryReportRowsAndReportService SQL dosyası ile depo sorgusunun aynı sonucu verdiğini, MySqlQueryIndexTest::testReportQueriesReallyUseJoins en az 5 JOIN (LEFT JOIN payments dahil) bulunduğunu doğrular; MySqlAdvancedObjectsTest görünümleri ve sp_doluluk_gelir_raporu yordamını reportRows ile eşleştirir; AnalyticsRepositoryTest ve MySqlAnalyticsTest FR-47 analiz sorgularında JOIN, GROUP BY, pencere fonksiyonu ve JSON / MySQL eşitliğini sınar. |
| **VT-06** | İndeks kullanımı ve gerekçesi (EXPLAIN; docs/veritabani.md) | `MySqlQueryIndexTest::testEveryMigrationIndexExistsInTheDatabaseAndIsDocumentedWithItsReason` ✓ geçti<br>`MySqlQueryIndexTest::testFindByStatusUsesTheStatusCityIndex` ✓ geçti<br>`MySqlQueryIndexTest::testFindExpiredHoldsUsesTheHoldIndex` ✓ geçti<br>`MySqlQueryIndexTest::testFindOverlappingUsesTheOverlapIndex` ✓ geçti<br>`MySqlQueryIndexTest::testLockUnitSelectUsesPrimaryKeyForASingleRowLock` ✓ geçti<br>`MySqlQueryIndexTest::testNightUniquenessLookupUsesTheUniqueNightIndex` ✓ geçti<br>`MySqlQueryIndexTest::testReportRowsJoinUsesIndexesOnEveryJoinedTable` ✓ geçti | 7 test: 7 geçti, 0 kaldı, 0 atlandı | MySQL kipinde 7 test: MySqlQueryIndexTest büyük veri seti kurup EXPLAIN çıktısını denetler: findOverlapping ix_reservations_overlap, findExpiredHolds ix_reservations_hold, durum ve şehir sorgusu ix_properties_status_city, gece benzersizliği uq_nights_unit_night (type const), lockUnit PRIMARY (type const) kullanır; rapor JOIN sorgusunda hiçbir tablo ALL ile taranmaz; testEveryMigrationIndexExistsInTheDatabaseAndIsDocumentedWithItsReason migrationdaki her indeksin veritabanında ve docs/veritabani.md gerekçe tablosunda olduğunu doğrular. |
| **VT-07** | Koşullu UPDATE ve etkilenen satır sayısı kontrolü (updateStatusIf) | `MySqlConcurrencyTest::testHostApprovalVersusCustomerCancellationOnlyOneWins` ✓ geçti<br>`MySqlConcurrencyTest::testOnlyOneOfTwoSequentialTransitionsFromSameStateSucceeds` ✓ geçti<br>`MySqlConcurrencyTest::testUncommittedWriterBlocksSecondWriterThenSecondGetsZeroAffectedRows` ✓ geçti<br>`MySqlConcurrencyTest::testUpdateStatusIfWithStaleExpectedStatusReturnsFalseAndLeavesRowUntouched` ✓ geçti<br>`MySqlStorageTest::testConditionalUpdateLetsOnlyTheFirstOfTwoConnectionsWin` ✓ geçti | 5 test: 5 geçti, 0 kaldı, 0 atlandı | MySQL kipinde 5 test: MySqlConcurrencyTest::testUpdateStatusIfWithStaleExpectedStatusReturnsFalseAndLeavesRowUntouched başka bağlantı durumu değiştirmişse updateStatusIf çağrısının false döndüğünü, satırın (cancel_reason dahil) değişmediğini ve ham rowCount = 0 olduğunu; MySqlConcurrencyTest::testOnlyOneOfTwoSequentialTransitionsFromSameStateSucceeds iki ayrı PDO bağlantısında ilk geçişin true, geç kalanın false olduğunu; MySqlConcurrencyTest::testUncommittedWriterBlocksSecondWriterThenSecondGetsZeroAffectedRows kilit zaman aşımını (1205) ve commit sonrası 0 satırı; MySqlConcurrencyTest::testHostApprovalVersusCustomerCancellationOnlyOneWins ilan sahibi onayı ile müşteri iptalinde yalnızca birinin kazandığını; MySqlStorageTest::testConditionalUpdateLetsOnlyTheFirstOfTwoConnectionsWin aynı koşullu UPDATE için 0 satır sonucunu doğrular. |
| **VT-08** | Transaction ve satır kilidi (SELECT ... FOR UPDATE, ROLLBACK, kilit zaman aşımı) | `MySqlAdvancedObjectsTest::testReservationStatusTriggerRejectsLeavingFinalStates` ✓ geçti<br>`MySqlConcurrencyTest::testConnectionIsReadyForNewTransactionAfterExceptionInsideTransaction` ✓ geçti<br>`MySqlConcurrencyTest::testLazyExpiryUnderUnitLockExpiresStaleHoldAndFreesNightsForNewBooking` ✓ geçti<br>`MySqlConcurrencyTest::testSecondConnectionWaitsOnSameUnitLockButNotOnAnotherUnitAndGetsLockAfterCommit` ✓ geçti<br>`MySqlConcurrencyTest::testSessionUsesReadCommittedAndFiveSecondLockWaitTimeout` ✓ geçti<br>`MySqlConcurrencyTest::testUncommittedWriterBlocksSecondWriterThenSecondGetsZeroAffectedRows` ✓ geçti<br>`MySqlConcurrencyTest::testUniqueViolationDuringNightWriteRollsBackReservationNightsAndCharges` ✓ geçti<br>`MySqlQueryIndexTest::testLockUnitSelectUsesPrimaryKeyForASingleRowLock` ✓ geçti<br>`MySqlStorageTest::testLockUnitHoldsARowLockUntilTheTransactionEnds` ✓ geçti<br>`MySqlStorageTest::testLockUnitOutsideATransactionIsAProgrammingError` ✓ geçti<br>`MySqlStorageTest::testLockWaitTimeoutIsRetriedTwiceThenReportedAsBusy` ✓ geçti<br>`MySqlStorageTest::testUniqueUnitNightConstraintStopsDoubleBookingEvenWithoutAppRules` ✓ geçti | 12 test: 12 geçti, 0 kaldı, 0 atlandı | MySQL kipinde 12 test: MySqlStorageTest::testLockUnitHoldsARowLockUntilTheTransactionEnds SELECT ... FOR UPDATE kilidinin ikinci bağlantıyı (NOWAIT, hata 3572 veya 1205) engellediğini, komşu birimi engellemediğini ve commit sonrası bıraktığını; MySqlStorageTest::testLockWaitTimeoutIsRetriedTwiceThenReportedAsBusy ilk deneme + 2 yeniden deneme (3 deneme) sonrası BusyException verdiğini; MySqlStorageTest::testLockUnitOutsideATransactionIsAProgrammingError işlem dışı lockUnit çağrısının hata olduğunu; MySqlConcurrencyTest::testUniqueViolationDuringNightWriteRollsBackReservationNightsAndCharges ve MySqlConcurrencyTest::testConnectionIsReadyForNewTransactionAfterExceptionInsideTransaction ROLLBACK sonrası rezervasyon, gece ve kalem satırlarının kalmadığını doğrular; MySqlConcurrencyTest::testLazyExpiryUnderUnitLockExpiresStaleHoldAndFreesNightsForNewBooking kilit altında lazy expiry sınar. MySqlAdvancedObjectsTest::testReservationStatusTriggerRejectsLeavingFinalStates bu kodla etiketlidir ama tetikleyici denetimidir, doğrudan transaction testi değildir. |

## B. Yalnızca MySQL'de koşan testler (grup: mysql)

| Test | Kodlar | MySQL |
| --- | --- | --- |
| `MySqlAdvancedObjectsTest::testCleanupEventBodyDeletesOnlyStaleRows` | NFR-20, VT-02 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testCleanupEventDoesNotTouchReservations` | NFR-20, VT-02 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testCleanupEventIsDefinedDaily` | NFR-20, VT-02 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testFreshDropsAndRecreatesAllObjects` | NFR-20, VT-03 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testPaymentRefundRangeIsGuardedByCheckConstraintNotTrigger` | NFR-20, VT-02 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testPaymentSummaryViewCountsOnlyCapturedPayments` | NFR-20, VT-05, BR-30 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testPropertyDeleteTriggerBlocksPhysicalDeleteButNotMaintenance` | NFR-20, VT-02 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testPropertySummaryViewCountsUnitsReservationsReviewsAndRevenue` | NFR-20, VT-05, BR-30 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testPropertySummaryViewKeepsPropertyWithoutUnitsOrReservations` | NFR-20, VT-05 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testReportProcedureEqualsSqlFileQueries` | NFR-20, VT-05, BR-30 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testReportProcedureMatchesRepositoryReportRows` | NFR-20, VT-05, FR-30, BR-30 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testReportProcedureRejectsInvalidPeriod` | NFR-20, VT-05 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testReservationDetailViewJoinsUnitPropertyAndCustomer` | NFR-20, VT-02, VT-05, FR-30 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testReservationPriceTriggerRejectsTotalPriceChange` | NFR-20, VT-02, BR-16 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testReservationStatusTriggerRejectsLeavingFinalStates` | NFR-20, VT-02, VT-08, BR-14 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testReservationStatusTriggerRejectsTransitionsMissingFromTable` | NFR-20, VT-02, BR-14 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testTriggersAreRegisteredWithExpectedTimings` | NFR-20, VT-02 | ✓ geçti |
| `MySqlAdvancedObjectsTest::testViewsExistAndAreNotCountedAsTables` | NFR-20, VT-02, VT-03 | ✓ geçti |
| `MySqlAnalyticsTest::testJsonAndMySqlRepositoriesReturnTheSameResultsOnSeededData` | VT-05, FR-30, BR-30, FR-47 | ✓ geçti |
| `MySqlAnalyticsTest::testQueriesUseJoinsGroupByAndWindowFunctions` | VT-05, FR-30, BR-30, FR-47 | ✓ geçti |
| `MySqlAnalyticsTest::testSqlFilesProduceTheSameRowsAsTheRepositoryQueries` | VT-05, FR-30, BR-30, FR-47 | ✓ geçti |
| `MySqlConcurrencyTest::testConnectionIsReadyForNewTransactionAfterExceptionInsideTransaction` | VT-08, FR-33 | ✓ geçti |
| `MySqlConcurrencyTest::testHostApprovalVersusCustomerCancellationOnlyOneWins` | VT-07, FR-15, FR-17, FR-41, NFR-05 | ✓ geçti |
| `MySqlConcurrencyTest::testLazyExpiryUnderUnitLockExpiresStaleHoldAndFreesNightsForNewBooking` | VT-08, FR-34, CS-05, NFR-05 | ✓ geçti |
| `MySqlConcurrencyTest::testOnlyOneOfTwoSequentialTransitionsFromSameStateSucceeds` | VT-07, FR-15, NFR-05 | ✓ geçti |
| `MySqlConcurrencyTest::testSecondConnectionWaitsOnSameUnitLockButNotOnAnotherUnitAndGetsLockAfterCommit` | VT-08, FR-11, NFR-13 | ✓ geçti |
| `MySqlConcurrencyTest::testSessionUsesReadCommittedAndFiveSecondLockWaitTimeout` | VT-08, VT-01, NFR-13 | ✓ geçti |
| `MySqlConcurrencyTest::testUncommittedWriterBlocksSecondWriterThenSecondGetsZeroAffectedRows` | VT-07, VT-08, FR-15, NFR-13 | ✓ geçti |
| `MySqlConcurrencyTest::testUniqueViolationDuringNightWriteRollsBackReservationNightsAndCharges` | VT-08, FR-33, NFR-05 | ✓ geçti |
| `MySqlConcurrencyTest::testUpdateStatusIfWithStaleExpectedStatusReturnsFalseAndLeavesRowUntouched` | VT-07, FR-15, NFR-05 | ✓ geçti |
| `MySqlQueryIndexTest::testEveryMigrationIndexExistsInTheDatabaseAndIsDocumentedWithItsReason` | VT-06, VT-03 | ✓ geçti |
| `MySqlQueryIndexTest::testFindByStatusUsesTheStatusCityIndex` | VT-06, FR-17 | ✓ geçti |
| `MySqlQueryIndexTest::testFindExpiredHoldsUsesTheHoldIndex` | VT-06, BR-15 | ✓ geçti |
| `MySqlQueryIndexTest::testFindOverlappingUsesTheOverlapIndex` | VT-06, BR-11, BR-12 | ✓ geçti |
| `MySqlQueryIndexTest::testLockUnitSelectUsesPrimaryKeyForASingleRowLock` | VT-06, VT-08, NFR-05 | ✓ geçti |
| `MySqlQueryIndexTest::testNightUniquenessLookupUsesTheUniqueNightIndex` | VT-06, BR-11, BR-12 | ✓ geçti |
| `MySqlQueryIndexTest::testReportQueriesReallyUseJoins` | VT-05, FR-30 | ✓ geçti |
| `MySqlQueryIndexTest::testReportRowsJoinUsesIndexesOnEveryJoinedTable` | VT-06, VT-05, FR-30 | ✓ geçti |
| `MySqlQueryIndexTest::testReportSqlFileComputesHandCalculatedOccupancyAndNetRevenue` | VT-05, FR-30, BR-30 | ✓ geçti |
| `MySqlQueryIndexTest::testReportSqlFileMatchesRepositoryReportRowsAndReportService` | VT-05, FR-30, BR-30 | ✓ geçti |
| `MySqlSchemaErTest::testAllTablesAreInnoDbUtf8mb4AndConnectionIsUtf8mb4` | VT-01 | ✓ geçti |
| `MySqlSchemaErTest::testCleanupEventIsEnabledInFreshSqlFileDatabase` | VT-03 | ✓ geçti |
| `MySqlSchemaErTest::testDuplicateUserEmailIsRejectedWith1062` | VT-02, FR-01 | ✓ geçti |
| `MySqlSchemaErTest::testErColumnTypesAndNullabilityMatchDatabase` | VT-02 | ✓ geçti |
| `MySqlSchemaErTest::testErDiagramTablesAndColumnsExistInDatabase` | VT-02, NFR-05 | ✓ geçti |
| `MySqlSchemaErTest::testErEnumValuesMatchDatabaseEnums` | VT-02 | ✓ geçti |
| `MySqlSchemaErTest::testErForeignKeyColumnsHaveRealForeignKeys` | VT-02, NFR-05 | ✓ geçti |
| `MySqlSchemaErTest::testErParserReadsKnownDefinitions` | VT-02 | ✓ geçti |
| `MySqlSchemaErTest::testErPrimaryKeysMatchDatabase` | VT-02, NFR-05 | ✓ geçti |
| `MySqlSchemaErTest::testErUniqueKeysAndCompositeUniquesHaveUniqueIndexes` | VT-02, BR-01 | ✓ geçti |
| `MySqlSchemaErTest::testOrphanForeignKeyIsRejectedWith1452` | VT-02, NFR-05 | ✓ geçti |
| `MySqlSchemaErTest::testPaymentRefundGreaterThanAmountIsRejectedWith3819` | VT-02, FR-37 | ✓ geçti |
| `MySqlSchemaErTest::testReservationCheckOutNotAfterCheckInIsRejectedWith3819` | VT-02, BR-01 | ✓ geçti |
| `MySqlSchemaErTest::testReviewRatingOutsideOneToFiveIsRejectedWith3819` | VT-02, FR-30 | ✓ geçti |
| `MySqlSchemaErTest::testSampleDataHasEnoughUnitsRoomTypesAndCompletedReviewedReservations` | VT-04, NFR-21 | ✓ geçti |
| `MySqlSchemaErTest::testSampleDataHasNoDoubleBookedNightsOrOverlappingBlockingReservations` | VT-04, FR-18, NFR-18, NFR-21 | ✓ geçti |
| `MySqlSchemaErTest::testSampleDataHasNoOrphanRowsForAnyForeignKey` | VT-04, VT-02, NFR-21 | ✓ geçti |
| `MySqlSchemaErTest::testSchemaSqlFileCreatesTwentyTablesPlusMigrationsTable` | VT-03 | ✓ geçti |
| `MySqlSchemaErTest::testSchemaSqlFileMatchesErDiagramColumns` | VT-03, VT-02 | ✓ geçti |
| `MySqlSchemaErTest::testUnitCapacityBelowOneIsRejectedWith3819` | VT-02, BR-02 | ✓ geçti |
| `MySqlStorageTest::testCheckConstraintRejectsCheckOutBeforeCheckIn` | BR-01, VT-02 | ✓ geçti |
| `MySqlStorageTest::testConditionalUpdateLetsOnlyTheFirstOfTwoConnectionsWin` | FR-15, NFR-05, VT-07 | ✓ geçti |
| `MySqlStorageTest::testLockUnitHoldsARowLockUntilTheTransactionEnds` | FR-11, NFR-05, NFR-13, VT-08 | ✓ geçti |
| `MySqlStorageTest::testLockUnitOutsideATransactionIsAProgrammingError` | FR-33, VT-08 | ✓ geçti |
| `MySqlStorageTest::testLockWaitTimeoutIsRetriedTwiceThenReportedAsBusy` | FR-33, NFR-06, NFR-13, VT-08 | ✓ geçti |
| `MySqlStorageTest::testMigrationsCreateEveryTableOnInnoDb` | VT-01, VT-02, VT-03 | ✓ geçti |
| `MySqlStorageTest::testUniqueUnitNightConstraintStopsDoubleBookingEvenWithoutAppRules` | FR-18, FR-33, NFR-05, VT-02, VT-08 | ✓ geçti |
| `SampleDataDumpEquivalenceTest::testDumpImportGivesTheSameDataAsMigrateFresh` | VT-04, NFR-21 | atlandı |
| `SyntheticDataSeederTest::testAmountsStatusesAndTimestampsFollowTheBusinessRules` | AC-29, VT-04, BR-16, BR-17, NFR-21 | ✓ geçti |
| `SyntheticDataSeederTest::testOwnersCustomersAndListingsAreVariedButShipNoPictures` | AC-29, VT-04, FR-09 | ✓ geçti |
| `SyntheticDataSeederTest::testRolesAndAdminAndPaymentScenariosAreRepresented` | AC-29, VT-04, FR-39, FR-41, NFR-21 | ✓ geçti |
| `SyntheticDataSeederTest::testSeedResultDoesNotDependOnTheTimeOfDay` | AC-29, VT-04, NFR-21 | ✓ geçti |
| `SyntheticDataSeederTest::testSyntheticDataIsAddedOnTopOfTheDemoDataAndStaysConsistent` | AC-29, VT-04, T-11, FR-24, NFR-21 | ✓ geçti |
| `SyntheticDataSeederTest::testTheSameSeedProducesTheSameListingsAndStays` | AC-29, VT-04, NFR-21 | ✓ geçti |
| `SyntheticDataSeederTest::testThreeYearHistoryIsRealisticAndConsistent` | AC-29, VT-04, T-11, NFR-21 | ✓ geçti |

Toplam 75 test: 74 geçti, 0 kaldı, 1 atlandı.

## C. SRS kodları → MySQL sonucu

Yalnızca en az bir testi bulunan kodlar listelenir. "Koşan" = geçti + kaldı (atlananlar sayılmaz).

| Kod | Gereksinim | MySQL koşan | MySQL geçen |
| --- | --- | ---: | ---: |
| **FR-01** | Sistem, yeni kullanıcıların ad, soyad, e-posta ve parola bilgileriyle hesap oluşturmasına izin vermelidir. | 4 | 4 |
| **FR-02** | Sistem, kayıtlı kullanıcıların geçerli kimlik bilgileriyle oturum açmasına izin vermelidir. | 2 | 2 |
| **FR-03** | Sistem, oturum açmış kullanıcıya güvenli biçimde çıkış yapma olanağı sunmalıdır. | 1 | 1 |
| **FR-04** | Sistem, kullanıcıların doğrulanmış e-posta veya yapılandırılmış doğrulama yöntemiyle parola sıfırlama talebi oluşturm… | 21 | 21 |
| **FR-05** | Sistem, müşteri, ilan sahibi ve yönetici işlemlerini rol bazında sınırlandırmalıdır. | 4 | 4 |
| **FR-06** | Sistem; konum, giriş tarihi, çıkış tarihi, kişi sayısı ve konaklama türüne göre arama yapabilmeli; yalnızca aralığın… | 3 | 3 |
| **FR-07** | Sistem, arama sonuçlarını fiyat aralığı, puan, konaklama türü, oda tipi ve olanaklara göre filtrelemelidir. | 1 | 1 |
| **FR-08** | Sistem, arama sonuçlarını fiyat, kullanıcı puanı veya uygunluk gibi ölçütlere göre sıralamalıdır. | 1 | 1 |
| **FR-09** | Sistem; açıklama, fotoğraflar, konum, kapasite, olanaklar, fiyat, rezervasyon modu ve iptal koşullarını ilan detayınd… | 6 | 6 |
| **FR-10** | Sistem, ilan detayında seçilen tarih aralığı için birim bazında müsaitlik durumunu göstermeli ve ay ileri/geri gezile… | 6 | 6 |
| **FR-11** | Sistem, rezervasyon kaydı oluşturulmadan hemen önce ve aynı işlem içinde tarih aralığını, kişi kapasitesini, ilan ve… | 7 | 7 |
| **FR-12** | Sistem, oturum açmış kullanıcının uygun bir birim için rezervasyon talebi oluşturmasını sağlamalı; talep Beklemede du… | 1 | 1 |
| **FR-13** | Sistem, her rezervasyon için RZ-YYYYMMDD-XXXXXX biçiminde (X: rastgele harf/rakam) benzersiz bir rezervasyon numarası… | 1 | 1 |
| **FR-14** | Sistem, konaklama fiyatını her gece için ayrı hesaplamalı (temel fiyat, sezon ve hafta sonu farkları, takvim istisnas… | 11 | 11 |
| **FR-15** | Sistem, rezervasyon durumunu Beklemede, Onaylandı, İptal Edildi, Reddedildi, Süresi Doldu ve Tamamlandı olarak takip… | 11 | 11 |
| **FR-16** | Sistem, kullanıcının geçmiş ve gelecek rezervasyonlarını durumlarıyla birlikte listelemesini sağlamalıdır. | 2 | 2 |
| **FR-17** | Sistem, BR-17 ve BR-18'e uygun rezervasyonların kullanıcı tarafından iptal edilmesini sağlamalı; iptalden önce iade t… | 6 | 6 |
| **FR-18** | Sistem, aynı birim için kesişen konaklama aralıklarında birden fazla engelleyen (Beklemede veya Onaylandı) rezervasyo… | 8 | 8 |
| **FR-19** | Sistem, kayıtlı kullanıcının ilanları favorilerine eklemesine ve favorilerinden çıkarmasına izin vermelidir. | 3 | 3 |
| **FR-20** | Sistem, yetkili ilan sahibinin yeni konaklama ilanı oluşturmasına izin vermelidir. | 1 | 1 |
| **FR-21** | Sistem, ilan sahibinin yalnızca kendisine ait ilanları düzenlemesine, pasife almasına veya silmesine izin vermelidir.… | 1 | 1 |
| **FR-22** | Sistem, ilan sahibinin tarih aralığına göre özel fiyat ve müsaitlik (açık/kapalı) tanımlamasını sağlamalıdır; Bekleme… | 4 | 4 |
| **FR-23** | Sistem, ilan sahibinin kendi ilanlarına ait rezervasyonları görüntülemesini ve onaylı modda Beklemede olan talepleri… | 4 | 4 |
| **FR-24** | Sistem, tamamlanmış ve doğrulanmış konaklamalar için müşterinin puan ve yorum göndermesine izin vermelidir. | 4 | 4 |
| **FR-25** | Sistem, yöneticinin kullanım kurallarını ihlal eden yorumları incelemesine ve gerekli işlemi kaydetmesine izin vermel… | 1 | 1 |
| **FR-26** | Sistem; rezervasyon oluşturma, onaylama, reddetme, iptal, süresi dolma ve durum değişikliği gibi önemli işlemler için… | 3 | 3 |
| **FR-27** | Sistem, kullanıcının ilan veya rezervasyon hakkında şikâyet oluşturmasını sağlamalıdır. | 7 | 7 |
| **FR-28** | Sistem, yöneticinin ilanları incelemesine, yayından kaldırmasına ve işlem nedenini kaydetmesine izin vermelidir. | 1 | 1 |
| **FR-29** | Sistem, yöneticinin kullanıcı hesaplarını görüntülemesine ve politika ihlallerinde hesap durumunu yönetmesine izin ve… | 3 | 3 |
| **FR-30** | Sistem, yöneticinin (tüm ilanlar) ve ilan sahibinin (kendi ilanları) seçilen tarih aralığı için doluluk oranı, net ge… | 32 | 32 |
| **FR-31** | Sistem, kullanıcının kişisel profil bilgilerini görüntülemesine ve izin verilen alanları güncellemesine olanak tanıma… | 3 | 3 |
| **FR-32** | Sistem, rezervasyon için gerekli iletişim bilgilerini göstermeli ve bu bilgilere erişimi yetki ve gizlilik kurallarıy… | 3 | 3 |
| **FR-33** | Sistem, rezervasyon oluşturma işlemini (yeniden doğrulama, rezervasyon kaydı, gecelerin ayrılması) tek bir atomik işl… | 10 | 10 |
| **FR-34** | Sistem, Beklemede rezervasyonlara bekletme süresi (BR-15) uygulamalı; süresi dolanları Süresi Doldu durumuna alıp gec… | 8 | 8 |
| **FR-35** | Sistem, aynı rezervasyon formunun art arda gönderilmesini (çift tıklama, sayfa yenileme, geri tuşu) idempotency anaht… | 4 | 4 |
| **FR-36** | Sistem, çakışma nedeniyle rezervasyonu reddettiğinde hiçbir kayıt oluşturmamalı, kullanıcıya nedeni açıklamalı ve ayn… | 7 | 7 |
| **FR-37** | Sistem, anında rezervasyon modunda simüle ödeme akışı sunmalı ve Payment kaydı oluşturmalıdır; başarılı ödemede rezer… | 4 | 4 |
| **FR-38** | Sistem, ilan sahibinin ilan için rezervasyon modunu (anında / onaylı) ve iptal politikasını (esnek / orta / katı) seç… | 1 | 1 |
| **FR-39** | Sistem, yönetici bir ilanı yayından kaldırdığında ilanın gelecekteki Beklemede/Onaylandı rezervasyonlarını iptal nede… | 3 | 3 |
| **FR-40** | Sistem, çıkış tarihi geçen Onaylandı rezervasyonları otomatik olarak Tamamlandı durumuna almalıdır. | 1 | 1 |
| **FR-41** | Sistem, BR-10 kapsamındaki yönetici işlemlerini ve tüm rezervasyon durum geçişlerini (kim, ne zaman, eski/yeni durum,… | 4 | 4 |
| **FR-42** | Sistem, ilan sahibinin ilanı altında ad, oda tipi, kapasite ve temel gecelik fiyatla birim (oda) tanımlamasına izin v… | 1 | 1 |
| **FR-43** | Sistem, ilan sahibinin ilan (veya birim) için hafta sonu farkı, tarih aralığına bağlı sezon farkı ve en az gece sayıs… | 3 | 3 |
| **FR-44** | Sistem, arama sonuçlarında ve ilan detayında seçilen tarih aralığı için toplam fiyatı ve gecelik dökümü, rezervasyon… | 9 | 9 |
| **FR-45** | Sistem, iptal politikasına (esnek / orta / katı) göre iade tutarını ve kesintiyi hesaplamalı, iptal onayından önce ku… | 7 | 7 |
| **FR-46** | Sistem, ilan sahibinin ilan ve birimler için resim yüklemesine, sıralamasına ve silmesine izin vermelidir; yükleme NF… | 7 | 7 |
| **FR-47** | Sistem, yöneticinin seçtiği dönem için şehir bazlı performansı (net gelire göre sıralı), son N ayın trendini (önceki… | 22 | 22 |
| **NFR-01** | Normal yük koşullarında (50 eşzamanlı kullanıcı) arama sonuçlarının yüzde 95'i 3 saniye içinde görüntülenmelidir. | 1 | 1 |
| **NFR-02** | Parolalar güçlü ve güncel bir parola özetleme algoritmasıyla (ör. PHP password_hash) saklanmalı; düz metin olarak tut… | 4 | 4 |
| **NFR-03** | Her korumalı işlemde kullanıcının rolü ve ilgili kaydın sahibi olup olmadığı sunucu tarafında doğrulanmalıdır. | 5 | 5 |
| **NFR-04** | Kişisel veriler yalnızca gerekli amaçlarla işlenmeli; yetkisiz kullanıcıların özel rezervasyon bilgilerine erişimi en… | 3 | 3 |
| **NFR-05** | Eş zamanlı rezervasyon isteklerinde aynı birim ve gece için en fazla bir engelleyen rezervasyon bulunabilir; bu garan… | 19 | 19 |
| **NFR-06** | Temel arama ve rezervasyon akışları açık etiketlere, anlaşılır hata mesajlarına ve tutarlı gezinmeye sahip olmalıdır. | 14 | 14 |
| **NFR-08** | Kod; kullanıcı, ilan, müsaitlik ve rezervasyon işlevleri ayrı bileşenler olarak geliştirilebilecek biçimde (katmanlı… | 6 | 6 |
| **NFR-09** | Veritabanı günde en az bir kez yedeklenmeli, son 7 yedek saklanmalı ve geri yükleme dönem boyunca en az bir kez denen… | 5 | 5 |
| **NFR-10** | Beklenmeyen sunucu hataları, parola veya ödeme gibi hassas veriler kayda yazılmadan izlenebilmelidir. | 6 | 6 |
| **NFR-11** | Arama ve rezervasyon bileşenleri artan kullanıcı yüküne göre iyileştirilebilir bir mimaride tasarlanmalı; arama ve ça… | 7 | 7 |
| **NFR-12** | Form alanları etiketlenmeli, klavye ile temel gezinme desteklenmeli ve metin kontrastı WCAG 2.1 AA düzeyinde (en az 4… | 2 | 2 |
| **NFR-13** | Rezervasyon oluşturma işleminin (çakışma kontrolü dahil) yüzde 95'i normal yükte 2 saniye içinde tamamlanmalıdır; kil… | 6 | 6 |
| **NFR-14** | SQL işlemleri parametreli sorgularla (PDO prepared statements) yapılmalı; View çıktıları HTML'e kaçışlanmalı (XSS); d… | 2 | 2 |
| **NFR-15** | Girişte oturum kimliği yenilenmeli (session fixation); art arda 5 başarısız girişten sonra giriş 15 dakika kısıtlanma… | 8 | 8 |
| **NFR-16** | BookingConflictService, ReservationService, AvailabilityService ve PricingService en az %90 satır kapsamıyla PHPUnit… | 1 | 1 |
| **NFR-17** | Bekletme süresi dolumu ve geçmiş tarih kontrolü gibi tüm zaman kararları sunucu saatiyle ve Europe/Istanbul saat dili… | 2 | 2 |
| **NFR-18** | Çakışma reddi, süre dolumu ve durum geçişleri hassas veri içermeden günlüğe yazılmalı; tutarlılık ihlali (aynı birim… | 3 | 3 |
| **NFR-19** | Yüklenen resimler yalnızca JPEG, PNG veya WebP olmalı (uzantı ve gerçek MIME türü doğrulanmalı), her biri en çok 2 MB… | 8 | 8 |
| **NFR-20** | MySQL'de veritabanı, uygulama kurallarına ek bir güvenlik ağı olarak izinsiz rezervasyon durum geçişini, total_price… | 29 | 29 |
| **NFR-21** | Örnek veri sabit tohumla üretilmeli ve kurulum saatinden bağımsız olmalı; composer migrate:fresh ve database/schema.s… | 9 | 9 |
| **BR-01** | Giriş tarihi, çıkış tarihinden önce olmalıdır; geçersiz tarih aralığı kabul edilmemelidir. | 5 | 5 |
| **BR-02** | Konaklama süresi, çıkış tarihi eksi giriş tarihi olarak hesaplanır; aynı gün giriş ve çıkış temel sürümde geçersizdir. | 3 | 3 |
| **BR-03** | Rezervasyondaki kişi sayısı, ilgili birimin kapasitesini aşmamalıdır. | 1 | 1 |
| **BR-04** | Müsaitlik, ilgili birim ve tarih aralığı bazında kontrol edilmelidir (oda tipi bazında değil, tekil birim bazında). | 1 | 1 |
| **BR-05** | Rezervasyonun kesinleşme koşulu ilanın rezervasyon moduna göre belirlidir: Anında modda başarılı (simüle) ödeme; Onay… | 3 | 3 |
| **BR-06** | İptal ve iade koşulları rezervasyon öncesinde kullanıcıya gösterilmelidir. | 2 | 2 |
| **BR-07** | Rezervasyonun toplam fiyatı, kullanıcı onayından önce kalemleriyle birlikte gösterilmelidir. | 2 | 2 |
| **BR-08** | Yalnızca ilan sahibi kendi ilanını ve o ilana ait rezervasyonları yönetebilmelidir. | 2 | 2 |
| **BR-09** | Yorum yalnızca tamamlanmış ve doğrulanmış bir rezervasyona bağlı olarak gönderilebilmelidir. | 1 | 1 |
| **BR-10** | Yönetici işlemleri izlenebilir olmalı; ilan kaldırma ve hesap kısıtlama gibi önemli işlemlerin nedeni kaydedilmelidir. | 4 | 4 |
| **BR-11** | (Çekirdek) Çakışma, yarı açık aralık kuralıyla tanımlanır: aynı birimde A.giriş < B.çıkış ve B.giriş < A.çıkış ise A… | 9 | 9 |
| **BR-12** | (Çekirdek) Yalnızca Beklemede (expires_at geçmemiş) ve Onaylandı durumları geceleri engeller; İptal Edildi, Reddedild… | 8 | 8 |
| **BR-13** | (Çekirdek) Bir rezervasyonun çıkış günü, aynı birimdeki başka bir rezervasyonun giriş günü olabilir. | 7 | 7 |
| **BR-14** | Giriş tarihi bugünden (sunucu saatiyle) önce olamaz; konaklama en çok 30 gece sürebilir; giriş tarihi en çok 365 gün… | 4 | 4 |
| **BR-15** | (Çekirdek) Bekletme süresi: anında modda 10 dakika, onaylı modda 24 saattir. Süre, Beklemede kaydın oluşturulduğu and… | 7 | 7 |
| **BR-16** | Rezervasyon oluşturulurken hesaplanan gecelik fiyatlar ve vergi/ek ücret kalemleri rezervasyonla saklanır; sonradan y… | 3 | 3 |
| **BR-17** | (Çekirdek) İptal politikaları (simüle iade oranı, giriş tarihinden önceki kalan güne göre): Esnek — en az 1 gün kala… | 2 | 2 |
| **BR-18** | İptal yalnızca Beklemede veya Onaylandı durumundaki, giriş tarihi henüz gelmemiş rezervasyonlar için yapılabilir; gir… | 2 | 2 |
| **BR-19** | İlan sahibi kendi ilanı için müşteri olarak rezervasyon yapamaz. | 1 | 1 |
| **BR-20** | Bir rezervasyon tek bir birime aittir; birden fazla oda için ayrı rezervasyon yapılır (temel sürümde grup/sepet rezer… | 1 | 1 |
| **BR-21** | Bir rezervasyon için en çok bir yorum yapılabilir; puan 1–5 arası tam sayıdır. | 1 | 1 |
| **BR-22** | (Çekirdek) İlan sahibinin kapattığı geceler yeni rezervasyon alamaz; kapatma mevcut Beklemede/Onaylandı rezervasyonla… | 3 | 3 |
| **BR-23** | (Çekirdek) Gece fiyatı: takvim istisnası varsa o fiyat kesindir; yoksa temel fiyat × (1 + sezon yüzdesi) × (1 + hafta… | 4 | 4 |
| **BR-24** | (Çekirdek) Uzun konaklama indirimi, konaklama toplamına, ulaşılan en yüksek asgari gece eşiğinin yüzdesiyle uygulanır… | 3 | 3 |
| **BR-25** | (Çekirdek) Tüm parasal değerler DECIMAL(10,2) ve TRY'dir; her gece fiyatı, indirim ve vergi kalemi kuruşa yarıdan yuk… | 6 | 6 |
| **BR-26** | (Çekirdek) Aynı geceyi kapsayan birden fazla sezon kuralı varsa yalnızca en yüksek öncelikli kural uygulanır; öncelik… | 1 | 1 |
| **BR-27** | (Çekirdek) İade tutarı = ödenen toplam × politika oranı; kesinti = ödenen − iade; iade ödenen tutarı aşamaz. Kalan gü… | 1 | 1 |
| **BR-28** | (Çekirdek) İlan sahibi reddi, ilan sahibi/yönetici kaynaklı iptal ve süre dolumunda ödenmiş tutarın %100'ü iade edilir. | 3 | 3 |
| **BR-29** | (Çekirdek) İptal politikası, rezervasyon oluşturulurken rezervasyonla saklanır; ilan politikası sonradan değişse de m… | 2 | 2 |
| **BR-30** | Doluluk oranı (%) = Onaylandı ve Tamamlandı rezervasyonların dönemle kesişen gece sayısı ÷ (aktif birim sayısı × döne… | 31 | 31 |
| **AC-01** | Geçerli bilgilerle yeni kullanıcı hesabı oluşturulabilmelidir. | 1 | 1 |
| **AC-02** | Arama, girilen konum ve tarih aralığına uygun aktif ilanları listelemelidir. | 1 | 1 |
| **AC-03** | Geçersiz tarih aralığı (çıkış ≤ giriş, geçmiş tarih, 30 geceden uzun) ve kapasiteyi aşan kişi sayısı reddedilmelidir. | 4 | 4 |
| **AC-04** | Müsait bir birim için rezervasyon oluşturulduğunda benzersiz rezervasyon numarası üretilmelidir. | 1 | 1 |
| **AC-05** | Aynı birim için çakışan tarih aralıklarında eş zamanlı iki istek, iki engelleyen rezervasyon oluşturamamalıdır. | 2 | 2 |
| **AC-06** | Kullanıcı yalnızca kendi rezervasyonlarını görebilmeli ve kurallara uygun olanları iptal edebilmelidir. | 1 | 1 |
| **AC-07** | İlan sahibi yalnızca yetkili olduğu ilanları düzenleyebilmeli ve bu ilanlara ait rezervasyonları görebilmelidir. | 3 | 3 |
| **AC-08** | Toplam fiyat, kullanıcı rezervasyonu onaylamadan önce gecelik döküm, indirim, vergi ve ek ücret kalemleriyle açıkça g… | 1 | 1 |
| **AC-09** | Yönetici ilanı yayından kaldırdığında yeni rezervasyon oluşturulması engellenmeli ve ilanın gelecekteki rezervasyonla… | 1 | 1 |
| **AC-11** | 10–12 Kasım için Onaylandı rezervasyon varken 12–14 Kasım ve 8–10 Kasım istekleri kabul edilmeli; 9–11, 11–13, 10–12,… | 1 | 1 |
| **AC-12** | Çakışma nedeniyle reddedilen istek hiçbir rezervasyon veya gece kaydı bırakmamalı; kullanıcıya açık mesaj ve en çok 3… | 3 | 3 |
| **AC-13** | 50 eşzamanlı istekte (aynı birim, aynı aralık) tam olarak 1 rezervasyon oluşmalı, gece kaydı sayısı gece sayısına eşi… | 1 | 1 |
| **AC-14** | Arka arkaya (çıkış günü = giriş günü) iki rezervasyon eşzamanlı gönderildiğinde ikisi de kabul edilmelidir; kısmen ke… | 4 | 4 |
| **AC-15** | Bekletme süresi dolan Beklemede rezervasyon, zamanlanmış görev çalışmamış olsa bile yeni bir rezervasyonu engellememe… | 2 | 2 |
| **AC-16** | İptal, ret veya süre dolumundan sonra geceler arama sonuçlarında ve takvimde müsait görünmeli ve yeniden rezerve edil… | 4 | 4 |
| **AC-17** | Aynı idempotency anahtarıyla art arda gönderilen iki istek tek rezervasyon oluşturmalıdır. | 1 | 1 |
| **AC-18** | İlan sahibi, Beklemede/Onaylandı rezervasyonla çakışan geceleri kapatamamalıdır. | 1 | 1 |
| **AC-19** | Başarısız simüle ödemede rezervasyon Onaylandı olmamalıdır. | 1 | 1 |
| **AC-20** | Dolu veya kapalı birimi olan ilan, o tarih aralığı için aramada müsait görünmemeli; aramada görünen birim, eşzamanlı… | 2 | 2 |
| **AC-21** | Rezervasyon sonrası fiyat veya vergi kuralı değişikliği mevcut rezervasyonun tutarını değiştirmemeli; kalemlerin topl… | 1 | 1 |
| **AC-22** | Tüm çekirdek testler tamamlandığında tutarlılık denetim sorgusu (aynı birim ve gece için birden fazla engelleyen kayı… | 1 | 1 |
| **AC-23** | Temel fiyat 1.000 TL, Temmuz sezonu +%30, hafta sonu +%20 iken 9–12 Temmuz 2027 (Cum, Cmt, Paz) konaklaması 1.560,00… | 1 | 1 |
| **AC-24** | 12–19 Temmuz 2027 (7 gece) konaklamasında %10 uzun konaklama indirimi ayrı eksi kalem olarak uygulanmalı; %10 vergiyl… | 1 | 1 |
| **AC-25** | Takvim istisnası olan gecede sezon ve hafta sonu farkı uygulanmamalı; çakışan iki sezon kuralında yüksek öncelikli ol… | 2 | 2 |
| **AC-26** | Orta politikada girişe 5 gün kala iptalde %100, 4 gün kala %50 iade; Katı politikada 14 gün kala %50, 13 gün kala %0… | 1 | 1 |
| **AC-27** | İlan sahibi reddi, ilan sahibi/yönetici kaynaklı iptal ve süre dolumunda ödenmiş tutarın tamamı iade edilmeli; ödemes… | 3 | 3 |
| **AC-28** | İlan sahibi ilan politikasını değiştirdiğinde mevcut rezervasyonların iade hesabı rezervasyon anındaki politikaya gör… | 1 | 1 |
| **AC-29** | Örnek veride en az 10 birim ve en az 3 farklı oda tipi bulunmalı; arama oda tipine göre filtrelenebilmelidir. | 13 | 13 |
| **AC-30** | Doluluk ve net gelir raporu, bilinen test verisiyle BR-30 formüllerinin elle hesaplanmış sonuçlarına eşit olmalı; yön… | 1 | 1 |
| **AC-31** | İlan sahibi JPEG/PNG/WebP resim yükleyebilmeli; farklı tür, 2 MB'tan büyük veya sahte uzantılı dosya ve başkasının il… | 7 | 7 |
| **AC-32** | İlan detayında aylık takvim ay ileri/geri gezilebilmeli; dolu ve kapalı geceler ayırt edilebilmelidir. | 2 | 2 |
| **UC-01** | Konaklama Arama | 2 | 2 |
| **UC-02** | Rezervasyon Oluşturma (ÇEKİRDEK) | 3 | 3 |
| **UC-03** | İlan, Fiyat ve Takvim Yönetimi | 2 | 2 |
| **UC-04** | Rezervasyon İptali ve Tarihlerin Serbest Bırakılması (ÇEKİRDEK) | 1 | 1 |
| **UC-05** | Rezervasyon Talebinin Onaylanması / Reddedilmesi | 4 | 4 |
| **CS-01** | İki müşteri aynı birim ve aynı aralık için aynı anda rezervasyon gönderir. | 1 | 1 |
| **CS-02** | İki müşteri kısmen kesişen aralıkları (10–12 ve 11–13) aynı anda gönderir. | 1 | 1 |
| **CS-03** | İki müşteri arka arkaya aralıkları (10–12 ve 12–14) aynı anda gönderir. | 2 | 2 |
| **CS-04** | Müşteri fiyat ekranında beklerken başka müşteri aynı geceleri alır; ilk müşteri onaylar. | 1 | 1 |
| **CS-05** | Bir Beklemede kaydın süresi dolmuş ama zamanlanmış görev henüz çalışmamıştır; başka müşteri aynı geceleri ister. | 4 | 4 |
| **CS-06** | Müşteri çift tıklar, sayfayı yeniler veya geri tuşuyla formu tekrar gönderir. | 1 | 1 |
| **CS-07** | Bir rezervasyon iptal edilirken başka müşteri aynı geceleri ister. | 2 | 2 |
| **CS-08** | İlan sahibi bir geceyi kapatırken müşteri aynı gece için rezervasyon yapar. | 1 | 1 |
| **CS-09** | Anında modda simüle ödeme başarısız olur. | 1 | 1 |
| **CS-10** | Onaylı modda ilan sahibi, 24 saatlik süre dolduktan sonra onay vermeye çalışır. | 2 | 2 |
| **CS-11** | Yönetici ilanı kaldırırken müşteri aynı ilan için rezervasyon oluşturur. | 1 | 1 |
| **CS-12** | Rezervasyon kaydı yazıldıktan sonra gece kaydı eklenirken hata oluşur veya sunucu kesilir. | 3 | 3 |
| **T-01** | Bölüm 4.2 örnek tablosundaki 8 durum (veri güdümlü). | 1 | 1 |
| **T-02** | Tüm geçerli ve geçersiz durum geçişleri (Bölüm 4.3). | 5 | 5 |
| **T-03** | Süresi dolmuş bekletme varken yeni istek (CS-05). | 1 | 1 |
| **T-04** | Aynı idempotency anahtarıyla iki gönderim (CS-06). | 1 | 1 |
| **T-05** | 50 paralel istek: aynı birim, aynı aralık (CS-01). | 2 | 2 |
| **T-06** | Paralel kısmi kesişen (CS-02) ve arka arkaya (CS-03) istekler. | 1 | 1 |
| **T-07** | Gece kaydı eklenirken hata enjekte edilir (CS-12). | 1 | 1 |
| **T-08** | Arama–rezervasyon tutarlılığı: aramada çıkan birim rezervasyonda kabul edilir; dolu/kapalı birim aramada çıkmaz. | 1 | 1 |
| **T-09** | İlan sahibi, rezervasyonlu geceyi kapatmaya çalışır (CS-08). | 1 | 1 |
| **T-10** | JSON depoda iki süreçten eşzamanlı yazma (Aşama 2). | 1 | 1 |
| **T-11** | Tutarlılık denetim sorgusu: aynı (birim, gece) için birden fazla engelleyen kayıt. | 4 | 4 |
| **T-12** | Fiyat matrisi: yalnızca temel fiyat; yalnızca hafta sonu; yalnızca sezon; sezon + hafta sonu birlikte; takvim istisna… | 7 | 7 |
| **T-13** | Gecelik döküm tutarlılığı ve yuvarlama (ör. 333,33 TL temel fiyat). | 1 | 1 |
| **T-14** | İade matrisi: üç politika için eşik gününün hemen öncesi ve sonrası (13/14 gün, 4/5 gün, 0/1 gün); ödemesiz Beklemede… | 6 | 6 |
| **T-15** | Doluluk ve net gelir raporu formülleri (BR-30) bilinen veriyle. | 1 | 1 |

Testi olan SRS kodu: 160 / 162.

## D. Özet (MySQL)

| Ölçüt | Sayı |
| --- | ---: |
| Kaynak kodda test metodu | 307 |
| Test metodu (MySQL junit; veri sağlayıcılı durumlar tek metotta birleşir, PHPUnit sayısı daha yüksektir) | 307 |
| Geçen | 305 |
| Kalan | 0 |
| Atlanan | 2 |
| Kaynakta olup junit'te olmayan | 0 |
| Testi olan VT kodu | 8 / 8 |

## Gerekçesi yazılmamış kodlar

yok
