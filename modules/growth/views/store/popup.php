<?php /** @var array $pp @var \Sp\Modules\Storefront\Storefront $store */ ?>
<div class="sp-popup" id="sp-popup" hidden data-id="<?= (int) $pp['id'] ?>" data-delay="<?= (int) $pp['delay_seconds'] ?>" data-freq="<?= e($pp['frequency']) ?>" role="dialog" aria-modal="true" aria-labelledby="sp-popup-t">
    <div class="sp-popup-box">
        <button type="button" class="sp-popup-x" data-popup-close aria-label="Kapat">×</button>
        <?php if ($pp['image'] !== ''): ?><img src="<?= e($store->img($pp['image'], 'medium')) ?>" alt="" loading="lazy"><?php endif; ?>
        <div class="sp-popup-body">
            <h2 id="sp-popup-t"><?= e($pp['title']) ?></h2>
            <?php if (trim(strip_tags((string) $pp['body'])) !== ''): ?><div class="content"><?= clean_html((string) $pp['body']) ?></div><?php endif; ?>
            <?php if ($pp['button_text'] !== '' && $pp['button_url'] !== ''): ?><a class="btn btn-primary" href="<?= e(url($pp['button_url'])) ?>" data-popup-close><?= e($pp['button_text']) ?></a><?php endif; ?>
        </div>
    </div>
</div>
<script>
(function () {
  var el = document.getElementById('sp-popup'); if (!el) return;
  var key = 'sp-popup-' + el.dataset.id, freq = el.dataset.freq, store = freq === 'session' ? sessionStorage : localStorage;
  try {
    var last = store.getItem(key);
    if (last && (freq !== 'day' || Date.now() - Number(last) < 864e5)) return;
  } catch (e) {}
  setTimeout(function () {
    el.hidden = false;
    try { store.setItem(key, String(Date.now())); } catch (e) {}
  }, Math.max(0, Number(el.dataset.delay) || 0) * 1000);
  el.addEventListener('click', function (e) { if (e.target === el || e.target.closest('[data-popup-close]')) el.hidden = true; });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') el.hidden = true; });
})();
</script>
