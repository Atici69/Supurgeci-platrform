// Parça asistanı: soruyu /parca-asistani/sor'a gönderir, cevabı ürün kartlarıyla sohbet kutusuna yazar.
// Cevaptaki metinler textContent ile yazılır (HTML olarak işlenmez).
(() => {
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  document.querySelectorAll('[data-pa]').forEach((root) => {
    if (root.dataset.paReady) return;
    root.dataset.paReady = '1';
    const panel = root.querySelector('.pa-panel');
    const log = root.querySelector('[data-pa-log]');
    const form = root.querySelector('[data-pa-form]');
    const input = form.querySelector('input[name="q"]');
    const fab = root.querySelector('[data-pa-open]');
    const endpoint = root.dataset.endpoint;
    const cartUrl = root.dataset.cart;
    let ctx = null;
    let busy = false;

    const el = (tag, cls, text) => {
      const n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text != null) n.textContent = text;
      return n;
    };
    const scroll = () => { log.scrollTop = log.scrollHeight; };

    const backdrop = root.querySelector('.pa-backdrop');
    const inline = root.classList.contains('pa-inline');
    let pushed = false;   // geri tuşu için geçmişe eklediğimiz kayıt
    const isOpen = () => !panel.hidden;

    const open = () => {
      panel.hidden = false;
      if (backdrop) backdrop.hidden = false;
      fab?.setAttribute('aria-expanded', 'true');
      root.classList.add('is-open');
      document.documentElement.classList.add('pa-lock');
      // telefonda geri tuşu sayfadan çıkmak yerine pencereyi kapatsın
      if (!inline && !pushed && window.matchMedia('(max-width: 760px)').matches) {
        try { history.pushState({ paOpen: true }, ''); pushed = true; } catch (err) { /* sessiz */ }
      }
      if (window.matchMedia('(min-width: 761px)').matches) setTimeout(() => input.focus(), 50);
      scroll();
    };
    const close = (fromHistory) => {
      if (!isOpen()) return;
      panel.hidden = true;
      if (backdrop) backdrop.hidden = true;
      fab?.setAttribute('aria-expanded', 'false');
      root.classList.remove('is-open');
      document.documentElement.classList.remove('pa-lock');
      if (pushed) {
        pushed = false;
        if (fromHistory !== true && history.state && history.state.paOpen) history.back();
      }
      fab?.focus({ preventScroll: true });
    };
    fab?.addEventListener('click', () => (isOpen() ? close() : open()));
    root.querySelectorAll('[data-pa-close]').forEach((b) => b.addEventListener('click', () => close()));
    root.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !inline) close(); });
    window.addEventListener('popstate', () => { if (pushed && isOpen()) close(true); });
    // pencerenin dışına dokununca kapanır
    if (!inline) {
      document.addEventListener('pointerdown', (e) => {
        if (isOpen() && !root.contains(e.target)) close();
      });
    }

    // ürün sayfasında alttaki sabit "Sepete ekle" çubuğunun üstünde dur
    if (document.querySelector('.sticky-buy')) root.classList.add('pa-raise');

    const addToCart = async (btn, id) => {
      btn.disabled = true;
      const old = btn.textContent;
      btn.textContent = 'Ekleniyor…';
      try {
        const body = new URLSearchParams({ _csrf: csrf(), product_id: String(id), qty: '1' });
        const r = await fetch(cartUrl, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const j = await r.json().catch(() => ({}));
        if (r.ok && j.ok) {
          btn.textContent = 'Sepete eklendi ✓';
          btn.classList.add('is-done');
          let badge = document.querySelector('.cart-count');
          if (!badge) {
            const link = document.querySelector('.cart-link');
            if (link) { badge = el('span', 'cart-count'); link.insertBefore(badge, link.children[1] || null); }
          }
          if (badge && j.count != null) badge.textContent = String(j.count);
        } else {
          btn.textContent = old;
          btn.disabled = false;
          botSay({ text: j.message || 'Ürün sepete eklenemedi. Ürün sayfasından deneyebilirsiniz.' });
        }
      } catch (err) {
        btn.textContent = old;
        btn.disabled = false;
      }
    };

    const product = (p) => {
      const row = el('div', 'pa-prod');
      const img = el('a', 'pa-img');
      img.href = p.url;
      if (p.image) { const i = el('img'); i.src = p.image; i.alt = ''; i.loading = 'lazy'; i.width = 72; i.height = 72; img.append(i); }
      const info = el('div', 'pa-info');
      const name = el('a', 'pa-name', p.name);
      name.href = p.url;
      const price = el('span', 'pa-price');
      if (p.old_price) { price.append(el('s', null, p.old_price), ' '); }
      price.append(el('b', null, p.price));
      info.append(name, price);
      if (!p.in_stock) {
        info.append(el('span', 'pa-out', 'Tükendi'));
      } else if (p.options) {
        const a = el('a', 'pa-btn', 'Seçenekleri gör'); a.href = p.url; info.append(a);
      } else {
        const b = el('button', 'pa-btn', 'Sepete ekle'); b.type = 'button';
        b.addEventListener('click', () => addToCart(b, p.id));
        info.append(b);
      }
      row.append(img, info);
      return row;
    };

    const botSay = (a) => {
      const m = el('div', 'pa-msg pa-bot');
      m.append(el('p', null, a.text));
      if (a.products?.length) {
        const list = el('div', 'pa-products');
        a.products.forEach((p) => list.append(product(p)));
        m.append(list);
      }
      if (a.more) { const more = el('a', 'pa-more', a.more.label + ' →'); more.href = a.more.url; m.append(more); }
      if (a.chips?.length) {
        const chips = el('div', 'pa-chips');
        a.chips.forEach((c) => {
          const b = el('button', 'pa-chip', c.label); b.type = 'button';
          b.addEventListener('click', () => ask(c.q));
          chips.append(b);
        });
        m.append(chips);
      }
      if (a.help && !a.products?.length) {
        const h = el('a', 'pa-help', 'Bulamadınız mı? WhatsApp\'tan modelinizin fotoğrafını gönderin →');
        h.href = a.help; h.target = '_blank'; h.rel = 'noopener';
        m.append(h);
      }
      log.append(m);
      scroll();
    };

    const ask = async (q) => {
      q = (q || '').trim();
      if (!q || busy) return;
      busy = true;
      log.append((() => { const m = el('div', 'pa-msg pa-user'); m.append(el('p', null, q)); return m; })());
      const wait = el('div', 'pa-msg pa-bot pa-wait');
      wait.append(el('span'), el('span'), el('span'));
      log.append(wait);
      scroll();
      try {
        const u = new URL(endpoint, location.href);
        u.searchParams.set('q', q);
        if (ctx) { u.searchParams.set('b', ctx.b); u.searchParams.set('m', ctx.m); }
        const r = await fetch(u, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const j = await r.json().catch(() => null);
        wait.remove();
        if (r.status === 429) { botSay({ text: 'Çok hızlı soru geldi. Bir dakika sonra tekrar deneyebilir misiniz?' }); return; }
        if (!j || !j.ok) { botSay({ text: (j && j.text) || 'Şu an cevap veremedim. Biraz sonra tekrar deneyin.' }); return; }
        if (j.ctx) ctx = j.ctx;
        botSay(j);
      } catch (err) {
        wait.remove();
        botSay({ text: 'Bağlantı kurulamadı. İnternet bağlantınızı kontrol edip tekrar deneyin.' });
      } finally {
        busy = false;
      }
    };

    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const q = input.value;
      input.value = '';
      ask(q);
    });
    // sunucuda hazırlanmış (JS'siz) cevaptaki ve ilk mesajdaki öneriler de sohbet içinde çalışsın
    log.querySelectorAll('a.pa-chip[data-q]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); ask(a.dataset.q); }));
    log.querySelectorAll('.pa-prod form').forEach((f) => f.addEventListener('submit', (e) => {
      e.preventDefault();
      const btn = f.querySelector('button');
      addToCart(btn, f.querySelector('input[name="product_id"]').value);
    }));
    if (root.classList.contains('pa-inline')) scroll();
  });
})();
