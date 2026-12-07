// Signature d'un PDF : visionneuse zoomable, création (écrite ou dessinée), placement par glisser-déposer.
import * as pdfjsLib from '/pdfjs/build/pdf.mjs';
pdfjsLib.GlobalWorkerOptions.workerSrc = '/pdfjs/build/pdf.worker.mjs';

const BOOT = JSON.parse(document.getElementById('sd-boot').textContent);
const $ = (s, r = document) => r.querySelector(s);
const clamp = (v, min, max) => Math.min(max, Math.max(min, v));

const INK = '#1a2b6d';
const ZOOM_MIN = 0.5, ZOOM_MAX = 4;

const viewer  = $('#sd-viewer');
const pagesEl = $('#sd-pages');

const state = {
  pdf: null,
  pages: [],          // { page, w, h, wrap, canvas, task } — w/h en unités PDF (échelle 1)
  fit: 1,             // échelle « ajusté à la largeur »
  zoom: 1,            // multiplicateur appliqué par l'utilisateur
  current: 1,
  renderToken: 0,
  renderTimer: null,
  sig: null,          // { dataUrl, ratio }  ratio = hauteur / largeur de l'image
  place: null,        // { page, x, y, w }  fractions de la page (origine en haut à gauche)
};

function notify(icon, title, text) {
  if (window.Swal) return Swal.fire({ icon, title, text });
  console[icon === 'error' ? 'error' : 'log'](title, text);
}

/* ------------------------------------------------------------------ */
/* Visionneuse                                                          */
/* ------------------------------------------------------------------ */

async function loadPdf() {
  try {
    state.pdf = await pdfjsLib.getDocument(BOOT.pdfUrl).promise;
  } catch (err) {
    console.error(err);
    $('#sd-loading').textContent = 'Impossible de charger le document.';
    return;
  }
  $('#sd-loading').remove();

  for (let i = 1; i <= state.pdf.numPages; i++) {
    const page = await state.pdf.getPage(i);
    const vp = page.getViewport({ scale: 1 });
    const wrap = document.createElement('div');
    wrap.className = 'sd-page';
    wrap.dataset.page = String(i);
    const canvas = document.createElement('canvas');
    wrap.appendChild(canvas);
    pagesEl.appendChild(wrap);
    state.pages.push({ page, w: vp.width, h: vp.height, wrap, canvas, task: null });
  }
  $('#sd-page-total').textContent = state.pdf.numPages;
  computeFit();
  applySizes();
  renderPages();
}

function computeFit() {
  const maxW = Math.max(...state.pages.map(p => p.w));
  state.fit = Math.max(0.1, (viewer.clientWidth - 32) / maxW);
}

const scale = () => state.fit * state.zoom;

// Taille CSS immédiate (le canvas existant est étiré en attendant le nouveau rendu).
function applySizes() {
  const s = scale();
  for (const p of state.pages) {
    p.wrap.style.width  = Math.floor(p.w * s) + 'px';
    p.wrap.style.height = Math.floor(p.h * s) + 'px';
  }
  $('#sd-zoom-val').textContent = Math.round(state.zoom * 100) + '%';
}

function scheduleRender() {
  clearTimeout(state.renderTimer);
  state.renderTimer = setTimeout(renderPages, 150);
}

// Rendu hors écran puis remplacement : pas de page blanche pendant un zoom.
// La page visible est rendue en premier.
async function renderPages() {
  const token = ++state.renderToken;
  const s = scale() * (window.devicePixelRatio || 1);
  const order = [...state.pages].sort((a, b) =>
    Math.abs(+a.wrap.dataset.page - state.current) - Math.abs(+b.wrap.dataset.page - state.current));

  for (const p of order) {
    if (token !== state.renderToken) return;
    p.task?.cancel();
    const vp = p.page.getViewport({ scale: s });
    const canvas = document.createElement('canvas');
    canvas.width = Math.floor(vp.width);
    canvas.height = Math.floor(vp.height);
    p.task = p.page.render({ canvasContext: canvas.getContext('2d'), viewport: vp });
    try {
      await p.task.promise;
    } catch (err) {
      if (err?.name === 'RenderingCancelledException') return;
      console.error(err);
      continue;
    }
    if (token !== state.renderToken) return;
    p.canvas.replaceWith(canvas);
    p.canvas = canvas;
  }
}

// Zoom en gardant fixe le point sous le curseur (ou le centre de la vue).
function setZoom(z, clientX, clientY) {
  z = clamp(z, ZOOM_MIN, ZOOM_MAX);
  if (Math.abs(z - state.zoom) < 0.001) return;
  const rect = viewer.getBoundingClientRect();
  const ax = clientX != null ? clientX - rect.left : viewer.clientWidth / 2;
  const ay = clientY != null ? clientY - rect.top  : viewer.clientHeight / 2;
  const fx = (viewer.scrollLeft + ax) / viewer.scrollWidth;
  const fy = (viewer.scrollTop  + ay) / viewer.scrollHeight;

  state.zoom = z;
  applySizes();
  viewer.scrollLeft = fx * viewer.scrollWidth  - ax;
  viewer.scrollTop  = fy * viewer.scrollHeight - ay;
  scheduleRender();
}

function updateCurrentPage() {
  const mid = viewer.getBoundingClientRect().top + viewer.clientHeight / 2;
  for (const p of state.pages) {
    const r = p.wrap.getBoundingClientRect();
    if (r.bottom >= mid) { state.current = +p.wrap.dataset.page; break; }
  }
  $('#sd-page-cur').textContent = state.current;
}

function goToPage(n) {
  const p = state.pages[clamp(n, 1, state.pages.length) - 1];
  if (p) viewer.scrollTo({ top: p.wrap.offsetTop - 16, behavior: 'smooth' });
}

function bindViewer() {
  $('#sd-zoom-in').addEventListener('click', () => setZoom(state.zoom * 1.25));
  $('#sd-zoom-out').addEventListener('click', () => setZoom(state.zoom / 1.25));
  $('#sd-zoom-fit').addEventListener('click', () => setZoom(1));
  $('#sd-prev').addEventListener('click', () => goToPage(state.current - 1));
  $('#sd-next').addEventListener('click', () => goToPage(state.current + 1));
  viewer.addEventListener('scroll', updateCurrentPage, { passive: true });

  // Ctrl + molette, et pincement sur pavé tactile (émis comme ctrl + wheel)
  viewer.addEventListener('wheel', (e) => {
    if (!e.ctrlKey) return;
    e.preventDefault();
    setZoom(state.zoom * Math.exp(-e.deltaY * 0.0025), e.clientX, e.clientY);
  }, { passive: false });

  // Pincement à deux doigts sur écran tactile
  let pinch = null;
  const dist = (t) => Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY);
  viewer.addEventListener('touchstart', (e) => {
    if (e.touches.length === 2) pinch = { d: dist(e.touches), z: state.zoom };
  }, { passive: true });
  viewer.addEventListener('touchmove', (e) => {
    if (!pinch || e.touches.length !== 2) return;
    e.preventDefault();
    const cx = (e.touches[0].clientX + e.touches[1].clientX) / 2;
    const cy = (e.touches[0].clientY + e.touches[1].clientY) / 2;
    setZoom(pinch.z * dist(e.touches) / pinch.d, cx, cy);
  }, { passive: false });
  viewer.addEventListener('touchend', (e) => { if (e.touches.length < 2) pinch = null; });

  let resizeTimer;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => { computeFit(); applySizes(); renderPages(); }, 150);
  });
}

/* ------------------------------------------------------------------ */
/* Création de la signature                                             */
/* ------------------------------------------------------------------ */

let mode = 'type';
let pad = null;

function setMode(m) {
  mode = m;
  document.querySelectorAll('.sd-tab').forEach(t => t.classList.toggle('is-active', t.dataset.mode === m));
  document.querySelectorAll('.sd-panel').forEach(p => p.classList.toggle('is-active', p.dataset.panel === m));
  if (m === 'draw') setupPad();
}

function setupPad() {
  const canvas = $('#sd-pad');
  const box = canvas.parentElement;
  if (!box.clientWidth) return; // modale pas encore visible
  const ratio = Math.max(window.devicePixelRatio || 1, 1);
  const data = pad && !pad.isEmpty() ? pad.toData() : null;
  canvas.width  = box.clientWidth * ratio;
  canvas.height = box.clientHeight * ratio;
  canvas.getContext('2d').scale(ratio, ratio);
  if (!pad) pad = new SignaturePad(canvas, { penColor: INK, minWidth: 1, maxWidth: 3, throttle: 0, velocityFilterWeight: 0.2 });
  pad.clear();
  if (data) pad.fromData(data);
}

function refreshFontPreviews() {
  const name = $('#sd-name').value.trim() || 'Votre nom';
  document.querySelectorAll('#sd-fonts .sd-font span').forEach(s => { s.textContent = name; });
}

// Rogne les bords transparents d'un canvas.
function trimCanvas(src, margin = 8) {
  const { width: w, height: h } = src;
  const px = src.getContext('2d').getImageData(0, 0, w, h).data;
  let minX = w, minY = h, maxX = -1, maxY = -1;
  for (let y = 0; y < h; y++) {
    for (let x = 0; x < w; x++) {
      if (px[(y * w + x) * 4 + 3] > 0) {
        if (x < minX) minX = x; if (x > maxX) maxX = x;
        if (y < minY) minY = y; if (y > maxY) maxY = y;
      }
    }
  }
  if (maxX < 0) return null;
  minX = Math.max(0, minX - margin); minY = Math.max(0, minY - margin);
  maxX = Math.min(w - 1, maxX + margin); maxY = Math.min(h - 1, maxY + margin);
  const out = document.createElement('canvas');
  out.width = maxX - minX + 1;
  out.height = maxY - minY + 1;
  out.getContext('2d').drawImage(src, minX, minY, out.width, out.height, 0, 0, out.width, out.height);
  return out;
}

async function typedSignature(name, font) {
  const size = 120;
  const spec = `${size}px "${font}"`;
  await document.fonts.load(spec, name);
  const c = document.createElement('canvas');
  let ctx = c.getContext('2d');
  ctx.font = spec;
  const m = ctx.measureText(name);
  const pad = 30;
  const left = m.actualBoundingBoxLeft || 0, right = m.actualBoundingBoxRight || m.width;
  const asc = m.actualBoundingBoxAscent || size * 0.8, desc = m.actualBoundingBoxDescent || size * 0.3;
  c.width  = Math.ceil(left + right + pad * 2);
  c.height = Math.ceil(asc + desc + pad * 2);
  ctx = c.getContext('2d'); // le redimensionnement réinitialise le contexte
  ctx.font = spec;
  ctx.fillStyle = INK;
  ctx.fillText(name, pad + left, pad + asc);
  return trimCanvas(c, 6) || c;
}

async function buildSignature() {
  let canvas;
  if (mode === 'type') {
    const name = $('#sd-name').value.trim();
    if (!name) { notify('info', 'Signature', 'Saisissez le nom à afficher.'); return null; }
    const font = $('#sd-fonts input:checked')?.value || 'Great Vibes';
    canvas = await typedSignature(name, font);
  } else {
    if (!pad || pad.isEmpty()) { notify('info', 'Signature', 'Dessinez votre signature dans le cadre.'); return null; }
    canvas = trimCanvas($('#sd-pad'));
  }
  return { dataUrl: canvas.toDataURL('image/png'), ratio: canvas.height / canvas.width };
}

function bindCreator() {
  const modalEl = $('#sd-modal');
  const modal = () => bootstrap.Modal.getOrCreateInstance(modalEl);

  $('#sd-name').value = BOOT.signerName || '';
  refreshFontPreviews();
  $('#sd-name').addEventListener('input', refreshFontPreviews);
  document.querySelectorAll('.sd-tab').forEach(t => t.addEventListener('click', () => setMode(t.dataset.mode)));
  $('#sd-pad-clear').addEventListener('click', () => pad?.clear());
  modalEl.addEventListener('shown.bs.modal', () => { if (mode === 'draw') setupPad(); });

  $('#sd-create').addEventListener('click', () => modal().show());
  $('#sd-use').addEventListener('click', async () => {
    const sig = await buildSignature();
    if (!sig) return;
    state.sig = sig;
    modal().hide();
    if (state.place) { clampPlace(); renderSig(); } else placeOnVisiblePage();
    updateUi();
  });
}

/* ------------------------------------------------------------------ */
/* Placement                                                            */
/* ------------------------------------------------------------------ */

let sigEl = null;

// Hauteur de la signature en fraction de la page.
function heightFrac(place) {
  const p = state.pages[place.page - 1];
  return place.w * p.w * state.sig.ratio / p.h;
}

function clampPlace() {
  const pl = state.place, p = state.pages[pl.page - 1];
  pl.w = clamp(pl.w, 0.05, Math.min(1, p.h / (p.w * state.sig.ratio)));
  pl.x = clamp(pl.x, 0, 1 - pl.w);
  pl.y = clamp(pl.y, 0, 1 - heightFrac(pl));
}

// Centre la signature sur la partie visible de la page courante.
function placeOnVisiblePage() {
  const p = state.pages[state.current - 1];
  const r = p.wrap.getBoundingClientRect();
  const v = viewer.getBoundingClientRect();
  const top = Math.max(r.top, v.top), bottom = Math.min(r.bottom, v.bottom);
  const left = Math.max(r.left, v.left), right = Math.min(r.right, v.right);
  const cx = ((left + right) / 2 - r.left) / r.width;
  const cy = ((top + bottom) / 2 - r.top) / r.height;
  const w = state.place?.w ?? 0.3;
  state.place = { page: state.current, w, x: 0, y: 0 };
  state.place.x = cx - w / 2;
  state.place.y = cy - heightFrac(state.place) / 2;
  clampPlace();
  renderSig();
}

function renderSig() {
  if (!sigEl) {
    sigEl = document.createElement('div');
    sigEl.className = 'sd-sig';
    sigEl.innerHTML = '<img alt="Signature" draggable="false">'
      + '<button type="button" class="sd-sig-del" title="Retirer la signature"><i class="fa-solid fa-xmark"></i></button>'
      + '<span class="sd-sig-handle" title="Redimensionner"></span>';
    sigEl.querySelector('.sd-sig-del').addEventListener('click', removeSig);
    sigEl.addEventListener('pointerdown', startDrag);
  }
  sigEl.querySelector('img').src = state.sig.dataUrl;
  const wrap = state.pages[state.place.page - 1].wrap;
  if (sigEl.parentNode !== wrap) wrap.appendChild(sigEl);
  sigEl.style.left  = state.place.x * 100 + '%';
  sigEl.style.top   = state.place.y * 100 + '%';
  sigEl.style.width = state.place.w * 100 + '%';
}

function removeSig() {
  sigEl?.remove();
  state.place = null;
  updateUi();
}

function pageAt(clientY) {
  let best = null, bestDist = Infinity;
  for (const p of state.pages) {
    const r = p.wrap.getBoundingClientRect();
    if (clientY >= r.top && clientY <= r.bottom) return p;
    const d = Math.min(Math.abs(clientY - r.top), Math.abs(clientY - r.bottom));
    if (d < bestDist) { bestDist = d; best = p; }
  }
  return best;
}

function startDrag(e) {
  if (e.button !== 0 || e.target.closest('.sd-sig-del')) return;
  e.preventDefault();
  const resizing = !!e.target.closest('.sd-sig-handle');
  const r = sigEl.getBoundingClientRect();
  const start = { x: e.clientX, offX: e.clientX - r.left, offY: e.clientY - r.top, w: state.place.w };

  const move = (ev) => {
    if (resizing) {
      const pr = state.pages[state.place.page - 1].wrap.getBoundingClientRect();
      state.place.w = start.w + (ev.clientX - start.x) / pr.width;
      const pl = state.place, p = state.pages[pl.page - 1];
      pl.w = Math.min(pl.w, 1 - pl.x, (1 - pl.y) * p.h / (p.w * state.sig.ratio));
    } else {
      const p = pageAt(ev.clientY);
      const pr = p.wrap.getBoundingClientRect();
      state.place.page = +p.wrap.dataset.page;
      state.place.x = (ev.clientX - start.offX - pr.left) / pr.width;
      state.place.y = (ev.clientY - start.offY - pr.top) / pr.height;
    }
    clampPlace();
    renderSig();
  };
  // Écoute sur window : la signature peut changer de page (donc de parent) pendant le glisser.
  const end = () => {
    window.removeEventListener('pointermove', move);
    window.removeEventListener('pointerup', end);
    window.removeEventListener('pointercancel', end);
    updateUi();
  };
  window.addEventListener('pointermove', move);
  window.addEventListener('pointerup', end);
  window.addEventListener('pointercancel', end);
}

/* ------------------------------------------------------------------ */
/* Validation                                                           */
/* ------------------------------------------------------------------ */

function updateUi() {
  const placed = !!(state.sig && state.place);
  $('#sd-submit').disabled = !placed;
  $('#sd-here').classList.toggle('d-none', !placed);
  $('#sd-create span').textContent = state.sig ? 'Modifier ma signature' : 'Créer ma signature';
  $('#sd-hint').textContent = placed
    ? `Signature en page ${state.place.page}. Glissez-la pour la déplacer, tirez le rond bleu pour la redimensionner.`
    : 'Créez votre signature, puis placez-la sur le document.';
}

async function submit() {
  if (!state.sig || !state.place) return;
  const pl = state.place;

  if (window.Swal) {
    const res = await Swal.fire({
      icon: 'question',
      title: 'Apposer la signature ?',
      text: `Votre signature sera ajoutée définitivement en page ${pl.page}.`,
      showCancelButton: true,
      confirmButtonText: 'Signer',
      cancelButtonText: 'Annuler',
    });
    if (!res.isConfirmed) return;
    Swal.fire({ title: 'Signature en cours…', allowOutsideClick: false, allowEscapeKey: false, didOpen: () => Swal.showLoading() });
  }

  const fd = new FormData();
  fd.append('document_id', BOOT.docId);
  fd.append('page_number', pl.page);
  fd.append('signature', state.sig.dataUrl);
  fd.append('pos_x', pl.x.toFixed(5));
  fd.append('pos_y', pl.y.toFixed(5));
  fd.append('pos_w', pl.w.toFixed(5));

  const btn = $('#sd-submit');
  btn.disabled = true;
  try {
    const r = await fetch('save_signature.php', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
    const data = await r.json().catch(() => null);
    if (!data) throw new Error('Réponse invalide du serveur.');
    if (!data.success) throw new Error(data.error || "Impossible d'enregistrer la signature.");
    if (window.Swal) await Swal.fire({ icon: 'success', title: 'Document signé', text: 'Votre signature a été ajoutée au document.' });
    close('sign:done');
  } catch (err) {
    console.error(err);
    notify('error', 'Erreur', err.message || 'Impossible de joindre le serveur.');
    btn.disabled = false;
  }
}

/* ------------------------------------------------------------------ */

// Fermeture : dans la modale de l'accueil on prévient la page parente, sinon retour à la fiche.
function close(type = 'sign:close') {
  if (BOOT.embed && window.parent !== window) {
    window.parent.postMessage({ type }, window.location.origin);
  } else {
    window.location.href = BOOT.closeUrl;
  }
}

bindViewer();
bindCreator();
$('#sd-close').addEventListener('click', () => close());
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && !document.querySelector('.modal.show') && !document.querySelector('.swal2-container')) close();
});
// Safari iOS : empêche le zoom natif de la page, le pincement zoome le PDF
['gesturestart', 'gesturechange'].forEach(ev => document.addEventListener(ev, (e) => e.preventDefault()));
$('#sd-here').addEventListener('click', () => { placeOnVisiblePage(); updateUi(); });
$('#sd-submit').addEventListener('click', submit);
loadPdf();
