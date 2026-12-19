<?php /** @var array $rows @var array|null $edit @var array $orders */
use Sp\Modules\Growth\Affiliates;
$a = $edit ?? ['id' => 0, 'name' => '', 'email' => '', 'code' => '', 'commission_percent' => 10, 'cookie_days' => 30, 'note' => '', 'active' => 1]; ?>
<div class="layout-2">
<section class="card">
    <h2>Satış ortakları</h2>
    <p class="muted small">Ortak, sitenin herhangi bir adresinin sonuna ?ref=KOD ekleyerek paylaşır. Ziyaretçi belirlenen gün içinde sipariş verirse sipariş ortağa yazılır.
        Komisyon KDV, kargo ve indirimler düşüldükten sonraki ürün tutarından hesaplanır; sipariş teslim edilince onaylanır, iptal ya da iadede düşer. Ödemeyi siz yapıp "Ödendi" işaretlersiniz.</p>
    <table class="table"><thead><tr><th>Ortak</th><th class="right">Tıklama</th><th class="right">Sipariş</th><th class="right">Bekleyen</th><th class="right">Onaylı</th><th class="right">Ödenen</th></tr></thead><tbody>
    <?php foreach ($rows as $x): $s = $x['stats']; ?>
        <tr><td><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['name']) ?></strong></a><?= !$x['active'] ? ' <span class="badge">Kapalı</span>' : '' ?>
                <div class="muted small"><?= e($x['code']) ?> · %<?= e((string) (float) $x['commission_percent']) ?> · <a href="<?= e(url('/ortak/' . $x['token'])) ?>" target="_blank" rel="noopener">ortağın rapor sayfası</a></div>
                <div class="small"><code><?= e(url('/?ref=' . $x['code'])) ?></code></div></td>
            <td class="right"><?= (int) $x['clicks'] ?></td><td class="right"><?= (int) $s['orders'] ?></td>
            <td class="right"><?= e(money($s['pending'])) ?></td><td class="right"><?= e(money($s['approved'])) ?></td><td class="right"><?= e(money($s['paid'])) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Henüz ortak yok.</td></tr><?php endif; ?>
    </tbody></table>
    <?php if ($orders): ?>
        <h2>Son ortak siparişleri</h2>
        <table class="table"><thead><tr><th>Sipariş</th><th>Ortak</th><th class="right">Tutar</th><th class="right">Komisyon</th><th>Durum</th></tr></thead><tbody>
        <?php foreach ($orders as $o): ?>
            <tr><td><a href="<?= e(url('/yonetim/siparisler/' . $o['order_id'])) ?>"><?= e($o['number']) ?></a></td><td><?= e($o['affiliate']) ?></td>
                <td class="right"><?= e(money((float) $o['base_amount'])) ?></td><td class="right"><?= e(money((float) $o['commission'])) ?></td>
                <td><form method="post" action="<?= e(url('/yonetim/ortaklar/siparis/' . $o['id'])) ?>" class="inline"><?= csrf_field() ?>
                    <select name="status" onchange="this.form.submit()"><?php foreach (Affiliates::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></form></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    <?php endif; ?>
</section>
<aside>
<section class="card">
    <h2><?= $a['id'] ? 'Ortağı düzenle' : 'Ortak ekle' ?></h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/ortaklar')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
        <label>Ad<input name="name" value="<?= e($a['name']) ?>" required></label>
        <label>E-posta<input type="email" name="email" value="<?= e($a['email']) ?>" required></label>
        <label>Kod (boş: otomatik)<input name="code" value="<?= e($a['code']) ?>" maxlength="40" placeholder="ör. AHMETROBOT"></label>
        <div class="grid-2">
            <label>Komisyon (%)<input name="commission_percent" value="<?= e((string) (float) $a['commission_percent']) ?>" inputmode="decimal"></label>
            <label>Geçerlilik (gün)<input name="cookie_days" value="<?= (int) $a['cookie_days'] ?>" inputmode="numeric"></label>
        </div>
        <label>Not (yalnızca panelde görünür)<textarea name="note" rows="2"><?= e($a['note']) ?></textarea></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $a['active'] ? 'checked' : '' ?>> Açık</label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($a['id']): ?> <a class="btn btn-ghost" href="?">Yeni</a><?php endif; ?></div>
    </form>
</section>
</aside>
</div>
