<?php /** @var bool $configured @var string $model @var array $usage @var array $logs @var array|null $result @var array|null $test */
use Sp\Modules\Ai\Writer; ?>
<div class="layout-2">
<section class="card">
    <h2>Kampanya metni yazdır</h2>
    <?php if (!$configured): ?><p class="muted">Önce sağdaki alana Anthropic API anahtarınızı girin.</p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('/yonetim/yapay-zeka/metin')) ?>">
        <?= csrf_field() ?>
        <label>Metin türü<select name="type"><?php foreach (Writer::CAMPAIGN_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($result['type'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Konu<textarea name="topic" rows="3" required placeholder="ör. Roborock yedek parçalarında hafta sonuna özel %15 indirim, 750 TL üzeri kargo bedava"><?= e((string) ($result['topic'] ?? '')) ?></textarea></label>
        <label>Ton (isteğe bağlı)<input name="tone" placeholder="ör. samimi, enerjik"></label>
        <button class="btn btn-primary" <?= $configured ? '' : 'disabled' ?>>Taslak oluştur</button>
    </form>
    <?php if ($result): ?>
        <h3>Taslak</h3>
        <textarea rows="10" readonly onclick="this.select()"><?= e((string) $result['text']) ?></textarea>
        <p class="muted small">İndirim, tarih ve tutarları yayınlamadan önce kontrol edin. Toplu e-posta ve SMS yalnızca ileti izni olanlara gönderilmeli.</p>
    <?php endif; ?>
    <h3>Son istekler</h3>
    <table class="table"><thead><tr><th>Tarih</th><th>Tür</th><th>Model</th><th class="right">Maliyet</th><th>Durum</th></tr></thead><tbody>
    <?php foreach ($logs as $l): ?>
        <tr><td class="small"><?= e(date('d.m H:i', strtotime((string) $l['created_at']))) ?></td><td><?= e(['product' => 'Ürün', 'campaign' => 'Kampanya', 'test' => 'Deneme'][$l['kind']] ?? $l['kind']) ?></td>
            <td class="small"><?= e($l['model']) ?></td><td class="right">$<?= e(number_format((float) $l['cost_usd'], 4)) ?></td>
            <td class="small"><?= $l['status'] === 'ok' ? 'Tamam' : e($l['error']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="5" class="muted">Henüz istek yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2>Bağlantı</h2>
    <?php if ($test): ?><p class="<?= $test['ok'] ? 'text-ok' : 'text-danger' ?> small"><?= e($test['message']) ?></p><?php endif; ?>
    <p class="small">Bu ay: <?= (int) $usage['n'] ?> istek, yaklaşık $<?= e(number_format((float) $usage['cost'], 2)) ?></p>
    <form class="form" method="post" action="<?= e(url('/yonetim/yapay-zeka/ayarlar')) ?>">
        <?= csrf_field() ?>
        <label>Anthropic API anahtarı<input type="password" name="api_key" autocomplete="new-password" placeholder="<?= $configured ? 'Kayıtlı (değiştirmek için yazın)' : 'sk-ant-...' ?>"></label>
        <?php if ($configured): ?><label class="check"><input type="checkbox" name="remove_key" value="1"> Anahtarı sil</label><?php endif; ?>
        <label>Model<select name="model"><?php foreach (array_keys(Writer::PRICES) as $m): ?><option value="<?= e($m) ?>" <?= $model === $m ? 'selected' : '' ?>><?= e($m) ?> ($<?= e((string) Writer::PRICES[$m][0]) ?> / $<?= e((string) Writer::PRICES[$m][1]) ?> 1M token)</option><?php endforeach; ?></select></label>
        <label>Özen<select name="effort"><?php foreach (Writer::EFFORTS as $k => $l): ?><option value="<?= $k ?>" <?= setting('ai.effort', 'medium') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label class="check"><input type="checkbox" name="fallback" value="1" <?= setting('ai.fallback', '1') === '1' ? 'checked' : '' ?>> Model bir isteği reddederse uygun başka modelle dene</label>
        <label>Mağaza bilgileri (metinlerde yalnızca bunlar vaat edilir)<textarea name="store_facts" rows="5" placeholder="ör. Uymazsa ücretsiz değişim&#10;750 TL üzeri kargo bedava&#10;WhatsApp destek"><?= e(setting('ai.store_facts')) ?></textarea></label>
        <button class="btn btn-primary">Kaydet</button>
    </form>
    <p class="muted small">Anahtar console.anthropic.com adresinden alınır, kullandıkça ücretlendirilir. Metinler kendiliğinden hiçbir yere yazılmaz.</p>
</section>
</aside>
</div>
