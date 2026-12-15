<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\AppException;
use App\Exception\ForbiddenException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Model\CalendarStatus;
use App\Repository\BookableUnitRepositoryInterface;
use App\Repository\PropertyRepositoryInterface;
use App\Repository\TransactionManagerInterface;
use App\Support\ClockInterface;
use App\Support\Decimal;
use App\Support\FileStore;
use App\Support\Settings;
use DateTimeImmutable;
use finfo;
use InvalidArgumentException;

/**
 * FR-22 genişletmesi: ilan sahibinin takvim istisnalarını (birim, tarih, açık/kapalı, özel fiyat) CSV ile toplu içe aktarması.
 *
 * Kurallar tek yerde kalır: her satır {@see AvailabilityService::setCalendarRange()} ile yazılır; sahiplik, geçmiş tarih,
 * 365 gün sınırı, fiyat ve rezervasyonlu geceyi kapatma denetimi oradadır, burada kopyalanmaz.
 * Hepsi-ya-hiç: tek işlem içinde bütün satırlar denenir; bir satır bile hatalıysa işlem geri alınır, hiçbir şey yazılmaz.
 *
 * Birim sütunu birim KİMLİĞİDİR: birim adı yalnızca ilan içinde benzersizdir (UK property_id+name); farklı ilanlarda
 * aynı ad ("101") bulunabilir ve ad yazım farkına açıktır. Örnek CSV sahibin gerçek kimliklerini verir.
 */
final class CalendarImportService
{
    public const HEADER = ['birim', 'tarih', 'durum', 'ozel_fiyat'];

    private const ALLOWED_EXTENSIONS = ['csv'];
    private const ALLOWED_MIMES = ['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv', 'inode/x-empty'];

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly PropertyRepositoryInterface $properties,
        private readonly BookableUnitRepositoryInterface $units,
        private readonly TransactionManagerInterface $tx,
        private readonly FileStore $files,
        private readonly ClockInterface $clock,
        private readonly Settings $settings,
        private readonly bool $requireHttpUpload = true,
    ) {
    }

    public function maxRows(): int
    {
        return $this->settings->csvMaxRows;
    }

    public function maxBytes(): int
    {
        return $this->settings->csvMaxBytes;
    }

    /**
     * Yüklenen dosyayı doğrular (boyut, uzantı, MIME) ve içe aktarır.
     *
     * @param array<string, mixed> $file $_FILES['csv'] girdisi (controller iletir)
     * @return int içe aktarılan satır sayısı
     */
    public function importUpload(int $ownerId, array $file): int
    {
        $error = is_int($file['error'] ?? null) ? $file['error'] : UPLOAD_ERR_NO_FILE;
        $limit = 'Dosya en çok ' . intdiv($this->settings->csvMaxBytes, 1024) . ' KB olabilir.';
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw ValidationException::single('csv', $limit);
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw ValidationException::single('csv', 'Lütfen bir CSV dosyası seçin.');
        }
        $tmp = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $name = is_string($file['name'] ?? null) ? $file['name'] : '';
        if ($tmp === '' || !$this->files->isFile($tmp) || ($this->requireHttpUpload && !is_uploaded_file($tmp))) {
            throw ValidationException::single('csv', 'Dosya yüklenemedi, lütfen tekrar deneyin.');
        }
        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::single('csv', 'Yalnızca .csv uzantılı dosya yüklenebilir.');
        }
        $size = (int) filesize($tmp);
        if ($size <= 0) {
            throw ValidationException::single('csv', 'Dosya boş.');
        }
        if ($size > $this->settings->csvMaxBytes) {
            throw ValidationException::single('csv', $limit);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::single('csv', 'Dosya CSV (metin) biçiminde değil.');
        }
        $content = $this->files->read($tmp);
        if ($content === null) {
            throw ValidationException::single('csv', 'Dosya okunamadı.');
        }

        return $this->import($ownerId, $content);
    }

    /**
     * CSV metnini içe aktarır; hepsi-ya-hiç.
     *
     * @return int içe aktarılan satır sayısı
     */
    public function import(int $ownerId, string $content): int
    {
        if (strlen($content) > $this->settings->csvMaxBytes) {
            throw ValidationException::single('csv', 'Dosya en çok ' . intdiv($this->settings->csvMaxBytes, 1024) . ' KB olabilir.');
        }
        $rows = $this->parse($content);

        return $this->tx->transactional(function () use ($ownerId, $rows): int {
            $errors = [];
            $seen = [];
            foreach ($rows as $line => $row) {
                try {
                    $key = $row['unit'] . '|' . $row['date']->format('Y-m-d');
                    if (isset($seen[$key])) {
                        throw ValidationException::single('csv', 'Aynı birim ve tarih ' . $seen[$key] . '. satırda da var.');
                    }
                    $seen[$key] = $line;
                    $this->availability->setCalendarRange($ownerId, $row['unit'], $row['date'], $row['date'], $row['status'], $row['price']);
                } catch (ValidationException | ForbiddenException | NotFoundException $e) {
                    $errors['satir' . $line] = $line . '. satır: ' . $this->rowMessage($e);
                }
            }
            if ($errors !== []) {
                // İşlem geri alınır: hiçbir satır yazılmaz. Gösterilen hata sayısı sınırlıdır.
                throw new ValidationException($this->limitErrors($errors, count($errors)));
            }

            return count($rows);
        });
    }

    /**
     * Örnek CSV: başlık + sahibin gerçek birimlerinden en çok 2 örnek satır.
     *
     * @return list<list<string>>
     */
    public function sampleRows(int $ownerId): array
    {
        $rows = [self::HEADER];
        $tomorrow = $this->clock->today()->modify('+1 day');
        $i = 0;
        foreach ($this->properties->findByOwner($ownerId) as $property) {
            foreach ($this->units->findByProperty((int) $property->id) as $unit) {
                $date = $tomorrow->modify('+' . $i . ' days')->format('Y-m-d');
                $rows[] = $i === 0 ? [(string) $unit->id, $date, 'acik', '1250,50'] : [(string) $unit->id, $date, 'kapali', ''];
                if (++$i >= 2) {
                    break 2;
                }
            }
        }
        if ($i === 0) {
            $rows[] = ['1', $tomorrow->format('Y-m-d'), 'acik', '1250,50'];
        }

        return $rows;
    }

    /**
     * @return array<int, array{unit: int, date: DateTimeImmutable, status: CalendarStatus, price: ?int}> satır no => veri
     */
    private function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (!mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::single('csv', 'Dosya UTF-8 olarak kaydedilmelidir.');
        }
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $headerIndex = null;
        foreach ($lines as $i => $line) {
            if (trim($line) !== '') {
                $headerIndex = $i;
                break;
            }
        }
        if ($headerIndex === null) {
            throw ValidationException::single('csv', 'Dosya boş.');
        }
        $delimiter = substr_count($lines[$headerIndex], ';') > substr_count($lines[$headerIndex], ',') ? ';' : ',';
        $header = array_map(static fn (?string $c): string => strtolower(trim((string) $c)), str_getcsv($lines[$headerIndex], $delimiter, '"', ''));
        if ($header !== self::HEADER) {
            throw ValidationException::single('csv', 'İlk satır başlık olmalıdır: ' . implode(';', self::HEADER));
        }

        $rows = [];
        $errors = [];
        $count = 0;
        foreach ($lines as $i => $line) {
            if ($i <= $headerIndex || trim($line) === '') {
                continue;
            }
            if (++$count > $this->settings->csvMaxRows) {
                throw ValidationException::single('csv', 'En çok ' . $this->settings->csvMaxRows . ' veri satırı yüklenebilir.');
            }
            $lineNo = $i + 1;
            $cells = array_map(static fn (?string $c): string => trim((string) $c), str_getcsv($line, $delimiter, '"', ''));
            try {
                $rows[$lineNo] = $this->parseRow($cells);
            } catch (InvalidArgumentException $e) {
                $errors['satir' . $lineNo] = $lineNo . '. satır: ' . $e->getMessage();
            }
        }
        if ($errors !== []) {
            throw new ValidationException($this->limitErrors($errors, count($errors)));
        }
        if ($rows === []) {
            throw ValidationException::single('csv', 'Dosyada veri satırı yok.');
        }

        return $rows;
    }

    /**
     * @param list<string> $cells
     * @return array{unit: int, date: DateTimeImmutable, status: CalendarStatus, price: ?int}
     */
    private function parseRow(array $cells): array
    {
        if (count($cells) < 3 || count($cells) > 4) {
            throw new InvalidArgumentException('Sütun sayısı 4 olmalıdır (' . implode(';', self::HEADER) . ').');
        }
        if (!preg_match('/^[1-9]\d{0,9}$/', $cells[0])) {
            throw new InvalidArgumentException('Birim, birim kimliği (sayı) olmalıdır.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $cells[1]);
        if ($date === false || $date->format('Y-m-d') !== $cells[1]) {
            throw new InvalidArgumentException('Tarih YYYY-AA-GG biçiminde olmalıdır.');
        }
        $status = CalendarStatus::tryFrom(strtolower($cells[2]));
        if ($status === null) {
            throw new InvalidArgumentException('Durum "acik" veya "kapali" olmalıdır.');
        }
        $priceText = $this->normalizePrice($cells[3] ?? '');
        if ($priceText !== '' && !Decimal::isValid($priceText)) {
            throw new InvalidArgumentException('Özel fiyat geçersiz (ör. 1234.50 veya 1.234,50).');
        }

        return ['unit' => (int) $cells[0], 'date' => $date, 'status' => $status, 'price' => $priceText === '' ? null : Decimal::toInt($priceText)];
    }

    /** "1.234,50" ve "1234.50" biçimlerini "1234.50"ye çevirir (float yok). */
    private function normalizePrice(string $value): string
    {
        $v = str_replace([' ', "\u{00A0}"], '', $value);
        $comma = strrpos($v, ',');
        $dot = strrpos($v, '.');
        if ($comma !== false && $dot !== false) {
            return $comma > $dot ? str_replace(',', '.', str_replace('.', '', $v)) : str_replace(',', '', $v);
        }

        return $comma !== false ? str_replace(',', '.', $v) : $v;
    }

    private function rowMessage(AppException $e): string
    {
        // Sahiplik ve varlık ayrımı sızdırılmaz: başkasının birimi ile olmayan birim aynı iletiyi verir.
        if ($e instanceof ValidationException) {
            return implode(' ', $e->errors());
        }

        return 'Birim bulunamadı veya size ait değil.';
    }

    /**
     * @param array<string, string> $errors
     * @return array<string, string>
     */
    private function limitErrors(array $errors, int $total): array
    {
        $shown = array_slice($errors, 0, $this->settings->csvMaxErrors, true);
        if ($total > count($shown)) {
            $shown['csv_fazla'] = '... ve ' . ($total - count($shown)) . ' hata daha. Önce yukarıdakileri düzeltin.';
        }

        return $shown;
    }
}
