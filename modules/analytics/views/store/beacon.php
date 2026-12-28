<?php
/**
 * Ziyaretçi analizi tarayıcı betiği.
 *  - Çerez onayı isteniyorsa: ziyaretçi "Kabul et" deyince rastgele bir ziyaretçi kimliği (sp_v) yazılır ve açılış sayfası bildirilir.
 *    "Yalnızca gerekli çerezler" denirse kimlik silinir, hiçbir şey kaydedilmez.
 *  - Sayfadan ayrılırken kalma süresi için küçük bir işaret gönderilir.
 * Ölçüm kodları (GA4 vb.) tanımlıysa çerez çubuğu onların çubuğudur; yoksa aynı görünümde burada çizilir.
 * @var bool $consent @var bool $ownBar @var int $product
 */ ?>
<?php if ($consent && $ownBar): ?>
<div class="cookie-bar" id="cookie-bar" hidden>
    <p>Sitemizi geliştirmek için ziyaret istatistiği tutuyoruz (hangi sayfalara bakıldığı, cihaz ve yaklaşık il; IP adresi saklanmaz). Ayrıntılar <a href="<?= e(url('/sayfa/cerez-politikasi')) ?>">çerez politikamızda</a>.</p>
    <div><button type="button" class="btn btn-primary btn-sm" data-cookie="yes">Kabul et</button> <button type="button" class="btn btn-light btn-sm" data-cookie="no">Yalnızca gerekli çerezler</button></div>
</div>
<?php endif; ?>
<script>
(function () {
  var need = <?= $consent ? 'true' : 'false' ?>, pid = <?= (int) $product ?>;
  var base = <?= json_encode(rtrim(url('/'), '/'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>;
  function getC() { var m = document.cookie.match(/(?:^|; )sp_v=([a-f0-9]{32})/); return m ? m[1] : ''; }
  function setC(v, days) { document.cookie = 'sp_v=' + v + '; path=/; max-age=' + Math.round(days * 86400) + '; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : ''); }
  function choice() { try { return localStorage.getItem('sp-cookie'); } catch (e) { return null; } }
  function send(path, data) {
    var body = JSON.stringify(data);
    try { if (navigator.sendBeacon && navigator.sendBeacon(base + path, new Blob([body], { type: 'text/plain' }))) return; } catch (e) {}
    try { fetch(base + path, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'text/plain' } }); } catch (e) {}
  }
  function rnd() {
    var a = new Uint8Array(16), c = window.crypto || window.msCrypto;
    if (c && c.getRandomValues) c.getRandomValues(a); else for (var i = 0; i < 16; i++) a[i] = Math.floor(Math.random() * 256);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }
  function begin() { if (getC()) return; setC(rnd(), 395); send('/ziyaret/basla', { url: location.href, ref: document.referrer, product: pid }); }
  if (need) {
    var c = choice();
    if (c === 'yes') begin(); else if (getC()) setC('', -1);
    var bar = document.getElementById('cookie-bar');
    if (bar && c !== 'yes' && c !== 'no') bar.hidden = false;
    document.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('[data-cookie]') : null;
      if (!b) return;
      try { localStorage.setItem('sp-cookie', b.dataset.cookie); } catch (x) {}
      var bb = document.getElementById('cookie-bar'); if (bb) bb.hidden = true;
      if (b.dataset.cookie === 'yes') begin(); else setC('', -1);
    });
  }
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden' && getC()) send('/ziyaret/ayrildi', { url: location.href });
  });
})();
</script>
