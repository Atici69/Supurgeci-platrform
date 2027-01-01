// Süpürgeci yönetim paneli — küçük yardımcılar (bağımlılık yok)
document.addEventListener('click', (e) => {
  const t = e.target.closest('[data-toggle]');
  if (t) { document.querySelector(t.dataset.toggle)?.classList.toggle('is-open'); }
  // telefonda açık menü: dışına dokununca kapanır
  const side = document.getElementById('adm-side');
  if (!t && side?.classList.contains('is-open') && !e.target.closest('#adm-side')) { side.classList.remove('is-open'); }
  const c = e.target.closest('[data-confirm]');
  if (c && !window.confirm(c.dataset.confirm)) { e.preventDefault(); }
  const cp = e.target.closest('code.copy');
  if (cp && navigator.clipboard) { navigator.clipboard.writeText(cp.textContent.trim()); cp.title = 'Kopyalandı'; }
});

// Ürün formu: ad yazılınca adres (slug) önerisi
document.querySelectorAll('[data-slug-from]').forEach((slug) => {
  const src = document.querySelector(slug.dataset.slugFrom);
  if (!src) return;
  let touched = slug.value !== '';
  slug.addEventListener('input', () => { touched = true; });
  src.addEventListener('input', () => {
    if (touched) return;
    const map = { ç: 'c', ğ: 'g', ı: 'i', İ: 'i', ö: 'o', ş: 's', ü: 'u', Ç: 'c', Ğ: 'g', Ö: 'o', Ş: 's', Ü: 'u' };
    slug.value = src.value.replace(/[çğıİöşüÇĞÖŞÜ]/g, (m) => map[m]).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  });
});

// Toplu seçim kutuları
document.querySelectorAll('[data-check-all]').forEach((all) => {
  all.addEventListener('change', () => {
    document.querySelectorAll(all.dataset.checkAll).forEach((cb) => { cb.checked = all.checked; });
  });
});

// Telefonda tablolar alt alta kutulara dönüşür: her hücreye sütun adını yaz
document.querySelectorAll('.adm-content table').forEach((tb) => {
  const heads = [...tb.querySelectorAll('thead th')].map((th) => th.textContent.trim());
  if (!heads.length || tb.closest('form.map-form') || tb.classList.contains('no-stack')) return;
  tb.classList.add('is-stacked');
  tb.querySelectorAll('tbody tr').forEach((tr) => {
    [...tr.children].forEach((td, i) => { if (!td.hasAttribute('data-label')) td.setAttribute('data-label', heads[i] ?? ''); });
  });
});

// Özet kartlarında sayılar kısa bir sayma animasyonuyla gelir (hareket azaltma tercihine uyar)
(function () {
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  document.querySelectorAll('.stat-value').forEach((el) => {
    const txt = el.textContent.trim();
    const m = txt.match(/^([\d.]+)(,\d+)?(.*)$/);            // 139.247,73 TL → 139247 + ",73" + " TL"
    if (!m) return;
    const target = parseInt(m[1].replace(/\./g, ''), 10);
    if (!isFinite(target) || target === 0) return;
    const dec = m[2] || '';
    const rest = m[3] || '';
    const fmt = new Intl.NumberFormat('tr-TR');
    const start = performance.now();
    const dur = Math.min(900, 400 + String(target).length * 80);
    function step(now) {
      const p = Math.min(1, (now - start) / dur);
      const v = Math.round(target * (1 - Math.pow(1 - p, 3)));
      el.textContent = fmt.format(v) + (p === 1 ? dec : '') + rest;
      if (p < 1) requestAnimationFrame(step); else el.textContent = txt;
    }
    requestAnimationFrame(step);
  });
})();

// Menü grupları: biri açılınca diğerleri kapanır
document.querySelectorAll('.adm-group').forEach((g) => {
  g.addEventListener('toggle', () => {
    if (!g.open) return;
    document.querySelectorAll('.adm-group[open]').forEach((o) => { if (o !== g) o.open = false; });
  });
});

// Üst çubukta genel arama: Ctrl+K (Mac'te ⌘K) ya da "/" ile açılır, yazarken sonuçlar gruplu listelenir
(() => {
  const form = document.querySelector('.adm-search');
  if (!form) return;
  const input = form.querySelector('input');
  const pop = form.querySelector('.adm-search-pop');
  const kbd = form.querySelector('kbd');
  const base = form.dataset.searchUrl;
  if (/Mac|iPhone|iPad/.test(navigator.platform) && kbd) kbd.textContent = '⌘K';
  let timer = 0; let seq = 0; let links = []; let active = -1;
  const fold = (s) => s.replace(/İ/g, 'i').replace(/I/g, 'ı').toLocaleLowerCase('tr')
    .replace(/[çğıöşüâîû]/g, (m) => ({ ç: 'c', ğ: 'g', ı: 'i', ö: 'o', ş: 's', ü: 'u', â: 'a', î: 'i', û: 'u' }[m]));
  // eşleşen kısmı vurgula (harf duyarsız; her harf tek harfe sadeleştiği için konumlar aynı kalır)
  const mark = (el, text, terms) => {
    const f = fold(text); const hit = new Array(text.length).fill(false);
    terms.forEach((t) => { if (!t) return; let i = f.indexOf(t); while (i >= 0) { for (let k = i; k < i + t.length; k++) hit[k] = true; i = f.indexOf(t, i + t.length); } });
    let buf = ''; let on = false;
    const flush = () => { if (!buf) return; if (on) { const m = document.createElement('mark'); m.textContent = buf; el.append(m); } else el.append(buf); buf = ''; };
    text.split('').forEach((ch, i) => { if (hit[i] !== on) { flush(); on = hit[i]; } buf += ch; });
    flush();
  };
  const close = () => { pop.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; };
  const setActive = (i) => {
    links.forEach((a) => a.classList.remove('is-active'));
    active = links.length ? (i + links.length) % links.length : -1;
    if (active >= 0) { links[active].classList.add('is-active'); links[active].scrollIntoView({ block: 'nearest' }); input.setAttribute('aria-activedescendant', links[active].id); }
  };
  const render = (q, groups) => {
    pop.replaceChildren(); links = [];
    const terms = fold(q).split(/[\s,;]+/).filter(Boolean);
    if (!groups.length) {
      const p = document.createElement('p'); p.textContent = `"${q}" için sonuç yok.`; pop.append(p);
    }
    groups.forEach((g) => {
      const h = document.createElement('h3'); h.textContent = g.group; pop.append(h);
      g.items.forEach((it) => {
        const a = document.createElement('a'); a.href = it.url; a.id = 'adm-s-' + links.length; a.setAttribute('role', 'option');
        mark(a, it.label, terms);
        const s = document.createElement('span'); s.textContent = it.hint; a.append(s);
        pop.append(a); links.push(a);
      });
    });
    if (groups.length) {
      const all = document.createElement('a'); all.className = 'all'; all.href = base + '?q=' + encodeURIComponent(q); all.textContent = 'Tüm sonuçları sayfada göster';
      all.id = 'adm-s-' + links.length; pop.append(all); links.push(all);
    }
    pop.hidden = false; input.setAttribute('aria-expanded', 'true'); setActive(0);
  };
  const run = () => {
    const q = input.value.trim();
    if (fold(q).replace(/\s/g, '').length < 2) { close(); return; }
    const my = ++seq;
    fetch(base + '?bicim=json&q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? r.json() : Promise.reject(r.status)))
      .then((d) => { if (my === seq && document.activeElement === input) render(q, d.groups || []); })
      .catch(() => {});
  };
  input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 160); });
  input.addEventListener('focus', () => { if (input.value.trim() && links.length) { pop.hidden = false; input.setAttribute('aria-expanded', 'true'); } });
  input.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown' && !pop.hidden) { e.preventDefault(); setActive(active + 1); }
    else if (e.key === 'ArrowUp' && !pop.hidden) { e.preventDefault(); setActive(active - 1); }
    else if (e.key === 'Enter' && !pop.hidden && active >= 0) { e.preventDefault(); links[active].click(); }
    else if (e.key === 'Escape') { if (!pop.hidden) close(); else input.blur(); }
  });
  document.addEventListener('click', (e) => { if (!form.contains(e.target)) close(); });
  document.addEventListener('keydown', (e) => {
    const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '') || document.activeElement?.isContentEditable;
    if ((e.key === 'k' || e.key === 'K') && (e.ctrlKey || e.metaKey)) { e.preventDefault(); input.focus(); input.select(); }
    else if (e.key === '/' && !typing) { e.preventDefault(); input.focus(); }
  });
})();

// Aramadan bir ayar açılınca (ör. /yonetim/ayarlar#ayar-site__phone) o kutuya kaydır ve kısa süre vurgula
(() => {
  const show = () => {
    if (!location.hash.startsWith('#ayar-')) return;
    const el = document.getElementById(decodeURIComponent(location.hash.slice(1)));
    if (!el) return;
    el.scrollIntoView({ block: 'center' });
    el.classList.remove('is-found'); void el.offsetWidth; el.classList.add('is-found');
    el.querySelector('input:not([type=hidden]),select,textarea')?.focus({ preventScroll: true });
  };
  show();
  window.addEventListener('hashchange', show);
})();
