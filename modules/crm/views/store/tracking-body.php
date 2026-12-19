<?php /** @var array $ids @var array $events */
$adsLabel = preg_replace('/[^A-Za-z0-9_-]/', '', setting('tracking.ads_label')); ?>
<div class="cookie-bar" id="cookie-bar" hidden>
    <p>Sitemizi geliştirmek ve size uygun reklamlar göstermek için çerez kullanıyoruz. Ayrıntılar <a href="<?= e(url('/sayfa/cerez-politikasi')) ?>">çerez politikamızda</a>.</p>
    <div><button type="button" class="btn btn-primary btn-sm" data-cookie="yes">Kabul et</button> <button type="button" class="btn btn-light btn-sm" data-cookie="no">Yalnızca gerekli çerezler</button></div>
</div>
<script>
(function () {
  var ids = <?= json_encode($ids, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var adsLabel = <?= json_encode((string) $adsLabel, JSON_HEX_TAG) ?>;
  var pending = <?= json_encode(array_values($events), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  var bar = document.getElementById('cookie-bar');
  var choice = null; try { choice = localStorage.getItem('sp-cookie'); } catch (e) {}
  function load(src) { var s = document.createElement('script'); s.async = true; s.src = src; document.head.appendChild(s); }
  var metaMap = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'Purchase' };
  var ttMap = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'CompletePayment' };
  function start() {
    if (ids.ga4 || ids.ads) {
      load('https://www.googletagmanager.com/gtag/js?id=' + (ids.ga4 || ids.ads));
      window.dataLayer = window.dataLayer || []; window.gtag = function () { dataLayer.push(arguments); };
      gtag('js', new Date()); if (ids.ga4) gtag('config', ids.ga4); if (ids.ads) gtag('config', ids.ads);
    }
    if (ids.meta) {
      !function (f, b, e, v, n, t, s) { if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); }; if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = []; }(window, document);
      load('https://connect.facebook.net/en_US/fbevents.js'); fbq('init', ids.meta); fbq('track', 'PageView');
    }
    if (ids.tiktok) {
      window.ttq = window.ttq || []; ['page', 'track', 'identify'].forEach(function (m) { ttq[m] = ttq[m] || function () { ttq.push([m].concat([].slice.call(arguments))); }; });
      load('https://analytics.tiktok.com/i18n/pixel/events.js?sdkid=' + encodeURIComponent(ids.tiktok) + '&lib=ttq'); ttq.page();
    }
    window.spSend = function (name, d) {
      if (window.gtag && ids.ga4) gtag('event', name, d);
      if (window.gtag && ids.ads && name === 'purchase' && adsLabel) gtag('event', 'conversion', { send_to: ids.ads + '/' + adsLabel, value: d.value, currency: d.currency, transaction_id: d.transaction_id });
      var contents = (d.items || []).map(function (i) { return { id: i.item_id, quantity: i.quantity, item_price: i.price }; });
      if (window.fbq && metaMap[name]) fbq('track', metaMap[name], { value: d.value, currency: d.currency, contents: contents, content_type: 'product' });
      if (window.ttq && ttMap[name]) ttq.track(ttMap[name], { value: d.value, currency: d.currency, contents: (d.items || []).map(function (i) { return { content_id: i.item_id, quantity: i.quantity, price: i.price }; }) });
    };
    pending.forEach(function (e) { window.spSend(e.name, e.data); });
    (window.spQueue || []).forEach(function (q) { window.spSend(q[0], q[1]); });
  }
  if (choice === 'yes') start();
  else if (choice !== 'no' && bar) bar.hidden = false;
  if (bar) bar.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cookie]'); if (!b) return;
    try { localStorage.setItem('sp-cookie', b.dataset.cookie); } catch (x) {}
    bar.hidden = true; if (b.dataset.cookie === 'yes') start();
  });
})();
</script>
