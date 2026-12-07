/* =========================================================
 * Widget Transports — favoris « ligne + arrêt + sens »
 * Données : api/transport.php (API PRIM Île-de-France Mobilités)
 * ========================================================= */
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
  const API = 'api/transport.php';
  const REFRESH_MS = 30000;

  const board   = $('#trBoard');
  const updated = $('#trUpdated');
  const btnAdd  = $('#trAdd');
  const btnRef  = $('#trRefresh');
  const btnEdit = $('#trEdit');
  if (!board) return;

  const BOOT = (() => { try { return JSON.parse($('#boot-data')?.textContent || '{}'); } catch { return {}; } })();
  const CSRF = BOOT.csrf || '';

  const MODE_ICON = { metro:'fa-solid fa-train-subway', rer:'fa-solid fa-train', train:'fa-solid fa-train',
                      tram:'fa-solid fa-train-tram', bus:'fa-solid fa-bus', cable:'fa-solid fa-cable-car' };
  const MODE_LABEL = { metro:'Métro', rer:'RER', train:'Train', tram:'Tram', bus:'Bus', cable:'Câble' };

  async function api(params, body) {
    const opt = body
      ? { method:'POST', credentials:'same-origin', headers:{ 'Content-Type':'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(body) }
      : { credentials:'same-origin' };
    const r = await fetch(body ? API : `${API}?${new URLSearchParams(params)}`, opt);
    const j = await r.json().catch(() => null);
    if (!j?.success) throw new Error(j?.message || `Erreur ${r.status}`);
    return j;
  }

  /** Pastille de ligne aux couleurs officielles. */
  function pill(l, big = false) {
    const c = /^[0-9A-F]{6}$/i.test(l.color || '') ? `#${l.color}` : 'var(--ink)';
    const t = /^[0-9A-F]{6}$/i.test(l.text_color || '') ? `#${l.text_color}` : '#fff';
    const mode = l.mode || 'bus';
    return `<span class="tr-line${big ? ' tr-line--big' : ''}" title="${esc(MODE_LABEL[mode] || '')} ${esc(l.code || l.line_code)}">
      <i class="${MODE_ICON[mode] || MODE_ICON.bus}" aria-hidden="true"></i>
      <span class="tr-pill tr-pill--${esc(mode)}" style="--c:${c};--t:${t}">${esc(l.code || l.line_code || '?')}</span>
    </span>`;
  }

  /* ---------------- Tableau des favoris ---------------- */
  let favs = [];
  let editing = false;
  let timer = null;
  let loading = false;

  function depHtml(d, showDest) {
    const soon = d.minutes <= 1;
    const val = d.cancelled ? 'Supprimé' : (d.at_stop ? 'À quai' : (soon ? 'Proche' : d.minutes));
    const unit = (!d.cancelled && !d.at_stop && !soon) ? '<small>min</small>' : '';
    const extra = [d.mission, d.platform ? `voie ${d.platform}` : null].filter(Boolean).map(esc).join(' · ');
    return `<li class="tr-dep${soon ? ' is-soon' : ''}${d.cancelled ? ' is-cancel' : ''}" title="${esc(d.dest)} — ${esc(d.time)}">
      <span class="tr-dep__min">${typeof val === 'number' ? val : esc(val)}${unit}</span>
      <span class="tr-dep__info">
        ${showDest ? `<span class="tr-dep__dest">${esc(d.dest)}</span>` : `<span class="tr-dep__dest">${esc(d.time)}</span>`}
        ${(extra || d.delay) ? `<span class="tr-dep__extra">${extra}${d.delay ? ` <em>+${d.delay} min</em>` : ''}</span>` : ''}
      </span>
    </li>`;
  }

  let render = function () {
    btnEdit.hidden = favs.length === 0;
    if (!favs.length) {
      board.innerHTML = `
        <div class="tr-empty">
          <div class="tr-empty__ico"><i class="fa-solid fa-train-subway"></i></div>
          <p><strong>Aucune ligne favorite</strong><br>Ajoutez un métro, RER, tram ou bus pour voir ses prochains passages ici.</p>
          <button type="button" class="tr-addbtn" data-add><i class="fa-solid fa-plus"></i><span>Ajouter une ligne</span></button>
        </div>`;
      return;
    }
    board.classList.toggle('is-editing', editing);
    board.innerHTML = favs.map((f, i) => {
      const dests = f.destinations || [];
      const showDest = dests.length !== 1;
      const deps = f.departures || [];
      return `
      <article class="tr-fav" data-id="${f.id}" style="--i:${i}">
        <header class="tr-fav__hd">
          ${pill({ ...f, code: f.line_code })}
          <div class="tr-fav__where">
            <strong>${esc(f.stop_name)}</strong>
            <span><i class="fa-solid fa-arrow-right-long"></i> ${dests.length ? dests.map(esc).join(' · ') : 'Toutes directions'}</span>
          </div>
          <div class="tr-fav__edit">
            <button type="button" class="tr-iconbtn" data-move="-1" ${i === 0 ? 'disabled' : ''} aria-label="Monter"><i class="fa-solid fa-arrow-up"></i></button>
            <button type="button" class="tr-iconbtn" data-move="1" ${i === favs.length - 1 ? 'disabled' : ''} aria-label="Descendre"><i class="fa-solid fa-arrow-down"></i></button>
            <button type="button" class="tr-iconbtn tr-iconbtn--danger" data-del aria-label="Supprimer ce favori"><i class="fa-regular fa-trash-can"></i></button>
          </div>
        </header>
        ${deps.length
          ? `<ul class="tr-deps">${deps.slice(0, 2).map(d => depHtml(d, showDest)).join('')}</ul>`
          : `<p class="tr-none"><i class="fa-regular fa-moon"></i> Pas de passage annoncé pour le moment</p>`}
      </article>`;
    }).join('');
  }

  /** Heure de mise à jour dans l'en-tête : seul le texte change, en fondu léger. */
  function setStamp(time, error) {
    if (!updated) return;
    const html = error
      ? `<i class="fa-solid fa-triangle-exclamation"></i>${esc(time || '—')}`
      : `<span class="tr-live"></span>${esc(time)}`;
    updated.classList.toggle('is-err', !!error);
    updated.title = error ? `Mise à jour impossible : ${error}` : 'Horaires en temps réel — dernière mise à jour';
    if (updated.innerHTML === html) return;
    updated.classList.add('is-fading');
    setTimeout(() => { updated.innerHTML = html; updated.classList.remove('is-fading'); }, 150);
  }

  /**
   * manual = clic sur le bouton : on montre l'activité (bouton qui tourne).
   * Sinon (premier chargement, rafraîchissement auto) : aucune animation visible.
   */
  let lastTime = '';
  async function load(manual = false) {
    if (loading) return;
    loading = true;
    if (manual) btnRef?.classList.add('is-spinning');
    const first = !favs.length;
    if (first) board.innerHTML = '<div class="tr-skel"></div><div class="tr-skel"></div>';
    try {
      const j = await api({ action:'board' });
      favs = j.favorites || [];
      board.classList.toggle('is-static', !first); // pas d'animation d'entrée après le 1er affichage
      render();
      lastTime = (j.updated_at || '').slice(0, 5);
      setStamp(lastTime);
    } catch (e) {
      if (first) board.innerHTML = `<p class="tr-none tr-none--err"><i class="fa-solid fa-triangle-exclamation"></i> ${esc(e.message)}</p>`;
      setStamp(lastTime, e.message);
    } finally {
      loading = false;
      if (manual) setTimeout(() => btnRef?.classList.remove('is-spinning'), 300);
    }
  }

  function schedule() {
    clearInterval(timer);
    timer = setInterval(() => { if (document.visibilityState === 'visible' && !editing) load(); }, REFRESH_MS);
  }
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') load(); });

  btnRef?.addEventListener('click', () => load(true));
  btnEdit?.addEventListener('click', () => {
    editing = !editing;
    btnEdit.setAttribute('aria-pressed', String(editing));
    btnEdit.classList.toggle('is-on', editing);
    render();
  });

  board.addEventListener('click', async (e) => {
    if (e.target.closest('[data-add]')) { openAdd(); return; }
    const card = e.target.closest('.tr-fav');
    if (!card) return;
    const id = Number(card.dataset.id);

    const del = e.target.closest('[data-del]');
    if (del) {
      // Double appui pour confirmer, sans boîte de dialogue
      if (!del.classList.contains('is-confirm')) {
        del.classList.add('is-confirm');
        del.innerHTML = '<span>Supprimer ?</span>';
        setTimeout(() => { if (del.isConnected) { del.classList.remove('is-confirm'); del.innerHTML = '<i class="fa-regular fa-trash-can"></i>'; } }, 3000);
        return;
      }
      card.classList.add('is-leaving');
      try {
        await api(null, { action:'fav_delete', id });
        favs = favs.filter(f => f.id !== id);
        if (!favs.length) { editing = false; btnEdit.classList.remove('is-on'); }
        setTimeout(render, 220);
      } catch (err) { card.classList.remove('is-leaving'); alert(err.message); }
      return;
    }

    const mv = e.target.closest('[data-move]');
    if (mv) {
      const i = favs.findIndex(f => f.id === id);
      const j = i + Number(mv.dataset.move);
      if (j < 0 || j >= favs.length) return;
      [favs[i], favs[j]] = [favs[j], favs[i]];
      render();
      api(null, { action:'fav_move', ids: favs.map(f => f.id) }).catch(err => alert(err.message));
    }
  });

  /* ---------------- Ajout : ligne → arrêt → sens ---------------- */
  const modalEl = $('#trAddModal');
  const body = $('#trBody'), foot = $('#trFoot'), back = $('#trBack'), save = $('#trSave');
  const steps = modalEl ? Array.from(modalEl.querySelectorAll('.tr-steps li')) : [];
  let modal = null;
  const st = { step: 1, line: null, stop: null, stops: [], dest: new Set(), mode: 'all', q: '' };

  function setStep(n) {
    st.step = n;
    steps.forEach((li, i) => { li.classList.toggle('is-on', i < n); li.classList.toggle('is-current', i === n - 1); });
    back.hidden = n === 1;
    foot.hidden = n !== 3;
    ({ 1: stepLine, 2: stepStop, 3: stepDir })[n]();
  }

  function openAdd() {
    if (!modalEl || !window.bootstrap) return;
    modal ??= bootstrap.Modal.getOrCreateInstance(modalEl);
    Object.assign(st, { line: null, stop: null, stops: [], dest: new Set(), q: '' });
    setStep(1);
    modal.show();
  }
  btnAdd?.addEventListener('click', openAdd);
  back?.addEventListener('click', () => setStep(st.step - 1));
  modalEl?.addEventListener('shown.bs.modal', () => body.querySelector('input')?.focus());

  /* Étape 1 : ligne */
  let lineSeq = 0, lineTimer = null, lineItems = [];
  function stepLine() {
    body.innerHTML = `
      <div class="tr-field"><i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" id="trLineQ" placeholder="Ex. B, 4, T6, 194, Transilien N…" autocomplete="off" enterkeyhint="search" value="${esc(st.q)}"></div>
      <div class="tr-modes" role="group" aria-label="Type de transport">
        ${['all','metro','rer','tram','train','bus'].map(m => `<button type="button" class="tr-mode${st.mode === m ? ' is-on' : ''}" data-mode="${m}">
          ${m === 'all' ? 'Tous' : `<i class="${MODE_ICON[m]}"></i> ${MODE_LABEL[m]}`}</button>`).join('')}
      </div>
      <div id="trLineRes" class="tr-list"><p class="tr-hint">Tapez le numéro ou le nom d’une ligne.</p></div>`;
    const q = $('#trLineQ');
    q.addEventListener('input', () => { st.q = q.value; clearTimeout(lineTimer); lineTimer = setTimeout(searchLines, 220); });
    body.querySelectorAll('[data-mode]').forEach(b => b.addEventListener('click', () => {
      st.mode = b.dataset.mode;
      body.querySelectorAll('[data-mode]').forEach(x => x.classList.toggle('is-on', x === b));
      renderLines();
      q.focus();
    }));
    if (st.q) searchLines(); else setTimeout(() => q.focus(), 50);
  }
  async function searchLines() {
    const q = st.q.trim();
    const box = $('#trLineRes');
    if (!q) { lineItems = []; box.innerHTML = '<p class="tr-hint">Tapez le numéro ou le nom d’une ligne.</p>'; return; }
    const my = ++lineSeq;
    box.classList.add('is-loading');
    try {
      const j = await api({ action:'lines', q });
      if (my !== lineSeq) return;
      lineItems = j.items || [];
      renderLines();
    } catch (e) { if (my === lineSeq) box.innerHTML = `<p class="tr-hint tr-hint--err">${esc(e.message)}</p>`; }
    finally { if (my === lineSeq) box.classList.remove('is-loading'); }
  }
  function renderLines() {
    const box = $('#trLineRes');
    if (!box || !st.q.trim()) return;
    const list = lineItems.filter(l => st.mode === 'all' || l.mode === st.mode);
    box.innerHTML = list.length ? list.map((l, i) => `
      <button type="button" class="tr-opt" data-i="${lineItems.indexOf(l)}" style="--i:${i}">
        ${pill(l, true)}
        <span class="tr-opt__txt"><strong>${esc(l.name)}</strong><small>${esc(l.mode_label)} · ${esc(l.network)}</small></span>
        <i class="fa-solid fa-chevron-right tr-opt__go"></i>
      </button>`).join('') : '<p class="tr-hint">Aucune ligne trouvée.</p>';
    box.querySelectorAll('[data-i]').forEach(b => b.addEventListener('click', () => {
      st.line = lineItems[Number(b.dataset.i)];
      st.stops = [];
      setStep(2);
    }));
  }

  /* Étape 2 : arrêt */
  function stepStop() {
    body.innerHTML = `
      <div class="tr-chosen">${pill(st.line, true)}<span>${esc(st.line.name)}</span></div>
      <div class="tr-field"><i class="fa-solid fa-location-dot"></i>
        <input type="search" id="trStopQ" placeholder="Filtrer les arrêts…" autocomplete="off"></div>
      <div id="trStopRes" class="tr-list is-loading"><div class="tr-skel"></div><div class="tr-skel"></div><div class="tr-skel"></div></div>`;
    const q = $('#trStopQ');
    q.addEventListener('input', renderStops);
    setTimeout(() => q.focus(), 50);
    if (st.stops.length) { renderStops(); return; }
    api({ action:'stops', line: st.line.id })
      .then(j => { st.stops = j.items || []; renderStops(); })
      .catch(e => { $('#trStopRes').innerHTML = `<p class="tr-hint tr-hint--err">${esc(e.message)}</p>`; })
      .finally(() => $('#trStopRes')?.classList.remove('is-loading'));
  }
  const fold = (s) => String(s || '').normalize('NFD').replace(/\p{Mn}/gu, '').toLowerCase();
  function renderStops() {
    const box = $('#trStopRes');
    const f = fold($('#trStopQ')?.value || '');
    const list = st.stops.filter(s => !f || fold(`${s.name} ${s.city}`).includes(f));
    box.innerHTML = list.length ? list.slice(0, 200).map(s => `
      <button type="button" class="tr-opt tr-opt--stop" data-ref="${esc(s.ref)}">
        <span class="tr-opt__dot"></span>
        <span class="tr-opt__txt"><strong>${esc(s.name)}</strong>${s.city ? `<small>${esc(s.city)}</small>` : ''}</span>
        <i class="fa-solid fa-chevron-right tr-opt__go"></i>
      </button>`).join('') : '<p class="tr-hint">Aucun arrêt ne correspond.</p>';
    box.querySelectorAll('[data-ref]').forEach(b => b.addEventListener('click', () => {
      st.stop = st.stops.find(s => s.ref === b.dataset.ref);
      st.dest = new Set();
      setStep(3);
    }));
  }

  /* Étape 3 : sens */
  let dirData = null;
  function stepDir() {
    body.innerHTML = `
      <div class="tr-chosen">${pill(st.line, true)}<span>${esc(st.line.name)}</span><span class="tr-chosen__sep">·</span><strong>${esc(st.stop.name)}</strong></div>
      <p class="tr-label">Dans quel sens ?</p>
      <div id="trDirs" class="tr-dirs is-loading"><div class="tr-skel"></div><div class="tr-skel"></div></div>
      <p class="tr-label">Aperçu des prochains passages</p>
      <ul id="trPreview" class="tr-deps tr-deps--preview"></ul>`;
    api({ action:'destinations', line: st.line.id, stop: st.stop.ref })
      .then(j => { dirData = j; renderDirs(); })
      .catch(e => { $('#trDirs').innerHTML = `<p class="tr-hint tr-hint--err">${esc(e.message)}</p>`; })
      .finally(() => $('#trDirs')?.classList.remove('is-loading'));
  }
  function renderDirs() {
    const box = $('#trDirs');
    const dests = dirData?.destinations || [];
    if (!dests.length) {
      box.innerHTML = `<p class="tr-hint"><i class="fa-regular fa-moon"></i> Aucun passage en temps réel pour l’instant à cet arrêt.
        Le favori affichera toutes les directions dès que des passages seront annoncés.</p>`;
    } else {
      box.innerHTML = `
        <button type="button" class="tr-dir${st.dest.size === 0 ? ' is-on' : ''}" data-all>
          <i class="fa-solid fa-arrows-left-right"></i><span><strong>Toutes les directions</strong></span>
          <i class="fa-solid fa-check tr-dir__ok"></i></button>
        ${dests.map(d => `
          <button type="button" class="tr-dir${st.dest.has(d.name) ? ' is-on' : ''}" data-dest="${esc(d.name)}">
            <i class="fa-solid fa-arrow-right-long"></i>
            <span><strong>${esc(d.name)}</strong><small>${d.next.map(m => m <= 1 ? 'proche' : `${m} min`).join(' · ')}</small></span>
            <i class="fa-solid fa-check tr-dir__ok"></i></button>`).join('')}
        <p class="tr-hint tr-hint--small">Vous pouvez cocher plusieurs destinations (ex. toutes les branches vers Paris).</p>`;
      box.querySelector('[data-all]').addEventListener('click', () => { st.dest.clear(); renderDirs(); });
      box.querySelectorAll('[data-dest]').forEach(b => b.addEventListener('click', () => {
        const n = b.dataset.dest;
        st.dest.has(n) ? st.dest.delete(n) : st.dest.add(n);
        if (st.dest.size === dests.length) st.dest.clear(); // tout coché = toutes directions
        renderDirs();
      }));
    }
    const deps = (dirData?.departures || []).filter(d => !st.dest.size || st.dest.has(d.dest));
    $('#trPreview').innerHTML = deps.length ? deps.slice(0, 4).map(d => depHtml(d, true)).join('') : '<li class="tr-hint">—</li>';
  }

  save?.addEventListener('click', async () => {
    if (!st.line || !st.stop) return;
    save.disabled = true;
    try {
      await api(null, { action:'fav_add', line: st.line, stop: st.stop, destinations: [...st.dest] });
      modal?.hide();
      await load();
      const last = board.querySelector('.tr-fav:last-child');
      last?.classList.add('is-new');
      last?.scrollIntoView({ behavior:'smooth', block:'nearest' });
    } catch (e) { alert(e.message); }
    finally { save.disabled = false; }
  });

  /**
   * Hauteur du widget ajustée à son contenu (pas de vide sous les favoris,
   * pas de contenu coupé). GridStack : hauteur = h × 36 px (cellHeight).
   */
  function fitHeight() {
    const item = document.getElementById('transportCard')?.closest('.grid-stack-item');
    const grid = item?.gridstackNode?.grid;
    if (!item || !grid) return;
    const card = item.querySelector('.card-ios');
    const hd = card.querySelector('.card-hd'), bd = card.querySelector('.card-bd');
    const cs = getComputedStyle(bd);
    const need = hd.offsetHeight + board.scrollHeight + parseFloat(cs.paddingTop) + parseFloat(cs.paddingBottom) + 2 /* bordures */ + 16 /* marges GridStack */;
    const cell = grid.getCellHeight() || 36;
    const minH = Number(item.getAttribute('gs-min-h')) || 3;
    const h = Math.max(minH, Math.ceil(need / cell));
    if (item.gridstackNode.h !== h) grid.update(item, { h });
  }
  const _render = render;
  render = function () { _render(); requestAnimationFrame(fitHeight); };
  if ('ResizeObserver' in window) {
    let lastW = 0;
    new ResizeObserver(([e]) => {
      const w = Math.round(e.contentRect.width);
      if (w !== lastW) { lastW = w; requestAnimationFrame(fitHeight); } // la largeur change le nombre de colonnes
    }).observe(board);
  }

  load();
  schedule();
})();
