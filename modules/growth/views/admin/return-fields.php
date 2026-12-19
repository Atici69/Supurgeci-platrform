<?php /** @var array $rr @var array $carriers */ ?>
<label>Ücretsiz gönderim kodu<input name="return_code" value="<?= e((string) ($rr['return_code'] ?? '')) ?>" maxlength="80" placeholder="Anlaşmalı kargo iade kodu"></label>
<label>Kargo firması<select name="return_carrier"><option value="">Seçin</option><?php foreach ($carriers as $k => $l): ?><option value="<?= e($k) ?>" <?= ($rr['return_carrier'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
