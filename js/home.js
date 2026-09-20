/* =========================================================
 * Copro — JS App (clean)
 * - Thème (light/dark/auto)
 * - FullCalendar
 * - Documents + DataTable
 * - Charts (water/bills)
 * - Transport RER / Tram (mockable)
 * - Poubelles demain
 * - Annonces
 * - Modal Évènement (dropzone)
 * - Calculette iOS (slide historique dynamique, localStorage par user)
 * ========================================================= */

(() => {
  /* -----------------------------
   * Helpers
   * ----------------------------- */
  const $  = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  const BOOT = (() => {
    try { return JSON.parse($('#boot-data')?.textContent || '{}'); }
    catch { return {}; }
  })();

  const has = (path, obj = window) => path.split('.').every(p => (obj = obj?.[p]) !== undefined);

  const escapeHtml = (str) =>
    (str == null ? '' : String(str)).replace(/[&<>"]+/g, s => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;' }[s]));

  const getCss = (varName) =>
    getComputedStyle(document.documentElement).getPropertyValue(varName).trim();

  const on = (el, evt, fn, opts) => el?.addEventListener(evt, fn, opts);

  /* -----------------------------
   * Thème (light/dark/auto)
   * ----------------------------- */
  const Theme = (() => {
    const rootSwitch = $('#themeSwitch');
    const key = 'theme';
    const saved = localStorage.getItem(key) || 'auto';

    function apply(mode) {
      if (mode === 'auto') document.body.removeAttribute('data-theme');
      else document.body.setAttribute('data-theme', mode);
    }

    function init() {
      apply(saved);
      if (!rootSwitch) return;
      rootSwitch.querySelectorAll('button').forEach(btn => {
        if (btn.dataset.theme === saved) btn.classList.add('active');
        on(btn, 'click', () => {
          rootSwitch.querySelectorAll('button').forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
          const mode = btn.dataset.theme;
          apply(mode);
          localStorage.setItem(key, mode);
        });
      });
    }

    return { init, apply };
  })();

  /* -----------------------------
   * Toast (SweetAlert2)
   * ----------------------------- */
  function toast(icon, title, ms = 1700) {
    if (!window.Swal) return alert(title);
    return Swal.fire({
      toast: true, position: 'top-end', icon, title,
      showConfirmButton: false, timer: ms, timerProgressBar: true
    });
  }

  /* -----------------------------
   * FullCalendar (compact)
   * ----------------------------- */
  const Calendar = (() => {
    function init() {
      if (!has('FullCalendar')) return;
      const el = $('#calendar');
      if (!el) return;
      const cal = new FullCalendar.Calendar(el, {
        initialView: 'dayGridMonth',
        height: 'auto',
        nowIndicator: true,
        headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek' },
        locale: 'fr',
        events: [] // à alimenter si besoin
      });
      cal.render();
      window._calendar = cal;
    }
    return { init };
  })();

  /* -----------------------------
   * Documents + DataTable
   * ----------------------------- */
  const Documents = (() => {
    function init() {
      const tbody = $('#documentsTable tbody');
      if (!tbody) return;

      on(tbody, 'click', (e) => {
        const btn = e.target.closest('.js-open');
        if (!btn) return;
        openDoc(btn.getAttribute('data-path'));
      });

      if (window.jQuery?.fn?.DataTable) {
        window.jQuery('#documentsTable').DataTable({
          paging: false, searching: false, info: false, ordering: true, autoWidth: false,
          columnDefs: [{ targets: 'col-doc-name', width: '40%' }],
          language: { url: 'https://cdn.datatables.net/plug-ins/1.13.8/i18n/fr-FR.json' }
        });
      }
    }

    function openDoc(path) {
      if (!path) return;
      const iframe = $('#iframeDocumentViewer');
      iframe.src = path;
      new bootstrap.Modal($('#modalDocumentViewer')).show();
    }

    return { init };
  })();

  /* -----------------------------
   * Charts (Chart.js)
   * ----------------------------- */
  const Charts = (() => {
    const chartBgPlugin = {
      id: 'chartAreaBg',
      beforeDraw(chart) {
        const { ctx, chartArea } = chart;
        if (!chartArea) return;
        ctx.save();
        ctx.fillStyle = getCss('--panel-2') || '#f4f7fb';
        ctx.fillRect(chartArea.left, chartArea.top, chartArea.right - chartArea.left, chartArea.bottom - chartArea.top);
        ctx.restore();
      }
    };

    function water() {
      const el = $('#waterChart');
      if (!el || !window.Chart) return;

      fetch('water_series.php')
        .then(r => r.ok ? r.json() : Promise.reject(r))
        .then(json => {
          const readings = json.readings || [];
          if (!readings.length) return;

          readings.sort((a, b) => new Date(a.date) - new Date(b.date));

          const end   = new Date();
          const start = new Date(end.getFullYear(), end.getMonth() - 11, 1);

          const labels = [];
          const values = [];
          let curIdx = 0;

          for (let d = new Date(start); d <= end; d.setMonth(d.getMonth() + 1)) {
            const monthEnd = new Date(d.getFullYear(), d.getMonth() + 1, 0);
            labels.push(monthEnd.toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' }));

            while (curIdx < readings.length - 1 && new Date(readings[curIdx + 1].date) <= monthEnd) {
              curIdx++;
            }
            const r1 = readings[curIdx];
            const r2 = readings[curIdx + 1];

            let val = r1.value;
            if (r2) {
              const t1 = new Date(r1.date).getTime();
              const t2 = new Date(r2.date).getTime();
              const tm = monthEnd.getTime();
              if (tm > t1 && tm < t2) {
                val = r1.value + (r2.value - r1.value) * ((tm - t1) / (t2 - t1));
              } else if (tm >= t2) {
                val = r2.value;
              }
            }
            values.push(Math.round(val * 100) / 100);
          }

          new Chart(el.getContext('2d'), {
            type: 'line',
            data: {
              labels,
              datasets: [{
                label: 'Index total (m³)',
                data: values,
                tension: .35,
                fill: true,
                borderWidth: 2,
                pointRadius: 3,
                borderColor: getCss('--brand') || '#10b4b4',
                backgroundColor: (getCss('--brand') || '#10b4b4') + '22'
              }]
            },
            options: {
              responsive: true, maintainAspectRatio: false,
              scales: {
                x: { grid: { color: getCss('--stroke') || '#e5e7eb' } },
                y: { grid: { color: getCss('--stroke') || '#e5e7eb' } }
              },
              plugins: { legend: { position: 'bottom' } }
            },
            plugins: [chartBgPlugin]
          });
        })
        .catch(() => { /* silencieux */ });
    }

    function bills() {
      const el = $('#billChart');
      if (!el || !window.Chart) return;

      fetch('bills_series.php')
        .then(r => r.ok ? r.json() : Promise.reject())
        .then(json => {
          const labels = json.labels || [];
          const data   = json.values || [];
          new Chart(el.getContext('2d'), {
            type: 'bar',
            data: { labels, datasets: [{ label: '€', data, backgroundColor: getCss('--brand') || '#10b4b4' }] },
            options: {
              responsive: true, maintainAspectRatio: false,
              scales: {
                x: { grid: { color: getCss('--stroke') || '#e5e7eb' } },
                y: { grid: { color: getCss('--stroke') || '#e5e7eb' } }
              },
              plugins: { legend: { display: false } }
            },
            plugins: [chartBgPlugin]
          });
        })
        .catch(() => {
          const labels = ['Sept','Oct','Nov','Déc','Janv','Fév'];
          const data = labels.map(() => Math.round(200 + Math.random() * 300));
          new Chart(el.getContext('2d'), {
            type: 'bar',
            data: { labels, datasets: [{ label: '€', data, backgroundColor: getCss('--brand') || '#10b4b4' }] },
            options: { responsive: true, maintainAspectRatio: false },
            plugins: [chartBgPlugin]
          });
        });
    }

    return { water, bills };
  })();

  /* -----------------------------
   * Transport (RER / Tram)
   * ----------------------------- */
  const Transport = (() => {
    function parseIDFM(_json) {
      // TODO: adapter au vrai payload si besoin
      return [];
    }

    async function load(kind) {
      const conf = BOOT.transport?.[kind];
      if (!conf) return render(kind, []);
      try {
        const headers = {};
        if (BOOT.transport?.apiKey && BOOT.transport.apiKey !== 'REPLACE_WITH_YOUR_API_KEY') {
          headers['apikey'] = BOOT.transport.apiKey;
        }
        const r = await fetch(conf.endpoint, { headers });
        if (!r.ok) throw new Error('HTTP ' + r.status);
        const data = await r.json();
        const items = parseIDFM(data).slice(0, 6);
        render(kind, items);
      } catch (err) {
        console.warn('Transport fallback', err);
        const mock = kind === 'rer'
          ? [{ line:'A', dest:'La Défense', time:'3 min' }, { line:'A', dest:'Cergy', time:'8 min' }, { line:'A', dest:'Poissy', time:'14 min' }]
          : [{ line:'T2', dest:'Porte de Versailles', time:'4 min' }, { line:'T2', dest:'La Défense', time:'11 min' }];
        render(kind, mock);
      }
    }

    function render(kind, items) {
      const root = kind === 'rer' ? $('#rer-list') : $('#tram-list');
      if (!root) return;
      root.innerHTML = '';
      items.forEach(it => {
        const div = document.createElement('div');
        div.className = 'rail-item';
        div.innerHTML = `
          <span class="badge text-bg-light">${escapeHtml(it.line || '?')}</span>
          <span class="dest">${escapeHtml(it.dest || '-')}</span>
          <span class="time">${escapeHtml(it.time || '-')}</span>`;
        root.appendChild(div);
      });
    }

    return { load };
  })();

  /* -----------------------------
   * Poubelles (demain)
   * ----------------------------- */
  const Trash = (() => {
    function load() {
      const rules = { 1:['Ordures ménagères'], 2:['Tri'], 3:['Verre'], 4:['Ordures ménagères'], 5:['Tri'] };
      const now = new Date();
      const tomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
      const d = tomorrow.getDay(); // 0=Dim
      const types = rules[d] || [];
      const root = $('#trash-cards');
      if (!root) return;
      root.innerHTML = '';
      if (!types.length) {
        const none = document.createElement('div');
        none.className = 'text-muted';
        none.textContent = 'Rien à sortir demain.';
        root.appendChild(none);
        return;
      }
      types.forEach(t => {
        const card = document.createElement('div');
        card.className = 'trash-card';
        card.innerHTML = `<i class="fa-regular fa-trash-can"></i> ${escapeHtml(t)} <span class="badge text-bg-primary">Demain</span>`;
        root.appendChild(card);
      });
    }
    return { load };
  })();

  /* -----------------------------
   * Annonces
   * ----------------------------- */
  const Announcement = (() => {
    function render() {
      const box = $('#announcement');
      if (!box) return;
      const m = BOOT.unreadMessage;
      box.innerHTML = m
        ? `<div class="alert alert-info" role="alert"><strong>${escapeHtml(m.title || 'Information')}</strong><br>${escapeHtml(m.message || '')}</div>`
        : '<span class="text-muted">Aucune annonce pour le moment.</span>';
    }
    return { render };
  })();

  /* -----------------------------
   * Board widgets (drag + taille)
   * ----------------------------- */
  const WidgetBoard = (() => {
    const defs = [
      {
        id: 'calendar',
        selector: '#calendar',
        order: 1,
        width: 2,
        label: 'Calendrier',
        icon: 'fa-regular fa-calendar',
        desc: 'Vue mensuelle des événements de la copropriété.'
      },
      {
        id: 'water',
        selector: '#waterCard',
        order: 2,
        width: 2,
        label: 'Consommation d’eau',
        icon: 'fa-solid fa-faucet-drip',
        desc: 'Suivi graphique de vos compteurs d’eau.'
      },
      {
        id: 'latestDocs',
        selector: '#documentsTable',
        order: 3,
        width: 2,
        label: 'Derniers documents',
        icon: 'fa-regular fa-file-lines',
        desc: 'Accès rapide aux derniers documents déposés.'
      },
      {
        id: 'signatures',
        selector: '#signatureCard',
        order: 4,
        width: 1,
        label: 'Signatures électroniques',
        icon: 'fa-solid fa-pen-to-square',
        desc: 'Documents en attente de signature.'
      },
      {
        id: 'contacts',
        selector: '#contactsGrid',
        order: 5,
        width: 1,
        label: 'Contacts utiles',
        icon: 'fa-solid fa-address-book',
        desc: 'Syndic, gardien, prestataires, urgences…'
      },
      {
        id: 'bank',
        selector: '#bankCard',
        order: 6,
        width: 1,
        label: 'Compte bancaire',
        icon: 'fa-regular fa-building-columns',
        desc: 'Solde calculé, seuils d’alerte et dernières opérations.'
      },
      {
        id: 'rer',
        selector: '#rer-list',
        order: 7,
        width: 1,
        label: 'RER à proximité',
        icon: 'fa-solid fa-train-subway',
        desc: 'Prochains départs du RER.'
      },
      {
        id: 'tram',
        selector: '#tram-list',
        order: 8,
        width: 1,
        label: 'Tram',
        icon: 'fa-solid fa-train-tram',
        desc: 'Prochains départs du tramway.'
      },
      {
        id: 'weather',
        selector: '#weatherCard',
        order: 9,
        width: 1,
        label: 'Météo',
        icon: 'fa-regular fa-sun',
        desc: 'Conditions actuelles et prévisions locales.'
      },
      {
        id: 'rss',
        selector: '.rss-card',
        order: 10,
        width: 1,
        label: 'Actualités de la ville',
        icon: 'fa-regular fa-rss',
        desc: 'Dernières actualités de Fontenay-aux-Roses.'
      },
      {
        id: 'trash',
        selector: '#trash-cards',
        order: 11,
        width: 1,
        label: 'Poubelles',
        icon: 'fa-regular fa-trash-can',
        desc: 'Rappel des poubelles à sortir.'
      },
      {
        id: 'announce',
        selector: '#announcement',
        order: 12,
        width: 1,
        label: 'Annonces',
        icon: 'fa-regular fa-bullhorn',
        desc: 'Messages importants du syndic ou du conseil syndical.'
      },
      {
        id: 'calc',
        selector: '#calcWidget',
        order: 13,
        width: 1,
        label: 'Calculette',
        icon: 'fa-solid fa-calculator',
        desc: 'Calculette iOS avec historique.'
      }
    ];

    let board = null;
    let pool = null;
    let dragId = null;
    let isEditing = false;
    let picker = null;

    function init() {
      const main = document.querySelector('main.section.container-xl');
      if (!main) return;

      board = document.createElement('div');
      board.id = 'widgetBoard';
      board.className = 'widget-board';

      pool = document.createElement('div');
      pool.id = 'widgetPool';
      pool.style.display = 'none';
      document.body.appendChild(pool);

      const cards = [];
      defs.forEach((def, idx) => {
        const inner = document.querySelector(def.selector);
        if (!inner) return;
        const card = inner.closest('.card-ios');
        if (!card) return;
        card.dataset.widgetId = def.id;
        card.dataset.defaultOrder = String(def.order || (idx + 1));
        card.dataset.defaultWidth = String(def.width || 1);
        cards.push(card);
      });

      if (!cards.length) return;

      main.appendChild(board);
      cards.forEach(card => {
        card.dataset.size = card.dataset.defaultWidth >= 2 ? 'wide' : 'normal';
        board.appendChild(card);
      });

      // Supprime les anciennes grilles vides
      main.querySelectorAll('.grid-2').forEach(el => el.remove());

      // Petit bouton flottant (store widgets)
      const fab = document.createElement('button');
      fab.type = 'button';
      fab.id = 'widgetFab';
      fab.className = 'widget-fab';
      fab.innerHTML = '<i class="fa-regular fa-plus"></i>';
      document.body.appendChild(fab);
      fab.addEventListener('click', () => {
        if (!isEditing) setEditing(true);
        (WidgetBoard.openWidgetStore || openWidgetStore)();
      });

      board.addEventListener('dragstart', onDragStart);
      board.addEventListener('dragover', onDragOver);
      board.addEventListener('drop', onDrop);
      board.addEventListener('dragend', onDragEnd);
      board.addEventListener('dblclick', onDblClick);
      board.addEventListener('click', onChromeClick);

      board.addEventListener('mousedown', onLongPressStart);
      board.addEventListener('touchstart', onLongPressStart, { passive: true });
      board.addEventListener('mouseup', onLongPressEnd);
      board.addEventListener('mouseleave', onLongPressEnd);
      board.addEventListener('touchend', onLongPressEnd);

      loadLayout();
    }

    function setEditing(on) {
      isEditing = !!on;
      if (!board) return;
      board.classList.toggle('edit-mode', isEditing);
      document.body.classList.toggle('widgets-edit', isEditing);

      const cards = board.querySelectorAll('.card-ios[data-widget-id]');
      cards.forEach(card => {
        card.setAttribute('draggable', isEditing ? 'true' : 'false');
      });

      if (!isEditing) {
        hidePicker();
      }
    }

    async function loadLayout() {
      try {
        const r = await fetch('load_user_widgets.php', { credentials: 'same-origin' });
        if (!r.ok) throw 0;
        const arr = await r.json();
        const map = {};
        (arr || []).forEach(row => {
          if (!row.widget_id) return;
          map[row.widget_id] = {
            order: Number(row.position_y) || 0,
            width: Number(row.width) || 1
          };
        });
        applyLayout(map);
      } catch {
        applyLayout({});
      }
    }

    function applyLayout(map) {
      const cards = Array.from(board.querySelectorAll('.card-ios[data-widget-id]'));
      const hasCustom = map && Object.keys(map).length > 0;

      const models = cards
        .map((card, idx) => {
          const id = card.dataset.widgetId;
          const defOrder = Number(card.dataset.defaultOrder) || (idx + 1);
          const defWidth = Number(card.dataset.defaultWidth) || 1;
          const saved = map[id] || {};
          const order = saved.order || defOrder;
          const width = saved.width || defWidth;
          return { card, id, order, width };
        })
        .filter(m => !hasCustom || map[m.id]);

      models.sort((a, b) => a.order - b.order);

      const activeIds = new Set(models.map(m => m.id));
      cards.forEach(card => {
        const id = card.dataset.widgetId;
        if (hasCustom && !activeIds.has(id) && pool && pool !== card.parentNode) {
          pool.appendChild(card);
        }
      });

      models.forEach(m => {
        m.card.dataset.size = m.width >= 2 ? 'wide' : 'normal';
        ensureChrome(m.card);
        board.appendChild(m.card);
      });

      // Par défaut on sort du mode édition
      setEditing(false);
    }

    function currentLayout() {
      const out = [];
      const cards = Array.from(board.querySelectorAll('.card-ios[data-widget-id]'));
      cards.forEach((card, idx) => {
        const id = card.dataset.widgetId;
        if (!id) return;
        const size = card.dataset.size || 'normal';
        const width = size === 'wide' ? 2 : 1;
        out.push({
          widget_id: id,
          position_x: 0,
          position_y: idx + 1,
          width,
          height: 1
        });
      });
      return out;
    }

    async function saveLayout() {
      const payload = currentLayout();
      try {
        await fetch('save_user_widgets.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
          credentials: 'same-origin'
        });
      } catch {
        // silencieux
      }
    }

    function ensureChrome(card) {
      if (card.querySelector('.widget-chrome')) return;
      const chrome = document.createElement('div');
      chrome.className = 'widget-chrome';
      chrome.innerHTML = `
        <button type="button" class="widget-btn widget-resize" title="Changer la taille">
          <i class="fa-regular fa-up-right-and-down-left-from-center"></i>
        </button>
        <button type="button" class="widget-btn widget-close" title="Supprimer le widget">
          <i class="fa-regular fa-xmark"></i>
        </button>`;
      card.appendChild(chrome);
    }

    function onDragStart(e) {
      if (!isEditing) return;
      const card = e.target.closest('.card-ios[data-widget-id]');
      if (!card || !board.contains(card)) return;
      dragId = card.dataset.widgetId;
      card.classList.add('is-dragging');
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', dragId);
      }
    }

    function getDragAfterElement(y) {
      const cards = [...board.querySelectorAll('.card-ios[data-widget-id]:not(.is-dragging)')];
      let closest = null;
      let closestOffset = Number.NEGATIVE_INFINITY;

      cards.forEach(card => {
        const box = card.getBoundingClientRect();
        const offset = y - box.top - box.height / 2;
        if (offset < 0 && offset > closestOffset) {
          closestOffset = offset;
          closest = card;
        }
      });
      return closest;
    }

    function onDragOver(e) {
      if (!isEditing || !dragId) return;
      e.preventDefault();
      const after = getDragAfterElement(e.clientY);
      const dragged = board.querySelector(`.card-ios[data-widget-id="${dragId}"]`);
      if (!dragged) return;
      if (!after) board.appendChild(dragged);
      else board.insertBefore(dragged, after);
    }

    function onDrop(e) {
      if (!isEditing || !dragId) return;
      e.preventDefault();
      const card = board.querySelector(`.card-ios[data-widget-id="${dragId}"]`);
      card?.classList.remove('is-dragging');
      dragId = null;
      saveLayout();
    }

    function onDragEnd(e) {
      const card = e.target.closest('.card-ios[data-widget-id]');
      card?.classList.remove('is-dragging');
      dragId = null;
    }

    function onDblClick(e) {
      const card = e.target.closest('.card-ios[data-widget-id]');
      if (!card || !board?.contains(card)) return;
      if (!isEditing) {
        setEditing(true);
        if (typeof toast === 'function') {
          toast('info', 'Mode édition activé', 1600);
        }
        return;
      }
      const next = card.dataset.size === 'wide' ? 'normal' : 'wide';
      card.dataset.size = next;
      saveLayout();
    }

    function onChromeClick(e) {
      if (!isEditing) return;
      const resizeBtn = e.target.closest('.widget-resize');
      const closeBtn  = e.target.closest('.widget-close');
      const card = e.target.closest('.card-ios[data-widget-id]');
      if (!card || !board.contains(card)) return;

      if (resizeBtn) {
        const next = card.dataset.size === 'wide' ? 'normal' : 'wide';
        card.dataset.size = next;
        saveLayout();
      } else if (closeBtn) {
        removeWidget(card.dataset.widgetId);
      }
    }

    function removeWidget(id) {
      if (!id || !pool) return;
      const card = board.querySelector(`.card-ios[data-widget-id="${id}"]`);
      if (!card) return;
      if (window.anime) {
        anime({
          targets: card,
          opacity: [1, 0],
          translateY: [0, 16],
          scale: [1, 0.94],
          duration: 220,
          easing: 'easeInQuad',
          complete: () => {
            pool.appendChild(card);
            saveLayout();
          }
        });
      } else {
        pool.appendChild(card);
        saveLayout();
      }
    }

    function applyWidgetSelection(activeSet) {
      const cards = Array.from(document.querySelectorAll('.card-ios[data-widget-id]'));

      cards.forEach(card => {
        const id = card.dataset.widgetId;
        if (!id) return;
        const isActive = activeSet.has(id);
        const inBoard = card.parentNode === board;

        if (isActive && !inBoard) {
          if (window.anime) {
            card.style.opacity = '0';
            board.appendChild(card);
            anime({
              targets: card,
              opacity: [0, 1],
              translateY: [12, 0],
              scale: [0.96, 1],
              duration: 220,
              easing: 'easeOutQuad'
            });
          } else {
            board.appendChild(card);
          }
        } else if (!isActive && inBoard && pool) {
          if (window.anime) {
            anime({
              targets: card,
              opacity: [1, 0],
              translateY: [0, 16],
              scale: [1, 0.94],
              duration: 220,
              easing: 'easeInQuad',
              complete: () => {
                pool.appendChild(card);
              }
            });
          } else {
            pool.appendChild(card);
          }
        }
      });

      saveLayout();
    }

    async function openWidgetStore() {
      if (!window.Swal) return;

      const activeIds = new Set(
        Array.from(board.querySelectorAll('.card-ios[data-widget-id]'))
          .map(c => c.dataset.widgetId)
      );

      const html = defs.map(d => {
        const active = activeIds.has(d.id);
        const icon = d.icon || 'fa-regular fa-square';
        const label = d.label || d.id;
        const desc = d.desc || '';
        return `
          <label class="ws-item ${active ? 'is-active' : ''}" data-id="${d.id}">
            <div class="ws-ico"><i class="${icon}"></i></div>
            <div class="ws-body">
              <div class="ws-title">${label}</div>
              <div class="ws-desc">${desc}</div>
            </div>
            <div class="ws-toggle">
              <input type="checkbox" ${active ? 'checked' : ''}>
            </div>
          </label>`;
      }).join('');

      const res = await Swal.fire({
        title: 'Bibliothèque de widgets',
        html: `<div class="ws-grid">${html}</div>`,
        confirmButtonText: 'Appliquer',
        showCancelButton: true,
        width: '900px',
        customClass: { popup: 'ws-popup' },
        didOpen: () => {
          const box = Swal.getHtmlContainer();
          box.addEventListener('click', (e) => {
            const item = e.target.closest('.ws-item');
            if (!item) return;
            const cb = item.querySelector('input[type="checkbox"]');
            cb.checked = !cb.checked;
            item.classList.toggle('is-active', cb.checked);
          });
        },
        preConfirm: () => {
          const box = Swal.getHtmlContainer();
          return Array.from(box.querySelectorAll('.ws-item'))
            .filter(it => it.querySelector('input')?.checked)
            .map(it => it.dataset.id);
        }
      });

      if (!res.isConfirmed || !Array.isArray(res.value)) return;
      applyWidgetSelection(new Set(res.value));
    }

    function togglePicker() {
      if (!isEditing) setEditing(true);
      if (!picker) {
        picker = document.createElement('div');
        picker.id = 'widgetPicker';
        picker.className = 'widget-picker shadow';
        board.parentNode.insertBefore(picker, board);
        picker.addEventListener('click', onPickerClick);
      }
      if (picker.classList.contains('show')) {
        hidePicker();
        return;
      }

      const activeIds = new Set(
        Array.from(board.querySelectorAll('.card-ios[data-widget-id]')).map(c => c.dataset.widgetId)
      );
      const available = defs.filter(d => !activeIds.has(d.id));
      if (!available.length) {
        picker.innerHTML = '<div class="widget-picker-empty text-muted small px-3 py-2">Tous les widgets sont déjà affichés.</div>';
      } else {
        picker.innerHTML = available.map(d => `
          <button type="button" class="widget-picker-item" data-widget-id="${d.id}">
            <span class="wp-name">${d.id}</span>
          </button>`).join('');
      }
      picker.classList.add('show');
    }

    function hidePicker() {
      picker?.classList.remove('show');
    }

    function onPickerClick(e) {
      const btn = e.target.closest('.widget-picker-item');
      if (!btn) return;
      const id = btn.dataset.widgetId;
      if (!id || !pool) return;
      const card = pool.querySelector(`.card-ios[data-widget-id="${id}"]`);
      if (!card) return;
      ensureChrome(card);
      if (window.anime) {
        card.style.opacity = '0';
        board.appendChild(card);
        anime({
          targets: card,
          opacity: [0, 1],
          translateY: [12, 0],
          scale: [0.96, 1],
          duration: 220,
          easing: 'easeOutQuad'
        });
      } else {
        board.appendChild(card);
      }
      hidePicker();
      saveLayout();
    }

    // Long press pour entrer en mode édition (comme iOS)
    let lpTimer = null;
    function onLongPressStart(e) {
      if (isEditing) return;
      const card = e.target.closest('.card-ios[data-widget-id]');
      if (!card || !board.contains(card)) return;
      lpTimer = setTimeout(() => {
        setEditing(true);
        if (window.anime) {
          anime({
            targets: card,
            scale: [1, 1.02, 1],
            duration: 180,
            easing: 'easeOutQuad'
          });
        }
        if (typeof toast === 'function') {
          toast('info', 'Mode édition activé', 1600);
        }
      }, 400);
    }
    function onLongPressEnd() {
      if (lpTimer) {
        clearTimeout(lpTimer);
        lpTimer = null;
      }
    }

    return { init, defs, currentLayout, setEditing, openWidgetStore };
  })();
  window.WidgetBoard = WidgetBoard;

  /* -----------------------------
   * Modal Évènement + dropzone
   * ----------------------------- */
  const EventModal = (() => {
    function init() {
      // Flatpickr
      $$('.flatpickr').forEach(el => {
        if (window.flatpickr) window.flatpickr(el, { enableTime: true, dateFormat: 'Y-m-d H:i', time_24hr: true, locale: 'fr' });
      });

      // Dropzone
      const dz = $('#dropZone');
      const inp = $('#files');
      const list = $('#fileList');

      if (dz && inp) {
        on(dz, 'click', () => inp.click());
        on(dz, 'dragover', e => { e.preventDefault(); dz.classList.add('drag'); });
        on(dz, 'dragleave', () => dz.classList.remove('drag'));
        on(dz, 'drop', e => {
          e.preventDefault(); dz.classList.remove('drag');
          inp.files = e.dataTransfer.files; renderFiles();
        });
        on(inp, 'change', renderFiles);
      }

      function renderFiles() {
        if (!list) return;
        list.innerHTML = '';
        Array.from(inp.files || []).forEach(f => {
          const li = document.createElement('li');
          li.className = 'list-group-item d-flex justify-content-between align-items-center';
          li.innerHTML = `<span>${escapeHtml(f.name)}</span><span class="text-muted">${(f.size / 1024).toFixed(1)} Ko</span>`;
          list.appendChild(li);
        });
      }

      // Save
      const saveBtn = $('#saveEventButton');
      const form = $('#eventForm');
      if (saveBtn && form) {
        on(saveBtn, 'click', () => {
          if (!form.reportValidity()) return;
          saveBtn.querySelector('.save-text')?.classList.add('d-none');
          saveBtn.querySelector('.save-spin')?.classList.remove('d-none');
          const fd = new FormData(form);
          fetch('add_event.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(j => {
              if (j?.success) { toast('success', 'Événement créé'); bootstrap.Modal.getInstance($('#eventModal')).hide(); }
              else toast('error', 'Impossible de créer l’événement');
            })
            .catch(() => toast('error', 'Erreur réseau'))
            .finally(() => {
              saveBtn.querySelector('.save-text')?.classList.remove('d-none');
              saveBtn.querySelector('.save-spin')?.classList.add('d-none');
            });
        });
      }
    }
    return { init };
  })();

  /* -----------------------------
   * Calculette iOS (module)
   * ----------------------------- */
  /* ====== Calculette iOS – slide historique dynamique & storage robuste ====== */
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const on = (el, evt, fn, opts) => el?.addEventListener(evt, fn, opts);

  // Helpers FR
  const fmt = (v) => {
    const n = Number(String(v).replace(',', '.'));
    if (!isFinite(n)) return '0';
    const str = (Math.round(n * 1e12) / 1e12).toString();
    const [i, d] = str.split('.');
    const intl = Number(i).toLocaleString('fr-FR');
    return d ? `${intl},${d}` : intl;
  };
  const toNum = (s) => Number(String(s).replace(/\s/g, '').replace(',', '.'));

  const root    = $('#calcWidget');
  if (!root) return;

  // ⚠️ On sécurise l’ID user (fallback sur BOOT.user.id si jamais data-user est vide)
  let userId = Number(root.dataset.user);
  if (!userId || Number.isNaN(userId)) {
    try { const BOOT = JSON.parse($('#boot-data')?.textContent || '{}'); userId = Number(BOOT?.user?.id) || 0; }
    catch { userId = 0; }
  }

  const elMain   = $('#calcMain');
  const elSub    = $('#calcSub');
  const pad      = root.querySelector('.calc-pad');
  const hist     = $('#calcHistory');
  const histList = $('#calcHistList');

  const btnToggleHist = $('#calcToggleHistory');
  const btnCloseHist  = $('#calcCloseHistory');
  const btnClearHist  = $('#calcClearHistory');

  const LS_KEY = `calc_hist_user_${userId}`;

  // État calculatrice
  let current = '0';
  let previous = null;
  let operator = null;
  let justEvaluated = false;

  // Cache mémoire pour l’historique (sert de fallback si localStorage est indisponible)
  let histCache = [];

  function log(exp, result){
      const ts = new Date().toLocaleString('fr-FR');
      saveHistory({ exp, result, ts });
      if (root.classList.contains('with-history')) renderHistory();
    }


  // --- Storage robuste
  function storageGet() {
    try {
      const raw = localStorage.getItem(LS_KEY);
      if (!raw) return [];
      const arr = JSON.parse(raw);
      if (!Array.isArray(arr)) return [];
      return arr;
    } catch {
      // localStorage interdit/bride → on bascule sur cache mémoire
      return histCache;
    }
  }
  function storageSet(arr) {
    try {
      localStorage.setItem(LS_KEY, JSON.stringify(arr.slice(0, 100)));
    } catch {
      histCache = arr.slice(0, 100);
    }
  }

  // --- Historique
  function loadHistory() {
    return storageGet();
  }
  function saveHistory(entry) {
    const arr = storageGet();
    arr.unshift(entry);
    storageSet(arr);
  }

  function renderHistory() {
    const arr = loadHistory();
    histList.innerHTML = '';
    if (!arr.length) {
      histList.innerHTML = `<li class="hist-item"><span class="text-muted">Aucune opération</span></li>`;
      return;
    }
    for (let i = 0; i < arr.length; i++) {
      const it = arr[i];
      const li = document.createElement('li');
      li.className = 'hist-item';
      li.innerHTML = `
        <div class="d-flex flex-column">
          <span class="hist-exp">${it.exp}</span>
          <small class="text-muted">${it.ts}</small>
        </div>
        <div class="d-flex align-items-center gap-2">
          <strong class="hist-res">${fmt(it.result)}</strong>
          <button class="hist-del" title="Supprimer" data-i="${i}">
            <i class="fa-regular fa-trash-can"></i>
          </button>
        </div>`;
      histList.appendChild(li);
    }
  }

  // --- Display
  function setMain(val, animate = true) {
    elMain.textContent = fmt(val);
    if (animate && window.anime) {
      anime({ targets: elMain, scale: [1, 1.06, 1], duration: 140, easing: 'easeOutQuad' });
    }
  }
  function setSub(text) { elSub.textContent = text || ' '; }

  // --- Slide historique (largeur dynamique)
  function setHistWidthVar() {
    const w = Math.round(hist.getBoundingClientRect().width);
    root.style.setProperty('--hist-w', w + 'px');
  }
  function openHistory() {
    renderHistory();
    setHistWidthVar();
    root.classList.add('with-history');
    hist.setAttribute('aria-hidden', 'false');
    if (window.anime) anime({ targets: hist, opacity: [0, 1], duration: 180, easing: 'easeOutQuad' });
  }
  function closeHistory() {
    root.classList.remove('with-history');
    hist.setAttribute('aria-hidden', 'true');
    if (window.anime) anime({ targets: hist, opacity: [1, 0], duration: 140, easing: 'easeOutQuad' });
  }
  function toggleHistory() {
    if (root.classList.contains('with-history')) closeHistory();
    else openHistory();
  }
  const ro = ('ResizeObserver' in window) ? new ResizeObserver(() => {
    if (root.classList.contains('with-history')) setHistWidthVar();
  }) : null;
  ro?.observe(hist);
  window.addEventListener('resize', () => { if (root.classList.contains('with-history')) setHistWidthVar(); });

  // --- Ripple
  function ripple(btn, e) {
    const r = btn.getBoundingClientRect();
    const span = document.createElement('span');
    span.className = 'ripple';
    span.style.setProperty('--x', (e.clientX - r.left) + 'px');
    span.style.setProperty('--y', (e.clientY - r.top) + 'px');
    btn.appendChild(span);
    if (window.anime) {
      anime({ targets: span, scale: [0, 2.2], opacity: [0.75, 0], duration: 420, easing: 'easeOutQuad',
        complete: () => span.remove() });
    } else {
      setTimeout(() => span.remove(), 420);
    }
  }

  // --- Moteur de calcul
  function applyOp(a, b, op) {
    const x = toNum(a), y = toNum(b);
    switch (op) {
      case '+': return x + y;
      case '−': return x - y;
      case '×': return x * y;
      case '÷': return y === 0 ? NaN : x / y;
      default:  return y;
    }
  }

  function pressDigit(d) {
    if (justEvaluated) { current = '0'; justEvaluated = false; }
    if (d === ',') {
      if (!current.includes(',')) current += ',';
      return setMain(current);
    }
    current = (current === '0') ? d : current + d;
    setMain(current);
  }

    function pressUtil(key){
    if (key === 'AC'){
      // on log l’état avant remise à zéro
      const snapshotExp = (previous != null || operator)
        ? `${previous != null ? fmt(previous) : ''} ${operator || ''} ${previous != null ? fmt(current) : fmt(current)}`.trim()
        : `Valeur: ${fmt(current)}`;
      log(`AC — remise à zéro (${snapshotExp})`, toNum(current));

      current = '0'; previous = null; operator = null; justEvaluated = false;
      setMain(current); setSub('');
      return;
    }
    if (key === '±'){
      if (current.startsWith('-')) current = current.slice(1);
      else if (current !== '0') current = '-' + current;
      // (optionnel) log de la négation :
      // log(`± ${fmt(current.startsWith('-')? current.slice(1): '-'+current)}`, toNum(current));
      return setMain(current);
    }
    if (key === '%'){
      const before = current;
      const val = toNum(current) / 100;
      current = String(val).replace('.',',');
      setMain(current);
      // on log la conversion en pourcentage
      log(`${fmt(before)} %`, val);
      return;
    }
  }


    function pressOp(op){
    if (operator && previous != null){
      const res = applyOp(previous, current, operator);
      // on log l'opération terminée avant de passer au nouvel opérateur
      log(`${fmt(previous)} ${operator} ${fmt(current)} =`, res);

      previous = String(res).replace('.',',');
      current  = '0';
      setMain(previous);
      setSub(`${fmt(previous)} ${op}`);
    } else {
      previous = current;
      current  = '0';
      setSub(`${fmt(previous)} ${op}`);
    }
    operator = op;
    justEvaluated = false;
  }


  function pressEq() {
    if (!operator || previous == null) return; // rien à faire → pas d’historique
    const res = applyOp(previous, current, operator);
    const displayRes = isNaN(res) ? 'Erreur' : String(res).replace('.', ',');

    const exp = `${fmt(previous)} ${operator} ${fmt(current)} =`;
    const ts  = new Date().toLocaleString('fr-FR');

    // ✅ On sauve TOUJOURS, même si NaN (utile pour voir l’opération)
    saveHistory({ exp, result: isNaN(res) ? 'NaN' : res, ts });

    // Si l’historique est ouvert, on rafraîchit tout de suite
    if (root.classList.contains('with-history')) renderHistory();

    setSub(exp);
    setMain(displayRes);
    current = displayRes; previous = null; operator = null; justEvaluated = true;
  }
  

  // --- Interactions
  on(pad, 'click', (e) => {
    const btn = e.target.closest('.calc-key');
    if (!btn) return;
    ripple(btn, e);
    const key = btn.dataset.key;
    if (/^[0-9]$/.test(key) || key === ',') return pressDigit(key);
    if (['AC','±','%'].includes(key))       return pressUtil(key);
    if (['+','−','×','÷'].includes(key))   return pressOp(key);
    if (key === '=')                        return pressEq();
  });

  on(window, 'keydown', (e) => {
    const tag = (e.target?.tagName || '').toLowerCase();
    const typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target?.isContentEditable;
    if (typing) return;
    const map = { '/':'÷','*':'×','-':'−','+':'+','Enter':'=','=':'=','%':'%','Backspace':'AC',',':',','.':',' };
    const k = /^[0-9]$/.test(e.key) ? e.key : (map[e.key] || null);
    if (!k) return;
    e.preventDefault();
    if (/^[0-9]$/.test(k) || k === ',') pressDigit(k);
    else if (['+','−','×','÷'].includes(k)) pressOp(k);
    else if (k === '%') pressUtil('%');
    else if (k === 'AC') pressUtil('AC');
    else if (k === '=') pressEq();
  });

  on(btnToggleHist, 'click', () => {
    // ouverture = on rend visible l’historique actuel
    if (!root.classList.contains('with-history')) renderHistory();
    toggleHistory();
  });
  on(btnCloseHist, 'click', closeHistory);
  on(btnClearHist, 'click', () => {
    storageSet([]);  // vide durablement (localStorage ou cache)
    renderHistory();
    if (window.Swal) Swal.fire({toast:true,position:'top-right',icon:'success',title:'Historique vidé',showConfirmButton:false,timer:1400});
  });
  on(histList, 'click', (e) => {
    const del = e.target.closest('.hist-del');
    if (!del) return;
    const idx = Number(del.dataset.i);
    const arr = storageGet();
    arr.splice(idx, 1);
    storageSet(arr);
    renderHistory();
  });

  // Première peinture
  setMain(current, false);
  setSub('');
  // Historique fermé par défaut
  root.classList.remove('with-history');
  hist.setAttribute('aria-hidden', 'true');

  // Entrée animée
  if (window.anime) {
    anime({
      targets: '#calcWidget .calc-key',
      scale: [{ value: .92, duration: 0 }, { value: 1, duration: 180 }],
      delay: anime.stagger(20, { from: 'center' }),
      easing: 'easeOutQuad'
    });
  }
})();

/* -----------------------------
 * Messages (répondre / marquer lu)
 * ----------------------------- */


  const Signatures = (() => {
    const data = Array.isArray(BOOT.pendingDocuments) ? BOOT.pendingDocuments : [];
    let card, list, emptyMsg, badge, modal, frame;

    function render(){
      if (badge) badge.textContent = String(data.length);
      const has = data.length > 0;
      if (list){
        if (has){
          list.innerHTML = data.map(doc => {
            const id = Number(doc.document_id) || 0;
            const name = escapeHtml(doc.original_file_name || 'Document');
            const apartments = doc.apartments ? `<div class="text-muted small">${escapeHtml(doc.apartments)}</div>` : '';
            return `<li class="list-group-item d-flex justify-content-between align-items-start gap-3">
              <div class="flex-grow-1">
                <div class="fw-semibold">${name}</div>
                ${apartments}
              </div>
              <div class="btn-group btn-group-sm">
                <a class="btn btn-outline-secondary" href="document.php?id=${id}" title="Ouvrir">
                  <i class="fa-regular fa-eye"></i>
                </a>
                <button class="btn btn-primary js-open-signature" data-document="${id}">
                  Signer
                </button>
              </div>
            </li>`;
          }).join('');
          list.classList.remove('d-none');
        } else {
          list.innerHTML = '';
          list.classList.add('d-none');
        }
      }
      emptyMsg?.classList.toggle('d-none', has);
      card?.classList.toggle('is-empty', !has);
    }

    function openSignature(docId){
      const url = `sign_document.php?document_id=${encodeURIComponent(docId)}`;

      if (!modal || !frame) {
        window.location.assign(url);
        return true;
      }

      // basic placeholder while iframe charge
      frame.src = 'about:blank';
      frame.dataset.loading = 'true';

      const instance = window.bootstrap?.Modal?.getOrCreateInstance(modal);
      instance?.show();

      // charge la page dans l’iframe
      frame.src = url;

      // fallback si l'iframe ne charge pas (bloqueur, erreur, etc.)
      const fallback = setTimeout(() => {
        if (frame.dataset.loading === 'true') {
          window.open(url, '_blank', 'noopener');
        }
      }, 1200);

      frame.addEventListener('load', () => {
        frame.dataset.loading = 'false';
        clearTimeout(fallback);
      }, { once: true });

      return true;
    }

    function bind(){
      const handler = (e)=>{
        const btn = e.target.closest('.js-open-signature');
        if (!btn) return;
        const docId = btn.dataset.document;
        if (!docId) return;
        const handled = openSignature(docId);
        if (handled) {
          e.preventDefault();
          e.stopPropagation();
        }
      };
      document.body.addEventListener('click', handler, { passive: false });
      modal?.addEventListener('hidden.bs.modal', ()=>{ if (frame) frame.src = ''; });
    }

    function init(){
      card = document.getElementById('signatureCard');
      if (!card) return;
      list = document.getElementById('signatureList');
      emptyMsg = document.getElementById('signatureEmpty');
      badge = document.getElementById('signatureCount');
      modal = document.getElementById('signatureModal');
      frame = document.getElementById('signatureFrame');
      render();
      bind();
    }

    return { init };
  })();

const Messages = (() => {
  let list, replyModalEl, replyForm, replyMsgId, replyText, replyCtx;

  function init(){
    // (re)query DOM ici, maintenant que le DOM est prêt
    list         = document.querySelector('.mm-list');
    replyModalEl = document.getElementById('replyModal');
    replyForm    = document.getElementById('replyForm');
    replyMsgId   = document.getElementById('replyMsgId');
    replyText    = document.getElementById('replyText');
    replyCtx     = document.getElementById('replyContext');

    if (!list) return; // rien à faire si pas de liste

    // Délégation clics sur la liste
    list.addEventListener('click', (e) => {
      const btnReply = e.target.closest('.js-reply');
      const btnSeen  = e.target.closest('.js-mark-seen');
      if (btnReply) onReply(btnReply);
      if (btnSeen)  onSeen(btnSeen);
    });

    // Soumission du formulaire de réponse
    if (replyForm) {
      replyForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id  = replyMsgId.value;
        const txt = replyText.value.trim();
        if (!id || !txt) return;

        try {
          const r = await fetch('./api/messages_reply.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ original_message_id: Number(id), reply: txt })
          });
          const j = await r.json().catch(()=>({success:false}));
          if (j?.success) {
            // fermer la modale (avec ou sans bootstrap)
            if (window.bootstrap?.Modal) bootstrap.Modal.getInstance(replyModalEl)?.hide();
            else replyModalEl.classList.remove('show'); // mini fallback
            if (window.Swal) Swal.fire({toast:true,position:'top-end',icon:'success',title:'Réponse envoyée',showConfirmButton:false,timer:1600});
            replyForm.reset();
          } else {
            if (window.Swal) Swal.fire({icon:'error',title:'Échec',text:'Impossible d’envoyer la réponse.'});
          }
        } catch {
          if (window.Swal) Swal.fire({icon:'error',title:'Erreur réseau'});
        }
      });
    }
  }

  function onReply(btn){
    if (!replyModalEl) return;
    const msgId = btn.dataset.msgid;
    const toId  = btn.dataset.to;
    const title = btn.dataset.title || '';
    replyMsgId.value = msgId;
    replyText.value  = '';
    replyCtx.textContent = `À: #${toId} — Sujet: ${title}`;

    if (window.bootstrap?.Modal) new bootstrap.Modal(replyModalEl).show();
    else {
      // Fallback très simple si Bootstrap JS pas là
      replyModalEl.style.display = 'block';
      replyModalEl.classList.add('show');
    }
  }

  async function onSeen(btn){
    const msgId = btn.dataset.msgid;
    const item  = btn.closest('.mm-item');
    try {
      const r = await fetch('./mark_message_as_seen.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: `id=${encodeURIComponent(msgId)}`
      });
      const j = await r.json().catch(()=>({success:false}));
      if (j?.success) {
        item?.remove();
        const badge = document.querySelector('.mm-badge');
        if (badge) badge.textContent = Math.max(0, (parseInt(badge.textContent,10)||1) - 1);
        if (window.Swal) Swal.fire({toast:true,position:'top-end',icon:'success',title:'Marqué comme lu',showConfirmButton:false,timer:1200});
      } else {
        if (window.Swal) Swal.fire({icon:'error',title:'Échec',text:'Impossible de marquer comme lu.'});
      }
    } catch {
      if (window.Swal) Swal.fire({icon:'error',title:'Erreur réseau'});
    }
  }

  return { init };
})();


  /* -----------------------------
   * Boot sequence
   * ----------------------------- */
document.addEventListener('DOMContentLoaded', () => {
  Theme.init();
  WidgetBoard.init();
  Calendar.init();
  Documents.init();
  Charts.water();
  Charts.bills();
  Transport.load('rer');
  Transport.load('tram');
  Trash.load();
  Announcement.render();
  EventModal.init();
  Messages.init();
  Signatures.init();
});

})();

(function(){
  const $ = (s,r=document)=>r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;' }[c]));

  let ALL = [];
  let cats = [];
  let activeCat = 'Tous';

  function phoneLink(p){ return p ? `tel:${p.replace(/\s+/g,'')}` : ''; }
  function waLink(p){
    if (!p) return '';
    const digits = p.replace(/[^\d]/g,'');
    return `https://wa.me/${digits.startsWith('00')?digits.slice(2):(digits.startsWith('0')?'33'+digits.slice(1):digits)}`;
  }

  function renderCats(){
    const wrap = $('#contactsCats');
    if (!wrap) return;
    const uniq = ['Tous', ...cats.sort((a,b)=>a.localeCompare(b,'fr'))];
    wrap.innerHTML = uniq.map(c=>`
      <button class="btn btn-sm ${c===activeCat?'btn-primary':'btn-outline-secondary'} me-1 mb-1 js-cat">${esc(c)}</button>
    `).join('');
  }

  function renderGrid(){
    const q = ($('#contactsSearch')?.value || '').toLowerCase().trim();
    const grid = $('#contactsGrid'); if (!grid) return;

    const data = ALL.filter(x=>{
      const okCat = (activeCat==='Tous' || x.category===activeCat);
      if (!okCat) return false;
      if (!q) return true;
      const hay = [x.name,x.company,x.category,x.phone,x.email,x.address].join(' ').toLowerCase();
      return hay.includes(q);
    });

    if (!data.length){
      grid.innerHTML = '<div class="text-muted small">Aucun contact pour ces critères.</div>';
      return;
    }

    grid.innerHTML = data.map(c=>{
      const initial = (c.name||'?').trim().charAt(0).toUpperCase();
      const call = phoneLink(c.phone);
      const wap  = waLink(c.phone);
      const vcard= `./contacts_vcard.php?id=${c.id}`; // <— URL sûre

      return `
      <article class="contact-card">
        <div class="cc-head">
          <div class="cc-photo">
            ${c.photo_url ? `<img alt="" src="${esc(c.photo_url)}">`
                           : `<span class="cc-initial">${esc(initial)}</span>`}
          </div>
          <div class="cc-meta">
            <div class="cc-name">${esc(c.name)}</div>
            <div class="cc-sub text-muted">${esc(c.company || c.address || '')}</div>
          </div>
          <span class="badge bg-light text-dark ms-auto">${esc(c.category || '—')}</span>
        </div>
        <div class="cc-body">
          ${c.phone ? `<div class="cc-row"><i class="fa-solid fa-phone me-2"></i><a href="${esc(call)}">${esc(c.phone)}</a></div>`:''}
          ${c.email ? `<div class="cc-row"><i class="fa-regular fa-envelope me-2"></i><a href="mailto:${esc(c.email)}">${esc(c.email)}</a></div>`:''}
          ${c.website ? `<div class="cc-row"><i class="fa-regular fa-globe me-2"></i><a href="${esc(c.website)}" target="_blank" rel="noopener">${esc(c.website)}</a></div>`:''}
          ${c.address ? `<div class="cc-row"><i class="fa-regular fa-map me-2"></i><span>${esc(c.address)}</span></div>`:''}
          ${c.notes ? `<div class="cc-notes small text-muted mt-1">${esc(c.notes)}</div>`:''}
        </div>
        <div class="cc-actions">
          ${c.phone ? `<a class="btn btn-sm btn-primary" href="${esc(call)}"><i class="fa-solid fa-phone me-1"></i>Appeler</a>`:''}
          ${c.phone ? `<a class="btn btn-sm btn-success" href="${esc(wap)}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp me-1"></i>WhatsApp</a>`:''}
          ${c.email ? `<a class="btn btn-sm btn-outline-secondary" href="mailto:${esc(c.email)}"><i class="fa-regular fa-envelope me-1"></i>Mail</a>`:''}
          <a class="btn btn-sm btn-outline-dark" href="${esc(vcard)}" download><i class="fa-regular fa-address-card me-1"></i>Ajouter</a>
        </div>
      </article>`;
    }).join('');
  }

  async function loadContacts(){
    const grid = $('#contactsGrid');
    if (grid) grid.innerHTML = '<div class="text-muted small">Chargement…</div>';
    try{
      const r = await fetch('./api/contacts_list.php'); // <— URL relative sûre
      if (!r.ok) {
        const txt = await r.text().catch(()=>String(r.status));
        throw new Error(`HTTP ${r.status} – ${txt}`);
      }
      const j = await r.json();
      if (!j || !j.success) throw new Error('Payload invalide');
      ALL = j.items || [];
      cats = j.categories || [];
      renderCats();
      renderGrid();
    }catch(e){
      console.error('contacts_list error:', e);
      if (grid) grid.innerHTML = '<div class="text-danger small">Erreur de chargement des contacts.</div>';
    }
  }

  // interactions
  document.addEventListener('input', (e)=>{
    if (e.target.id === 'contactsSearch') renderGrid();
  });
  document.addEventListener('click', (e)=>{
    const b = e.target.closest('.js-cat');
    if (!b) return;
    activeCat = b.textContent.trim();
    renderCats();
    renderGrid();
  });

  // init robuste (le script est "defer", mais on couvre tout)
  function boot(){
    if (document.querySelector('#contactsGrid')) loadContacts();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();

/* ===================== WEATHER (Open-Meteo) ===================== */
(() => {
  const card = document.getElementById('weatherCard');
  if (!card) return;

  const cityEl = card.querySelector('.wc-city');
  const timeEl = card.querySelector('.wc-time');
  const tEl    = card.querySelector('.wc-t');
  const descEl = card.querySelector('.wc-desc');
  const minEl  = card.querySelector('.wc-min');
  const maxEl  = card.querySelector('.wc-max');
  const windEl = card.querySelector('.wc-wind');
  const popEl  = card.querySelector('.wc-pop');
  const srEl   = card.querySelector('.wc-sunrise');
  const ssEl   = card.querySelector('.wc-sunset');
  const iconEl = card.querySelector('.wc-icon');
  const unitBtn= card.querySelector('.wc-unit');
  const geoBtn = card.querySelector('.wc-geo');
  const refBtn = card.querySelector('.wc-reload');
  const daysRoot = document.getElementById('weatherDays');

  const LAT0 = parseFloat(card.dataset.lat);
  const LON0 = parseFloat(card.dataset.lon);
  const LS   = 'weather_loc';
  const Unit = {
    get() { return localStorage.getItem('weather_unit') || 'C'; },
    set(u){ localStorage.setItem('weather_unit', u); unitBtn.textContent = `°${u}`; }
  };
  Unit.set(Unit.get());

  function kmh(ms){ return Math.round(ms * 3.6); }
  function c2f(c){ return Math.round((c * 9/5) + 32); }
  function fmtTemp(v){ return (Unit.get()==='C') ? Math.round(v) : c2f(v); }
  function prettyTime(iso){
    try { return new Date(iso).toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}); }
    catch { return '--:--'; }
  }
  function dayShort(iso){
    const d = new Date(iso);
    return d.toLocaleDateString('fr-FR',{weekday:'short'}).replace('.','');
  }

  // Open-Meteo WMO codes → label + theme + icon class
  const WMO = (code,isDay) => {
    // mapping simplifié (tu peux l’étendre)
    if ([0].includes(code)) return {label:'Ensoleillé', theme:'is-clear', icon:isDay?'wi-sun':'wi-cloud'};
    if ([1,2].includes(code)) return {label:'Partiellement nuageux', theme:'is-cloud', icon:'wi-cloud-sun'};
    if ([3].includes(code))   return {label:'Couvert', theme:'is-cloud', icon:'wi-cloud'};
    if ([51,53,55,61,63,65,80,81,82].includes(code)) return {label:'Pluie', theme:'is-rain', icon:'wi-rain'};
    if ([71,73,75,85,86].includes(code)) return {label:'Neige', theme:'is-snow', icon:'wi-snow'};
    if ([95,96,99].includes(code)) return {label:'Orage', theme:'is-storm', icon:'wi-storm'};
    if ([45,48].includes(code)) return {label:'Brouillard', theme:'is-fog', icon:'wi-fog'};
    return {label:'—', theme:'is-cloud', icon:'wi-cloud'};
  };

  async function reverseGeocode(lat, lon){
    // Nominatim gratuit (limite douce). On silencia si ça rate.
    try{
      const u = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lon}`;
      const r = await fetch(u, { headers:{ 'Accept-Language':'fr' } });
      const j = await r.json();
      return j?.address?.city || j?.address?.town || j?.address?.village || j?.display_name?.split(',')[0] || 'Local';
    } catch { return 'Local'; }
  }

  function makeURL(lat, lon){
    const p = new URLSearchParams({
      latitude: lat, longitude: lon, timezone: 'Europe/Paris',
      current_weather: 'true',
      daily: [
        'temperature_2m_max','temperature_2m_min',
        'sunrise','sunset','precipitation_probability_max','windspeed_10m_max','weathercode'
      ].join(','),
      forecast_days: '7'
    });
    return `https://api.open-meteo.com/v1/forecast?${p.toString()}`;
  }

  let spark = null;
  function drawSpark(labels, hi, lo){
    const ctx = document.getElementById('weatherSpark').getContext('2d');
    spark?.destroy();
    spark = new Chart(ctx,{
      type:'line',
      data:{
        labels,
        datasets:[
          { label:'Max', data:hi, tension:.35, fill:false, borderWidth:2, pointRadius:2 },
          { label:'Min', data:lo, tension:.35, fill:false, borderWidth:2, pointRadius:2 }
        ]
      },
      options:{
        responsive:true, maintainAspectRatio:false,
        plugins:{ legend:{ display:false } },
        scales:{
          x:{ grid:{ display:false }, ticks:{ display:false } },
          y:{ grid:{ color:'rgba(255,255,255,.2)' }, ticks:{ display:true, color:'#fff' } }
        }
      }
    });
  }

  function themeSwap(theme){
    card.classList.remove('is-clear','is-cloud','is-rain','is-storm','is-snow','is-fog');
    card.classList.add(theme);
  }

  async function render(lat, lon){
    try{
      card.classList.add('loading');
      const url = makeURL(lat, lon);
      const r = await fetch(url);
      const j = await r.json();

      const cw   = j.current_weather || {};
      const d    = j.daily || {};
      const lab  = (d.time || []).map(dayShort);
      const hi   = (d.temperature_2m_max || []).map(fmtTemp);
      const lo   = (d.temperature_2m_min || []).map(fmtTemp);

      // Ville
      cityEl.textContent = await reverseGeocode(lat, lon);
      timeEl.textContent = new Date(cw.time || Date.now()).toLocaleString('fr-FR', { weekday:'short', hour:'2-digit', minute:'2-digit' });

      // Now
      const m = WMO(cw.weathercode, cw.is_day ?? 1);
      themeSwap(m.theme);
      iconEl.className = 'wc-icon ' + m.icon;
      descEl.textContent = m.label;
      tEl.textContent = fmtTemp(cw.temperature);
      minEl.textContent = lo[0] ?? '--';
      maxEl.textContent = hi[0] ?? '--';
      windEl.textContent = (d.windspeed_10m_max?.[0] != null) ? Math.round(d.windspeed_10m_max[0]) : (cw.windspeed ? Math.round(cw.windspeed) : '--');
      popEl.textContent  = (d.precipitation_probability_max?.[0] ?? '--');
      srEl.textContent   = d.sunrise?.[0] ? prettyTime(d.sunrise[0]) : '--:--';
      ssEl.textContent   = d.sunset?.[0]  ? prettyTime(d.sunset[0])  : '--:--';

      // Sparkline
      drawSpark(lab, hi, lo);

      // J+ (petites puces 7 jours)
      daysRoot.innerHTML = '';
      (d.time || []).forEach((iso, i) => {
        const code = d.weathercode?.[i] ?? 3;
        const ii = WMO(code, 1);
        const el = document.createElement('div');
        el.className = 'wc-day';
        el.innerHTML = `
          <div class="dow">${dayShort(iso)}</div>
          <div class="ico ${ii.icon}"></div>
          <div class="t"><span class="hi">${hi[i] ?? '-'}</span>° / <span class="lo">${lo[i] ?? '-'}</span>°</div>`;
        daysRoot.appendChild(el);
      });

    } catch(e){
      console.error('weather', e);
      descEl.textContent = 'Indispo';
    } finally {
      card.classList.remove('loading');
    }
  }

  // Actions
  unitBtn.addEventListener('click', ()=>{
    Unit.set(Unit.get()==='C' ? 'F' : 'C');
    // re-render en recalculant les valeurs déjà chargées : on relance carrément
    const loc = JSON.parse(localStorage.getItem(LS) || 'null') || { lat: LAT0, lon: LON0 };
    render(loc.lat, loc.lon);
  });
  refBtn.addEventListener('click', ()=>{
    const loc = JSON.parse(localStorage.getItem(LS) || 'null') || { lat: LAT0, lon: LON0 };
    render(loc.lat, loc.lon);
  });
  geoBtn.addEventListener('click', ()=>{
    if (!navigator.geolocation) return;
    navigator.geolocation.getCurrentPosition(pos=>{
      const lat = pos.coords.latitude, lon = pos.coords.longitude;
      localStorage.setItem(LS, JSON.stringify({ lat, lon }));
      render(lat, lon);
    }, ()=> toast && toast('error','Géolocalisation refusée'));
  });

  // Boot : on prend loc mémorisée sinon défaut du data-*
  const loc = JSON.parse(localStorage.getItem(LS) || 'null') || { lat: LAT0, lon: LON0 };
  render(loc.lat, loc.lon);
})();

/* -----------------------------
 * Flux RSS — Ville
 * ----------------------------- */
const RSS = (() => {
  const $ = (s, r = document) => r.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;' }[c]));

  let ITEMS = [];
  let timer = null;

  function timeAgo(ts){
    if (!ts) return '';
    const d = Math.floor((Date.now() - new Date(ts).getTime())/1000);
    if (d < 60) return 'à l’instant';
    if (d < 3600) return Math.floor(d/60)+' min';
    if (d < 86400) return Math.floor(d/3600)+' h';
    return new Date(ts).toLocaleDateString('fr-FR', { day:'2-digit', month:'short' });
  }

  function skeleton(){
    const list = $('#rssList'); if (!list) return;
    list.innerHTML = `
      <div class="rss-skel"><div class="sk-line" style="width: 60%"></div><div class="sk-line"></div><div class="sk-line" style="width: 80%"></div></div>
      <div class="rss-skel"><div class="sk-line" style="width: 55%"></div><div class="sk-line"></div><div class="sk-line" style="width: 70%"></div></div>
      <div class="rss-skel"><div class="sk-line" style="width: 62%"></div><div class="sk-line"></div><div class="sk-line" style="width: 85%"></div></div>`;
  }

  function card(it){
    const isNew = it.date && (Date.now() - new Date(it.date).getTime()) < 36*3600*1000;
    const ico = it.image ? `<img src="${esc(it.image)}" alt="">` : `<span>📰</span>`;
    return `
      <article class="rss-item">
        <div class="rss-thumb">${ico}</div>
        <div class="rss-body">
          <div class="rss-title">${esc(it.title)}</div>
          <div class="rss-meta">
            <span><i class="fa-regular fa-clock me-1"></i>${esc(timeAgo(it.date))}</span>
            ${isNew ? '<span class="rss-chip">Nouveau</span>' : ''}
          </div>
          <div class="rss-desc">${esc(it.text)}</div>
          <div class="rss-actions">
            <a class="btn btn-sm btn-outline-secondary" href="${esc(it.link)}" target="_blank" rel="noopener">
              <i class="fa-regular fa-up-right-from-square me-1"></i>Lire
            </a>
            <button class="btn btn-sm btn-outline-light js-copy" data-url="${esc(it.link)}">
              <i class="fa-regular fa-link me-1"></i>Copier le lien
            </button>
          </div>
        </div>
      </article>`;
  }

  function render(){
    const list = $('#rssList'); if (!list) return;
    const q = ($('#rssSearch')?.value || '').toLowerCase().trim();
    const data = ITEMS.filter(it => {
      if (!q) return true;
      return [it.title, it.text].join(' ').toLowerCase().includes(q);
    }).slice(0, 6);

    if (!data.length) {
      list.innerHTML = `<div class="text-muted small">Aucun article.</div>`;
      return;
    }
    list.innerHTML = data.map(card).join('');
  }

  async function load(){
    skeleton();
    try{
      const r = await fetch('api/rss_proxy.php');
      if (!r.ok) {
        console.warn('RSS proxy HTTP error', r.status, await r.text());
        throw new Error('HTTP ' + r.status);
      }
      const j = await r.json();
      ITEMS = (j && j.success) ? (j.items || []) : [];
      render();
    }catch{
      const list = $('#rssList');
      if (list) list.innerHTML = `<div class="text-danger small">Impossible de charger le flux.</div>`;
    }
  }

  function autoRotate(){
    // Optionnel : fait défiler 1 item toutes les 12s (si plus de 6)
    clearInterval(timer);
    if (ITEMS.length <= 6) return;
    timer = setInterval(() => {
      ITEMS.push(ITEMS.shift());
      render();
    }, 12000);
  }

  function bind(){
    document.addEventListener('input', (e)=>{
      if (e.target.id === 'rssSearch') render();
    });
    document.addEventListener('click', async (e)=>{
      const btn = e.target.closest('.js-copy');
      if (!btn) return;
      try {
        await navigator.clipboard.writeText(btn.dataset.url || '');
        if (window.Swal) Swal.fire({toast:true,position:'top-end',icon:'success',title:'Lien copié',showConfirmButton:false,timer:1100});
      } catch {}
    });
    document.getElementById('rssRefresh')?.addEventListener('click', ()=>{ load(); autoRotate(); });
  }

  function init(){
    if (!document.getElementById('rssList')) return;
    bind();
    load().then(autoRotate);
  }

  return { init };
})();

// Boot : ajoute simplement RSS.init() à ta séquence DOMContentLoaded existante
document.addEventListener('DOMContentLoaded', () => {
  // … tes inits existants …
  RSS.init();
});

/* -----------------------------
 * Bank card (calc + last tx)
 * ----------------------------- */
(() => {
  const $ = (s,r=document)=>r.querySelector(s);
  const fmt = n => (Number(n)||0).toLocaleString('fr-FR', { minimumFractionDigits:2, maximumFractionDigits:2 });
  const root = $('#bankCard'); if (!root) return;

  const elAmount = $('#bankAmount');
  const elDelta  = $('#bankDelta');
  const elBadge  = $('#bankStatus');
  const elThresh = $('#bankThreshold');
  const elManual = $('#bankManualWhen');
  const elRing   = $('#bankRing');
  const elRingTx = $('#bankRingText');
  const elList   = $('#bankLastTx');
  const btnSub   = $('#bankSubBtn');

  // ------- Render transactions (limite 5)
  function renderTx(items){
    elList.innerHTML = '';
    if (!items || !items.length){
      elList.innerHTML = '<div class="text-muted small">Aucune opération récente.</div>';
      return;
    }
    items.slice(0,5).forEach(t=>{
      const sign = Number(t.amount) >= 0 ? 'plus' : 'minus';
      const icon = sign === 'plus' ? 'fa-regular fa-circle-up' : 'fa-regular fa-circle-down';
      const aDoc = t.doc_id ? `<a class="btn btn-xs btn-outline-secondary ms-2" href="document.php?id=${t.doc_id}" title="Ouvrir pièce jointe"><i class="fa-regular fa-paperclip"></i></a>` : '';
      const div = document.createElement('div');
      div.className = 'bank-item';
      div.innerHTML = `
        <div class="lbl">
          <i class="${icon}"></i>
          <div>
            <div>${(t.label||'—').replace(/</g,'&lt;')}${aDoc}</div>
            <div class="small text-muted">${new Date(t.op_date).toLocaleDateString('fr-FR')}</div>
          </div>
        </div>
        <div class="amt ${sign}">${(Number(t.amount)>=0?'+':'')+fmt(t.amount)} €</div>`;
      elList.appendChild(div);
    });
  }

  // ------- Load summary + last tx
  async function load(){
    try{
      const r = await fetch('api/bank_summary.php');
      const j = await r.json();
      if (!j?.success) throw 0;

      elAmount.textContent = fmt(j.account.calc_balance);
      const delta = j.account.manual_balance != null ? (j.account.calc_balance - j.account.manual_balance) : null;
      elDelta.textContent  = (delta===null) ? '—' : ( (delta>=0?'+':'') + fmt(delta) + ' €' );
      if (j.alert?.low){ elBadge.textContent='Sous seuil'; elBadge.classList.add('text-bg-warning'); }
      else { elBadge.textContent='OK'; elBadge.classList.remove('text-bg-warning'); }
      elThresh.textContent = fmt(j.account.threshold) + ' €';
      elManual.textContent = j.account.last_manual_at ? new Date(j.account.last_manual_at).toLocaleString('fr-FR') : '—';

      const th = Math.max(1, Number(j.account.threshold)||1);
      const ratio = Math.max(0, Math.min(1, (j.account.calc_balance / th)));
      const pct = Math.round(ratio*100);
      elRing.setAttribute('stroke-dasharray', `${pct}, 100`);
      elRingTx.textContent = pct + '%';

      renderTx(j.txns||[]);
    }catch{
      root.querySelector('.card-bd').innerHTML = '<div class="text-danger small">Erreur de chargement du compte.</div>';
    }
  }

  // ------- Abonnement (toggle)
  async function refreshSubUI(){
    try{
      const r = await fetch('api/bank_subscribe.php');   // GET → état
      const j = await r.json();
      const on = !!j?.subscribed;
      btnSub.classList.toggle('active', on);
      btnSub.title = on ? 'Désabonner' : 'M’abonner aux nouvelles factures';
      btnSub.innerHTML = on ? '<i class="fa-solid fa-bell-on"></i>' : '<i class="fa-regular fa-bell"></i>';
    }catch{}
  }
  btnSub?.addEventListener('click', async ()=>{
    const on = btnSub.classList.contains('active');
    const r = await fetch('api/bank_subscribe.php', {
      method:'POST',
      headers:{ 'Content-Type':'application/json' },
      body: JSON.stringify({ subscribe: !on })
    });
    const j = await r.json().catch(()=>({success:false}));
    if (j?.success){
      await refreshSubUI();
      Swal.fire({toast:true,position:'top-end',icon:'success',title: (!on?'Abonné':'Désabonné') , showConfirmButton:false, timer:1200});
    }
  });

  // ------- Live updates (SSE → fallback polling)
  function startLive(){
    if ('EventSource' in window){
      try{
        const es = new EventSource('api/bank_stream.php'); // envoie événement à chaque nouvelle transaction (source=invoice)
        es.onmessage = (ev)=>{
          try{
            const data = JSON.parse(ev.data);
            if (data?.type === 'tx:new'){   // { type:'tx:new' }
              load(); // refresh tout le bloc
            }
          }catch{}
        };
        es.onerror = ()=>{ es.close(); startPolling(); };
        return;
      }catch{ /* noop */ }
    }
    startPolling();
  }
  let pollTimer = null;
  function startPolling(){
    pollTimer && clearInterval(pollTimer);
    pollTimer = setInterval(load, 30000); // 30s
  }

  // ------- Déclarer solde (déjà présent dans ta version)
  $('#bankManualBtn')?.addEventListener('click', async ()=>{
    const { value: val } = await Swal.fire({
      title:'Déclarer le solde réel', input:'number', inputAttributes:{ step:'0.01' },
      inputLabel:'Montant sur le compte', showCancelButton:true, confirmButtonText:'Enregistrer'
    });
    if (val === undefined) return;
    const amount = parseFloat(val);
    if (Number.isNaN(amount)) return;
    const r = await fetch('api/bank_update_manual.php', {
      method:'POST', headers:{ 'Content-Type':'application/json' }, body: JSON.stringify({ amount })
    });
    const j = await r.json().catch(()=>({success:false}));
    if (j?.success){ Swal.fire({toast:true,icon:'success',title:'Solde déclaré'}); load(); }
    else Swal.fire({icon:'error',title:'Échec',text:j?.message||'Impossible d’enregistrer'});
  });

  $('#bankRefresh')?.addEventListener('click', load);
  root.addEventListener('click', e=>{
    if (e.target.closest('#bankManualBtn') || e.target.closest('#bankRefresh') || e.target.closest('#bankSubBtn')) return;
    window.location.href = 'bank.php';
  });

  document.addEventListener('DOMContentLoaded', ()=>{
    load();
    refreshSubUI();
    startLive();
  });
})();
// Mac-style Widget Store (Apple App Store inspired)
window.addEventListener('load', function () {
  try {
    if (!window.WidgetBoard) return;

    WidgetBoard.openWidgetStore = function () {
      if (typeof Swal === 'undefined') {
        console.warn('SweetAlert2 est requis pour le Widget Store.');
        return;
      }

      var defs = WidgetBoard.defs || [];
      if (!defs) {
        console.warn('WidgetBoard.defs est vide.');
        return;
      }
      if (!Array.isArray(defs)) {
        var tmp = [];
        for (var k in defs) {
          if (Object.prototype.hasOwnProperty.call(defs, k)) {
            tmp.push(defs[k]);
          }
        }
        defs = tmp;
      }
      if (!defs.length) {
        console.warn('Aucun widget disponible dans defs.');
        return;
      }

      function escapeHtml(str) {
        if (str == null) return '';
        return String(str)
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#039;');
      }

      // Catégories "façon App Store"
      var categoryById = {
        calendar: 'infos',
        latestDocs: 'infos',
        signatures: 'infos',
        contacts: 'infos',
        bank: 'infos',
        rss: 'infos',
        announce: 'infos',
        rer: 'transport',
        tram: 'transport',
        water: 'confort',
        trash: 'confort',
        weather: 'confort',
        calc: 'outils'
      };

      var layout = typeof WidgetBoard.currentLayout === 'function'
        ? WidgetBoard.currentLayout()
        : [];

      var activeSet = new Set();
      if (layout && layout.length) {
        layout.forEach(function (row) {
          if (!row) return;
          var id = row.widget_id || row.id;
          if (id) activeSet.add(String(id));
        });
      }
      if (!activeSet.size) {
        defs.forEach(function (d) {
          if (d && d.id) activeSet.add(String(d.id));
        });
      }

      var cardsHtml = defs.map(function (def) {
        if (!def || !def.id) return '';
        var id = String(def.id);
        var label = escapeHtml(def.label || id);
        var desc = escapeHtml(def.desc || '');
        var icon = escapeHtml(def.icon || 'fa-regular fa-square');
        var cat = categoryById[id] || 'infos';

        return '' +
          '<article class="ws-card" data-id="' + id + '" data-cat="' + cat + '">' +
          '  <div class="ws-card-icon">' +
          '    <div class="ws-card-icon-inner">' +
          '      <i class="' + icon + '"></i>' +
          '    </div>' +
          '  </div>' +
          '  <div class="ws-card-body">' +
          '    <h3 class="ws-card-title">' + label + '</h3>' +
          (desc ? '    <p class="ws-card-desc">' + desc + '</p>' : '') +
          '  </div>' +
          '  <div class="ws-card-meta">' +
          '    <button type="button" class="ws-card-cta">Obtenir</button>' +
          '  </div>' +
          '</article>';
      }).join('');

      var html =
        '<div class="ws-store">' +
        '  <aside class="ws-store-sidebar">' +
        '    <div class="ws-store-logo">' +
        '      <span class="ws-store-glyph"></span>' +
        '      <span class="ws-store-title">Widget Store</span>' +
        '    </div>' +
        '    <nav class="ws-store-nav">' +
        '      <button type="button" class="ws-cat is-active" data-filter="all">Tous les widgets</button>' +
        '      <button type="button" class="ws-cat" data-filter="infos">Informations</button>' +
        '      <button type="button" class="ws-cat" data-filter="transport">Transports</button>' +
        '      <button type="button" class="ws-cat" data-filter="confort">Confort</button>' +
        '      <button type="button" class="ws-cat" data-filter="outils">Outils</button>' +
        '    </nav>' +
        '  </aside>' +
        '  <section class="ws-store-main">' +
        '    <header class="ws-store-header">' +
        '      <div class="ws-store-header-text">' +
        '        <h2>Découvrez de nouveaux widgets</h2>' +
        '        <p>Personnalisez votre tableau de bord comme sur macOS.</p>' +
        '      </div>' +
        '      <div class="ws-search">' +
        '        <span class="ws-search-ico"><i class="fa-solid fa-magnifying-glass"></i></span>' +
        '        <input type="search" class="ws-search-input" placeholder="Rechercher des widgets">' +
        '      </div>' +
        '    </header>' +
        '    <div class="ws-store-content">' +
        '      <div class="ws-cards">' + cardsHtml + '</div>' +
        '    </div>' +
        '  </section>' +
        '</div>';

      Swal.fire({
        html: html,
        showConfirmButton: true,
        showCancelButton: true,
        confirmButtonText: 'Ajouter les widgets',
        cancelButtonText: 'Annuler',
        width: '960px',
        padding: 0,
        background: 'transparent',
        backdrop: 'rgba(15,23,42,0.55)',
        focusConfirm: false,
        customClass: {
          popup: 'ws-popup-store',
          confirmButton: 'ws-confirm',
          cancelButton: 'ws-cancel'
        },
        didOpen: function () {
          var popup = Swal.getPopup();
          if (!popup) return;

          var cards = Array.prototype.slice.call(popup.querySelectorAll('.ws-card'));
          var cats = Array.prototype.slice.call(popup.querySelectorAll('.ws-cat'));
          var searchInput = popup.querySelector('.ws-search-input');

          cards.forEach(function (card) {
            var id = card.getAttribute('data-id');
            var titleEl = card.querySelector('.ws-card-title');
            var descEl = card.querySelector('.ws-card-desc');
            var text = '';
            if (titleEl) text += titleEl.textContent + ' ';
            if (descEl) text += descEl.textContent;
            card.dataset.searchText = text.toLowerCase();

            if (id && activeSet.has(String(id))) {
              card.classList.add('is-active');
            }
          });

          function updateCardButton(card) {
            var btn = card.querySelector('.ws-card-cta');
            if (!btn) return;
            if (card.classList.contains('is-active')) {
              btn.textContent = 'Ajouté';
              btn.classList.add('is-active');
            } else {
              btn.textContent = 'Obtenir';
              btn.classList.remove('is-active');
            }
          }

          cards.forEach(function (card) {
            updateCardButton(card);

            card.addEventListener('click', function (evt) {
              if (evt.target && evt.target.closest('.ws-card-cta')) {
                // géré dans le listener du bouton
                return;
              }
              if (evt.target && evt.target.closest('.ws-card-body')) {
                card.classList.toggle('is-active');
                updateCardButton(card);
              }
            });

            var cta = card.querySelector('.ws-card-cta');
            if (cta) {
              cta.addEventListener('click', function (evt) {
                evt.preventDefault();
                evt.stopPropagation();
                card.classList.toggle('is-active');
                updateCardButton(card);
              });
            }
          });

          function applyFilters() {
            var activeCatBtn = cats.filter(function (b) {
              return b.classList.contains('is-active');
            })[0];
            var filter = activeCatBtn ? activeCatBtn.getAttribute('data-filter') : 'all';
            var q = (searchInput && searchInput.value || '').toLowerCase().trim();

            cards.forEach(function (card) {
              var cat = card.getAttribute('data-cat') || 'infos';
              var matchesCat = (filter === 'all' || cat === filter);
              var text = card.dataset.searchText || '';
              var matchesSearch = (!q || text.indexOf(q) !== -1);
              card.style.display = (matchesCat && matchesSearch) ? '' : 'none';
            });
          }

          cats.forEach(function (btn) {
            btn.addEventListener('click', function () {
              cats.forEach(function (b) { b.classList.remove('is-active'); });
              btn.classList.add('is-active');
              applyFilters();
            });
          });

          if (searchInput) {
            searchInput.addEventListener('input', function () {
              applyFilters();
            });
          }

          applyFilters();

          if (window.anime) {
            window.anime({
              targets: popup.querySelectorAll('.ws-card'),
              opacity: [0, 1],
              translateY: [16, 0],
              duration: 400,
              delay: window.anime.stagger(40),
              easing: 'easeOutQuad'
            });
          }
        },
        preConfirm: function () {
          var popup = Swal.getPopup();
          if (!popup) return [];
          var cards = popup.querySelectorAll('.ws-card');
          var ids = [];
          Array.prototype.forEach.call(cards, function (card) {
            if (card.classList.contains('is-active')) {
              var id = card.getAttribute('data-id');
              if (id) ids.push(id);
            }
          });

          if (!ids.length) {
            Swal.showValidationMessage('Sélectionne au moins un widget.');
            return false;
          }
          return ids;
        }
      }).then(function (result) {
        if (result.isConfirmed && result.value && typeof WidgetBoard.applyWidgetSelection === 'function') {
          var set = new Set();
          result.value.forEach(function (id) {
            set.add(String(id));
          });
          WidgetBoard.applyWidgetSelection(set);
        }
      });
    };
  } catch (e) {
    console.error('Erreur lors de l’initialisation du Widget Store:', e);
  }
});

// Empêche la navigation vers la page des comptes
// lorsque l'on clique sur les widgets en mode édition
// et branche le + flottant sur le Widget Store.
window.addEventListener('load', function () {
  try {
    // Gestion spécifique de l'appui long sur le widget des comptes bancaires
    // pour éviter toute redirection vers bank.php.
    var bankLongPressTimer = null;
    var bankLongPressActive = false;

    function isBankTarget(el) {
      var bank = document.getElementById('bankCard');
      return bank && el && bank.contains(el);
    }

    function startBankLongPress(ev) {
      if (!isBankTarget(ev.target)) return;

      bankLongPressActive = false;
      if (bankLongPressTimer) {
        clearTimeout(bankLongPressTimer);
      }
      bankLongPressTimer = setTimeout(function () {
        bankLongPressActive = true;
        if (window.WidgetBoard && typeof WidgetBoard.setEditing === 'function') {
          WidgetBoard.setEditing(true);
        }
      }, 500);
    }

    function clearBankLongPress() {
      if (bankLongPressTimer) {
        clearTimeout(bankLongPressTimer);
        bankLongPressTimer = null;
      }
    }

    // Capture pour pointer / touch / mouse afin de reconnaître
    // un appui long sur le widget des comptes bancaires.
    document.addEventListener('pointerdown', startBankLongPress, true);
    document.addEventListener('pointerup', clearBankLongPress, true);
    document.addEventListener('pointercancel', clearBankLongPress, true);
    document.addEventListener('touchstart', startBankLongPress, true);
    document.addEventListener('touchend', clearBankLongPress, true);
    document.addEventListener('touchcancel', clearBankLongPress, true);
    document.addEventListener('mousedown', startBankLongPress, true);
    document.addEventListener('mouseup', clearBankLongPress, true);

    // En mode édition, on bloque toute navigation
    // déclenchée par un lien à l'intérieur du board
    // et on neutralise le clic qui suit un appui long
    // sur le widget des comptes.
    document.addEventListener('click', function (ev) {
      // Si un appui long vient d'être reconnu sur le widget bancaire,
      // on neutralise le clic pour empêcher toute redirection.
      if (bankLongPressActive && isBankTarget(ev.target)) {
        bankLongPressActive = false;
        ev.preventDefault();
        ev.stopImmediatePropagation();
        return;
      }

      // Si on est en mode édition, on neutralise systématiquement
      // tous les clics sur le widget des comptes bancaires,
      // pour être certain qu'aucune redirection vers bank.php
      // ne se produise, même via un handler JS custom.
      if (document.body.classList.contains('widgets-edit') && isBankTarget(ev.target)) {
        ev.preventDefault();
        ev.stopImmediatePropagation();
        return;
      }

      if (!document.body.classList.contains('widgets-edit')) return;

      // Cas 1 : clic sur la barre de chrome du widget
      var chrome = ev.target.closest('.widget-chrome');
      if (chrome) {
        ev.preventDefault();
        return;
      }

      // Cas 2 : clic sur un lien à l'intérieur du widgetBoard
      var board = document.getElementById('widgetBoard');
      if (!board || !board.contains(ev.target)) return;
      var link = ev.target.closest('a');
      if (link) {
        ev.preventDefault();
      }
    }, true);

    // Intercepte le clic sur le bouton + flottant
    // pour ouvrir le Widget Store sans recharger la page
    document.addEventListener('click', function (ev) {
      var fab = ev.target.closest('.widget-fab');
      if (!fab) return;
      ev.preventDefault();
      ev.stopPropagation();

      if (window.WidgetBoard && typeof WidgetBoard.setEditing === 'function') {
        WidgetBoard.setEditing(true);
      }
      if (window.WidgetBoard && typeof WidgetBoard.openWidgetStore === 'function') {
        WidgetBoard.openWidgetStore();
      }
    });
  } catch (e) {
    console.error('Erreur lors du blocage de la navigation des widgets:', e);
  }
});

// Active le redimensionnement libre des widgets via Interact.js
// pour que l'utilisateur puisse ajuster largeur / hauteur
// en mode édition, de façon fluide et moderne.
window.addEventListener('load', function () {
  try {
    function setupInteractResizing() {
      if (!window.WidgetBoard || !window.interact) return;

      var selector = '#widgetBoard .card-ios, #widgetBoard .widget-card';

      // Ajoute une petite poignée dédiée au redimensionnement
      // dans le coin bas‑droit de chaque widget.
      function ensureResizeHandle(card) {
        if (!card || !card.querySelector) return;
        if (card.querySelector('.widget-resize-handle')) return;
        var handle = document.createElement('div');
        handle.className = 'widget-resize-handle';
        card.appendChild(handle);
      }

      function attachHandles() {
        var cards = document.querySelectorAll(selector);
        Array.prototype.forEach.call(cards, function (card) {
          ensureResizeHandle(card);
        });
      }

      var interactable = null;

      function initResizing() {
        if (WidgetBoard._interactResizingInit) return;
        WidgetBoard._interactResizingInit = true;

        attachHandles();

        interactable = window.interact(selector).resizable({
          // Toutes les bordures sont redimensionnables,
          // mais on ne valide l'action que si l'utilisateur
          // a démarré depuis la poignée dans le coin.
          edges: { left: true, right: true, bottom: true, top: true },
          inertia: true,
          listeners: {
            move: function (event) {
              var target = event.target;
              var width = Math.max(220, event.rect.width);
              var height = Math.max(160, event.rect.height);

              target.style.width = width + 'px';
              target.style.height = height + 'px';

              // Stocke la taille sur le widget pour la persistance
              target.dataset.w = String(Math.round(width));
              target.dataset.h = String(Math.round(height));
            }
          },
          modifiers: window.interact.modifiers ? [
            window.interact.modifiers.restrictSize({
              min: { width: 220, height: 160 },
              max: { width: 900, height: 700 }
            })
          ] : []
        });

        // On s'assure que le resize ne démarre
        // que si l'utilisateur part de la poignée,
        // et on désactive temporairement le drag natif.
        if (interactable && typeof interactable.on === 'function') {
          interactable.on('resizestart', function (event) {
            var originalEvent = event && event.event;
            var fromHandle = originalEvent && originalEvent.target &&
              originalEvent.target.closest &&
              originalEvent.target.closest('.widget-resize-handle');

            if (!fromHandle) {
              if (event.interaction && typeof event.interaction.stop === 'function') {
                event.interaction.stop();
              }
              return;
            }

            var target = event.target;
            if (!target) return;

            var draggableAttr = target.getAttribute('draggable');
            if (draggableAttr != null) {
              target.dataset._prevDraggable = draggableAttr;
            }
            target.setAttribute('draggable', 'false');
          });

          interactable.on('resizeend', function (event) {
            var target = event.target;
            if (!target) return;

            if (target.dataset && Object.prototype.hasOwnProperty.call(target.dataset, '_prevDraggable')) {
              var prev = target.dataset._prevDraggable;
              delete target.dataset._prevDraggable;
              if (prev !== null && prev !== undefined) {
                target.setAttribute('draggable', prev);
              }
            } else {
              // Si rien n'était défini, on enlève l'attribut pour revenir
              // au comportement par défaut.
              target.removeAttribute('draggable');
            }
          });
        }
      }

      function destroyResizing() {
        if (!window.interact) return;
        try {
          window.interact(selector).unset();
        } catch (e) {
          // ignore
        }
        WidgetBoard._interactResizingInit = false;
      }

      // On enrobe setEditing pour brancher l'activation / désactivation
      // du redimensionnement uniquement en mode édition.
      var originalSetEditing = WidgetBoard.setEditing;
      WidgetBoard.setEditing = function (flag) {
        if (typeof originalSetEditing === 'function') {
          originalSetEditing.call(WidgetBoard, flag);
        }
        if (flag) {
          attachHandles();
          initResizing();
        } else {
          destroyResizing();
        }
      };

      // Étend currentLayout pour inclure la taille px des widgets
      // dans ce qui est sauvegardé en base (width / height).
      var originalCurrentLayout = WidgetBoard.currentLayout;
      WidgetBoard.currentLayout = function () {
        var layout = [];
        if (typeof originalCurrentLayout === 'function') {
          layout = originalCurrentLayout.call(WidgetBoard) || [];
        }
        if (!layout || !layout.length) return layout;

        try {
          var defs = WidgetBoard.defs || [];

          function findElementForWidget(widgetId) {
            if (!widgetId) return null;
            var def = null;
            if (Array.isArray(defs)) {
              for (var i = 0; i < defs.length; i++) {
                if (defs[i] && defs[i].id === widgetId) {
                  def = defs[i];
                  break;
                }
              }
            } else if (defs[widgetId]) {
              def = defs[widgetId];
            }
            if (!def || !def.selector) return null;
            var selector = def.selector;
            try {
              return document.querySelector('#widgetBoard ' + selector + ', ' + selector);
            } catch (e) {
              return null;
            }
          }

          layout.forEach(function (row) {
            if (!row) return;
            var widgetId = row.widget_id || row.id;
            var el = findElementForWidget(widgetId);
            if (!el) return;
            var w = parseInt(el.dataset.w, 10);
            var h = parseInt(el.dataset.h, 10);
            if (w && !isNaN(w)) row.width = w;
            if (h && !isNaN(h)) row.height = h;
          });
        } catch (e) {
          console.error('Erreur lors de la prise en compte des tailles de widgets:', e);
        }

        return layout;
      };
    }

    // Charge Interact.js dynamiquement si absent
    if (window.interact) {
      setupInteractResizing();
    } else {
      var script = document.createElement('script');
      script.src = 'https://cdn.jsdelivr.net/npm/interactjs/dist/interact.min.js';
      script.async = true;
      script.onload = function () {
        setupInteractResizing();
      };
      document.head.appendChild(script);
    }
  } catch (e) {
    console.error('Erreur lors de l’activation du redimensionnement Interact.js:', e);
  }
});

// Améliore le widget calendrier lorsqu'il est très large :
// on exploite l'espace horizontal pour afficher
// une colonne "Prochains événements" à droite.
window.addEventListener('load', function () {
  try {
    var calendarObserver = null;

    function updateCalendarWideLayout() {
      var calEl = document.querySelector('#calendar');
      if (!calEl) return;

      var card = calEl.closest('.card-ios') || calEl.closest('.widget-card') || calEl;
      if (!card) return;

      // Observe les changements de taille du widget pour
      // réappliquer automatiquement la mise en page.
      if (window.ResizeObserver && !calendarObserver) {
        calendarObserver = new ResizeObserver(function () {
          updateCalendarWideLayout();
        });
        calendarObserver.observe(card);
      }

      var rect = card.getBoundingClientRect();
      if (!rect.width || !rect.height) return;

      var ratio = rect.width / rect.height;
      var isWide = ratio > 1.35 || rect.width > 900;

      if (isWide) {
        card.classList.add('calendar-wide');
      } else {
        card.classList.remove('calendar-wide');
      }

      // Crée / met à jour le panneau "Prochains événements"
      var aside = card.querySelector('.calendar-upcoming');
      if (!aside) {
        aside = document.createElement('aside');
        aside.className = 'calendar-upcoming';
        aside.innerHTML =
          '<h3>Prochains événements</h3>' +
          '<ul class="calendar-upcoming-list"></ul>';
        if (calEl.nextSibling) {
          card.insertBefore(aside, calEl.nextSibling);
        } else {
          card.appendChild(aside);
        }
      }

      var list = aside.querySelector('.calendar-upcoming-list');
      if (!list) return;

      var titles = [];
      var seen = new Set();

      // On récupère les événements visibles dans FullCalendar
      var eventNodes = card.querySelectorAll(
        '#calendar .fc-event-main-frame, #calendar .fc-event-title, #calendar .fc-event'
      );

      eventNodes.forEach(function (node) {
        if (!node || !node.textContent) return;
        var txt = node.textContent.trim();
        if (!txt) return;
        if (seen.has(txt)) return;
        seen.add(txt);
        titles.push(txt);
      });

      list.innerHTML = '';
      if (!titles.length) {
        var liEmpty = document.createElement('li');
        liEmpty.className = 'calendar-upcoming-empty';
        liEmpty.textContent = 'Aucun événement à venir.';
        list.appendChild(liEmpty);
      } else {
        titles.slice(0, 5).forEach(function (txt) {
          var li = document.createElement('li');
          li.className = 'calendar-upcoming-item';
          li.textContent = txt;
          list.appendChild(li);
        });
      }
    }

    // Expose pour d'autres scripts si besoin
    window.updateCalendarWideLayout = updateCalendarWideLayout;

    // Premier passage après chargement (le temps que FullCalendar se rende)
    setTimeout(updateCalendarWideLayout, 1200);
    // Et à chaque redimensionnement de la fenêtre
    window.addEventListener('resize', function () {
      updateCalendarWideLayout();
    });
  } catch (e) {
    console.error('Erreur lors de la mise en page large du calendrier:', e);
  }
});

// Observe la taille des widgets pour alimenter
// width / height dans le layout (persistance).
window.addEventListener('load', function () {
  try {
    if (!window.ResizeObserver) return;
    var board = document.getElementById('widgetBoard');
    if (!board) return;

    var ro = new ResizeObserver(function (entries) {
      entries.forEach(function (entry) {
        var el = entry.target;
        var rect = entry.contentRect || el.getBoundingClientRect();
        if (!rect || !rect.width || !rect.height) return;
        el.dataset.w = String(Math.round(rect.width));
        el.dataset.h = String(Math.round(rect.height));
      });
    });

    function trackSelector(sel) {
      try {
        var nodes = board.querySelectorAll(sel);
        Array.prototype.forEach.call(nodes, function (el) {
          ro.observe(el);
        });
      } catch (e) {
        // ignore sélecteur invalide
      }
    }

    function initResizeObservers() {
      var selectors = [
        '.card-ios',
        '.widget-card',
        '#calendar',
        '#waterCard',
        '#documentsTable',
        '#signatureCard',
        '#contactsGrid',
        '#bankCard',
        '#rer-list',
        '#tram-list',
        '#weatherCard',
        '.rss-card',
        '#trash-cards',
        '#announcement',
        '#calcWidget'
      ];
      selectors.forEach(function (sel) {
        trackSelector(sel);
      });
    }

    initResizeObservers();

    // Suivi des widgets ajoutés ultérieurement
    var mo = new MutationObserver(function (mutations) {
      mutations.forEach(function (m) {
        Array.prototype.forEach.call(m.addedNodes, function (node) {
          if (!(node instanceof HTMLElement)) return;
          if (!board.contains(node)) return;
          initResizeObservers();
        });
      });
    });
    mo.observe(board, { childList: true, subtree: true });
  } catch (e) {
    console.error('Erreur ResizeObserver sur les widgets:', e);
  }
});
