// Süpürgeci vitrin betikleri (bağımlılık yok)
(() => {
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];

  // Üst duyuru şeridi
  const tick = $$('.ticker span');
  if (tick.length > 1) {
    let i = 0;
    setInterval(() => { tick[i].classList.remove('is-on'); i = (i + 1) % tick.length; tick[i].classList.add('is-on'); }, 4000);
  }

  // Slider: kaydırma + nokta + otomatik geçiş (kullanıcı dokununca durur)
  $$('.slider').forEach((sl) => {
    const track = $('.slides', sl); const dots = $$('.dots button', sl);
    if (!track || dots.length < 2) return;
    let idx = 0; let timer;
    const go = (n) => { idx = (n + dots.length) % dots.length; track.scrollTo({ left: track.clientWidth * idx, behavior: 'smooth' }); };
    const mark = () => { idx = Math.round(track.scrollLeft / track.clientWidth); dots.forEach((d, k) => d.classList.toggle('is-on', k === idx)); };
    dots.forEach((d, k) => d.addEventListener('click', () => { go(k); stop(); }));
    track.addEventListener('scroll', () => window.requestAnimationFrame(mark), { passive: true });
    const start = () => { timer = setInterval(() => go(idx + 1), 6000); };
    const stop = () => clearInterval(timer);
    track.addEventListener('pointerdown', stop, { passive: true });
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) start();
  });

  // Sekmeler (ana sayfa vitrini, ürün detay)
  $$('[data-tabs]').forEach((box) => {
    const btns = $$('[data-tab]', box);
    btns.forEach((b) => b.addEventListener('click', () => {
      btns.forEach((x) => x.classList.toggle('is-active', x === b));
      $$('.tab-panel', box).forEach((p) => p.classList.toggle('is-active', p.id === b.dataset.tab));
    }));
  });

  // Mobil menü ve filtre çekmecesi
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-open]');
    if (t) { e.preventDefault(); $(t.dataset.open)?.classList.toggle('is-open'); document.body.classList.toggle('lock'); }
  });

  // Anlık arama önerileri
  const form = $('.search'); const input = form && $('input', form); const box = form && $('.suggest', form);
  if (input && box) {
    let t; let ctrl;
    input.addEventListener('input', () => {
      clearTimeout(t);
      const q = input.value.trim();
      if (q.length < 2) { box.classList.remove('is-open'); return; }
      t = setTimeout(async () => {
        ctrl?.abort(); ctrl = new AbortController();
        try {
          const r = await fetch(form.dataset.suggest + '?q=' + encodeURIComponent(q), { signal: ctrl.signal, headers: { Accept: 'application/json' } });
          const d = await r.json();
          box.innerHTML = '';
          d.items.forEach((it) => {
            const a = document.createElement('a'); a.href = it.url;
            const img = it.image ? Object.assign(document.createElement('img'), { src: it.image, alt: '' }) : Object.assign(document.createElement('span'), { className: 'ph' });
            const s = document.createElement('strong'); s.textContent = it.name;
            const p = document.createElement('em'); p.textContent = it.price;
            a.append(img, s, p); box.append(a);
          });
          if (d.total > d.items.length) {
            const all = document.createElement('a'); all.className = 'all'; all.href = form.action + '?q=' + encodeURIComponent(q);
            all.textContent = `Tüm sonuçlar (${d.total})`; box.append(all);
          }
          if (!d.items.length) { const n = document.createElement('div'); n.className = 'all'; n.textContent = 'Sonuç yok. Model adını yazmayı deneyin.'; box.append(n); }
          box.classList.add('is-open');
        } catch (_) { /* iptal */ }
      }, 220);
    });
    document.addEventListener('click', (e) => { if (!form.contains(e.target)) box.classList.remove('is-open'); });
  }

  // Ürün galerisi: küçük görsel + yakınlaştırma
  const main = $('.g-main');
  if (main) {
    const img = $('img', main);
    $$('.g-thumbs button').forEach((b) => b.addEventListener('click', () => {
      $$('.g-thumbs button').forEach((x) => x.classList.toggle('is-on', x === b));
      img.src = b.dataset.large; img.srcset = '';
    }));
    main.addEventListener('click', () => main.classList.toggle('zoom'));
    main.addEventListener('mousemove', (e) => {
      if (!main.classList.contains('zoom')) return;
      const r = main.getBoundingClientRect();
      img.style.transformOrigin = `${((e.clientX - r.left) / r.width) * 100}% ${((e.clientY - r.top) / r.height) * 100}%`;
    });
  }

  // Adet seçici
  $$('.qty').forEach((q) => {
    const inp = $('input', q);
    q.addEventListener('click', (e) => {
      const b = e.target.closest('button'); if (!b) return;
      inp.value = Math.max(1, Math.min(99, (parseInt(inp.value, 10) || 1) + (b.dataset.step === '+' ? 1 : -1)));
    });
  });

  // Varyant seçimi: fiyat, stok ve varyant kimliği güncellenir
  const vdata = $('#variant-data');
  if (vdata) {
    const variants = JSON.parse(vdata.textContent);
    const update = () => {
      const chosen = {};
      $$('.opt').forEach((o) => { const c = $('input:checked', o); if (c) chosen[o.dataset.name] = c.value; });
      const v = variants.find((x) => Object.entries(chosen).every(([k, val]) => x.options[k] === val));
      $('[name=variant_id]').value = v ? v.id : '';
      if (v) {
        $$('[data-price]').forEach((el) => { el.textContent = v.price_text; });
        $$('[data-old]').forEach((el) => { el.textContent = v.old_text || ''; });
        const st = $('[data-stock]');
        if (st) { st.className = 'stock ' + (v.in_stock ? 'in' : 'out'); st.textContent = v.in_stock ? 'Stokta' : 'Bu seçenek tükendi'; }
        $$('.buy button[type=submit], .sticky-buy button').forEach((b) => { b.disabled = !v.in_stock; });
      }
    };
    $$('.opt input').forEach((i) => i.addEventListener('change', update));
    update();
  }

  // Parça bulucu: marka seçilince model listesini doldur
  $$('[data-finder]').forEach((f) => {
    const brand = $('select[name="marka"]', f); const model = $('select[name="model"]', f);
    const dataEl = $('[data-finder-models]', f);
    if (!brand || !model || !dataEl) return;
    let data = {};
    try { data = JSON.parse(dataEl.textContent || '{}'); } catch (err) { return; }
    brand.addEventListener('change', () => {
      const list = data[brand.value] || [];
      while (model.options.length > 1) model.remove(1);
      list.forEach(([slug, name]) => model.add(new Option(name, slug)));
      model.disabled = !brand.value || !list.length;
      model.options[0].textContent = brand.value && !list.length ? 'Bu markada model yok' : '2. Model seçin';
      if (!model.disabled) model.focus();
    });
  });

  // Ödeme: yeni adres ve fatura alanlarını aç/kapat
  $$('input[name="address_id"]').forEach((r) => r.addEventListener('change', () => {
    const box = $('.new-address'); if (box) box.hidden = !$('[data-new-address]')?.checked;
  }));
  $$('[data-toggle]').forEach((c) => c.addEventListener('change', () => { const t = $(c.dataset.toggle); if (t) t.hidden = c.checked; }));
  // Favori düğmesi
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  $$('[data-fav]').forEach((b) => b.addEventListener('click', async () => {
    try {
      const body = new URLSearchParams({ _csrf: csrf });
      const r = await fetch((document.querySelector('base')?.href || '') + 'favoriler/' + b.dataset.fav, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      if (r.status === 401) { location.href = (await r.json()).login; return; }
      const j = await r.json(); b.classList.toggle('is-on', !!j.favorite);
      const s = $('span', b); if (s) s.textContent = j.favorite ? 'Favorilerde' : 'Favorilere ekle';
    } catch (err) { /* sessiz */ }
  }));
  // Saatlik fırsat şeridi: sağ-sol oklar + kendiliğinden sağa kayma (dokununca, üstüne gelince durur).
  // 3+ fırsatta kartların kopyası eklenir; şerit sonsuz döner, oklar hiç kilitlenmez ("sona gelme" olmaz).
  // Hareket azaltma açıksa kopya ve otomatik kayma yok; uçlara gelince ilgili ok pasifleşir.
  $$('[data-deal-carousel]').forEach((box) => {
    const sc = $('.deal-marquee', box); const track = sc && $('.deal-track', sc);
    const cards = track ? $$('.deal-card', track) : [];
    if (!cards.length) return;
    const prev = $('.deal-nav.prev', box); const next = $('.deal-nav.next', box);
    const loop = !window.matchMedia('(prefers-reduced-motion: reduce)').matches && cards.length >= 3;
    const step = () => { const c = cards[0]; return c.getBoundingClientRect().width + (parseFloat(getComputedStyle(c).marginRight) || 0); };
    const period = () => step() * cards.length;   // bir tam tur (asıl kartlar)
    const max = () => sc.scrollWidth - sc.clientWidth;
    // Ekran ne kadar genişse o kadar kopya: kaydırılabilir alan en az bir tur + iki kart olmalı.
    const fill = () => {
      if (!loop) return;
      let guard = 0;
      while (max() < period() + 2 * step() + 8 && guard++ < 12) {
        cards.forEach((c) => { const k = c.cloneNode(true); k.setAttribute('aria-hidden', 'true'); k.inert = true; $$('a,button', k).forEach((el) => el.setAttribute('tabindex', '-1')); track.appendChild(k); });
      }
    };
    const jump = (x) => { sc.style.scrollSnapType = 'none'; sc.scrollLeft = x; void sc.offsetWidth; sc.style.scrollSnapType = ''; };
    const wrap = (dir) => {
      if (!loop) return;
      const p = period(); const s = step(); const x = sc.scrollLeft;
      if (dir <= 0 && x < s + 2) jump(x + Math.max(1, Math.floor((max() - s - 2 - x) / p)) * p);
      else if (dir >= 0 && x > max() - s - 2) jump(x - Math.max(1, Math.floor((x - s - 2) / p)) * p);
    };
    const mark = () => {
      const scrollable = max() > 2;
      box.classList.toggle('no-scroll', !scrollable);
      if (loop) { if (prev) prev.disabled = false; if (next) next.disabled = false; return; }
      if (prev) prev.disabled = sc.scrollLeft <= 8;
      if (next) next.disabled = sc.scrollLeft >= max() - 8;
    };
    const go = (dir) => { wrap(dir); sc.scrollBy({ left: dir * step(), behavior: 'smooth' }); };
    let hold = 0; let hover = false;
    const kbFocus = () => { try { return !!box.querySelector(':focus-visible'); } catch (err) { return false; } };
    const pause = (ms = 7000) => { hold = Date.now() + ms; };
    const auto = () => { if (!hover && Date.now() > hold && !document.hidden && !kbFocus()) go(-1); };
    [prev, next].forEach((b) => b && b.addEventListener('click', () => { pause(); go(Number(b.dataset.dir)); }));
    box.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') hover = true; });
    box.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') hover = false; });
    sc.addEventListener('pointerdown', () => pause(), { passive: true });
    sc.addEventListener('touchstart', () => pause(), { passive: true });
    sc.addEventListener('wheel', () => pause(), { passive: true });
    let settle;
    sc.addEventListener('scroll', () => { window.requestAnimationFrame(mark); clearTimeout(settle); settle = setTimeout(() => { wrap(0); mark(); }, 160); }, { passive: true });
    window.addEventListener('resize', () => { fill(); wrap(0); mark(); });
    if (loop) { fill(); jump(period()); setInterval(auto, 3200); }
    mark();
  });

  // Geri sayım (saatlik fırsat). Süre bitince sayfayı bir kez yeniler, fiyat eski haline döner.
  const clocks = $$('.countdown[data-end]');
  if (clocks.length) {
    const pad = (n) => String(n).padStart(2, '0');
    const tick = () => clocks.forEach((c) => {
      const left = Math.max(0, Math.floor((Date.parse(c.dataset.end) - Date.now()) / 1000));
      const h = Math.floor(left / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
      const parts = $$('span', c);
      if (parts.length === 3) { parts[0].textContent = pad(h); parts[1].textContent = pad(m); parts[2].textContent = pad(s); }
      else c.textContent = pad(h) + ':' + pad(m) + ':' + pad(s);
      if (left === 0 && !c.dataset.done) { c.dataset.done = '1'; setTimeout(() => location.reload(), 4000); }
    });
    tick(); setInterval(tick, 1000);
  }
})();

// onay isteyen düğmeler (ör. talep iptali)
document.addEventListener('click', (e) => {
  const c = e.target.closest('[data-confirm]');
  if (c && !window.confirm(c.dataset.confirm)) { e.preventDefault(); }
});
