// Robotunu sat: model listesi, tahmini teklif aralığı ve dosya kontrolü (bağımlılık yok).
// Aralık sunucudaki hesapla aynı formülle hesaplanır; asıl tahmin talep kaydedilirken sunucuda yeniden yapılır.
(function () {
  const form = document.querySelector('[data-bb-form]');
  const raw = document.getElementById('bb-data');
  if (!form || !raw) return;
  const data = JSON.parse(raw.textContent);
  const P = data.policy;
  const L = data.limits;
  const $ = (s) => form.querySelector(s);
  const brandSel = $('[data-bb-brand]');
  const modelSel = $('[data-bb-model]');
  const other = $('[data-bb-other]');
  const rangeEl = $('[data-bb-range]');
  const noteEl = $('[data-bb-range-note]');
  const fileMsg = $('[data-bb-file-msg]');
  const tl = (v) => new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 0 }).format(v) + ' TL';

  function brand() { return data.catalog.find((b) => String(b.id) === brandSel.value); }
  function model() { const b = brand(); return b ? b.models.find((m) => String(m.id) === modelSel.value) : null; }

  function fillModels() {
    const b = brand();
    const keep = modelSel.dataset.old || modelSel.value;
    modelSel.innerHTML = '';
    other.hidden = brandSel.value !== 'other';
    modelSel.disabled = brandSel.value === 'other';
    const first = new Option(b ? 'Seçin' : (brandSel.value === 'other' ? 'Aşağıya yazın' : 'Önce marka seçin'), '');
    modelSel.add(first);
    if (b) {
      b.models.forEach((m) => modelSel.add(new Option(m.name, m.id, false, String(m.id) === String(keep))));
      modelSel.add(new Option('Modelim listede yok', 'other'));
    }
    modelSel.dataset.old = '';
  }

  const resultBox = $('[data-bb-result]');
  const resultLabel = $('[data-bb-result-label]');
  const sendBox = $('[data-bb-send]');
  const contBtn = $('[data-bb-continue]');

  function show(label, price, note, isPrice) {
    resultLabel.textContent = label;
    rangeEl.textContent = price;
    noteEl.textContent = note;
    resultBox.hidden = false;
    rangeEl.classList.toggle('is-price', !!isPrice);
    resultBox.classList.remove('is-new');
    void resultBox.offsetWidth;          // animasyonu yeniden başlat
    resultBox.classList.add('is-new');
  }

  function estimate() {
    if (modelSel.value === 'other') { other.hidden = false; }
    else if (brandSel.value !== 'other') { other.hidden = true; }
    const m = model();
    const cond = (form.querySelector('[name=condition]:checked') || {}).value;
    const unlisted = brandSel.value === 'other' || modelSel.value === 'other';
    if (!cond || (!m && !unlisted)) { resultBox.hidden = true; return; }
    if (unlisted || !(m.p > 0)) {
      show('Bu model için fiyatı biz bildireceğiz', 'Size özel teklif', 'Robotunuzu gönderme formunu doldurun, ekibimiz fiyatı en kısa sürede iletsin.', false);
      return;
    }
    let pct = P.conditions[cond].p;
    form.querySelectorAll('[name="options[]"]:checked').forEach((o) => { pct += (P.options || {})[o.value] || 0; });
    pct = Math.max(P.min, Math.min(P.max, pct));
    const step = Math.max(1, P.round);
    const r = (v) => Math.round(v / step) * step;
    const max = r(m.p * pct / 100);
    const min = Math.min(max, r(m.p * Math.max(0, pct - P.range) / 100));
    show('Süpürgeci alım fiyatı', tl(min) + ' – ' + tl(max), 'Robotunuzun tahmini alım fiyatı bu aralıktadır.', true);
  }

  function openSend() {
    sendBox.hidden = false;
    contBtn.hidden = true;
    const first = sendBox.querySelector('input[name=name]');
    sendBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
    if (first && !first.value) setTimeout(() => first.focus({ preventScroll: true }), 400);
  }
  contBtn.addEventListener('click', openSend);
  if (!form.hasAttribute('data-bb-open')) sendBox.hidden = true;   // JS yoksa form baştan açık kalır
  else contBtn.hidden = true;

  // Büyük fotoğrafları göndermeden önce telefonda küçült (yükleme hızlanır, sınıra takılmaz)
  async function shrink(file) {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type) || !window.createImageBitmap) return file;
    try {
      const bmp = await createImageBitmap(file);
      const scale = Math.min(1, L.photo_px / Math.max(bmp.width, bmp.height));
      if (scale === 1 && file.size < 2 * 1024 * 1024) return file;
      const c = document.createElement('canvas');
      c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
      const ctx = c.getContext('2d');
      ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
      ctx.drawImage(bmp, 0, 0, c.width, c.height);
      const blob = await new Promise((res) => c.toBlob(res, 'image/jpeg', 0.85));
      return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    } catch (e) { return file; }
  }

  async function checkFiles(input, kind) {
    const max = kind === 'photo' ? L.max_photos : L.max_videos;
    const mb = kind === 'photo' ? L.photo_mb : L.video_mb;
    let files = [...input.files];
    fileMsg.textContent = '';
    fileMsg.classList.remove('is-error');
    if (files.length > max) {
      fileMsg.textContent = `En fazla ${max} ${kind === 'photo' ? 'fotoğraf' : 'video'} seçebilirsiniz.`;
      fileMsg.classList.add('is-error');
      input.value = '';
      return;
    }
    if (kind === 'photo' && window.DataTransfer) {
      const dt = new DataTransfer();
      for (const f of files) dt.items.add(await shrink(f));
      input.files = dt.files;
      files = [...input.files];
    }
    const big = files.find((f) => f.size > mb * 1024 * 1024);
    if (big) {
      fileMsg.textContent = `"${big.name}" çok büyük. ${kind === 'photo' ? 'Her fotoğraf' : 'Video'} en fazla ${mb} MB olabilir.` + (kind === 'video' ? ' Daha kısa bir video çekebilirsiniz.' : '');
      fileMsg.classList.add('is-error');
      input.value = '';
      return;
    }
    if (files.length) fileMsg.textContent = `${files.length} ${kind === 'photo' ? 'fotoğraf' : 'video'} eklendi.`;
  }

  brandSel.addEventListener('change', () => { fillModels(); estimate(); });
  form.addEventListener('change', (e) => {
    if (e.target.matches('[data-bb-photos]')) checkFiles(e.target, 'photo');
    else if (e.target.matches('[data-bb-videos]')) checkFiles(e.target, 'video');
    else if (e.target !== brandSel) estimate();
  });
  form.addEventListener('submit', () => {
    const b = form.querySelector('[data-bb-submit]');
    if (b) { b.disabled = true; b.textContent = 'Gönderiliyor…'; }
  });
  fillModels();
  estimate();
})();
