// documents.js — version propre & unique
(() => {
  const IS_ADMIN = !!(window.BOOT && window.BOOT.IS_ADMIN);
  const IMP_RULES = Array.isArray(window.BOOT?.IMPUTATION_RULES) ? window.BOOT.IMPUTATION_RULES : [];

  // ---------- helpers ----------
  const $  = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  const formatFR = (iso) => {
    if (!iso) return '';
    const [Y, M, D] = iso.split(' ')[0].split('-');
    return `${D}/${M}/${Y}`;
  };
  const parseFR = (s) => {
    if (!s) return null;
    const m = s.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
    if (!m) return null;
    return new Date(+m[3], +m[2] - 1, +m[1]);
  };

  const isEmpty = (v) => v == null || (typeof v === 'string' && v.trim() === '');
  const normalizeText = (s) => {
    const raw = String(s || '').toLowerCase().trim();
    if (raw === '') return '';
    try {
      return raw.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ');
    } catch {
      return raw.replace(/\s+/g, ' ');
    }
  };

  function findImputationRule(emetteur) {
    const needle = normalizeText(emetteur);
    if (!needle || !IMP_RULES.length) return null;
    for (const rule of IMP_RULES) {
      const key = normalizeText(rule.keyword || '');
      if (!key) continue;
      if (needle.includes(key)) return rule;
    }
    return null;
  }

  function applyImputationRule(emetteur) {
    const rule = findImputationRule(emetteur);
    if (!rule) return false;
    const factureSection = document.getElementById('facture_section');
    if (factureSection?.classList.contains('d-none')) return false;

    const sw = document.getElementById('imputer_copro');
    if (sw && !sw.checked) {
      sw.checked = true;
      document.getElementById('facture_details')?.classList.remove('d-none');
    }

    const aptInputs = $$('#uploadForm input[name="apartments[]"]');
    const aptChecks = aptInputs.filter(inp => inp.type === 'checkbox');
    if (aptChecks.length) {
      const ids = String(rule.apartment_ids || '').split(',').map(v => parseInt(v, 10)).filter(n => Number.isFinite(n) && n > 0);
      if (ids.length) {
        aptChecks.forEach(inp => { inp.checked = false; });
        aptChecks.forEach(inp => {
          const id = parseInt(inp.value, 10);
          if (ids.includes(id)) inp.checked = true;
        });
      }
    }
    return true;
  }

  // --- Log "vu" côté serveur (anti-spam local + debounce court)
  const VIEWED_NOW = new Map(); // id -> timestamp (ms)

  async function markViewed(docId){
    docId = String(docId || '').trim();
    if (!docId) return;

    // anti-doublon 60s
    const last = VIEWED_NOW.get(docId) || 0;
    const now  = Date.now();
    if (now - last < 60_000) return;
    VIEWED_NOW.set(docId, now);
    console.log("test");

    try {
      const res = await fetch('mark_document_view.php', {   // <-- vérifie bien le nom exact du fichier
        method: 'POST',
        credentials: 'same-origin',                         // <-- envoie le cookie de session
        headers: {
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
          // 'X-CSRF': window.BOOT?.csrf || ''
        },
        body: JSON.stringify({ document_id: Number(docId) })
      });

      if (!res.ok) {
        const txt = await res.text();
        console.warn('markViewed HTTP error', res.status, txt);
        return;
      }
      const data = await res.json().catch(()=> ({}));
      if (!data.success) {
        console.warn('markViewed API error', data);
      }
    } catch (e) {
      console.error('markViewed network error', e);
    }
  }



  // ---------- état unique de filtrage ----------
  const STATE = {
    term: '',       // texte omnibar
    type: '',       // select type
    deposant: '',   // texte
    apt: '',        // select
    from: null,     // date
    to: null,       // date
    ocrOnly: false,  // bool
    unreadOnly: false
  };

  // ---------- DataTable ----------
  let dt;
  const OCR_COL_INDEX  = 8; // colonne "__OCR_TEXT__" (cachée mais searchable)
  const META_COL_INDEX = 9; // colonne "__METADATA__" (cachée mais searchable)

  function initTable() {
    dt = window.jQuery('#docsTable').DataTable({
    paging: true,
    pageLength: 25,
    lengthChange: false,
    pagingType: 'simple_numbers',
    order: [[4, 'desc']], // 4 = "Déposé le"
    autoWidth: false,
    language: { url: "https://cdn.datatables.net/plug-ins/1.13.4/i18n/fr-FR.json" },
    columnDefs: [
      { targets: 0, width: 70 },    // ID
      { targets: 1, width: 150 },   // Type (+ type de facture)
      { targets: 2, width: null },  // Nom
      { targets: 3, width: 160 },   // Déposé par
      { targets: 4, width: 148 },   // Date
      { targets: 5, width: 78 },    // OCR
      { targets: 6, orderable:false, searchable:false, width:48 }, // Lié à une transaction
      { targets: 7, orderable:false, searchable:false, width:64 }, // Actions
      { targets: 8, visible:false, searchable:true }, // __OCR_TEXT__
      { targets: 9, visible:false, searchable:true }  // __METADATA__
    ],
    dom: 'rtip'
  });





    // Filtre global (métadonnées + OCR)
    window.jQuery.fn.dataTable.ext.search = window.jQuery.fn.dataTable.ext.search
      .filter(fn => !fn.name || fn.name !== 'globalMetaOCR');

    window.jQuery.fn.dataTable.ext.search.push(function globalMetaOCR(settings, data, dataIndex) {
      if (!settings.nTable || settings.nTable.id !== 'docsTable') return true;

      const id       = normalizeText(data[0]);
      const type     = normalizeText(data[1]);
      const filename = normalizeText(data[2]);
      const deposer  = normalizeText(data[3]);
      const dateTxt  = (data[4] || '').trim();
      const ocrCol   = normalizeText(data[OCR_COL_INDEX]);
      const metaCol  = normalizeText(data[META_COL_INDEX]);
      const hasOCR   = !!(data[OCR_COL_INDEX] || '');

      // NEW: statut lu / non-lu depuis l’attribut data-read de la ligne
      const row = settings?.aoData?.[dataIndex]?.nTr;
      const isRead = row ? row.getAttribute('data-read') === '1' : false;
      if (STATE.unreadOnly && isRead) return false;

      if (STATE.term) {
        const hay = [id, type, filename, deposer, dateTxt, ocrCol, metaCol].join(' ');
        if (!hay.includes(STATE.term)) return false;
      }
      if (STATE.type && type !== STATE.type) return false;
      if (STATE.deposant && !deposer.includes(STATE.deposant)) return false;

      if (STATE.apt) {
        const hayApt = [filename, ocrCol, metaCol].join(' ');
        if (!hayApt.includes(STATE.apt)) return false;
      }

      if (STATE.from || STATE.to) {
        const d = parseFR(dateTxt);
        if (STATE.from && (!d || d < STATE.from)) return false;
        if (STATE.to   && (!d || d > STATE.to))   return false;
      }

      if (STATE.ocrOnly && !hasOCR) return false;

      return true;
    });
  }


function hidePreview(){
  const grid  = document.getElementById('grid');
  const prev  = document.getElementById('preview');
  const frame = document.getElementById('pvFrame');
  const pane  = prev.querySelector('.pane');

  if (prev.classList.contains('is-hidden')) return; // déjà fermée

  // Déclenche la transition de sortie (le CSS ramène .pane à opacity:0 / translaté)
  grid.classList.remove('has-preview');
  document.body.classList.remove('preview-open');

  const finalize = () => {
    frame.src = '';                    // libère l'iframe
    prev.classList.add('is-hidden');   // masque la colonne preview une fois l'anim terminée
  };

  if (pane) {
    let done = false;
    const onEnd = (e) => {
      if (e.target !== pane) return;
      done = true;
      pane.removeEventListener('transitionend', onEnd);
      finalize();
    };
    pane.addEventListener('transitionend', onEnd);
    // Filet de sécurité si l'event ne se déclenche pas (reduced-motion, etc.)
    setTimeout(() => { if (!done) { pane.removeEventListener('transitionend', onEnd); finalize(); } }, 320);
  } else {
    finalize();
  }
}


  // ---------- Zoom de l'aperçu (boutons + pincement trackpad) ----------
  let pvZoom = 1;
  let pvGestureStart = 1;

  function setPvZoom(z) {
    pvZoom = Math.min(4, Math.max(0.25, z));
    const frame = document.getElementById('pvFrame');
    const img   = document.getElementById('pvImage');
    const showingImg = img && !img.classList.contains('is-hidden');
    const target = showingImg ? img : frame;
    if (target) {
      target.style.transformOrigin = showingImg ? 'center center' : 'top left';
      target.style.transform = `scale(${pvZoom})`;
      if (showingImg) img.style.cursor = pvZoom > 1 ? 'zoom-out' : 'zoom-in';
    }
    const label = document.getElementById('pvZoomLabel');
    if (label) label.textContent = `${Math.round(pvZoom * 100)}%`;
  }

  // Sur un contenu même-origine (image, texte…), on écoute aussi dans l'iframe
  // elle-même : sans ça, un pincement fait directement au-dessus du document
  // n'atteint jamais le conteneur parent (l'iframe capte ses propres events).
  function wireInnerPvZoom(frame) {
    try {
      const doc = frame.contentDocument;
      if (!doc) return;
      doc.addEventListener('wheel', (e) => {
        if (!e.ctrlKey) return; // pincement trackpad ou Ctrl+molette
        e.preventDefault();
        setPvZoom(pvZoom - e.deltaY * 0.01);
      }, { passive: false });
      doc.addEventListener('gesturestart', (e) => { e.preventDefault(); pvGestureStart = pvZoom; });
      doc.addEventListener('gesturechange', (e) => { e.preventDefault(); setPvZoom(pvGestureStart * e.scale); });
    } catch (err) {
      // Contenu non accessible (ex. lecteur PDF natif) : son propre zoom prend le relais.
    }
  }

  function initPreviewZoom() {
    const paneBody = document.querySelector('#preview .pane-body');
    const frame = document.getElementById('pvFrame');

    document.getElementById('pvZoomIn')?.addEventListener('click', () => setPvZoom(pvZoom + 0.1));
    document.getElementById('pvZoomOut')?.addEventListener('click', () => setPvZoom(pvZoom - 0.1));
    document.getElementById('pvZoomReset')?.addEventListener('click', () => setPvZoom(1));

    // Tap/clic sur l'image : zoom rapide (utile sur Android, qui n'a pas le
    // pincement natif de Safari capté plus bas via gesturestart/gesturechange).
    document.getElementById('pvImage')?.addEventListener('click', () => {
      setPvZoom(pvZoom > 1 ? 1 : 2.5);
    });

    // Pincement trackpad (Chrome/Firefox/Edge envoient un wheel + ctrlKey)
    paneBody?.addEventListener('wheel', (e) => {
      if (!e.ctrlKey) return;
      e.preventDefault();
      setPvZoom(pvZoom - e.deltaY * 0.01);
    }, { passive: false });

    // Pincement natif (Safari)
    paneBody?.addEventListener('gesturestart', (e) => { e.preventDefault(); pvGestureStart = pvZoom; });
    paneBody?.addEventListener('gesturechange', (e) => { e.preventDefault(); setPvZoom(pvGestureStart * e.scale); });

    frame?.addEventListener('load', () => wireInnerPvZoom(frame));
  }


  // ---------- Omnibar (UI & bindings) ----------
  function initOmni() {
    const bar   = $('#omniBar');
    const panel = $('#omniPanel');
    const input = $('#omniInput');

    // bascule ouverture/fermeture du panneau de filtres
    bar?.addEventListener('click', (e) => {
      if (e.target === input) return; // ne replie pas si on clique dans l'input
      const expanded = bar.getAttribute('aria-expanded') === 'true';
      bar.setAttribute('aria-expanded', String(!expanded));
      panel?.classList.toggle('open', !expanded);
    });
    // accessibilité clavier (Entrée/Espace) quand la barre elle-même est focus
    bar?.addEventListener('keydown', (e) => {
      if (e.target !== bar) return; // ne pas intercepter la saisie dans l'input
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        bar.click();
      }
    });

    // texte de recherche : filtre en direct à chaque frappe
    input?.addEventListener('input', (e) => {
      STATE.term = normalizeText(e.target.value);
      dt.draw();
    });
    // Entrée dans le champ : lance/confirme la recherche sans rien soumettre
    input?.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      e.stopPropagation();
      STATE.term = normalizeText(input.value);
      dt.draw();
    });

    // filtres
    $('#fltType')?.addEventListener('change', (e) => {
      STATE.type = normalizeText(e.target.value);
      dt.draw();
    });
    $('#fltDeposant')?.addEventListener('input', (e) => {
      STATE.deposant = normalizeText(e.target.value);
      dt.draw();
    });
    $('#fltApt')?.addEventListener('change', (e) => {
      STATE.apt = normalizeText(e.target.value);
      dt.draw();
    });
    $('#fltOcrOnly')?.addEventListener('change', (e) => {
      STATE.ocrOnly = !!e.target.checked;
      dt.draw();
    });
    $('#fltUnread')?.addEventListener('change', (e) => {
      STATE.unreadOnly = !!e.target.checked;
      dt.draw();
      renderChips();
    });
    $('#fltReset')?.addEventListener('click', () => {
      STATE.term = ''; STATE.type = ''; STATE.deposant = '';
      STATE.apt = ''; STATE.from = null; STATE.to = null;
      STATE.ocrOnly = false; STATE.unreadOnly = false;   // ⬅️ NEW

      // ... tes resets existants ...
      const u = $('#fltUnread'); if (u) u.checked = false;

      dt.search(''); dt.columns().search(''); dt.draw();
    });



    // Datepicker (Flatpickr en mode range)
    const fp = window.flatpickr?.('#fltDateRange', {
      mode: 'range',
      dateFormat: 'd/m/Y',
      locale: { firstDayOfWeek: 1 },
      onChange: (_dates, str) => {
        const parts = str.split('to').join('-').split('-').map(s => s.trim()).filter(Boolean);
        const [d1, d2] = parts;
        STATE.from = d1 ? parseFR(d1) : null;
        STATE.to   = d2 ? parseFR(d2) : null;
        dt.draw();
      }
    });

    // reset
    $('#fltReset')?.addEventListener('click', () => {
      STATE.term = ''; STATE.type = ''; STATE.deposant = '';
      STATE.apt = ''; STATE.from = null; STATE.to = null; STATE.ocrOnly = false;

      if (input) input.value = '';
      const t = $('#fltType'); if (t) t.value = '';
      const d = $('#fltDeposant'); if (d) d.value = '';
      const a = $('#fltApt'); if (a) a.value = '';
      const o = $('#fltOcrOnly'); if (o) o.checked = false;
      if (fp && fp.clear) fp.clear();

      dt.search(''); dt.columns().search(''); dt.draw();
    });

    // suppression d’une chip -> on nettoie l’état + l’UI correspondante
    $('#activeChips')?.addEventListener('click', (e)=>{
      const btn = e.target.closest('.x'); if (!btn) return;
      const chip = btn.closest('.chip'); if (!chip) return;
      const key = chip.dataset.key;

      switch (key) {
        case 'term': STATE.term = ''; $('#omniInput').value = ''; break;
        case 'type': STATE.type = ''; $('#fltType').value = ''; break;
        case 'deposant': STATE.deposant = ''; $('#fltDeposant').value = ''; break;
        case 'apt': STATE.apt = ''; $('#fltApt').value = ''; break;
        case 'date':
          STATE.from = null; STATE.to = null;
          document.querySelector('#fltDateRange')?._flatpickr?.clear();
          break;
        case 'ocrOnly':
          STATE.ocrOnly = false; const o = $('#fltOcrOnly'); if (o) o.checked = false; break;
        case 'unread':                                           // ⬅️ NEW
          STATE.unreadOnly = false; const u = $('#fltUnread'); if (u) u.checked = false; break;
      }
      dt.draw();
      renderChips();
    });

    // Restaure la recherche / les filtres / la pagination si on revient
    // depuis la fiche d'un document (bouton "Fermer" ou action "Voir").
    restoreListState(fp);
  }

  const LIST_STATE_KEY = 'documentsListState';

  // Appelée juste avant de naviguer vers document.php
  function saveListState() {
    try {
      const page = dt ? dt.page() : 0;
      sessionStorage.setItem(LIST_STATE_KEY, JSON.stringify({
        term: $('#omniInput')?.value || '',
        type: $('#fltType')?.value || '',
        deposant: $('#fltDeposant')?.value || '',
        unread: !!$('#fltUnread')?.checked,
        dateFrom: STATE.from ? STATE.from.toISOString() : null,
        dateTo: STATE.to ? STATE.to.toISOString() : null,
        page
      }));
    } catch { /* sessionStorage indisponible : tant pis, pas bloquant */ }
  }

  // Appelée au chargement de documents.php pour ré-appliquer l'état précédent
  function restoreListState(fp) {
    let s;
    try {
      const raw = sessionStorage.getItem(LIST_STATE_KEY);
      if (!raw) return;
      s = JSON.parse(raw);
    } catch { return; }
    if (!s) return;

    const input = $('#omniInput');
    const fltTypeEl = $('#fltType');
    const fltDeposantEl = $('#fltDeposant');
    const fltUnreadEl = $('#fltUnread');

    if (s.term) { if (input) input.value = s.term; STATE.term = normalizeText(s.term); }
    if (s.type) { if (fltTypeEl) fltTypeEl.value = s.type; STATE.type = normalizeText(s.type); }
    if (s.deposant) { if (fltDeposantEl) fltDeposantEl.value = s.deposant; STATE.deposant = normalizeText(s.deposant); }
    if (s.unread) { if (fltUnreadEl) fltUnreadEl.checked = true; STATE.unreadOnly = true; }
    if (s.dateFrom || s.dateTo) {
      const dates = [s.dateFrom ? new Date(s.dateFrom) : null, s.dateTo ? new Date(s.dateTo) : null].filter(Boolean);
      if (fp?.setDate) fp.setDate(dates, true); // déclenche onChange -> STATE.from/to + dt.draw()
    }

    const hasActiveFilters = !!(s.term || s.type || s.deposant || s.unread || s.dateFrom || s.dateTo);
    if (hasActiveFilters) {
      $('#omniBar')?.setAttribute('aria-expanded', 'true');
      $('#omniPanel')?.classList.add('open');
    }

    dt.draw();
    renderChips();

    if (typeof s.page === 'number' && s.page > 0) {
      const maxPage = Math.max(0, (dt.page.info().pages || 1) - 1);
      dt.page(Math.min(s.page, maxPage)).draw(false);
    }
  }


function renderChips() {
  const host = $('#activeChips'); if (!host) return;
  host.innerHTML = '';
  const addChip = (key, label, valueShown = null) => {
    const chip = document.createElement('span');
    chip.className = 'chip';
    chip.dataset.key = key;
    chip.innerHTML = `${label}${valueShown ? ` : <strong>${valueShown}</strong>` : ''} <span class="x" title="Retirer">×</span>`;
    host.appendChild(chip);
  };

  if (!isEmpty(STATE.term))     addChip('term', 'Recherche', STATE.term);
  if (!isEmpty(STATE.type))     addChip('type', 'Type', STATE.type);
  if (!isEmpty(STATE.deposant)) addChip('deposant', 'Déposé par', STATE.deposant);
  if (!isEmpty(STATE.apt))      addChip('apt', 'Appartement', STATE.apt);
  if (STATE.from || STATE.to) {
    const fr = (d)=> `${String(d.getDate()).padStart(2,'0')}/${String(d.getMonth()+1).padStart(2,'0')}/${d.getFullYear()}`;
    const label = `${STATE.from?fr(STATE.from):'…'} → ${STATE.to?fr(STATE.to):'…'}`;
    addChip('date', 'Période', label);
  }
  if (STATE.ocrOnly)   addChip('ocrOnly', 'OCR', 'Oui');
  if (STATE.unreadOnly) addChip('unread', 'Non lus', 'Oui');   // ⬅️ NEW
}




  // ---------- UX table (preview, menu, bulk) ----------
  function initTableUX() {
    const table = $('#docsTable');
    const bulkBtn = $('#bulkDelete');

    // check all / bulk
    $('#checkAll')?.addEventListener('change', (e) => {
      $$('#docsTable tbody .row-check').forEach(cb => { cb.checked = e.target.checked; });
      bulkBtn.disabled = !$$('#docsTable tbody .row-check:checked').length;
    });
    table?.addEventListener('change', (e) => {
      if (e.target.classList.contains('row-check')) {
        bulkBtn.disabled = !$$('#docsTable tbody .row-check:checked').length;
      }
    });

    // ouverture au clic sur une ligne (hors checkbox / menu)
  table?.addEventListener('click', (e) => {
    const tr = e.target.closest('tr');
    if (!tr || e.target.closest('input[type="checkbox"]') || e.target.closest('.action-toggle')) return;
    showPreviewForRow(tr);
  });

  // fermeture via la croix
  document.getElementById('pvClose')?.addEventListener('click', (e) => {
    e.preventDefault();
    hidePreview();
  });

  // fermeture en cliquant ailleurs sur la page
  document.addEventListener('click', (e) => {
    const prev = document.getElementById('preview');
    if (!prev || prev.classList.contains('is-hidden')) return;
    if (e.target.closest('#preview')) return;               // clic dans l'aperçu lui-même
    if (e.target.closest('#docsTable tbody tr')) return;     // une ligne : ouvre/actualise déjà l'aperçu
    if (e.target.closest('.action-toggle, #floatingMenu')) return; // menu contextuel ⋮
    if (e.target.closest('#addModal')) return;               // modale d'ajout de document
    hidePreview();
  });


    // menu 3 points flottant
    const floating = $('#floatingMenu'), actionList = $('#actionList');
    let currentTr = null;

    document.body.addEventListener('click', (e) => {
      const btn = e.target.closest('.action-toggle');
      if (btn) {
        e.preventDefault();
        currentTr = btn.closest('tr');
        const r = btn.getBoundingClientRect();
        floating.style.top  = `${window.scrollY + r.bottom + 6}px`;
        floating.style.left = `${window.scrollX + r.left - 140}px`;

        const exist = actionList.querySelector('[data-action="ocr"]');
        if (exist) exist.remove();
        if (IS_ADMIN) {
          const li = document.createElement('li');
          li.className = 'list-group-item action';
          li.dataset.action = 'ocr';
          li.innerHTML = '<i class="fa-solid fa-arrows-rotate me-2"></i>Relancer l\'OCR';
          actionList.appendChild(li);
        }
        floating.style.display = 'block';
        return;
      }
      if (!e.target.closest('#floatingMenu')) floating.style.display = 'none';
    });

    actionList?.addEventListener('click', (e) => {
      const a = e.target.closest('.action'); if (!a || !currentTr) return;
      const action = a.dataset.action;
      const id = currentTr.dataset.id, file = currentTr.dataset.file, name = currentTr.dataset.name;
      if (action === 'view')       { saveListState(); window.location.href = `document.php?id=${encodeURIComponent(id)}`; }
      else if (action === 'download') downloadFile(file, name);
      else if (action === 'delete')   deleteDoc(id, currentTr);
      else if (action === 'ocr')      relanceOCR(id, file);
      floating.style.display = 'none';
    });
  }

const PV_IMG_EXT = ['jpg','jpeg','png','gif','bmp','webp','tif','tiff'];

function showPreviewForRow(tr){
    const grid  = document.getElementById('grid');
    const prev  = document.getElementById('preview');
    const frame = document.getElementById('pvFrame');
    const img   = document.getElementById('pvImage');

    const file  = tr.dataset.file;
    const name  = tr.dataset.name;
    const docId = tr.dataset.id;
    const info  = `${tr.dataset.type} • ${tr.dataset.deposer} • ${formatFR(tr.dataset.date)}`;

    document.getElementById('pvName').textContent = name || '(sans nom)';
    document.getElementById('pvInfo').textContent = info;
    setPvZoom(1); // repart à 100% à chaque nouveau document

    // actions barre
    const pvOpen     = document.getElementById('pvOpen');
    const pvDownload = document.getElementById('pvDownload');

    if (pvOpen) {
      pvOpen.onclick = () => { saveListState(); window.location.href = `document.php?id=${encodeURIComponent(docId)}`; };
      pvOpen.disabled = false;
    }
    if (pvDownload) {
      pvDownload.onclick = () => downloadFile(file, name);
      pvDownload.disabled = !file;
    }

    // Les photos sont affichées via <img> (mise à l'échelle dans l'espace
    // dispo) plutôt que chargées dans l'iframe comme une page : un document
    // HTML image brut n'y est pas redimensionné, donc sur mobile on ne
    // voyait que le coin haut-gauche de la photo en taille réelle.
    const ext = String((name || file || '').split('.').pop() || '').toLowerCase();
    const isImage = PV_IMG_EXT.includes(ext);

    // 🔔 Marquer "lu" quand la preview est réellement chargée (avec fallback)
    if (frame && img && docId && file) {
      const url = file.startsWith('/') ? file : '/' + file;

      // Fallback au cas où l’event 'load' ne se déclenche pas (plugin PDF lent, etc.)
      const fallback = setTimeout(() => {
        markViewed(docId);
        tr.classList.add('is-read');
        tr.dataset.read = '1';
      }, 1500);
      const onLoaded = () => {
        clearTimeout(fallback);
        markViewed(docId);
        tr.classList.add('is-read');
        tr.dataset.read = '1';
      };

      if (isImage) {
        frame.classList.add('is-hidden');
        frame.src = '';
        img.classList.remove('is-hidden');
        // Important : poser le listener AVANT d'affecter le src
        img.addEventListener('load', onLoaded, { once:true });
        img.src = url;
      } else {
        img.classList.add('is-hidden');
        img.src = '';
        frame.classList.remove('is-hidden');
        frame.addEventListener('load', onLoaded, { once:true });
        frame.src = url;
      }
    } else if (frame) {
      img?.classList.add('is-hidden');
      frame.classList.remove('is-hidden');
      frame.src = file ? (file.startsWith('/') ? file : '/' + file) : '';
    }

    const wasHidden = prev?.classList.contains('is-hidden');
    prev?.classList.remove('is-hidden');
    document.body.classList.add('preview-open');
    if (wasHidden) {
      // Force un reflow avant d'ajouter la classe qui déclenche la transition
      // d'entrée, sinon le navigateur applique l'état final sans animer.
      void prev?.offsetHeight;
      requestAnimationFrame(() => requestAnimationFrame(() => grid?.classList.add('has-preview')));
    } else {
      grid?.classList.add('has-preview'); // déjà ouverte : on ne rejoue pas l'anim, juste le contenu change
    }
  }



  function downloadFile(path, name) {
    if (!path) return Swal.fire('Erreur', 'Fichier introuvable.', 'error');
    const a = document.createElement('a');
    a.href = path.startsWith('/') ? path : '/' + path;
    a.download = name || '';
    document.body.appendChild(a); a.click(); a.remove();
    Swal.fire({ toast:true, position:'top-right', icon:'success', title:'Téléchargement démarré', showConfirmButton:false, timer:1700 });
  }
  function deleteDoc(id, tr) {
    Swal.fire({ title:'Supprimer ce document ?', icon:'warning', showCancelButton:true, confirmButtonText:'Oui' })
      .then(res => {
        if (!res.isConfirmed) return;
        window.jQuery.post('delete_document.php', { document_id:id }, (resp) => {
          if (resp && resp.success) {
            window.jQuery('#docsTable').DataTable().row(tr).remove().draw();
            Swal.fire('Supprimé', 'Le document a été supprimé.', 'success');
          } else {
            Swal.fire('Erreur', 'Impossible de supprimer.', 'error');
          }
        }, 'json');
      });
  }
  async function relanceOCR(id, file) {
    const path = String(file || '');
    const isImg = /\.(jpe?g|png|gif|bmp|webp|tiff?)$/i.test(path);
    const fx = window.OcrFx?.open({ image: isImg ? '/' + path.replace(/^\/+/, '') : null, expectedSeconds: isImg ? 8 : 5 });
    const minShow = new Promise(r => setTimeout(r, 2400));
    try {
      const r = await fetch('relancer_ocr.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ document_id: id })
      });
      const j = await r.json().catch(() => null);
      await minShow;
      if (!j?.success) throw new Error(j?.error || `Le serveur a répondu ${r.status}`);
      if (!fx) return Swal.fire('Succès', `OCR terminé (${j.chars} caractères).`, 'success');
      const choice = await fx.success(j);
      if (choice === 'view') window.location.href = `document.php?id=${encodeURIComponent(id)}#ocr`;
    } catch (err) {
      await minShow;
      const msg = err instanceof Error ? err.message : String(err);
      fx ? fx.error(msg) : Swal.fire('Erreur', msg, 'error');
    }
  }

  // ---------- Upload (drag & drop + facture OCR) ----------
  function initUpload() {
    const dz = $('#dropzone'), input = $('#document'), browse = $('#browseBtn'), fname = $('#fileName');
    if (!dz || !input) return;

    const upWrap = document.getElementById('uploadPreview');
    const upStage = document.getElementById('upStage');
    const upEmpty = document.getElementById('upEmpty');
    const upImg = document.getElementById('upImg');
    const upFrame = document.getElementById('upFrame');
    const upZoomOut = document.getElementById('upZoomOut');
    const upZoomIn = document.getElementById('upZoomIn');
    const upZoomReset = document.getElementById('upZoomReset');
    const upZoomLabel = document.getElementById('upZoomLabel');
    let upZoom = 1;
    let upUrl = '';

    function setZoom(z){
      upZoom = Math.min(3, Math.max(0.5, z));
      if (upStage) upStage.style.overflow = 'auto';
      if (upImg && !upImg.classList.contains('is-hidden')){
        upImg.style.transform = `scale(${upZoom})`;
      }
      if (upFrame && !upFrame.classList.contains('is-hidden')){
        upFrame.style.transform = `scale(${upZoom})`;
        upFrame.style.transformOrigin = 'top left';
      }
      if (upZoomLabel) upZoomLabel.textContent = `${Math.round(upZoom*100)}%`;
    }

    function clearPreview(){
      if (upUrl) { URL.revokeObjectURL(upUrl); upUrl = ''; }
      if (upImg) { upImg.src = ''; upImg.classList.add('is-hidden'); upImg.style.transform = ''; }
      if (upFrame) { upFrame.src = ''; upFrame.classList.add('is-hidden'); upFrame.style.transform = ''; }
      upStage?.classList.add('is-hidden');
      if (upStage) upStage.style.overflow = 'auto';
      if (upEmpty) upEmpty.style.display = 'block';
      upWrap?.classList.add('is-hidden');
      if (upWrap) upWrap.style.display = 'none';
      dz?.classList.remove('is-hidden');
      setZoom(1);
    }

    function showPreview(file){
      clearPreview();
      if (!file) return;

      const type = (file.type || '').toLowerCase();
      const name = (file.name || '').toLowerCase();
      const isPdf = type.includes('pdf') || name.endsWith('.pdf');
      const isImg = type.startsWith('image/') || /\.(png|jpe?g|gif|webp|bmp|tiff?)$/.test(name);

      upUrl = URL.createObjectURL(file);
      if (isImg && upImg){
        upImg.src = upUrl;
        upImg.classList.remove('is-hidden');
      } else if (isPdf && upFrame){
        upFrame.src = upUrl;
        upFrame.classList.remove('is-hidden');
      } else if (upFrame){
        upFrame.src = upUrl;
        upFrame.classList.remove('is-hidden');
      }

      upStage?.classList.remove('is-hidden');
      if (upStage) upStage.style.overflow = 'auto';
      if (upEmpty) upEmpty.style.display = 'none';
      upWrap?.classList.remove('is-hidden');
      if (upWrap) upWrap.style.display = '';
      dz?.classList.add('is-hidden');
      setZoom(1);
    }

    upZoomOut?.addEventListener('click', () => setZoom(upZoom - 0.1));
    upZoomIn?.addEventListener('click', () => setZoom(upZoom + 0.1));
    upZoomReset?.addEventListener('click', () => setZoom(1));

    const addModal = document.getElementById('addModal');
    addModal?.addEventListener('hidden.bs.modal', () => {
      clearPreview();
      if (fname) fname.textContent = 'Aucun fichier sélectionné';
    });
    clearPreview();

    browse?.addEventListener('click', () => input.click());
    dz.addEventListener('click', (e) => { if (!e.target.classList.contains('link')) input.click(); });

    ['dragenter','dragover'].forEach(ev => dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.add('drag'); }));
    ['dragleave','drop'].forEach(ev => dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.remove('drag'); }));
    dz.addEventListener('drop', (e) => {
      if (e.dataTransfer.files?.length) {
        input.files = e.dataTransfer.files;
        fname.textContent = input.files[0].name;
        showPreview(input.files[0]);
      }
    });
    input.addEventListener('change', () => {
      if (input.files?.length) {
        fname.textContent = input.files[0].name;
        showPreview(input.files[0]);
      } else {
        fname.textContent = 'Aucun fichier sélectionné';
        clearPreview();
      }
    });

    const typeSel = $('#document_type'), sw = $('#imputer_copro');
    const newTypeWrap = $('#newTypeWrap');
    const newTypeInput = $('#new_type_name');
    const emetteurInput = $('#facture_emetteur');

    function getTypeLabel(){
      if (!typeSel) return '';
      if (typeSel.value === '__new__') return (newTypeInput?.value || '').trim().toLowerCase();
      return (typeSel.options[typeSel.selectedIndex]?.text || '').trim().toLowerCase();
    }

    function syncTypeUI(){
      const isNew = typeSel?.value === '__new__';
      if (newTypeWrap) newTypeWrap.classList.toggle('d-none', !isNew);
      if (newTypeInput) newTypeInput.required = !!isNew;

      const label = getTypeLabel();
      const isFacture = label === 'facture';
      $('#facture_section').classList.toggle('d-none', !isFacture);
      if (!isFacture) { $('#facture_details').classList.add('d-none'); if (sw) sw.checked = false; }
      if (isFacture && emetteurInput?.value) applyImputationRule(emetteurInput.value);
    }

    typeSel?.addEventListener('change', syncTypeUI);
    newTypeInput?.addEventListener('input', syncTypeUI);
    syncTypeUI();
    emetteurInput?.addEventListener('input', () => {
      if (emetteurInput?.value) applyImputationRule(emetteurInput.value);
    });
    sw?.addEventListener('change', () => {
      if (sw.checked) {
        $('#facture_details').classList.remove('d-none');
        const file = input.files?.[0];
        if (!file) {
          Swal.fire('Info', 'Sélectionnez d’abord un fichier.', 'info');
          sw.checked = false;
          $('#facture_details').classList.add('d-none');
          return;
        }
        analyzeOCR(file);
      } else {
        $('#facture_details').classList.add('d-none');
      }
    });

    // validation soumission
    $('#uploadForm')?.addEventListener('submit', (e) => {
      const hasType = !!$('#document_type')?.value;
      const hasFile = !!input.files?.length;
      const needsNewType = $('#document_type')?.value === '__new__';
      const newTypeVal = ($('#new_type_name')?.value || '').trim();
      const aptInputs = $$('#uploadForm input[name="apartments[]"]');
      const hasApt = aptInputs.length === 0 ? true : aptInputs.some(inp => inp.checked || inp.type === 'hidden');
      const aptError = $('#aptError');
      if (aptError) aptError.classList.toggle('d-none', hasApt);
      if (!hasType || !hasFile || !hasApt || (needsNewType && !newTypeVal)) {
        e.preventDefault();
        const msg = (needsNewType && !newTypeVal)
          ? 'Saisissez un nom pour le nouveau type.'
          : 'Complétez le formulaire avant envoi.';
        Swal.fire('Champs manquants', msg, 'warning');
      }
    });
  }

  function analyzeOCR(file) {
    const fd = new FormData(); fd.append('file', file);
    Swal.fire({ title:'Analyse OCR…', allowOutsideClick:false, didOpen:()=>Swal.showLoading() });
    window.jQuery.ajax({
      url: "http://192.168.1.45:5001/extract-ocr",
      method: 'POST',
      data: fd, processData:false, contentType:false,
      success: (resp) => {
        if (resp?.emetteur) $('#facture_emetteur').value = resp.emetteur;
        if (resp?.date) {
          const m = String(resp.date).match(/(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})/);
          if (m) {
            const dd = m[1].padStart(2, '0');
            const mm = m[2].padStart(2, '0');
            const yyyy = m[3].length === 2 ? ('20' + m[3]) : m[3];
            $('#facture_date').value = `${yyyy}-${mm}-${dd}`;
          }
        }
        if (resp?.montant_value !== undefined && resp?.montant_value !== null) {
          const n = Number(resp.montant_value);
          if (!Number.isNaN(n)) $('#facture_montant').value = n.toFixed(2);
        } else if (resp?.montant !== undefined && resp?.montant !== null && String(resp.montant).toLowerCase() !== 'non détecté') {
          const raw = String(resp.montant);
          const cleaned = raw.replace(/\s+/g, '').replace(/[€$]/g, '').replace(/EUR|EURO|EUROS/gi, '');
          const match = cleaned.match(/([0-9]+(?:[.,][0-9]{2})?)/);
          const n = match ? Number(match[1].replace(',', '.')) : Number(cleaned.replace(',', '.'));
          if (!Number.isNaN(n)) $('#facture_montant').value = n.toFixed(2);
        }

        if (resp?.emetteur) {
          applyImputationRule(resp.emetteur);
        }

        const payload = {
          emetteur: $('#facture_emetteur').value,
          date_facture: $('#facture_date').value,
          montant: $('#facture_montant').value
        };
        window.jQuery.post('ajouter_facture.php', payload, () => {}, 'json');
        Swal.fire('Analyse terminée', 'Données extraites.', 'success');
      },
      error: (xhr) => Swal.fire('Erreur', 'Impossible d’extraire les données OCR : ' + (xhr.responseText || ''), 'error')
    });
  }

  // ---------- Bulk group ----------
  function initBulk() {
    $('#bulkDelete')?.addEventListener('click', () => {
      const ids = $$('#docsTable tbody .row-check:checked').map(cb => cb.closest('tr').dataset.id);
      if (!ids.length) return;
      Swal.fire({ title:`Supprimer ${ids.length} document(s) ?`, icon:'warning', showCancelButton:true, confirmButtonText:'Oui' }).then(res => {
        if (!res.isConfirmed) return;
        (async () => {
          for (const id of ids) {
            await new Promise(ok => window.jQuery.post('delete_document.php', { document_id:id }, () => ok(), 'json'));
            const tr = $(`#docsTable tbody tr[data-id="${CSS.escape(id)}"]`);
            if (tr) window.jQuery('#docsTable').DataTable().row(tr).remove().draw();
          }
          $('#bulkDelete').disabled = true;
          Swal.fire('Supprimé', 'Sélection supprimée.', 'success');
        })();
      });
    });
  }

  // ---------- Anim légère (optionnelle) ----------
  function mountGSAP() {
    if (!window.gsap) return;
    window.gsap.from('.omni', { opacity:0, y:10, duration:.45 });
    window.gsap.from('.table-card', { opacity:0, y:12, duration:.45, delay:.05 });
    window.gsap.from('.preview', { opacity:0, y:12, duration:.45, delay:.1 });
  }

  // ---------- boot ----------
  const onReady = (fn) => (document.readyState !== 'loading') ? fn() : document.addEventListener('DOMContentLoaded', fn);
  // Une init qui plante ne doit pas empêcher les suivantes de s'exécuter
  // (sinon un souci isolé, ex. dans initUpload, casse aussi le menu ⋮ ou la recherche).
  const safeInit = (fn) => { try { fn(); } catch (err) { console.error(`[documents.js] ${fn.name || 'init'} a échoué:`, err); } };
  onReady(() => {
    safeInit(initTable);
    safeInit(initOmni);
    safeInit(initTableUX);
    safeInit(initPreviewZoom);
    safeInit(initUpload);
    safeInit(initBulk);
    safeInit(mountGSAP);

    // Auto-activate "Non lus" si présent dans l’URL
    const qs = new URLSearchParams(location.search);
    if (qs.get('unread') === '1') {
      STATE.unreadOnly = true;
      const u = document.getElementById('fltUnread'); if (u) u.checked = true;
      dt.draw();
      renderChips();
      // rendre le filtre "visible"
      const bar = document.getElementById('omniBar');
      const panel = document.getElementById('omniPanel');
      bar?.setAttribute('aria-expanded','true');
      panel?.classList.add('open');
    }
  });

})();
