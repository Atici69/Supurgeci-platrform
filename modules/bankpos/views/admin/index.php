<?php /** @var array $rows @var string $returnUrl */ ?>
<p class="help">Bankayla sanal POS sözleşmesi yaptıktan sonra bankanın verdiği bilgileri girip "Aktif"i işaretleyin. Ödeme bankanın kendi güvenli sayfasında alınır (3D Pay Hosting),
    kart bilgisi sitemize gelmez. Önce "Test modu" açıkken bankanın test kartıyla bir sipariş deneyin, sonra test modunu kapatın.
    Bankanın panelinde başarılı ve hatalı dönüş adresi olarak <code><?= e($returnUrl) ?>{banka}</code> girilmelidir (ör. <code><?= e($returnUrl) ?>akbank</code>).</p>
<?php foreach ($rows as $row): $g = $row['g']; $c = $row['cfg']; $id = 'bank-' . $row['code']; ?>
<details class="card bank-card" <?= $row['enabled'] ? 'open' : '' ?>>
    <summary class="card-head"><h2><?= e($g->name()) ?> <span class="muted small"><?= e($g->infrastructure()) ?></span></h2>
        <span><?php if ($row['enabled']): ?><span class="badge badge-ok">Ödeme sayfasında</span><?php if ($c['test_mode'] === '1'): ?> <span class="badge badge-warn">Test modu</span><?php endif; ?>
        <?php elseif (!$g->ready()): ?><span class="badge badge-warn" title="Bağlantı kodu bankanın teknik belgesiyle tamamlanacak">Teknik belge bekleniyor</span>
        <?php elseif ($c['active'] === '1'): ?><span class="badge badge-warn">Bilgi eksik</span><?php else: ?><span class="badge">Kapalı</span><?php endif; ?></span></summary>
    <form class="form" method="post" action="<?= e(url('/yonetim/banka-pos/' . $row['code'])) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <div class="grid-2">
        <?php foreach ($g->fields() as $f): $v = (string) ($c[$f['key']] ?? ''); ?>
            <?php if ($f['type'] === 'secret'): ?>
                <label><?= e($f['label']) ?><input type="password" name="f_<?= e($f['key']) ?>" placeholder="<?= $v !== '' ? 'Kayıtlı (değiştirmek için yazın)' : '' ?>" autocomplete="new-password">
                    <?php if (!empty($f['help'])): ?><span class="muted small"><?= e($f['help']) ?></span><?php endif; ?></label>
            <?php else: ?>
                <label><?= e($f['label']) ?><input name="f_<?= e($f['key']) ?>" value="<?= e($v) ?>" <?= $f['type'] === 'url' ? 'inputmode="url"' : '' ?>>
                    <?php if (!empty($f['help'])): ?><span class="muted small"><?= e($f['help']) ?></span><?php endif; ?></label>
            <?php endif; ?>
        <?php endforeach; ?>
            <label>En fazla taksit<select name="max_installment">
                <?php foreach ([1, 2, 3, 4, 5, 6, 9, 12] as $n): ?><option value="<?= $n ?>" <?= (int) ($c['max_installment'] ?: 1) === $n ? 'selected' : '' ?>><?= $n === 1 ? 'Taksit yok' : $n . ' taksit' ?></option><?php endforeach; ?>
            </select></label>
            <label>Taksit için en düşük tutar (TL)<input name="min_installment_amount" value="<?= e($c['min_installment_amount']) ?>" inputmode="decimal" placeholder="0"></label>
            <label>Ödeme sayfasındaki ad<input name="label" value="<?= e($c['label']) ?>" placeholder="Kredi / banka kartı (<?= e($g->name()) ?>)"></label>
        </div>
        <label class="check"><input type="checkbox" name="test_mode" value="1" <?= $c['test_mode'] === '1' ? 'checked' : '' ?>> Test modu (bankanın test ortamı, gerçek ödeme alınmaz)</label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $c['active'] === '1' ? 'checked' : '' ?>> Aktif</label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
    </form>
</details>
<?php endforeach; ?>
