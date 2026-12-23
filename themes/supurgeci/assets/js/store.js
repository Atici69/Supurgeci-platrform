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

// Fırsat şeridi: kendiliğinden sağa doğru akar; oklar, parmak, fare tekerleği ve klavyeyle kaydırılır.
// Fareyle üstüne gelince durur; dokunmatik ekranda dokunduktan birkaç saniye sonra yeniden akar.
// (Telefonda dokunma "mouseenter" üretip "mouseleave" üretmediği için duraklatma yalnız fare için yapılır.)
document.querySelectorAll('[data-deal-strip]').forEach((strip) => {
  const sec = strip.closest('section');
  const reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  const copies = Math.max(2, parseInt(strip.dataset.copies || '2', 10));
  const period = () => strip.scrollWidth / copies;          // kartlar birkaç kez çizili: bir kopya bir tur
  let pos = 0;                                              // kendi konumumuz (küsuratlı); telefonda 1 px yuvarlanıp kaybolmasın
  const wrap = () => {                                      // kesintisiz dönsün diye kopyalar arasında atla
    const p = period();
    if (p <= 0) return;
    if (pos < p) pos += p;
    else if (pos > strip.scrollWidth - strip.clientWidth - p) pos -= p;
    strip.scrollLeft = pos;
  };
  const sync = () => { pos = strip.scrollLeft; };
  let mouseOver = false, holdUntil = 0, last = 0;
  const hold = (ms) => { holdUntil = Math.max(holdUntil, Date.now() + ms); };
  const busy = () => mouseOver || Date.now() < holdUntil || document.hidden;
  const speed = 30;                                         // piksel / saniye
  const card = () => { const c = strip.querySelector('.deal-card'); return c ? c.getBoundingClientRect().width + 16 : 260; };
  const go = (dir) => {
    hold(6000); sync(); wrap();
    strip.scrollBy({ left: dir * card(), behavior: reduce ? 'auto' : 'smooth' });
    setTimeout(() => { sync(); wrap(); }, 700);
  };
  if (sec) {
    const prev = sec.querySelector('[data-deal-prev]'), next = sec.querySelector('[data-deal-next]');
    if (prev) prev.addEventListener('click', (e) => { e.preventDefault(); go(-1); });
    if (next) next.addEventListener('click', (e) => { e.preventDefault(); go(1); });
  }
  strip.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') mouseOver = true; });
  strip.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') mouseOver = false; });
  strip.addEventListener('pointerdown', (e) => { if (e.pointerType !== 'mouse') hold(5000); });
  strip.addEventListener('touchstart', () => hold(5000), { passive: true });
  strip.addEventListener('touchend', () => hold(3000), { passive: true });
  strip.addEventListener('wheel', () => hold(4000), { passive: true });
  strip.addEventListener('scroll', () => {                  // kullanıcı kaydırdıysa konumu al, durunca kopyalar arasında düzelt
    if (busy()) { clearTimeout(strip._w); strip._w = setTimeout(() => { sync(); wrap(); }, 200); }
  }, { passive: true });
  strip.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowLeft') { e.preventDefault(); go(-1); }
    if (e.key === 'ArrowRight') { e.preventDefault(); go(1); }
  });
  const start = () => { pos = period(); strip.scrollLeft = pos; };
  if (strip.scrollWidth > 0) start(); else window.addEventListener('load', start, { once: true });
  if (reduce) {                                             // hareket azaltma açıksa: akmak yerine 5 sn'de bir kart ilerler
    setInterval(() => { if (!busy()) { sync(); pos -= card(); wrap(); } }, 5000);
    return;
  }
  const step = (t) => {
    if (last && !busy()) {
      const dt = Math.min(100, t - last);                   // sekme arka plandan dönünce zıplamasın
      pos -= speed * dt / 1000;                             // içerik sağa akar
      wrap();
      strip.scrollLeft = pos;
    } else if (busy()) {
      sync();
    }
    last = t;
    requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
});

// onay isteyen düğmeler (ör. talep iptali)
document.addEventListener('click', (e) => {
  const c = e.target.closest('[data-confirm]');
  if (c && !window.confirm(c.dataset.confirm)) { e.preventDefault(); }
});
