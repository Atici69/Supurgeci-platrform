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
