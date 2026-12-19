<?php
/** @var array $items @var array $totals @var array $gateways @var string $selected @var array|null $customer @var array $addresses @var array $cities */
require_once __DIR__ . '/icons.php';
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]);
$o = fn(string $k, string $d = '') => old($k, $d);
$def = $addresses[0] ?? null;
$field = function (string $prefix, string $name, string $label, string $type = 'text', string $extra = '') use ($o, $customer, $def) {
    $val = $o("$prefix.$name", $prefix === 'ship' && !$def ? match ($name) { 'full_name' => trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')), 'phone' => (string) ($customer['phone'] ?? ''), default => '' } : '');
    return '<label>' . e($label) . '<input type="' . $type . '" name="' . $prefix . '[' . $name . ']" value="' . e($val) . '" ' . $extra . '></label>';
};
$citySelect = function (string $prefix) use ($cities, $o) {
    $cur = $o("$prefix.city");
    $h = '<label>İl<select name="' . $prefix . '[city]"><option value="">Seçin</option>';
    foreach ($cities as $c) { $h .= '<option ' . ($cur === $c ? 'selected' : '') . '>' . e($c) . '</option>'; }
    return $h . '</select></label>';
};
?>
<div class="container shop-page">
    <h1>Ödeme</h1>
    <?php if (!$customer): ?><p class="muted">Üye misiniz? <a href="<?= e(url('/hesabim/giris?next=/odeme')) ?>" style="color:var(--action);font-weight:600">Giriş yapın</a>, adresleriniz ve Süpürgeci puanınız gelsin. Üye olmadan da devam edebilirsiniz.</p><?php endif; ?>
    <form method="post" action="<?= e(url('/odeme')) ?>" class="shop-grid checkout" novalidate>
        <?= csrf_field() ?>
        <div>
            <section class="box">
                <h2><span>1</span> İletişim</h2>
                <?php if ($customer): ?><p><?= e($customer['email']) ?></p>
                <?php else: ?><label>E-posta<input type="email" name="email" value="<?= e($o('email')) ?>" required autocomplete="email"></label><p class="muted small">Sipariş ve kargo bilgilerini bu adrese göndereceğiz.</p><?php endif; ?>
            </section>
            <section class="box">
                <h2><span>2</span> Teslimat adresi</h2>
                <?php if ($addresses): ?>
                    <div class="addr-pick">
                        <?php foreach ($addresses as $i => $a): ?><label class="addr"><input type="radio" name="address_id" value="<?= (int) $a['id'] ?>" <?= ($o('address_id') === (string) $a['id'] || ($o('address_id') === '' && $i === 0)) ? 'checked' : '' ?>><span><strong><?= e($a['title']) ?></strong><?= e($a['full_name']) ?> · <?= e(\Sp\Modules\Shop\Address::oneLine($a)) ?></span></label><?php endforeach; ?>
                        <label class="addr"><input type="radio" name="address_id" value="0" <?= $o('address_id') === '0' ? 'checked' : '' ?> data-new-address><span><strong>Yeni adres</strong>Farklı bir adrese gönder</span></label>
                    </div>
                <?php endif; ?>
                <div class="grid-2 new-address" <?= $addresses && $o('address_id') !== '0' ? 'hidden' : '' ?>>
                    <?= $field('ship', 'full_name', 'Ad soyad', 'text', 'autocomplete="name"') ?>
                    <?= $field('ship', 'phone', 'Cep telefonu', 'tel', 'autocomplete="tel" placeholder="05xx xxx xx xx"') ?>
                    <?= $citySelect('ship') ?>
                    <?= $field('ship', 'district', 'İlçe') ?>
                    <label class="full">Açık adres<textarea name="ship[address]" rows="2" placeholder="Mahalle, sokak, bina no, daire"><?= e($o('ship.address')) ?></textarea></label>
                    <?= $field('ship', 'postcode', 'Posta kodu (isteğe bağlı)', 'text', 'inputmode="numeric"') ?>
                    <?php if ($customer): ?><label class="check"><input type="checkbox" name="save_address" value="1" checked> Bu adresi hesabıma kaydet</label><?php endif; ?>
                </div>
            </section>
            <section class="box">
                <h2><span>3</span> Fatura</h2>
                <label class="check"><input type="checkbox" name="bill_same" value="1" <?= $o('bill_same', '1') === '1' ? 'checked' : '' ?> data-toggle="#bill-fields"> Fatura bilgilerim teslimat adresiyle aynı (bireysel)</label>
                <div id="bill-fields" class="grid-2" <?= $o('bill_same', '1') === '1' ? 'hidden' : '' ?>>
                    <label>Fatura türü<select name="bill[invoice_type]"><option value="individual">Bireysel</option><option value="corporate" <?= $o('bill.invoice_type') === 'corporate' ? 'selected' : '' ?>>Kurumsal</option></select></label>
                    <?= $field('bill', 'full_name', 'Ad soyad') ?>
                    <?= $field('bill', 'company', 'Firma adı (kurumsal)') ?>
                    <?= $field('bill', 'tax_office', 'Vergi dairesi (kurumsal)') ?>
                    <?= $field('bill', 'tax_number', 'Vergi numarası (kurumsal)', 'text', 'inputmode="numeric"') ?>
                    <?= $field('bill', 'phone', 'Telefon', 'tel') ?>
                    <?= $citySelect('bill') ?>
                    <?= $field('bill', 'district', 'İlçe') ?>
                    <label class="full">Fatura adresi<textarea name="bill[address]" rows="2"><?= e($o('bill.address')) ?></textarea></label>
                </div>
            </section>
            <section class="box">
                <h2><span>4</span> Ödeme yöntemi</h2>
                <?php if (!$gateways): ?><p class="problem">Şu an ödeme alınamıyor. Lütfen WhatsApp'tan bize yazın.</p><?php endif; ?>
                <div class="pay-pick">
                    <?php foreach ($gateways as $code => $g): ?>
                        <label class="pay"><input type="radio" name="payment" value="<?= e($code) ?>" <?= $selected === $code ? 'checked' : '' ?>><span><strong><?= e($g->label()) ?></strong><?= e($g->description()) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php if ($customer && (int) $customer['points'] > 0 && setting('shop.points_enabled', '1') === '1'): ?>
                <section class="box"><h2><span>★</span> Süpürgeci puanı</h2>
                    <p>Bakiyeniz: <strong><?= (int) $customer['points'] ?> puan</strong> (<?= e(money((float) $customer['points'])) ?>)</p>
                    <label>Kullanmak istediğiniz puan<input name="use_points" inputmode="numeric" value="<?= e($o('use_points', '0')) ?>"></label>
                </section>
            <?php endif; ?>
            <section class="box">
                <label>Sipariş notu (isteğe bağlı)<textarea name="note" rows="2" placeholder="ör. Robotumun modeli: Roborock S7"><?= e($o('note')) ?></textarea></label>
            </section>
        </div>
        <aside class="summary">
            <h2>Sipariş özeti</h2>
            <ul class="mini-items"><?php foreach ($items as $i): ?><li><span><?= e($i['name']) ?><?= $i['variant_label'] ? ' · ' . e($i['variant_label']) : '' ?> × <?= (int) $i['qty'] ?></span><b><?= e(money($i['line'])) ?></b></li><?php endforeach; ?></ul>
            <?= $this->insert('partials/totals', ['totals' => $totals]) ?>
            <p class="muted small">Seçtiğiniz ödeme yöntemine göre ek ücret veya indirim son adımda uygulanır.</p>
            <label class="check terms"><input type="checkbox" name="accept_terms" value="1" required>
                <span><a href="<?= e(url('/sayfa/on-bilgilendirme-formu')) ?>" target="_blank" rel="noopener">Ön bilgilendirme formunu</a> ve <a href="<?= e(url('/sayfa/mesafeli-satis-sozlesmesi')) ?>" target="_blank" rel="noopener">mesafeli satış sözleşmesini</a> okudum, onaylıyorum.</span></label>
            <p class="muted small">Kişisel verileriniz <a href="<?= e(url('/sayfa/gizlilik-ve-kvkk')) ?>" target="_blank" rel="noopener">aydınlatma metninde</a> anlatıldığı şekilde siparişinizi teslim etmek için işlenir.</p>
            <label class="check small"><input type="checkbox" name="consent_email" value="1" <?= old('consent_email') ? 'checked' : '' ?>> <span>Kampanyalardan e-posta ile haberdar olmak istiyorum.</span></label>
            <label class="check small"><input type="checkbox" name="consent_sms" value="1" <?= old('consent_sms') ? 'checked' : '' ?>> <span>Kampanyalardan SMS ile haberdar olmak istiyorum.</span></label>
            <button class="btn btn-primary btn-lg btn-block" type="submit" <?= $gateways ? '' : 'disabled' ?>><?= ic('lock', 18) ?> Siparişi onayla</button>
            <p class="checkout-ssl"><?= ic('lock', 14) ?> Bilgileriniz 256 bit SSL ile şifrelenir, kart bilgileri ödeme kuruluşunun güvenli sayfasında girilir.</p>
        </aside>
    </form>
</div>
