<?php
/**
 * Yönetici gelişmiş analizleri: şehir performansı, aylık trend, iptal/ret oranı, müşteri segmenti.
 * Yalnızca tablo ve CSS çubuk; görsel/çizim dosyası yok.
 *
 * @var App\Core\View $view
 * @var App\Service\Dto\AnalyticsReport $analytics
 */
use App\Support\Dates;
use App\Support\Money;

$pct = fn (int $bp): string => number_format($bp / 100, 2, ',', '.') . '%';
$maxCityNet = 1;
foreach ($analytics->cities as $city) {
    $maxCityNet = max($maxCityNet, $city->netRevenue);
}
?>
<section aria-labelledby="analiz-baslik" class="mt-5">
    <h2 class="h5 fw-bold" id="analiz-baslik">Gelişmiş analizler</h2>
    <p class="small text-body-secondary">
        Dönem: <?= $view->date($analytics->from) ?> – <?= $view->date($analytics->to) ?>. Net gelir, yukarıdaki raporla aynı tanımdadır
        (girişi dönemde olan rezervasyonların başarılı ödemeleri − iadeler).
    </p>

    <h3 class="h6 fw-bold mt-4" id="analiz-sehir">Şehir bazlı performans</h3>
    <p class="small text-body-secondary mb-1">Satılan gece = Onaylandı ve Tamamlandı rezervasyonların dönemle kesişen geceleri. Sıra, net gelire göre; eşit gelir aynı sırayı alır.</p>
    <div class="table-responsive">
        <table class="table table-sm align-middle bg-white" aria-labelledby="analiz-sehir">
            <thead class="table-light"><tr><th scope="col">Sıra</th><th scope="col">Şehir</th><th scope="col" class="text-end">İlan</th><th scope="col" class="text-end">Satılan gece</th><th scope="col" style="min-width:160px">Net gelir</th></tr></thead>
            <tbody>
            <?php foreach ($analytics->cities as $city): ?>
                <tr>
                    <td><?= (int) $city->rank ?></td>
                    <td><?= e($city->city) ?></td>
                    <td class="text-end"><?= (int) $city->propertyCount ?></td>
                    <td class="text-end"><?= (int) $city->nightsSold ?></td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="progress flex-grow-1 doluluk-cubugu" role="progressbar" aria-label="Gelir payı" aria-valuenow="<?= (int) round(max(0, $city->netRevenue) * 100 / $maxCityNet) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width: <?= min(100, max(0, $city->netRevenue) * 100 / $maxCityNet) ?>%"></div></div>
                            <span class="small text-nowrap"><?= $view->money($city->netRevenue) ?></span>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($analytics->cities === []): ?><tr><td colspan="5" class="text-body-secondary">Kayıt yok.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <h3 class="h6 fw-bold mt-4" id="analiz-trend">Aylık trend (son <?= count($analytics->trend) ?> ay)</h3>
    <p class="small text-body-secondary mb-1">Dönemin bitiş ayında biten pencere. Değişim, önceki aya göre net gelir farkıdır; önceki ay yoksa veya geliri 0 ise gösterilmez.</p>
    <div class="table-responsive">
        <table class="table table-sm align-middle bg-white" aria-labelledby="analiz-trend">
            <thead class="table-light"><tr><th scope="col">Ay</th><th scope="col" class="text-end">Rezervasyon</th><th scope="col" class="text-end">Net gelir</th><th scope="col" class="text-end">Önceki aya göre</th></tr></thead>
            <tbody>
            <?php foreach ($analytics->trend as $row): ?>
                <tr>
                    <td><?= e(Dates::monthName((int) $row->month->format('n')) . ' ' . $row->month->format('Y')) ?></td>
                    <td class="text-end"><?= (int) $row->reservationCount ?></td>
                    <td class="text-end"><?= $view->money($row->netRevenue) ?></td>
                    <td class="text-end"><?= $row->changeBp === null ? '–' : e(($row->changeBp > 0 ? '+' : '') . $pct($row->changeBp)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h3 class="h6 fw-bold mt-4" id="analiz-iptal">İptal ve ret oranı en yüksek ilanlar</h3>
    <p class="small text-body-secondary mb-1">Girişi dönemde olan rezervasyonlar; en az <?= (int) $analytics->minReservations ?> rezervasyonu olan ilanlar arasında en yüksek <?= (int) $analytics->topLimit ?>. Oran = iptal ÷ toplam.</p>
    <div class="table-responsive">
        <table class="table table-sm align-middle bg-white" aria-labelledby="analiz-iptal">
            <thead class="table-light"><tr><th scope="col">İlan</th><th scope="col" class="text-end">Toplam</th><th scope="col" class="text-end">İptal</th><th scope="col" class="text-end">Ret</th><th scope="col" class="text-end">Süresi dolan</th><th scope="col" style="min-width:160px">İptal oranı</th><th scope="col" class="text-end">Ret oranı</th></tr></thead>
            <tbody>
            <?php foreach ($analytics->cancellations as $row): ?>
                <tr>
                    <td><?= e($row->propertyName) ?></td>
                    <td class="text-end"><?= (int) $row->total ?></td>
                    <td class="text-end"><?= (int) $row->cancelled ?></td>
                    <td class="text-end"><?= (int) $row->rejected ?></td>
                    <td class="text-end"><?= (int) $row->expired ?></td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="progress flex-grow-1 doluluk-cubugu" role="progressbar" aria-label="İptal oranı" aria-valuenow="<?= (int) round($row->cancelBp / 100) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-danger" style="width: <?= min(100, $row->cancelBp / 100) ?>%"></div></div>
                            <span class="small"><?= e($pct($row->cancelBp)) ?></span>
                        </div>
                    </td>
                    <td class="text-end"><?= e($pct($row->rejectBp)) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($analytics->cancellations === []): ?><tr><td colspan="7" class="text-body-secondary">Koşulu sağlayan ilan yok.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <h3 class="h6 fw-bold mt-4" id="analiz-musteri">Müşteri segmenti (en çok harcayan <?= (int) $analytics->topLimit ?> müşteri)</h3>
    <p class="small text-body-secondary mb-1">Harcama = net ödeme. Çeyrek: dönemde rezervasyonu olan tüm müşteriler harcamaya göre dörde bölünür; 1 = en çok harcayan çeyrek. Tarihler giriş günleridir.</p>
    <div class="table-responsive">
        <table class="table table-sm align-middle bg-white" aria-labelledby="analiz-musteri">
            <thead class="table-light"><tr><th scope="col">Müşteri</th><th scope="col" class="text-end">Rezervasyon</th><th scope="col" class="text-end">Tamamlanan konaklama</th><th scope="col" class="text-end">Toplam harcama</th><th scope="col">İlk giriş</th><th scope="col">Son giriş</th><th scope="col" class="text-end">Çeyrek</th></tr></thead>
            <tbody>
            <?php foreach ($analytics->customers as $row): ?>
                <tr>
                    <td><?= e($row->name) ?></td>
                    <td class="text-end"><?= (int) $row->reservationCount ?></td>
                    <td class="text-end"><?= (int) $row->completedStays ?></td>
                    <td class="text-end"><?= e(Money::format($row->totalSpent)) ?></td>
                    <td><?= $view->date($row->firstCheckIn) ?></td>
                    <td><?= $view->date($row->lastCheckIn) ?></td>
                    <td class="text-end"><?= (int) $row->quartile ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($analytics->customers === []): ?><tr><td colspan="7" class="text-body-secondary">Kayıt yok.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
