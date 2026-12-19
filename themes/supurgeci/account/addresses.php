<?php /** @var array $addresses @var array|null $edit @var array $cities */
use Sp\Modules\Shop\Address;
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]);
$v = fn(string $k) => (string) ($edit[$k] ?? '');
?>
<div class="container shop-page">
    <h1>Adreslerim</h1>
    <?= $this->insert('account/_nav', ['active' => '/hesabim/adresler']) ?>
    <div class="shop-grid">
        <div>
            <?php foreach ($addresses as $a): ?>
                <section class="box addr-card"><div><strong><?= e($a['title']) ?></strong><?= $a['is_default'] ? ' <span class="badge">Varsayılan</span>' : '' ?><br><?= e($a['full_name']) ?> · <?= e($a['phone']) ?><br><?= e(Address::oneLine($a)) ?></div>
                    <div><a class="btn btn-light" href="<?= e(url('/hesabim/adresler?duzenle=' . $a['id'])) ?>">Düzenle</a>
                        <form method="post" action="<?= e(url('/hesabim/adresler/' . $a['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-ghost">Sil</button></form></div></section>
            <?php endforeach; ?>
            <?php if (!$addresses): ?><p class="muted">Kayıtlı adresiniz yok.</p><?php endif; ?>
        </div>
        <form class="box form-stack" method="post" action="<?= e(url('/hesabim/adresler')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <h2><?= $edit ? 'Adresi düzenle' : 'Yeni adres' ?></h2>
            <label>Adres adı<input name="a[title]" value="<?= e($v('title')) ?>" placeholder="ör. Ev, İş"></label>
            <label>Ad soyad<input name="a[full_name]" value="<?= e($v('full_name')) ?>" required></label>
            <label>Telefon<input type="tel" name="a[phone]" value="<?= e($v('phone')) ?>" required></label>
            <div class="grid-2"><label>İl<select name="a[city]"><option value="">Seçin</option><?php foreach ($cities as $c): ?><option <?= $v('city') === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></label><label>İlçe<input name="a[district]" value="<?= e($v('district')) ?>" required></label></div>
            <label>Açık adres<textarea name="a[address]" rows="2" required><?= e($v('address')) ?></textarea></label>
            <label>Posta kodu<input name="a[postcode]" value="<?= e($v('postcode')) ?>" inputmode="numeric"></label>
            <label>Fatura türü<select name="a[invoice_type]"><option value="individual">Bireysel</option><option value="corporate" <?= $v('invoice_type') === 'corporate' ? 'selected' : '' ?>>Kurumsal</option></select></label>
            <div class="grid-2"><label>Firma adı<input name="a[company]" value="<?= e($v('company')) ?>"></label><label>Vergi dairesi<input name="a[tax_office]" value="<?= e($v('tax_office')) ?>"></label></div>
            <label>Vergi numarası<input name="a[tax_number]" value="<?= e($v('tax_number')) ?>" inputmode="numeric"></label>
            <label class="check"><input type="checkbox" name="is_default" value="1" <?= !empty($edit['is_default']) ? 'checked' : '' ?>> Varsayılan adresim</label>
            <button class="btn btn-primary">Kaydet</button>
        </form>
    </div>
</div>
