<?php

declare(strict_types=1);

namespace App\Core;

use App\Controller\AdminController;
use App\Controller\ApiController;
use App\Controller\AuthController;
use App\Controller\ComplaintController;
use App\Controller\Controller;
use App\Controller\HomeController;
use App\Controller\HostController;
use App\Controller\MailboxController;
use App\Controller\ProfileController;
use App\Controller\PropertyController;
use App\Controller\ReservationController;
use App\Controller\ReviewController;
use App\Exception\StorageUnavailableException;
use App\Repository\AmenityRepositoryInterface;
use App\Repository\AnalyticsRepositoryInterface;
use App\Repository\AuditLogRepositoryInterface;
use App\Repository\BookableUnitRepositoryInterface;
use App\Repository\CalendarRepositoryInterface;
use App\Repository\ComplaintRepositoryInterface;
use App\Repository\DataSnapshotInterface;
use App\Repository\FavoriteRepositoryInterface;
use App\Repository\Json\JsonAmenityRepository;
use App\Repository\Json\JsonAnalyticsRepository;
use App\Repository\Json\JsonAuditLogRepository;
use App\Repository\Json\JsonBookableUnitRepository;
use App\Repository\Json\JsonCalendarRepository;
use App\Repository\Json\JsonComplaintRepository;
use App\Repository\Json\JsonDataSnapshot;
use App\Repository\Json\JsonDatabase;
use App\Repository\Json\JsonFavoriteRepository;
use App\Repository\Json\JsonLoginAttemptRepository;
use App\Repository\Json\JsonNotificationRepository;
use App\Repository\Json\JsonPasswordResetTokenRepository;
use App\Repository\Json\JsonPaymentRepository;
use App\Repository\Json\JsonPhotoRepository;
use App\Repository\Json\JsonPriceRuleRepository;
use App\Repository\Json\JsonPricingRuleRepository;
use App\Repository\Json\JsonPropertyRepository;
use App\Repository\Json\JsonReservationRepository;
use App\Repository\Json\JsonReviewRepository;
use App\Repository\Json\JsonTransactionManager;
use App\Repository\Json\JsonUserRepository;
use App\Repository\MySql\Migrator;
use App\Repository\MySql\MySqlAmenityRepository;
use App\Repository\MySql\MySqlAnalyticsRepository;
use App\Repository\MySql\MySqlAuditLogRepository;
use App\Repository\MySql\MySqlBookableUnitRepository;
use App\Repository\MySql\MySqlCalendarRepository;
use App\Repository\MySql\MySqlComplaintRepository;
use App\Repository\MySql\MySqlDataSnapshot;
use App\Repository\MySql\MySqlDatabase;
use App\Repository\MySql\MySqlFavoriteRepository;
use App\Repository\MySql\MySqlLoginAttemptRepository;
use App\Repository\MySql\MySqlNotificationRepository;
use App\Repository\MySql\MySqlPasswordResetTokenRepository;
use App\Repository\MySql\MySqlPaymentRepository;
use App\Repository\MySql\MySqlPhotoRepository;
use App\Repository\MySql\MySqlPriceRuleRepository;
use App\Repository\MySql\MySqlPricingRuleRepository;
use App\Repository\MySql\MySqlPropertyRepository;
use App\Repository\MySql\MySqlReservationRepository;
use App\Repository\MySql\MySqlReviewRepository;
use App\Repository\MySql\MySqlTransactionManager;
use App\Repository\MySql\MySqlUserRepository;
use App\Repository\LoginAttemptRepositoryInterface;
use App\Repository\NotificationRepositoryInterface;
use App\Repository\PasswordResetTokenRepositoryInterface;
use App\Repository\PaymentRepositoryInterface;
use App\Repository\PhotoRepositoryInterface;
use App\Repository\PriceRuleRepositoryInterface;
use App\Repository\PricingRuleRepositoryInterface;
use App\Repository\PropertyRepositoryInterface;
use App\Repository\ReservationRepositoryInterface;
use App\Repository\ReviewRepositoryInterface;
use App\Repository\TransactionManagerInterface;
use App\Repository\UserRepositoryInterface;
use App\Router;
use App\Service\AnalyticsService;
use App\Service\AuditService;
use App\Service\AuthService;
use App\Service\AvailabilityService;
use App\Service\CalendarImportService;
use App\Service\BackupService;
use App\Service\BookingConflictService;
use App\Service\ComplaintService;
use App\Service\ConsistencyAuditService;
use App\Service\FavoriteService;
use App\Service\Mail\FileMailbox;
use App\Service\Mail\FileMailer;
use App\Service\Mail\MailerInterface;
use App\Service\Mail\SmtpMailer;
use App\Service\NotificationService;
use App\Service\PaymentService;
use App\Service\PhotoService;
use App\Service\PriceRuleService;
use App\Service\PricingService;
use App\Service\PropertyService;
use App\Service\RateLimiter;
use App\Service\RefundService;
use App\Service\ReportService;
use App\Service\ReservationService;
use App\Service\ReservationStateMachine;
use App\Service\ReviewService;
use App\Service\LogAlertService;
use App\Service\ScheduledTaskService;
use App\Service\UserService;
use App\Support\ClockInterface;
use App\Support\FileStore;
use App\Support\LogAlertState;
use App\Support\FileRateLimitStore;
use App\Support\Logger;
use App\Support\RateLimitStoreInterface;
use App\Support\Settings;
use App\Support\SystemClock;
use InvalidArgumentException;

/**
 * Nesnelerin birbirine bağlandığı tek yer (composition root).
 * Depo (repository) uygulaması "storage" ayarına göre JSON (Aşama 2) veya MySQL (Aşama 3) seçilir;
 * servisler ve controller'lar değişmez (tasarim.md kontrol sorusu).
 */
final class Container
{
    /** @var array<string, object> */
    private array $instances = [];

    public function __construct(
        public readonly Settings $settings,
        public readonly ClockInterface $clock,
    ) {
    }

    /** @param array<string, mixed> $config */
    public static function fromConfig(array $config, ?ClockInterface $clock = null): self
    {
        $settings = Settings::fromArray($config);
        date_default_timezone_set($settings->timezone);

        return new self($settings, $clock ?? new SystemClock($settings->timezone));
    }

    /**
     * @template T of object
     * @param callable(): T $factory
     * @return T
     */
    private function once(string $key, callable $factory): object
    {
        /** @var T */
        return $this->instances[$key] ??= $factory();
    }

    // ------------------------------------------------------------ altyapı

    /** Aşama 2 veri deposu: storage/data altındaki JSON tablo dosyaları (varsayılan). */
    public function jsonDatabase(): JsonDatabase
    {
        return $this->once('jsonDatabase', fn (): JsonDatabase => new JsonDatabase(
            $this->settings->dataDir,
            null,
            $this->settings->lockTimeoutSeconds,
            $this->settings->lockRetries,
        ));
    }

    /** Aşama 3 veri deposu: PDO + MySQL (EVOTEL_STORAGE=mysql). */
    public function mysqlDatabase(): MySqlDatabase
    {
        return $this->once('mysqlDatabase', fn (): MySqlDatabase => new MySqlDatabase(
            $this->settings->dbHost,
            $this->settings->dbPort,
            $this->settings->dbName,
            $this->settings->dbUser,
            $this->settings->dbPassword,
            (int) ceil($this->settings->lockTimeoutSeconds),
            $this->settings->lockRetries,
        ));
    }

    public function migrator(): Migrator
    {
        $dir = $this->settings->migrationsDir !== '' ? $this->settings->migrationsDir : dirname(__DIR__, 2) . '/database/migrations';

        return $this->once('migrator', fn (): Migrator => new Migrator($this->mysqlDatabase(), $dir));
    }

    public function tx(): TransactionManagerInterface
    {
        return $this->once('tx', fn (): TransactionManagerInterface => $this->settings->usesMySql()
            ? new MySqlTransactionManager($this->mysqlDatabase())
            : new JsonTransactionManager($this->jsonDatabase()));
    }

    /** Tüm kayıtları siler, şemayı korur (örnek veri yüklemeden önce ve testlerde). */
    public function resetStorage(): void
    {
        if ($this->settings->usesMySql()) {
            $this->migrator()->truncateAll();

            return;
        }
        $this->jsonDatabase()->truncateAll();
    }

    /** Sunumda boş veriyle demo yapılmaz: depo boşsa (hiç kullanıcı yoksa) örnek veri yüklenmelidir. */
    public function needsDemoData(): bool
    {
        if (!$this->settings->usesMySql()) {
            return !is_file($this->settings->dataDir . '/users.json');
        }
        $db = $this->mysqlDatabase();
        if (!$db->hasTable('users')) {
            throw new StorageUnavailableException('Veritabanı tabloları bulunamadı. Önce "php bin/migrate.php" komutunu çalıştırın.');
        }

        return !$db->hasRows('users');
    }

    /**
     * Repository deseni: her depo arayüzünün iki uygulaması vardır (JSON ve MySQL). Hangisinin
     * kullanılacağına yalnızca burada, "storage" ayarına göre karar verilir; servisler farkı bilmez.
     *
     * @template T of object
     * @param class-string<T> $interface
     * @param class-string<T> $json
     * @param class-string<T> $mysql
     * @return T
     */
    private function repository(string $interface, string $json, string $mysql): object
    {
        return $this->once($interface, fn (): object => $this->settings->usesMySql()
            ? new $mysql($this->mysqlDatabase())
            : new $json($this->jsonDatabase()));
    }

    public function logger(): Logger
    {
        return $this->once('logger', fn (): Logger => new Logger($this->settings->logFile, $this->clock, $this->settings->logMaxBytes, $this->settings->logMaxFiles));
    }

    // ------------------------------------------------------------ depolar (JSON veya MySQL)

    public function users(): UserRepositoryInterface
    {
        return $this->repository(UserRepositoryInterface::class, JsonUserRepository::class, MySqlUserRepository::class);
    }

    public function loginAttempts(): LoginAttemptRepositoryInterface
    {
        return $this->repository(LoginAttemptRepositoryInterface::class, JsonLoginAttemptRepository::class, MySqlLoginAttemptRepository::class);
    }

    public function resetTokens(): PasswordResetTokenRepositoryInterface
    {
        return $this->repository(PasswordResetTokenRepositoryInterface::class, JsonPasswordResetTokenRepository::class, MySqlPasswordResetTokenRepository::class);
    }

    public function properties(): PropertyRepositoryInterface
    {
        return $this->repository(PropertyRepositoryInterface::class, JsonPropertyRepository::class, MySqlPropertyRepository::class);
    }

    public function units(): BookableUnitRepositoryInterface
    {
        return $this->repository(BookableUnitRepositoryInterface::class, JsonBookableUnitRepository::class, MySqlBookableUnitRepository::class);
    }

    public function amenities(): AmenityRepositoryInterface
    {
        return $this->repository(AmenityRepositoryInterface::class, JsonAmenityRepository::class, MySqlAmenityRepository::class);
    }

    public function photos(): PhotoRepositoryInterface
    {
        return $this->repository(PhotoRepositoryInterface::class, JsonPhotoRepository::class, MySqlPhotoRepository::class);
    }

    public function calendar(): CalendarRepositoryInterface
    {
        return $this->repository(CalendarRepositoryInterface::class, JsonCalendarRepository::class, MySqlCalendarRepository::class);
    }

    public function priceRules(): PriceRuleRepositoryInterface
    {
        return $this->repository(PriceRuleRepositoryInterface::class, JsonPriceRuleRepository::class, MySqlPriceRuleRepository::class);
    }

    public function pricingRules(): PricingRuleRepositoryInterface
    {
        return $this->repository(PricingRuleRepositoryInterface::class, JsonPricingRuleRepository::class, MySqlPricingRuleRepository::class);
    }

    public function reservations(): ReservationRepositoryInterface
    {
        return $this->repository(ReservationRepositoryInterface::class, JsonReservationRepository::class, MySqlReservationRepository::class);
    }

    public function payments(): PaymentRepositoryInterface
    {
        return $this->repository(PaymentRepositoryInterface::class, JsonPaymentRepository::class, MySqlPaymentRepository::class);
    }

    public function reviews(): ReviewRepositoryInterface
    {
        return $this->repository(ReviewRepositoryInterface::class, JsonReviewRepository::class, MySqlReviewRepository::class);
    }

    public function favorites(): FavoriteRepositoryInterface
    {
        return $this->repository(FavoriteRepositoryInterface::class, JsonFavoriteRepository::class, MySqlFavoriteRepository::class);
    }

    public function notifications(): NotificationRepositoryInterface
    {
        return $this->repository(NotificationRepositoryInterface::class, JsonNotificationRepository::class, MySqlNotificationRepository::class);
    }

    public function complaints(): ComplaintRepositoryInterface
    {
        return $this->repository(ComplaintRepositoryInterface::class, JsonComplaintRepository::class, MySqlComplaintRepository::class);
    }

    public function auditLogs(): AuditLogRepositoryInterface
    {
        return $this->repository(AuditLogRepositoryInterface::class, JsonAuditLogRepository::class, MySqlAuditLogRepository::class);
    }

    /** Yönetici analiz sorguları (JOIN + pencere fonksiyonu). */
    public function analytics(): AnalyticsRepositoryInterface
    {
        return $this->repository(AnalyticsRepositoryInterface::class, JsonAnalyticsRepository::class, MySqlAnalyticsRepository::class);
    }

    // ------------------------------------------------------------ servisler

    public function auditService(): AuditService
    {
        return $this->once('auditService', fn (): AuditService => new AuditService($this->auditLogs(), $this->clock));
    }

    public function notificationService(): NotificationService
    {
        return $this->once('notificationService', fn (): NotificationService => new NotificationService($this->notifications(), $this->clock));
    }

    public function paymentService(): PaymentService
    {
        return $this->once('paymentService', fn (): PaymentService => new PaymentService($this->payments(), $this->clock));
    }

    public function stateMachine(): ReservationStateMachine
    {
        return $this->once('stateMachine', fn (): ReservationStateMachine => new ReservationStateMachine(
            $this->reservations(),
            $this->auditService(),
            $this->clock,
            $this->logger(),
        ));
    }

    public function bookingConflictService(): BookingConflictService
    {
        return $this->once('bookingConflictService', fn (): BookingConflictService => new BookingConflictService(
            $this->reservations(),
            $this->calendar(),
            $this->stateMachine(),
            $this->paymentService(),
            $this->notificationService(),
            $this->clock,
            $this->settings,
            $this->logger(),
        ));
    }

    public function availabilityService(): AvailabilityService
    {
        return $this->once('availabilityService', fn (): AvailabilityService => new AvailabilityService(
            $this->bookingConflictService(),
            $this->units(),
            $this->properties(),
            $this->calendar(),
            $this->reservations(),
            $this->tx(),
            $this->auditService(),
            $this->clock,
            $this->settings,
        ));
    }

    public function calendarImportService(): CalendarImportService
    {
        return $this->once('calendarImportService', fn (): CalendarImportService => new CalendarImportService(
            $this->availabilityService(),
            $this->properties(),
            $this->units(),
            $this->tx(),
            $this->fileStore(),
            $this->clock,
            $this->settings,
            PHP_SAPI !== 'cli', // CLI'da HTTP yüklemesi yoktur; testler geçici dosya verebilsin
        ));
    }

    public function pricingService(): PricingService
    {
        return $this->once('pricingService', fn (): PricingService => new PricingService($this->priceRules(), $this->pricingRules(), $this->calendar()));
    }

    public function priceRuleService(): PriceRuleService
    {
        return $this->once('priceRuleService', fn (): PriceRuleService => new PriceRuleService(
            $this->properties(),
            $this->units(),
            $this->priceRules(),
            $this->pricingRules(),
            $this->tx(),
            $this->auditService(),
            $this->settings,
        ));
    }

    public function refundService(): RefundService
    {
        return $this->once('refundService', fn (): RefundService => new RefundService());
    }

    public function reservationService(): ReservationService
    {
        return $this->once('reservationService', fn (): ReservationService => new ReservationService(
            $this->tx(),
            $this->reservations(),
            $this->units(),
            $this->properties(),
            $this->users(),
            $this->reviews(),
            $this->bookingConflictService(),
            $this->pricingService(),
            $this->refundService(),
            $this->paymentService(),
            $this->notificationService(),
            $this->stateMachine(),
            $this->auditService(),
            $this->clock,
            $this->settings,
            $this->logger(),
        ));
    }

    public function propertyService(): PropertyService
    {
        return $this->once('propertyService', fn (): PropertyService => new PropertyService(
            $this->properties(),
            $this->units(),
            $this->amenities(),
            $this->photos(),
            $this->reviews(),
            $this->users(),
            $this->favorites(),
            $this->reservations(),
            $this->availabilityService(),
            $this->bookingConflictService(),
            $this->pricingService(),
            $this->refundService(),
            $this->reservationService(),
            $this->notificationService(),
            $this->auditService(),
            $this->tx(),
            $this->clock,
            $this->settings,
        ));
    }

    /** FR-04 e-postası: varsayılan simüle posta kutusu (storage/mail); 'smtp' seçilirse gerçek gönderim. */
    public function mailer(): MailerInterface
    {
        return $this->once('mailer', fn (): MailerInterface => $this->settings->usesSmtp()
            ? $this->smtpMailer()
            : new FileMailer($this->settings->mailDir, $this->clock, $this->fileStore()));
    }

    public function smtpMailer(): SmtpMailer
    {
        $s = $this->settings;

        return $this->once('smtpMailer', fn (): SmtpMailer => new SmtpMailer(
            $s->smtpHost,
            $s->smtpPort,
            $s->smtpSecure,
            $s->smtpUser,
            $s->smtpPassword,
            $s->mailFrom !== '' ? $s->mailFrom : $s->smtpUser,
            $s->mailFromName,
            $this->clock,
        ));
    }

    /** Geliştirme: simüle iletileri okur (/posta-kutusu). SMTP seçiliyse iletiler gerçek kutuya gittiği için kapalıdır. */
    public function mailbox(): FileMailbox
    {
        return $this->once('mailbox', fn (): FileMailbox => new FileMailbox(
            $this->settings->mailDir,
            $this->settings->mailInbox && !$this->settings->usesSmtp(),
            $this->fileStore(),
        ));
    }

    /** Servis katmanının dosya G/Ç'si (yedek, simüle posta kutusu). */
    public function fileStore(): FileStore
    {
        return $this->once('fileStore', fn (): FileStore => new FileStore());
    }

    public function authService(): AuthService
    {
        return $this->once('authService', fn (): AuthService => new AuthService(
            $this->users(),
            $this->loginAttempts(),
            $this->resetTokens(),
            $this->mailer(),
            $this->tx(),
            $this->clock,
            $this->settings,
            $this->logger(),
        ));
    }

    /** IP bazlı hız sınırı sayaçları: veri deposu kipinden bağımsız tek dosya uygulaması (ER'ye tablo eklenmez). */
    public function rateLimitStore(): RateLimitStoreInterface
    {
        $dir = $this->settings->rateLimitDir !== '' ? $this->settings->rateLimitDir : dirname(__DIR__, 2) . '/storage/ratelimit';

        return $this->once('rateLimitStore', fn (): RateLimitStoreInterface => new FileRateLimitStore($dir, $this->settings->rateLimitMaxEntries));
    }

    public function rateLimiter(): RateLimiter
    {
        return $this->once('rateLimiter', function (): RateLimiter {
            $store = $this->rateLimitStore();
            // IP özetlerinin HMAC tuzu depo dizininde tutulur (dosya deposu dışındaki bir uygulamada tuz boştur).
            $secret = $store instanceof FileRateLimitStore ? $store->secret() : '';

            return new RateLimiter($store, $this->clock, $this->settings->rateLimits, $secret);
        });
    }

    public function userService(): UserService
    {
        return $this->once('userService', fn (): UserService => new UserService($this->users(), $this->auditService(), $this->tx()));
    }

    public function favoriteService(): FavoriteService
    {
        return $this->once('favoriteService', fn (): FavoriteService => new FavoriteService($this->favorites(), $this->properties(), $this->tx(), $this->clock));
    }

    public function reviewService(): ReviewService
    {
        return $this->once('reviewService', fn (): ReviewService => new ReviewService(
            $this->reviews(),
            $this->reservations(),
            $this->units(),
            $this->properties(),
            $this->users(),
            $this->auditService(),
            $this->tx(),
            $this->clock,
        ));
    }

    public function complaintService(): ComplaintService
    {
        return $this->once('complaintService', fn (): ComplaintService => new ComplaintService(
            $this->complaints(),
            $this->properties(),
            $this->reservations(),
            $this->units(),
            $this->users(),
            $this->auditService(),
            $this->notificationService(),
            $this->tx(),
            $this->clock,
        ));
    }

    public function reportService(): ReportService
    {
        return $this->once('reportService', fn (): ReportService => new ReportService($this->properties(), $this->units(), $this->reservations(), $this->settings->reportMaxDays));
    }

    public function analyticsService(): AnalyticsService
    {
        return $this->once('analyticsService', fn (): AnalyticsService => new AnalyticsService(
            $this->analytics(),
            $this->settings->analysisMinReservations,
            $this->settings->analysisTopN,
            $this->settings->analysisTrendMonths,
            $this->settings->reportMaxDays,
        ));
    }

    public function photoService(): PhotoService
    {
        return $this->once('photoService', fn (): PhotoService => new PhotoService(
            $this->photos(),
            $this->properties(),
            $this->units(),
            $this->tx(),
            $this->settings->uploadDir,
            $this->settings->uploadMaxBytes,
            $this->settings->photoMaxPerProperty,
        ));
    }

    /** Tüm tabloların tutarlı anlık görüntüsü (yedekleme). */
    public function dataSnapshot(): DataSnapshotInterface
    {
        return $this->repository(DataSnapshotInterface::class, JsonDataSnapshot::class, MySqlDataSnapshot::class);
    }

    /** NFR-09: yedek alma / geri yükleme (depodan bağımsız). */
    public function backupService(): BackupService
    {
        $dir = $this->settings->backupDir !== '' ? $this->settings->backupDir : dirname(__DIR__, 2) . '/storage/backups';

        return $this->once('backupService', fn (): BackupService => new BackupService(
            $this->dataSnapshot(),
            $dir,
            $this->settings->storage,
            $this->clock,
            $this->logger(),
            $this->fileStore(),
        ));
    }

    public function logAlertService(): LogAlertService
    {
        return $this->once('logAlertService', fn (): LogAlertService => new LogAlertService(
            $this->logger(),
            $this->users(),
            $this->notificationService(),
            $this->clock,
            new LogAlertState(dirname($this->settings->logFile) . '/uyari-durumu.txt'),
            $this->settings->logAlertWindowMinutes,
            $this->settings->logAlertThreshold,
        ));
    }

    public function scheduledTaskService(): ScheduledTaskService
    {
        return $this->once('scheduledTaskService', fn (): ScheduledTaskService => new ScheduledTaskService($this->reservationService(), $this->logger()));
    }

    public function consistencyAuditService(): ConsistencyAuditService
    {
        return $this->once('consistencyAuditService', fn (): ConsistencyAuditService => new ConsistencyAuditService($this->reservations(), $this->bookingConflictService()));
    }

    // ------------------------------------------------------------ web katmanı

    public function session(): Session
    {
        return $this->once('session', fn (): Session => new Session($this->settings->sessionTimeoutMinutes, $this->settings->sessionSameSite));
    }

    public function csrf(): Csrf
    {
        return $this->once('csrf', fn (): Csrf => new Csrf($this->session()));
    }

    public function auth(): Auth
    {
        return $this->once('auth', fn (): Auth => new Auth($this->session(), $this->users()));
    }

    public function view(string $basePath = ''): View
    {
        return $this->once('view', fn (): View => new View($this->settings->viewsDir, $basePath));
    }

    public function router(): Router
    {
        return $this->once('router', function (): Router {
            $router = new Router();
            $register = require dirname(__DIR__, 2) . '/config/routes.php';
            $register($router);

            return $router;
        });
    }

    /** @param class-string $class */
    public function controller(string $class): Controller
    {
        $v = $this->view();
        $s = $this->session();
        $a = $this->auth();

        return match ($class) {
            ApiController::class => new ApiController($v, $s, $a, $this->reservationService(), $this->clock),
            HomeController::class => new HomeController($v, $s, $a, $this->propertyService()),
            AuthController::class => new AuthController($v, $s, $a, $this->authService(), $this->clock, $this->settings->appUrl),
            MailboxController::class => new MailboxController($v, $s, $a, $this->mailbox()),
            PropertyController::class => new PropertyController(
                $v,
                $s,
                $a,
                $this->propertyService(),
                $this->availabilityService(),
                $this->photoService(),
                $this->clock,
            ),
            ReservationController::class => new ReservationController($v, $s, $a, $this->reservationService(), $this->clock),
            ReviewController::class => new ReviewController($v, $s, $a, $this->reviewService(), $this->reservationService()),
            ProfileController::class => new ProfileController(
                $v,
                $s,
                $a,
                $this->userService(),
                $this->authService(),
                $this->favoriteService(),
                $this->propertyService(),
                $this->notificationService(),
            ),
            ComplaintController::class => new ComplaintController($v, $s, $a, $this->complaintService()),
            HostController::class => new HostController(
                $v,
                $s,
                $a,
                $this->propertyService(),
                $this->availabilityService(),
                $this->priceRuleService(),
                $this->pricingService(),
                $this->photoService(),
                $this->reservationService(),
                $this->reportService(),
                $this->clock,
                $this->calendarImportService(),
            ),
            AdminController::class => new AdminController(
                $v,
                $s,
                $a,
                $this->userService(),
                $this->propertyService(),
                $this->complaintService(),
                $this->reviewService(),
                $this->reportService(),
                $this->analyticsService(),
                $this->auditService(),
                $this->scheduledTaskService(),
                $this->consistencyAuditService(),
                $this->clock,
                $this->settings,
            ),
            default => throw new InvalidArgumentException('Bilinmeyen controller: ' . $class),
        };
    }
}
