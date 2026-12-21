<?php /** @var array $r @var array|null $model @var array $policy @var array $files */
use Sp\Modules\Buyback\Buyback;
$opts = array_map(fn($o) => $policy['options'][$o]['label'] ?? $o, (array) json_decode((string) $r['options'], true));
$fmt = fn($v) => (float) $v > 0 ? number_format((float) $v, 0, ',', '.') : '';
echo $this->render('buyback::admin/_tabs', ['active' => 'talepler']); ?>
<div class="layout-2">
    <div>
        <section class="card">
            <div class="card-head"><h2><?= e($r['brand_text'] . ' ' . $r['model_text']) ?></h2><span class="badge"><?= e(Buyback::STATUSES[$r['status']] ?? $r['status']) ?></span></div>
            <p>Durum: <b><?= e($policy['conditions'][$r['condition_code']]['label'] ?? (\Sp\Modules\Buyback\Buyback::LEGACY_CONDITIONS[$r['condition_code']] ?? $r['condition_code'])) ?></b><?= $opts ? ' · ' . e(implode(', ', $opts)) : '' ?></p>
            <?php if ($r['note'] !== ''): ?><p style="background:#f8fafc;padding:10px;border-radius:8px"><?= nl2br(e($r['note'])) ?></p><?php endif; ?>
            <p class="muted small">Talep tarihi <?= e(date('d.m.Y H:i', strtotime((string) $r['created_at']))) ?>
                <?php if ((float) $r['new_price_at'] > 0): ?> · o günkü sıfır fiyatı <?= e(money((float) $r['new_price_at'])) ?><?php endif; ?>
                <?php if (!$model && !(int) $r['model_id']): ?> · model listede yok, müşteri yazdı<?php endif; ?></p>
        </section>
        <section class="card">
            <h2>Fotoğraf ve video (<?= count($files) ?>)</h2>
            <?php if ($files): ?>
                <div class="media-grid">
                    <?php foreach ($files as $f): $u = url('/yonetim/robotunu-sat/dosya/' . $f['id']); ?>
                        <figure class="card media-item">
                            <?php if ($f['kind'] === 'photo' && str_ends_with((string) $f['path'], '.jpg')): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener"><img src="<?= e($u) ?>" alt="Müşteri fotoğrafı" loading="lazy"></a>
                            <?php elseif ($f['kind'] === 'video' && !str_ends_with((string) $f['path'], '.mov')): ?><video src="<?= e($u) ?>" controls preload="metadata" style="width:100%;border-radius:8px"></video>
                            <?php else: ?><a class="btn" href="<?= e($u) ?>">İndir (<?= e(strtoupper(pathinfo((string) $f['path'], PATHINFO_EXTENSION))) ?>)</a><?php endif; ?>
                            <figcaption class="small muted"><?= e($f['original_name']) ?> · <?= e(number_format((int) $f['size'] / 1048576, 1, ',', '')) ?> MB</figcaption>
                        </figure>
                    <?php endforeach; ?>
                </div>
            <?php else: ?><p class="muted">Müşteri dosya eklemedi.</p><?php endif; ?>
        </section>
    </div>
    <aside>
        <section class="card">
            <h2>Müşteri</h2>
            <p><b><?= e($r['name']) ?></b><br><a href="tel:<?= e(preg_replace('/[^\d+]/', '', (string) $r['phone'])) ?>"><?= e($r['phone']) ?></a><br><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a><?= $r['city'] !== '' ? '<br>' . e($r['city']) : '' ?></p>
            <p><a href="<?= e(url('/robotunu-sat/talep/' . $r['token'])) ?>" target="_blank" rel="noopener">Müşterinin gördüğü sayfa ↗</a></p>
        </section>
        <section class="card">
            <h2>Teklif ve durum</h2>
            <form class="form" method="post" action="<?= e(url('/yonetim/robotunu-sat/talep/' . $r['id'])) ?>">
                <?= csrf_field() ?>
                <label>Durum<select name="status"><?php foreach (Buyback::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $r['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                <div class="grid-2">
                    <label>Tahmini en az (TL)<input name="offer_min" inputmode="numeric" value="<?= e($fmt($r['offer_min'])) ?>"></label>
                    <label>Tahmini en çok (TL)<input name="offer_max" inputmode="numeric" value="<?= e($fmt($r['offer_max'])) ?>"></label>
                </div>
                <label>Net teklif, inceleme sonrası (TL)<input name="final_price" inputmode="numeric" value="<?= e($fmt($r['final_price'])) ?>"></label>
                <p class="help">Net teklifi girip durumu "İncelendi, net teklif verildi" yapınca müşteri kabul ya da vazgeç diyebilir.</p>
                <label>İç not (müşteri görmez)<textarea name="admin_note" rows="3"><?= e($r['admin_note']) ?></textarea></label>
                <label class="check"><input type="checkbox" name="notify" value="1" checked> Değişikliği müşteriye e-postayla bildir</label>
                <button class="btn btn-primary btn-block">Kaydet</button>
            </form>
        </section>
    </aside>
</div>
