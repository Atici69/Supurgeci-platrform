<?php /** @var array|null $u @var array $roles @var array $userRoles */ ?>
<form class="card form" method="post" action="<?= e(url($u ? '/yonetim/kullanicilar/' . $u['id'] : '/yonetim/kullanicilar/yeni')) ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
        <label>Ad soyad<input name="name" value="<?= e($u['name'] ?? '') ?>" required maxlength="120"></label>
        <label>E-posta<input type="email" name="email" value="<?= e($u['email'] ?? '') ?>" <?= $u ? 'disabled' : 'required' ?>></label>
        <label><?= $u ? 'Yeni şifre (değiştirmek için)' : 'Şifre' ?><input type="password" name="password" minlength="10" autocomplete="new-password" <?= $u ? '' : 'required' ?>></label>
        <?php if ($u): ?><label class="check"><input type="checkbox" name="active" value="1" <?= $u['active'] ? 'checked' : '' ?>> Hesap aktif</label><?php endif; ?>
    </div>
    <fieldset><legend>Roller</legend>
        <?php foreach ($roles as $r): ?>
            <label class="check"><input type="checkbox" name="roles[]" value="<?= (int) $r['id'] ?>" <?= in_array((int) $r['id'], $userRoles, true) ? 'checked' : '' ?>>
                <strong><?= e($r['name']) ?></strong> <span class="muted"><?= e($r['description']) ?></span></label>
        <?php endforeach; ?>
    </fieldset>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button><a class="btn btn-ghost" href="<?= e(url('/yonetim/kullanicilar')) ?>">Vazgeç</a></div>
</form>
