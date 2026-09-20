/* funds_wizard.js — assistant d'appel de fonds (propre, sans conflit jQuery) */
(() => {
  'use strict';

  /* ----------------------- Helpers DOM & utils ----------------------- */
  const $q  = (sel, root = document) => root.querySelector(sel);
  const $$q = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const jq  = window.jQuery; // alias explicite jQuery

  const fmtDate = d => (d ? new Date(d).toLocaleDateString('fr-FR') : '—');
  const escapeHtml = s =>
    String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  const debounce = (fn, ms = 250) => {
    let t; return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
  };

  /* ----------------------- Sélecteurs de date (flatpickr) ----------------------- */
  const DATE_FIELD_IDS = ['start', 'end', 'due', 'waterDate', 'lastWaterStart', 'lastWaterEnd', 'targetDate'];
  const DATE_PICKERS = {};
  function initDatePickers(){
    if (!window.flatpickr) return;
    flatpickr.localize(flatpickr.l10ns.fr);
    DATE_FIELD_IDS.forEach(id => {
      const el = $q('#' + id);
      if (el) DATE_PICKERS[id] = flatpickr(el, { dateFormat: 'Y-m-d', altInput: true, altFormat: 'j F Y', allowInput: true });
    });
  }
  // Affecte la valeur d'un champ date en gardant l'affichage flatpickr synchronisé
  // (nécessaire car flatpickr ne détecte pas une simple affectation `el.value = ...`).
  function setDateValue(id, value){
    const el = $q('#' + id);
    if (!el) return;
    el.value = value || '';
    if (DATE_PICKERS[id]) DATE_PICKERS[id].setDate(value || null, false);
  }

  const URL_PARAMS = new URLSearchParams(window.location.search);
  const PERIOD_PARAM = Number(URL_PARAMS.get('period_id') || '0') || 0;

  const API = {
    listInvoices : 'api/factures_list.php',       // GET  period_id
    updateInvoice: 'api/facture_update.php',      // POST id, poste, include
    waterStatus  : 'api/water_readings_status.php', // GET
    waterSave    : 'api/water_readings_save.php',   // POST date, readings[]
    docsSearch   : 'api/documents_search.php',    // GET q, type_id
    callPdf      : 'api/fund_call_pdf.php',       // POST period_id, apartment_id
    emailQueue   : 'api/email_queue.php',         // POST receivers, subject, body, document_id
    createPeriod : 'api/period_create_or_get.php',// POST label,start,end,due
    periodGet    : 'api/period_get.php',          // GET id
    lockPeriod   : 'api/period_lock.php'          // POST period_id
  };

  /* ---------------------------- State ---------------------------- */
  let STEP = 1;
  let PERIOD_ID = null;
  let SELECTED_COUNT = 0;
  let WATER_PCT = 10;
  // Par défaut on construit un prévisionnel basé sur l'année précédente
  let INVOICE_SOURCE = 'prev'; // 'current' | 'prev'
  let CALL_PREVIEW = null;
  let INVOICES = [];
  let SELECTED_IDX = -1;

  /* ---------------------- URL prefill (sem/year) ---------------------- */
  (function prefillFromURL(){
    if (PERIOD_PARAM) return;
    const sem  = (URL_PARAMS.get('sem')  || '').toUpperCase();  // 'S1'/'S2'
    const year =  URL_PARAMS.get('year');

    if (sem === 'S1' || sem === 'S2') {
      $$q('.seg-btn').forEach(b => b.classList.toggle('active', b.dataset.sem === sem));
    }
    if (year && $q('#year')) $q('#year').value = year;
  })();

  /* ---------------------- Progress / navigation ---------------------- */
  function updateProgress(){
    const pct = ((STEP - 1) / 3) * 100; // 4 steps -> 0..100
    const bar = $q('#bar');
    if (bar) bar.style.width = `${pct}%`;
    $$q('.dot').forEach(d => d.classList.toggle('active', Number(d.dataset.step) <= STEP));
  }

  function go(step){
    STEP = Math.max(1, Math.min(4, step));
    $$q('.step').forEach(s => {
      const active = Number(s.dataset.step) === STEP;
      s.classList.toggle('show', active);
      s.setAttribute('aria-hidden', active ? 'false' : 'true');
    });
    updateProgress();
    summarize();
  }

  // boutons next/prev + clavier + dots
  function bindStepNavigation(){
    $$q('.next').forEach(b => b.addEventListener('click', () => go(STEP + 1)));
    $$q('.prev').forEach(b => b.addEventListener('click', () => go(STEP - 1)));
    document.addEventListener('keydown', e => {
      if (e.key === 'ArrowRight') go(STEP + 1);
      if (e.key === 'ArrowLeft')  go(STEP - 1);
    });
    $$q('.dot').forEach(d => d.addEventListener('click', () => go(Number(d.dataset.step))));
  }

  /* -------------------------- Autosave UI -------------------------- */
  let saveTimer;
  function autosaving(isSaving){
    const icon = $q('#autosave .spin');
    const txt  = $q('#autosave .txt');
    if (!icon || !txt) return;
    icon.classList.toggle('hidden', !isSaving);
    txt.textContent = isSaving ? 'Enregistrement…' : 'Enregistré';
    clearTimeout(saveTimer);
    if (!isSaving) saveTimer = setTimeout(() => { txt.textContent = 'À jour'; }, 1200);
  }

  /* --------------------------- STEP 1 --------------------------- */
  function prefillPeriod(){
    const y   = Number($q('#year')?.value) || (new Date()).getFullYear();
    const sem = $q('.seg-btn.active')?.dataset.sem || 'S1';

    let start, end, due, label = `Appel ${sem} ${y}`;
    if (sem === 'S2') { start = `${y}-06-01`; end = `${y}-12-31`; due = `${y}-05-31`; }
    else {              start = `${y}-01-01`; end = `${y}-05-31`; due = `${y-1}-11-30`; }

    if ($q('#label')) $q('#label').value = label;
    setDateValue('start', start);
    setDateValue('end', end);
    setDateValue('due', due);

    reflectMini();
    summarize();
  }

  function reflectMini(){
    const label = $q('#label')?.value || '—';
    const start = $q('#start')?.value;
    const end   = $q('#end')?.value;
    const due   = $q('#due')?.value;

    if ($q('#miniLabel')) $q('#miniLabel').textContent = label;
    if ($q('#miniRange')) $q('#miniRange').textContent = (start && end) ? `${fmtDate(start)} → ${fmtDate(end)}` : '—';
    if ($q('#miniDue'))   $q('#miniDue').textContent   = due ? fmtDate(due) : '—';
  }

  function bindStep1(){
    $q('#prefill')?.addEventListener('click', prefillPeriod);
    $$q('.seg-btn').forEach(b => b.addEventListener('click', () => {
      $$q('.seg-btn').forEach(x => x.classList.remove('active'));
      b.classList.add('active');
      prefillPeriod();
    }));

    ['year','label','start','end','due'].forEach(id => {
      const el = $q('#' + id);
      if (!el) return;
      el.addEventListener('input', reflectMini);
      el.addEventListener('change', reflectMini);
    });

    // Forcer la création de période quand on quitte l’étape 1
    $$q('.step[data-step="1"] .next').forEach(b => b.addEventListener('click', (e) => {
      e.preventDefault();
      ensurePeriod(() => go(2));
    }));
  }

  function loadPeriodFromId(id){
    if (!id) { prefillPeriod(); return; }
    jq.getJSON(API.periodGet, { id }, (res) => {
      if (!res?.success || !res?.item) { prefillPeriod(); return; }
      const p = res.item;
      PERIOD_ID = Number(p.id) || null;
      if ($q('#label')) $q('#label').value = p.label || '';
      setDateValue('start', p.start_date || '');
      setDateValue('end', p.end_date || '');
      setDateValue('due', p.due_date || '');

      if (p.start_date) {
        const y = Number(String(p.start_date).slice(0,4)) || (new Date()).getFullYear();
        if ($q('#year')) $q('#year').value = y;
        const m = Number(String(p.start_date).slice(5,7)) || 1;
        const sem = m <= 5 ? 'S1' : 'S2';
        $$q('.seg-btn').forEach(b => b.classList.toggle('active', b.dataset.sem === sem));
      }

      reflectMini();
      summarize();
    }).fail(() => {
      prefillPeriod();
    });
  }

  function ensurePeriod(done){
    if (PERIOD_ID) { done && done(); return; }

    const payload = {
      csrf : window.CSRF,
      label: $q('#label')?.value?.trim(),
      start: $q('#start')?.value,
      end  : $q('#end')?.value,
      due  : $q('#due')?.value
    };
    if (!payload.label || !payload.start || !payload.end || !payload.due) {
      alert('Complète la période avant de continuer.');
      return;
    }

    autosaving(true);
    jq.post(API.createPeriod, payload, (res) => {
      autosaving(false);
      if (res?.ok) {
        PERIOD_ID = res.period_id;
        summarize();
      } else {
        alert(res?.error || 'Création période impossible');
      }
      done && done();
    }, 'json').fail(() => {
      autosaving(false);
      alert('Création période impossible');
      done && done();
    });
  }

  /* --------------------------- STEP 2 (Eau) --------------------------- */
  function bindWaterStep(){
    const step2 = $q('.step[data-step="2"]');
    if (step2) {
      const obs = new MutationObserver(() => {
        if (step2.classList.contains('show')) loadWaterStatus();
      });
      obs.observe(step2, { attributes: true });
    }

    const today = new Date().toISOString().slice(0,10);
    setDateValue('waterDate', today);

    $q('#waterReload')?.addEventListener('click', loadWaterStatus);
    $q('#saveWaterReadings')?.addEventListener('click', saveWaterReadings);
    $q('#waterPct')?.addEventListener('change', invalidatePreview);
  }

  function loadWaterStatus(){
    const host = $q('#waterList');
    const state = $q('#waterState');
    if (!host || !state) return;
    host.innerHTML = '';

    jq.getJSON(API.waterStatus, (res) => {
      const items = res?.items || [];
      const need = (res?.needs_reading || 0) === 1;
      const last = res?.last_global ? fmtDate(res.last_global) : '—';

      state.className = `water-banner ${need ? 'danger' : 'ok'}`;
      state.innerHTML = need
        ? `<i class="fa-regular fa-triangle-exclamation"></i><strong>Relevés à faire</strong><span>Dernier relevé global : ${last}</span>`
        : `<i class="fa-regular fa-circle-check"></i><strong>Relevés à jour</strong><span>Dernier relevé global : ${last}</span>`;

      if (!items.length) {
        host.innerHTML = `<div class="empty-state small"><i class="fa-regular fa-droplet"></i><div>Aucun compteur trouvé</div></div>`;
        return;
      }

      items.forEach(it => {
        const row = document.createElement('div');
        row.className = 'water-row' + (it.needs_reading ? ' need' : '');
        const photoUrl = normalizeFileUrl(it.photo_url || '');
        const photoHtml = photoUrl
          ? `<a class="water-thumb" href="${photoUrl}" target="_blank"><img src="${photoUrl}" alt="Photo compteur"></a>`
          : `<div class="water-thumb empty"><i class="fa-regular fa-image"></i><div>Pas de photo</div></div>`;
        row.innerHTML = `
          <div class="water-apt">
            <div class="title">${escapeHtml(it.apartment_name || '')}</div>
            <div class="sub">Compteur ${escapeHtml(it.reference || '')}</div>
            <div class="sub">${escapeHtml(it.description || 'Sans description')}</div>
          </div>
          ${photoHtml}
          <div class="water-last">
            <div class="label">Dernier relevé</div>
            <div class="val">${it.last_value != null ? it.last_value : '—'} m³</div>
            <div class="date">${it.last_date ? fmtDate(it.last_date) : '—'}</div>
          </div>
          <div class="water-new">
            <label class="label">Nouveau relevé</label>
            <input class="input in-meter" type="number" step="0.01" min="0" data-id="${it.meter_id}" placeholder="m³">
          </div>
        `;
        host.appendChild(row);
      });
    }).fail(() => {
      state.className = 'water-banner danger';
      state.innerHTML = '<i class="fa-regular fa-triangle-exclamation"></i><strong>Erreur</strong><span>Impossible de charger les relevés.</span>';
      host.innerHTML = '';
    });
  }

  function normalizeFileUrl(p){
    if (!p) return '';
    if (p.startsWith('http://') || p.startsWith('https://')) return p;
    return '/' + String(p).replace(/^\/+/, '');
  }


  function saveWaterReadings(){
    const msg = $q('#waterMsg');
    const date = $q('#waterDate')?.value;
    const readings = [];
    $q('#waterList')?.querySelectorAll('.in-meter').forEach(inp => {
      const v = inp.value.trim();
      if (v === '') return;
      readings.push({ water_meter_id: inp.dataset.id, meter_value: v });
    });

    WATER_PCT = Number($q('#waterPct')?.value || 10);

    if (!readings.length) {
      if (msg) msg.textContent = 'Aucun relevé saisi.';
      return;
    }

    autosaving(true);
    jq.ajax({
      url : API.waterSave,
      method: 'POST',
      dataType: 'json',
      data: JSON.stringify({ csrf: window.CSRF, date, readings }),
      contentType: 'application/json; charset=utf-8',
      success: (res) => {
        autosaving(false);
        if (res?.success) {
          if (msg) msg.textContent = 'Relevés enregistrés.';
          invalidatePreview();
          loadWaterStatus();
        } else {
          if (msg) msg.textContent = res?.message || 'Erreur.';
        }
        summarize();
      },
      error: () => {
        autosaving(false);
        if (msg) msg.textContent = 'Erreur réseau.';
      }
    });
  }

  /* --------------------------- STEP 3 (Factures) --------------------------- */
  const POSTES = ['assurance', 'electricite', 'eau', 'autre'];

  function bindInvoicesStep(){
    // Chips de filtre par poste
    const chipsBox = $q('#chips');
    if (chipsBox && !chipsBox.childElementCount) {
      POSTES.forEach(p => {
        const el = document.createElement('span');
        el.className = 'chip';
        el.dataset.poste = p;
        el.textContent = p;
        el.addEventListener('click', () => { el.classList.toggle('active'); loadInvoices(); });
        chipsBox.appendChild(el);
      });
    }

    // Recherche factures
    $q('#q')?.addEventListener('input', debounce(loadInvoices, 250));

    // Navigation docs
    $q('#docPrev')?.addEventListener('click', () => selectInvoice(SELECTED_IDX - 1));
    $q('#docNext')?.addEventListener('click', () => selectInvoice(SELECTED_IDX + 1));

    $q('#docSearch')?.addEventListener('input', debounce(searchDocs, 250));

    // Charger quand on entre dans l’étape 3
    const step3 = $q('.step[data-step="3"]');
    if (step3) {
      const obs = new MutationObserver(() => {
        if (step3.classList.contains('show')) loadInvoices();
      });
      obs.observe(step3, { attributes: true });
    }
  }

  function loadInvoices(){
    if (!PERIOD_ID) return;

    const q = ($q('#q')?.value || '').toLowerCase();
    const postes = $$q('#chips .chip.active').map(c => c.dataset.poste);
    const body = $q('#list');
    if (!body) return;
    body.innerHTML = '';

    const params = {
      period_id: PERIOD_ID,
      prev_year: 1
    };

    jq.getJSON(API.listInvoices, params, (res) => {
      const items = (res?.items || []).filter(it => {
        if (postes.length && !postes.includes(it.poste)) return false;
        if (q) {
          const str = `${it.id} ${it.emetteur||''} ${it.poste||''}`.toLowerCase();
          if (!str.includes(q)) return false;
        }
        return true;
      });

      INVOICES = items;

      if (!items.length) {
        body.classList.add('empty');
        body.innerHTML = `
          <div class="empty-state">
            <i class="fa-regular fa-inbox"></i>
            <div>Aucune facture chargée pour cette période</div>
            <small class="muted">Continue, tu pourras revenir plus tard.</small>
          </div>`;
        SELECTED_COUNT = 0; summarize();
        renderDocPanel(null);
        return;
      }

      body.classList.remove('empty');
      body.innerHTML = '';
      SELECTED_COUNT = 0;

      items.forEach((f, idx) => {
        const row = document.createElement('div');
        row.className = 'inv-row';
        row.dataset.id = f.id;
        row.innerHTML = `
          <div class="inv-core">
            <div class="inv-id">#${f.id}</div>
            <div class="inv-em">${escapeHtml(f.emetteur || '—')}</div>
            <div class="inv-tags">
              <span class="tag">${escapeHtml(f.poste || '—')}</span>
              <span class="tag ${f.doc_url ? 'tag-doc' : 'tag-missing'}">${f.doc_url ? 'Document lié' : 'Aucun document'}</span>
            </div>
          </div>
          <div class="inv-fields">
            <div>
              <label class="label small">Date facture</label>
              <input class="input in-date" type="date" value="${f.date_facture || ''}">
            </div>
            <div>
              <label class="label small">Début service</label>
              <input class="input in-start" type="date" value="${f.service_start || ''}">
            </div>
            <div>
              <label class="label small">Fin service</label>
              <input class="input in-end" type="date" value="${f.service_end || ''}">
            </div>
            <div>
              <label class="label small">Poste</label>
              <select class="input in-poste">
                ${POSTES.map(p => `<option value="${p}" ${p === (f.poste || '') ? 'selected' : ''}>${p}</option>`).join('')}
              </select>
            </div>
            <div>
              <label class="label small">Montant</label>
              <input class="input in-amount" type="number" step="0.01" min="0" value="${Number(f.montant || 0).toFixed(2)}">
            </div>
          </div>
          <div class="inv-actions">
            <label class="switch">
              <input class="in-validated" type="checkbox" ${f.include ? 'checked' : ''}>
              <span>Validée</span>
            </label>
            <button class="btn tone btn-mini">Voir</button>
          </div>
        `;

        row.addEventListener('click', () => selectInvoice(idx));

        row.querySelectorAll('input, select').forEach(el => {
          el.addEventListener('click', (e) => e.stopPropagation());
        });

        row.querySelector('.in-poste')?.addEventListener('change', () => saveInvoice(f, row));
        row.querySelector('.in-date')?.addEventListener('change', () => saveInvoice(f, row));
        row.querySelector('.in-start')?.addEventListener('change', () => saveInvoice(f, row));
        row.querySelector('.in-end')?.addEventListener('change', () => saveInvoice(f, row));
        row.querySelector('.in-amount')?.addEventListener('change', () => saveInvoice(f, row));
        row.querySelector('.in-validated')?.addEventListener('change', () => saveInvoice(f, row));
        row.querySelector('.btn-mini')?.addEventListener('click', (e) => { e.stopPropagation(); selectInvoice(idx); });

        if (f.include) SELECTED_COUNT++;

        body.appendChild(row);
      });

      SELECTED_IDX = 0;
      selectInvoice(0);
      searchDocs();
      summarize();
    }).fail(() => {
      body.classList.add('empty');
      body.innerHTML = `
        <div class="empty-state">
          <i class="fa-regular fa-inbox"></i>
          <div>Erreur de chargement</div>
          <small class="muted">Réessaie plus tard.</small>
        </div>`;
      SELECTED_COUNT = 0; summarize();
      renderDocPanel(null);
    });
  }

  function selectInvoice(idx){
    if (!INVOICES.length) { renderDocPanel(null); return; }
    const next = Math.max(0, Math.min(INVOICES.length - 1, idx));
    SELECTED_IDX = next;
    const body = $q('#list');
    body?.querySelectorAll('.inv-row').forEach((r, i) => {
      r.classList.toggle('active', i === next);
    });
    renderDocPanel(INVOICES[next]);
  }

  function renderDocPanel(inv){
    const title = $q('#docTitle');
    const meta = $q('#docMeta');
    const view = $q('#docView');
    const open = $q('#docOpen');
    const missing = $q('#docMissing');
    if (!title || !view || !meta || !missing) return;

    if (!inv) {
      title.textContent = 'Sélectionnez une facture';
      meta.textContent = '—';
      view.innerHTML = '';
      missing.classList.add('show');
      if (open) open.classList.add('hidden');
      return;
    }

    title.textContent = `#${inv.id} · ${inv.emetteur || '—'}`;
    meta.textContent = `Facture ${inv.date_facture ? fmtDate(inv.date_facture) : '—'} • ${inv.poste || '—'}`;

    if (inv.doc_url) {
      const ext = (inv.doc_ext || '').toLowerCase();
      missing.classList.remove('show');
      if (open) {
        open.href = inv.doc_url;
        open.classList.remove('hidden');
      }
      if (ext === 'pdf') {
        const file = encodeURIComponent(inv.doc_url);
        view.innerHTML = `<iframe src="pdfjs/web/viewer.html?file=${file}" loading="lazy"></iframe>`;
      } else if (['jpg','jpeg','png','gif','webp','bmp'].includes(ext)) {
        view.innerHTML = `<img src="${inv.doc_url}" alt="Document">`;
      } else {
        view.innerHTML = `<div class="doc-fallback">Prévisualisation non disponible.</div>`;
      }
    } else {
      view.innerHTML = '';
      if (open) open.classList.add('hidden');
      missing.classList.add('show');
    }
  }

  function searchDocs(){
    const q = ($q('#docSearch')?.value || '').trim();
    const host = $q('#docResults');
    if (!host) return;
    host.innerHTML = '';
    const params = { type_id: 1, limit: 20 };
    if (q) params.q = q;

    jq.getJSON(API.docsSearch, params, (res) => {
      const items = res?.items || [];
      if (!items.length) {
        host.innerHTML = '<div class="doc-empty">Aucun document trouvé.</div>';
        return;
      }
      items.forEach(doc => {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = 'doc-item';
        const d = doc.date ? fmtDate(doc.date) : '—';
        el.innerHTML = `<span>${escapeHtml(doc.name || '')}</span><small>${d}</small>`;
        el.addEventListener('click', () => attachDoc(doc));
        host.appendChild(el);
      });
    });
  }

  function attachDoc(doc){
    if (SELECTED_IDX < 0 || !INVOICES[SELECTED_IDX]) return;
    const inv = INVOICES[SELECTED_IDX];
    inv.document_id = doc.id;
    inv.doc_url = doc.file_url;
    inv.doc_name = doc.name;
    inv.doc_ext = doc.ext;

    const row = $q(`#list .inv-row[data-id="${inv.id}"]`);
    if (row) {
      const tags = row.querySelectorAll('.tag');
      if (tags[1]) {
        tags[1].textContent = 'Document lié';
        tags[1].classList.add('tag-doc');
        tags[1].classList.remove('tag-missing');
      }
    }
    renderDocPanel(inv);
    saveInvoice(inv, row);
  }

  function saveInvoice(f, row){
    if (!row) row = $q(`#list .inv-row[data-id="${f.id}"]`);
    autosaving(true);
    const posteVal = row?.querySelector('.in-poste')?.value;
    const dateVal = row?.querySelector('.in-date')?.value;
    const startVal = row?.querySelector('.in-start')?.value;
    const endVal = row?.querySelector('.in-end')?.value;
    const amtVal = row?.querySelector('.in-amount')?.value;
    const validVal = row?.querySelector('.in-validated')?.checked ? 1 : 0;

    f.poste = posteVal;
    f.date_facture = dateVal;
    f.service_start = startVal;
    f.service_end = endVal;
    f.montant = amtVal !== undefined ? parseFloat(String(amtVal).replace(',', '.')) : null;
    f.include = validVal;
    const tagEls = row?.querySelectorAll('.tag');
    if (tagEls && tagEls[0]) tagEls[0].textContent = posteVal || '—';

    const payload = {
      csrf   : window.CSRF,
      id     : f.id,
      poste  : posteVal,
      date_facture  : dateVal,
      service_start : startVal,
      service_end   : endVal,
      montant: (()=> {
        const v = amtVal;
        return v !== undefined ? parseFloat(String(v).replace(',', '.')) : null;
      })(),
      validated: validVal,
      document_id: f.document_id || null
    };
    jq.post(API.updateInvoice, payload, (res) => {
      autosaving(false);
      if (!res?.ok) { alert(res?.error || 'Maj facture impossible'); return; }
      SELECTED_COUNT = $q('#list')?.querySelectorAll('.in-validated:checked').length || 0;
      if (INVOICES[SELECTED_IDX] && INVOICES[SELECTED_IDX].id === f.id) {
        renderDocPanel(f);
      }
      invalidatePreview();
      summarize();
    }, 'json').fail(() => { autosaving(false); alert('Maj facture impossible'); });
  }

  /* --------------------------- STEP 4 --------------------------- */
  function summarize(){
    const label = $q('#label')?.value || '—';
    const start = $q('#start')?.value;
    const end   = $q('#end')?.value;
    const due   = $q('#due')?.value;

    if ($q('#sLabel')) $q('#sLabel').textContent = label;
    if ($q('#sRange')) $q('#sRange').textContent = (start && end) ? `${fmtDate(start)} → ${fmtDate(end)}` : '—';
    if ($q('#sDue'))   $q('#sDue').textContent   = due ? fmtDate(due) : '—';
    if ($q('#sCount')) $q('#sCount').textContent = String(SELECTED_COUNT);
    WATER_PCT = Number($q('#waterPct')?.value || WATER_PCT);
    if ($q('#sPct'))   $q('#sPct').textContent   = `${WATER_PCT} %`;

    // Mise à jour prévisualisation par appartement (step 4)
    if (STEP === 4 && PERIOD_ID) {
      loadCallPreview();
    }
  }

  function invalidatePreview(){
    CALL_PREVIEW = null;
    Object.keys(PDF_CACHE).forEach(k => delete PDF_CACHE[k]);
    refreshPdfActions();
  }

  const HYDRATE_DATE_KEYS = { target_date: 'targetDate', last_water_start: 'lastWaterStart', last_water_end: 'lastWaterEnd' };
  function hydrateEstimate(forecast){
    const map = {
      target_date: '#targetDate',
      last_water_start: '#lastWaterStart',
      last_water_end: '#lastWaterEnd',
      last_water_amount: '#lastWaterAmount',
      macif_annual: '#macifAnnual',
      edf_monthly: '#edfMonthly',
      water_total: '#waterTotal',
      days_to_target: '#daysToTarget',
      months: '#monthsCount'
    };
    Object.entries(map).forEach(([k, sel]) => {
      const el = $q(sel);
      if (!el) return;
      const dateId = HYDRATE_DATE_KEYS[k];
      const isBeingEdited = dateId
        ? (el === document.activeElement || DATE_PICKERS[dateId]?.altInput === document.activeElement)
        : (el === document.activeElement);
      if (forecast[k] !== undefined && forecast[k] !== null && !isBeingEdited) {
        if (dateId) setDateValue(dateId, String(forecast[k]));
        else el.value = String(forecast[k]);
      }
    });
  }

  function bindEstimateInputs(){
    const ids = ['#targetDate','#lastWaterStart','#lastWaterEnd','#lastWaterAmount','#macifAnnual','#edfMonthly','#waterTotal'];
    ids.forEach(id => {
      $q(id)?.addEventListener('change', () => {
        invalidatePreview();
        summarize();
      });
    });
  }

  function loadCallPreview(){
    if (!PERIOD_ID) return;
    const sel = $q('#apPrevSel');
    const card = $q('#apPrevCard');
    if (!sel || !card) return;

    // Si déjà chargé, juste re-render
    if (CALL_PREVIEW) { renderApartmentPreview(); return; }

    const params = {
      period_id: PERIOD_ID
    };
    const pmap = {
      target_date: '#targetDate',
      last_water_start: '#lastWaterStart',
      last_water_end: '#lastWaterEnd',
      last_water_amount: '#lastWaterAmount',
      macif_annual: '#macifAnnual',
      edf_monthly: '#edfMonthly',
      water_total: '#waterTotal'
    };
    Object.entries(pmap).forEach(([k, selId]) => {
      const v = $q(selId)?.value;
      if (v) params[k] = v;
    });

    jq.getJSON('api/fund_call_preview.php', params, (res) => {
      if (!res?.ok) {
        card.textContent = res?.error || 'Erreur lors du calcul.';
        return;
      }
      CALL_PREVIEW = res;
      hydrateEstimate(res.forecast || {});
      sel.innerHTML = '';
      (res.apartments || []).forEach(ap => {
        const opt = document.createElement('option');
        opt.value = String(ap.id);
        opt.textContent = `Appartement ${ap.id} — ${ap.name || ''}`;
        sel.appendChild(opt);
      });
      sel.addEventListener('change', renderApartmentPreview, { once:false });
      renderApartmentPreview();
    }).fail(()=>{
      card.textContent = 'Erreur réseau lors du calcul.';
    });
  }

  function renderApartmentPreview(){
    const sel = $q('#apPrevSel');
    const card = $q('#apPrevCard');
    const soldeInput = $q('#apSolde');
    if (!sel || !card || !CALL_PREVIEW) return;
    const id = Number(sel.value || '0');
    const ap = (CALL_PREVIEW.apartments || []).find(a => Number(a.id) === id) || (CALL_PREVIEW.apartments || [])[0];
    if (!ap) { card.textContent = 'Aucun appartement.'; return; }

    const per = CALL_PREVIEW.period || {};
    const year = per.year || '';
    const sem  = per.sem_label || '';
    const recip = (ap.recipients && ap.recipients[0]) || null;
    const attn = recip ? (recip.full_name || (recip.first_name + ' ' + recip.last_name)) : null;

    const fmtEur = v => (Number(v || 0).toLocaleString('fr-FR', { minimumFractionDigits:2, maximumFractionDigits:2 }) + ' €');

    const lines = ap.lines || [];
    const overrides = LINE_OVERRIDES[ap.id] || {};
    const customLines = CUSTOM_LINES[ap.id] || [];
    const solde  = (SOLDE_CACHE[ap.id] != null) ? SOLDE_CACHE[ap.id] : (ap.solde_annee_prec || 0);
    let totPrev = 0;

    if (soldeInput) soldeInput.value = String(solde);

    let html = '';
    html += `<h4>Appartement n°${ap.id} — ${escapeHtml(ap.name || '')}</h4>`;
    if (attn) html += `<div class="sub">À l'attention de ${escapeHtml(attn)}</div>`;
    html += `<div class="sub">Objet : Provision de charges pour le ${sem} ${year}</div>`;

    html += `<table><thead><tr><th>Postes à répartir</th><th class="num">Montant</th><th>Base de répartition</th><th class="num">Quote-part</th></tr></thead><tbody>`;
    lines.forEach(l => {
      const ov = overrides[l.code] || {};
      const label = ov.label ?? l.label ?? '';
      const share = (ov.share != null) ? Number(ov.share) : Number(l.share || 0);
      totPrev += share;
      const baseTxt = l.base_label || '';
      const baseVal = l.base != null ? '('+String(l.base)+')' : '';
      const apBase = l.base_apartment != null ? ` • ${Number(l.base_apartment).toFixed(2)} m³` : '';
      html += `<tr>
        <td><input class="input small js-line-label" data-code="${escapeHtml(l.code || '')}" value="${escapeHtml(label)}"></td>
        <td class="num">${fmtEur(l.total)}</td>
        <td>${escapeHtml(baseTxt)} ${baseVal}${apBase}</td>
        <td class="num"><input class="input small js-line-share" data-code="${escapeHtml(l.code || '')}" value="${Number(share).toFixed(2)}"></td>
      </tr>`;
    });
    customLines.forEach((cl, idx) => {
      const label = cl.label || 'Ligne libre';
      const amount = Number(cl.amount || 0);
      totPrev += amount;
      html += `<tr>
        <td><input class="input small js-custom-label" data-idx="${idx}" value="${escapeHtml(label)}"></td>
        <td class="num">${fmtEur(amount)}</td>
        <td>Libre</td>
        <td class="num">
          <div class="custom-amount">
            <input class="input small js-custom-amount" data-idx="${idx}" value="${amount.toFixed(2)}">
            <button class="btn tone btn-mini js-custom-del" data-idx="${idx}" title="Supprimer"><i class="fa-regular fa-trash-can"></i></button>
          </div>
        </td>
      </tr>`;
    });
    const totAppel = totPrev + solde;
    html += `<tr>
      <td><strong>TOTAL DÉPENSES PRÉVISIONNELLES</strong></td>
      <td></td>
      <td></td>
      <td class="num"><strong>${fmtEur(totPrev)}</strong></td>
    </tr>`;
    html += `<tr>
      <td>SOLDE ${year-1}</td>
      <td></td>
      <td></td>
      <td class="num">${fmtEur(solde)}</td>
    </tr>`;
    html += `</tbody><tfoot>
      <tr>
        <td><strong>TOTAL DE L'APPEL</strong></td>
        <td></td>
        <td></td>
        <td class="num"><strong>${fmtEur(totAppel)}</strong></td>
      </tr>
    </tfoot></table>`;

    html += `<div class="custom-add">
      <button class="btn tone btn-mini" id="addCustomLine"><i class="fa-regular fa-plus"></i> Ajouter une ligne libre</button>
    </div>`;

    if ((CALL_PREVIEW.warnings || []).length) {
      html += `<div class="ap-prev-warn"><i class="fa-regular fa-triangle-exclamation"></i> ${escapeHtml(CALL_PREVIEW.warnings.join(' • '))}</div>`;
    }

    card.innerHTML = html;
    bindLineEditors(ap.id);
    refreshPdfActions();
  }

  function bindLineEditors(apId){
    const card = $q('#apPrevCard');
    if (!card) return;

    card.querySelectorAll('.js-line-label').forEach(inp => {
      inp.addEventListener('change', () => {
        const code = inp.dataset.code;
        if (!code) return;
        if (!LINE_OVERRIDES[apId]) LINE_OVERRIDES[apId] = {};
        if (!LINE_OVERRIDES[apId][code]) LINE_OVERRIDES[apId][code] = {};
        LINE_OVERRIDES[apId][code].label = inp.value;
        if (PDF_CACHE[apId]) delete PDF_CACHE[apId];
        renderApartmentPreview();
      });
    });
    card.querySelectorAll('.js-line-share').forEach(inp => {
      inp.addEventListener('change', () => {
        const code = inp.dataset.code;
        if (!code) return;
        const val = parseFloat(String(inp.value).replace(',', '.')) || 0;
        if (!LINE_OVERRIDES[apId]) LINE_OVERRIDES[apId] = {};
        if (!LINE_OVERRIDES[apId][code]) LINE_OVERRIDES[apId][code] = {};
        LINE_OVERRIDES[apId][code].share = val;
        if (PDF_CACHE[apId]) delete PDF_CACHE[apId];
        renderApartmentPreview();
      });
    });
    card.querySelectorAll('.js-custom-label').forEach(inp => {
      inp.addEventListener('change', () => {
        const idx = Number(inp.dataset.idx || '0');
        if (!CUSTOM_LINES[apId]) CUSTOM_LINES[apId] = [];
        if (!CUSTOM_LINES[apId][idx]) return;
        CUSTOM_LINES[apId][idx].label = inp.value;
        if (PDF_CACHE[apId]) delete PDF_CACHE[apId];
        renderApartmentPreview();
      });
    });
    card.querySelectorAll('.js-custom-amount').forEach(inp => {
      inp.addEventListener('change', () => {
        const idx = Number(inp.dataset.idx || '0');
        const val = parseFloat(String(inp.value).replace(',', '.')) || 0;
        if (!CUSTOM_LINES[apId]) CUSTOM_LINES[apId] = [];
        if (!CUSTOM_LINES[apId][idx]) return;
        CUSTOM_LINES[apId][idx].amount = val;
        if (PDF_CACHE[apId]) delete PDF_CACHE[apId];
        renderApartmentPreview();
      });
    });
    card.querySelectorAll('.js-custom-del').forEach(btn => {
      btn.addEventListener('click', () => {
        const idx = Number(btn.dataset.idx || '0');
        if (!CUSTOM_LINES[apId]) return;
        CUSTOM_LINES[apId].splice(idx, 1);
        if (PDF_CACHE[apId]) delete PDF_CACHE[apId];
        renderApartmentPreview();
      });
    });
    card.querySelector('#addCustomLine')?.addEventListener('click', () => {
      if (!CUSTOM_LINES[apId]) CUSTOM_LINES[apId] = [];
      CUSTOM_LINES[apId].push({ label: 'Ligne libre', amount: 0 });
      if (PDF_CACHE[apId]) delete PDF_CACHE[apId];
      renderApartmentPreview();
    });
  }

  function refreshPdfActions(){
    const sel = $q('#apPrevSel');
    const dl = $q('#dlPdf');
    const msg = $q('#pdfMsg');
    if (!sel || !dl) return;
    const aid = Number(sel.value || '0');
    const cached = PDF_CACHE[aid];
    if (cached && cached.file_url) {
      dl.href = cached.file_url;
      dl.classList.remove('hidden');
      if (msg) msg.textContent = 'PDF prêt.';
    } else {
      dl.classList.add('hidden');
      if (msg) msg.textContent = '';
    }
  }

  function bindPdfActions(){
    $q('#genPdf')?.addEventListener('click', () => generatePdfForSelected());
    $q('#mailPdf')?.addEventListener('click', () => queueMailForSelected());
    $q('#apSolde')?.addEventListener('change', () => {
      const sel = $q('#apPrevSel');
      const inp = $q('#apSolde');
      if (!sel || !inp) return;
      const aid = Number(sel.value || '0');
      if (!aid) return;
      const val = parseFloat(String(inp.value).replace(',', '.')) || 0;
      SOLDE_CACHE[aid] = val;
      if (PDF_CACHE[aid]) delete PDF_CACHE[aid];
      renderApartmentPreview();
      refreshPdfActions();
    });
  }

  const PDF_CACHE = {};
  const SOLDE_CACHE = {};
  const LINE_OVERRIDES = {};
  const CUSTOM_LINES = {};

  function generatePdfForSelected(after){
    if (!PERIOD_ID || !CALL_PREVIEW) return;
    const sel = $q('#apPrevSel');
    const msg = $q('#pdfMsg');
    if (!sel) return;
    const aid = Number(sel.value || '0');
    if (!aid) return;

    const ap = (CALL_PREVIEW.apartments || []).find(a => Number(a.id) === aid);
    if (!ap) return;

    const soldeVal = (SOLDE_CACHE[aid] != null) ? SOLDE_CACHE[aid] : (ap.solde_annee_prec || 0);
    const overrides = Object.entries(LINE_OVERRIDES[aid] || {}).map(([code, v]) => ({
      code,
      label: v.label,
      share: v.share
    }));
    const customLines = CUSTOM_LINES[aid] || [];
    const pmap = {
      target_date: '#targetDate',
      last_water_start: '#lastWaterStart',
      last_water_end: '#lastWaterEnd',
      last_water_amount: '#lastWaterAmount',
      macif_annual: '#macifAnnual',
      edf_monthly: '#edfMonthly',
      water_total: '#waterTotal'
    };
    const params = {};
    Object.entries(pmap).forEach(([k, selId]) => {
      const v = $q(selId)?.value;
      if (v) params[k] = v;
    });
    if (msg) msg.textContent = 'Génération du PDF…';
    jq.post(API.callPdf, {
      csrf: window.CSRF,
      period_id: PERIOD_ID,
      apartment_id: aid,
      solde: soldeVal,
      overrides: JSON.stringify(overrides),
      custom_lines: JSON.stringify(customLines),
      ...params
    }, (res) => {
      if (res?.ok) {
        PDF_CACHE[aid] = res;
        refreshPdfActions();
        if (msg) msg.textContent = 'PDF généré.';
        if (typeof after === 'function') after(res);
      } else {
        if (msg) msg.textContent = res?.error || 'Erreur de génération.';
      }
    }, 'json').fail(() => {
      if (msg) msg.textContent = 'Erreur de génération.';
    });
  }

  function queueMailForSelected(){
    if (!CALL_PREVIEW) return;
    const sel = $q('#apPrevSel');
    const msg = $q('#pdfMsg');
    if (!sel) return;
    const aid = Number(sel.value || '0');
    const ap = (CALL_PREVIEW.apartments || []).find(a => Number(a.id) === aid);
    if (!ap) return;

    const doQueue = (doc) => {
      const recipients = (ap.recipients || []).map(r => r.email).filter(Boolean);
      if (!recipients.length) {
        if (msg) msg.textContent = 'Aucun email trouvé pour cet appartement.';
        return;
      }
      const per = CALL_PREVIEW.period || {};
      const year = per.year || '';
      const sem = per.sem_label || '';
      const subject = `Provision de charges — ${sem} ${year}`;
      const body = `Bonjour,\n\nVeuillez trouver en pièce jointe l'appel de fonds "${per.label || ''}".\n\nCordialement,\nLa copropriété.`;

      jq.post(API.emailQueue, {
        csrf: window.CSRF,
        receivers: recipients.join(','),
        subject,
        body,
        document_id: doc?.document_id || PDF_CACHE[aid]?.document_id || null
      }, (res) => {
        if (res?.ok) {
          if (msg) msg.textContent = 'Mail ajouté au mailer.';
        } else {
          if (msg) msg.textContent = res?.error || 'Erreur mail.';
        }
      }, 'json').fail(() => {
        if (msg) msg.textContent = 'Erreur mail.';
      });
    };

    const cached = PDF_CACHE[aid];
    if (cached?.document_id) {
      doQueue(cached);
    } else {
      generatePdfForSelected(doQueue);
    }
  }

  function bindCreate(){
    $q('#create')?.addEventListener('click', () => {
      if (!PERIOD_ID) { alert('Période non créée'); return; }
      autosaving(true);
      jq.post(API.lockPeriod, { csrf: window.CSRF, period_id: PERIOD_ID }, (res) => {
        autosaving(false);
        showDone(res?.ok ? null : (res?.error || null));
        const a = $q('#goDetail');
        if (a) a.href = `admin_funds.php?period_id=${encodeURIComponent(PERIOD_ID)}`;
      }, 'json').fail(() => {
        autosaving(false);
        showDone(null);
        const a = $q('#goDetail');
        if (a) a.href = `admin_funds.php?period_id=${encodeURIComponent(PERIOD_ID)}`;
      });
    });
  }

  /* ------------------------ Done + confetti ------------------------ */
  function showDone(){
    const wrap = $q('#done');
    if (!wrap) return;
    wrap.classList.remove('hidden');
    launchConfetti();
  }

  function launchConfetti(){
    const canvas = $q('#confetti');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');

    function resize(){ canvas.width = window.innerWidth; canvas.height = window.innerHeight; }
    resize(); window.addEventListener('resize', resize);

    let pieces = Array.from({ length: 180 }, makePiece);
    let raf;

    function makePiece(){
      return {
        x: Math.random() * canvas.width,
        y: -20 - Math.random() * canvas.height * .4,
        r: 4 + Math.random() * 6,
        vx: -1 + Math.random() * 2,
        vy:  2 + Math.random() * 3,
        a: Math.random() * Math.PI * 2
      };
    }

    function tick(){
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      pieces.forEach(p => {
        p.x += p.vx; p.y += p.vy; p.a += 0.08;
        ctx.save();
        ctx.translate(p.x, p.y);
        ctx.rotate(p.a);
        ctx.fillStyle = ['#0fb7b7','#70d6ff','#a78bfa','#f59e0b','#22c55e'][p.r | 0 % 5];
        ctx.fillRect(-p.r, -p.r, p.r * 2, p.r * 2);
        ctx.restore();
        if (p.y > canvas.height + 40) Object.assign(p, makePiece());
      });
      raf = requestAnimationFrame(tick);
    }
    tick();
    setTimeout(() => cancelAnimationFrame(raf), 2800);
  }

  /* ---------------------------- Boot ---------------------------- */
  function boot(){
    initDatePickers();
    bindStepNavigation();
    bindStep1();
    bindWaterStep();
    bindInvoicesStep();
    bindPdfActions();
    bindEstimateInputs();
    bindCreate();
    if (PERIOD_PARAM) loadPeriodFromId(PERIOD_PARAM);
    else prefillPeriod();     // calcule label/dates/due selon sem & year (déjà éventuellement préremplis par URL)
    updateProgress();
  }

  // Assure-toi que jQuery est chargé
  if (!jq) {
    console.error('jQuery introuvable : vérifie <script src="https://code.jquery.com/jquery-3.7.1.min.js">');
  }

  // Démarrage une fois le DOM prêt (defer est ok, mais on sécurise)
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

})();
