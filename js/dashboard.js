/* =========================================================
 * Dashboard board — GridStack.js
 * La grille est TOUJOURS interactive (pas de "mode édition" à
 * activer) : chaque widget se déplace par son en-tête et se
 * redimensionne via les poignées visibles sur ses bords.
 * Une taille minimale (gs-min-w/gs-min-h dans index.php) empêche
 * de réduire un widget en dessous d'une taille utilisable.
 *
 * Le contenu de chaque widget s'adapte à SA propre taille via les
 * container queries définies dans src/tailwind.css (pas au
 * viewport) — voir `container-type: inline-size` sur
 * .grid-stack-item-content.
 *
 * Persistance : mêmes endpoints que l'ancien système
 * (load_user_widgets.php / save_user_widgets.php), contrat de
 * données inchangé côté PHP : {widget_id, position_x, position_y,
 * width, height}. On mappe juste x/y/w/h <-> position_x/position_y/
 * width/height côté client.
 *
 * Catégorie (pour le filtre de la bibliothèque de widgets) : lue
 * depuis l'attribut data-cat de chaque .grid-stack-item dans
 * index.php — pas de liste à maintenir ici quand on ajoute un
 * widget (ex: electricity).
 * ========================================================= */
(() => {
  const $  = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  const boardEl = document.getElementById('widgetBoard');
  if (!boardEl || !window.GridStack) return;

  let grid = null;
  let saveTimer = null;
  let pool = null; // conteneur (hors grille) pour les widgets retirés par l'utilisateur

  function buildDefs() {
    return $$('.grid-stack-item[gs-id]', boardEl).map((item) => {
      const id = item.getAttribute('gs-id');
      const titleEl = item.querySelector('.card-hd h3');
      const iconEl = titleEl?.querySelector('i');
      return {
        id,
        label: titleEl ? titleEl.textContent.trim() : id,
        icon: iconEl ? iconEl.className : 'fa-regular fa-square',
        cat: item.dataset.cat || 'infos',
        w: Number(item.getAttribute('gs-w')) || 4,
        h: Number(item.getAttribute('gs-h')) || 6,
      };
    });
  }

  function ensureChrome(item) {
    const head = item.querySelector('.card-hd');
    if (!head) return;

    if (!head.querySelector('.widget-grip')) {
      const grip = document.createElement('i');
      grip.className = 'fa-solid fa-grip-vertical widget-grip';
      grip.setAttribute('aria-hidden', 'true');
      head.insertBefore(grip, head.firstChild);
    }

    if (!head.querySelector('.widget-remove')) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'widget-remove';
      btn.title = 'Retirer ce widget du tableau de bord';
      btn.innerHTML = '<i class="fa-solid fa-xmark"></i>';
      head.appendChild(btn);
    }
  }

  async function loadLayout(defs) {
    let rows = [];
    try {
      const r = await fetch('load_user_widgets.php', { credentials: 'same-origin' });
      if (r.ok) rows = await r.json();
    } catch { /* silencieux : on garde la disposition par défaut du HTML */ }

    // Ancien format (drag'n'drop maison) : height toujours 1. On ne le réutilise
    // pas tel quel (il ne correspond à rien dans une grille GridStack), on part
    // des positions par défaut et l'utilisateur pourra réorganiser librement.
    const looksModern = Array.isArray(rows) && rows.some((row) => Number(row.height) > 1);
    if (!looksModern) return;

    const byId = {};
    rows.forEach((row) => { if (row.widget_id) byId[row.widget_id] = row; });

    const toHide = [];
    defs.forEach((def) => {
      const el = boardEl.querySelector(`.grid-stack-item[gs-id="${def.id}"]`);
      if (!el) return;
      const saved = byId[def.id];
      if (!saved) { toHide.push(el); return; }
      grid.update(el, {
        x: Number(saved.position_x) || 0,
        y: Number(saved.position_y) || 0,
        w: Number(saved.width) || def.w,
        h: Number(saved.height) || def.h,
      });
    });
    toHide.forEach((el) => hideWidget(el));
  }

  function scheduleSave() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(saveLayout, 500);
  }

  async function saveLayout() {
    const items = grid.save(false);
    const payload = (Array.isArray(items) ? items : [])
      .filter((it) => it.id)
      .map((it) => ({
        widget_id: it.id,
        position_x: it.x,
        position_y: it.y,
        width: it.w,
        height: it.h,
      }));
    try {
      await fetch('save_user_widgets.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
        credentials: 'same-origin',
      });
    } catch { /* silencieux */ }
  }

  function hideWidget(el) {
    grid.removeWidget(el, false, false);
    pool.appendChild(el);
  }

  function showWidget(el, def) {
    boardEl.appendChild(el);
    grid.makeWidget(el);
    if (def) grid.update(el, { w: def.w, h: def.h });
    ensureChrome(el);
  }

  function initToolbar() {
    boardEl.addEventListener('click', (e) => {
      const btn = e.target.closest('.widget-remove');
      if (!btn) return;
      const item = btn.closest('.grid-stack-item');
      if (item) { hideWidget(item); scheduleSave(); }
    });

    $$('.grid-stack-item[gs-id]', boardEl).forEach(ensureChrome);
  }

  function initWidgetStore(defs) {
    const modalEl  = $('#widgetStoreModal');
    const gridBox  = $('#widgetStoreGrid');
    const search   = $('#widgetStoreSearch');
    const applyBtn = $('#widgetStoreApply');
    const addBtn   = $('#widgetAddToggle');
    if (!modalEl || !gridBox || !addBtn) return;

    const cats = $$('.ws-cat', modalEl);

    addBtn.addEventListener('click', openStore);

    function openStore() {
      const activeIds = new Set(
        $$('.grid-stack-item[gs-id]', boardEl).map((el) => el.getAttribute('gs-id'))
      );

      gridBox.innerHTML = defs.map((d) => {
        const active = activeIds.has(d.id);
        return `
          <div class="ws-card ${active ? 'is-active' : ''}" data-id="${d.id}" data-cat="${d.cat}">
            <div class="ws-card-icon-inner"><i class="${d.icon}"></i></div>
            <div class="ws-card-body">
              <p class="ws-card-title">${d.label}</p>
            </div>
            <span class="ws-card-cta ${active ? 'is-active' : ''}">${active ? 'Activé' : 'Ajouter'}</span>
          </div>`;
      }).join('');

      function applyFilters() {
        const activeCat = cats.find((b) => b.classList.contains('is-active'));
        const filter = activeCat ? activeCat.dataset.filter : 'all';
        const q = (search?.value || '').toLowerCase().trim();
        $$('.ws-card', gridBox).forEach((card) => {
          const matchesCat = filter === 'all' || card.dataset.cat === filter;
          const text = card.querySelector('.ws-card-title').textContent.toLowerCase();
          card.style.display = (matchesCat && (!q || text.includes(q))) ? '' : 'none';
        });
      }

      $$('.ws-card', gridBox).forEach((card) => {
        card.addEventListener('click', () => {
          card.classList.toggle('is-active');
          const cta = card.querySelector('.ws-card-cta');
          const on = card.classList.contains('is-active');
          cta.classList.toggle('is-active', on);
          cta.textContent = on ? 'Activé' : 'Ajouter';
        });
      });

      cats.forEach((btn) => {
        btn.onclick = () => {
          cats.forEach((b) => b.classList.remove('is-active'));
          btn.classList.add('is-active');
          applyFilters();
        };
      });
      cats.forEach((b) => b.classList.remove('is-active'));
      cats[0]?.classList.add('is-active');
      if (search) { search.value = ''; search.oninput = applyFilters; }
      applyFilters();

      const instance = window.bootstrap?.Modal?.getOrCreateInstance(modalEl);
      instance?.show();

      applyBtn.onclick = () => {
        const selected = new Set($$('.ws-card.is-active', gridBox).map((c) => c.dataset.id));
        applySelection(selected, defs);
        instance?.hide();
      };
    }
  }

  function applySelection(selectedIds, defs) {
    const present = new Set(
      $$('.grid-stack-item[gs-id]', boardEl).map((el) => el.getAttribute('gs-id'))
    );

    present.forEach((id) => {
      if (selectedIds.has(id)) return;
      const el = boardEl.querySelector(`.grid-stack-item[gs-id="${id}"]`);
      if (el) hideWidget(el);
    });

    selectedIds.forEach((id) => {
      if (present.has(id)) return;
      const el = pool.querySelector(`.grid-stack-item[gs-id="${id}"]`)
        || document.querySelector(`.grid-stack-item[gs-id="${id}"]`);
      if (!el) return;
      showWidget(el, defs.find((d) => d.id === id));
    });

    scheduleSave();
  }

  function init() {
    pool = document.createElement('div');
    pool.id = 'widgetPool';
    pool.hidden = true;
    document.body.appendChild(pool);

    grid = GridStack.init({
      column: 12,
      cellHeight: 36,
      margin: 8,
      // float:false : les widgets remontent d'eux-mêmes, jamais de « blanc » entre eux
      float: false,
      handle: '.card-hd',
      animate: true,
      alwaysShowResizeHandle: true,
      resizable: { handles: 'e, se, s' },
    }, boardEl);

    const defs = buildDefs();

    grid.on('change', scheduleSave);

    initToolbar();
    initWidgetStore(defs);
    initTouchLock();
    loadLayout(defs).then(() => grid.compact());
  }

  /**
   * Écrans tactiles : faire défiler la page au doigt ne doit pas déplacer les
   * widgets. La grille est figée par défaut ; le bouton « Réorganiser » la
   * déverrouille le temps de ranger.
   */
  function initTouchLock() {
    const touch = window.matchMedia('(pointer: coarse)').matches;
    if (!touch) return;
    const actions = $('.board-toolbar-actions');
    const hint = $('.board-toolbar p');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'widgetArrange';
    btn.className = 'board-btn board-btn--ghost';
    btn.setAttribute('aria-pressed', 'false');
    actions?.insertBefore(btn, actions.firstChild);

    let editing = false;
    const apply = () => {
      grid.enableMove(editing);
      grid.enableResize(editing);
      boardEl.classList.toggle('is-locked', !editing);
      btn.setAttribute('aria-pressed', String(editing));
      btn.innerHTML = editing
        ? '<i class="fa-solid fa-check"></i><span>Terminer</span>'
        : '<i class="fa-solid fa-up-down-left-right"></i><span>Réorganiser</span>';
      if (hint) hint.textContent = editing
        ? 'Glissez un en-tête pour déplacer un widget, tirez son bord pour le redimensionner.'
        : 'Touchez « Réorganiser » pour déplacer ou redimensionner les widgets.';
    };
    btn.addEventListener('click', () => { editing = !editing; apply(); });
    apply();
  }

  document.addEventListener('DOMContentLoaded', init);
})();
