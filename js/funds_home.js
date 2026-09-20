/* funds_home.js — historique + création (propre, sans conflit jQuery) */
(() => {
  'use strict';

  // ---------- DOM helpers (ne pas utiliser $ pour éviter conflit jQuery) ----------
  const $q  = (sel, root = document) => root.querySelector(sel);
  const $$q = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const jq  = window.jQuery; // alias explicite jQuery

  const fmtEur = n => {
    const v = Number(n || 0);
    return v.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
  };
  const dateFr = d => {
    if (!d) return '—';
    const dt = new Date(d);
    return isNaN(dt) ? d : dt.toLocaleDateString('fr-FR', { day:'2-digit', month:'short', year:'numeric' });
  };
  const escapeHtml = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  // ---------- API endpoints ----------
  const API = {
    list:   'api/funds_list.php',   // GET ?q=&year=
    detail: 'api/fund_detail.php',  // GET ?id=
    create: 'api/fund_create.php'   // POST {csrf,label,start,end,due}
  };

  // ---------- State ----------
  let ALL = [];
  let FILTER_Q = '';
  let FILTER_YEAR = '';

  // ---------- Render list ----------
  function renderList(items){
    const host = $q('#callsList');
    if (!host) return;
    host.innerHTML = '';

    if (!items.length){
      host.innerHTML = `
        <div class="panel">
          <div class="panel-bd">
            <p class="muted">Aucun appel trouvé. Crée le premier juste en dessous 👇</p>
          </div>
        </div>`;
      return;
    }

    items.forEach(c=>{
      const row = document.createElement('div');
      row.className = 'row-card';
      row.innerHTML = `
        <div class="rc-title">
          <div class="rc-chip"><i class="fa-regular fa-calendar"></i> ${c.semestre || guessSem(c.start_date)}</div>
          <div class="rc-title-col">
            <div class="name">${escapeHtml(c.label || '')}</div>
            <div class="rc-meta">Créé le ${dateFr(c.created_at)} · ${c.apartments_count ? `${c.apartments_count} appt.` : ''}</div>
          </div>
        </div>
        <div class="rc-meta"><div>Début</div><strong>${dateFr(c.start_date)}</strong></div>
        <div class="rc-meta"><div>Fin</div><strong>${dateFr(c.end_date)}</strong></div>
        <div class="rc-meta"><div>Échéance</div><strong>${dateFr(c.due_date)}</strong></div>
        <div class="rc-apts">${renderPreviewApts(c.preview || [])}</div>
        <div class="rc-amount">${fmtEur(c.total_amount || 0)}</div>
      `;
      row.addEventListener('click', () => openDrawer(c));
      host.appendChild(row);
    });
  }

  function renderPreviewApts(preview){
    if (!preview || !preview.length) return `<span class="ap-chip muted">Détail à l’ouverture</span>`;
    const chips = preview.slice(0,6).map(p=> `<span class="ap-chip">${escapeHtml(p.apartment)} · ${fmtEur(p.amount)}</span>`).join('');
    return chips + (preview.length>6 ? `<span class="ap-chip">+${preview.length-6}</span>` : '');
  }

  function guessSem(start){ if (!start) return ''; const m=(new Date(start)).getMonth()+1; return (m<=5?'S1':'S2'); }

  // ---------- Fetch list ----------
  function fetchList(){
    const url = `${API.list}?q=${encodeURIComponent(FILTER_Q)}&year=${encodeURIComponent(FILTER_YEAR)}`;
    jq.getJSON(url, (res) => {
      ALL = res?.items || [];
      hydrateYears(ALL);
      renderList(ALL);
    }).fail(() => {
      // pas de fallback "fake" demandé — on laisse la skeleton/vides si erreur
      hydrateYears([]);
      renderList([]);
    });
  }

  function hydrateYears(items){
    const years = Array.from(new Set(items.map(i => (new Date(i.start_date)).getFullYear()))).sort((a,b)=>b-a);
    const sel = $q('#year');
    if (!sel) return;
    sel.innerHTML = `<option value="">Toutes années</option>` + years.map(y=>`<option value="${y}">${y}</option>`).join('');
    if (FILTER_YEAR) sel.value = FILTER_YEAR;
  }

  // ---------- Drawer detail ----------
  function openDrawer(item){
    const drawer = $q('#drawer');
    if (!drawer) return;
    $q('#d_title').textContent = item.label || 'Appel';
    $q('#d_meta').textContent  = `Du ${dateFr(item.start_date)} au ${dateFr(item.end_date)} — Échéance ${dateFr(item.due_date)}`;
    const lb = $q('#linesBody');
    if (lb) {
      lb.innerHTML = `<div class="line skeleton"></div><div class="line skeleton"></div><div class="line skeleton"></div>`;
    }
    $q('#t_ass').textContent = '—'; $q('#t_edf').textContent = '—'; $q('#t_eau').textContent = '—'; $q('#t_tot').textContent = '—';
    drawer.classList.add('open');

    jq.getJSON(`${API.detail}?id=${encodeURIComponent(item.id)}`, (res) => {
      const totals = res?.totals || {};
      $q('#t_ass').textContent = fmtEur(totals.assurance || 0);
      $q('#t_edf').textContent = fmtEur(totals.electricite || 0);
      $q('#t_eau').textContent = fmtEur(totals.eau || 0);
      $q('#t_tot').textContent = fmtEur(totals.total || 0);

      const lines = res?.lines || [];
      if (lb) {
        lb.innerHTML = '';
        lines.forEach(l=>{
          const el = document.createElement('div');
          el.className = 'line';
          el.innerHTML = `
            <div>${escapeHtml(l.apartment_label || l.apartment || '')}</div>
            <div class="num">${fmtEur(l.assurance||0)}</div>
            <div class="num">${fmtEur(l.electricite||0)}</div>
            <div class="num">${fmtEur(l.eau||0)}</div>
            <div class="num">${fmtEur(l.adjustment||0)}</div>
            <div class="num"><strong>${fmtEur(l.total||0)}</strong></div>
          `;
          lb.appendChild(el);
        });
      }
    }).fail(() => {
      if (lb) {
        lb.innerHTML = `
          <div class="line"><div>Erreur de chargement</div><div class="num">—</div><div class="num">—</div><div class="num">—</div><div class="num">—</div><div class="num"><strong>—</strong></div></div>
        `;
      }
    });

    $q('#d_close')?.addEventListener('click', ()=> drawer.classList.remove('open'), { once:true });
    $q('#drawerBackdrop')?.addEventListener('click', ()=> drawer.classList.remove('open'), { once:true });
  }

  // ---------- Sélecteurs de date (flatpickr) ----------
  const datePickers = {};
  function initDatePickers(){
    if (!window.flatpickr) return;
    flatpickr.localize(flatpickr.l10ns.fr);
    ['c_start', 'c_end', 'c_due'].forEach(id => {
      const el = $q('#' + id);
      if (el) datePickers[id] = flatpickr(el, { dateFormat: 'Y-m-d', altInput: true, altFormat: 'j F Y', allowInput: true });
    });
  }
  function setDateValue(id, value){
    const el = $q('#' + id);
    if (!el) return;
    el.value = value;
    datePickers[id]?.setDate(value, false); // met à jour l'affichage sans redéclencher onChange
  }

  // ---------- Create form ----------
  function prefill(){
    const y = Number($q('#c_year')?.value) || (new Date()).getFullYear();
    const sem = $q('.seg-btn.active')?.dataset.sem || 'S1';
    let start, end, due, label = `Appel ${sem} ${y}`;
    if (sem === 'S2'){ start = `${y}-06-01`; end=`${y}-12-31`; due=`${y}-05-31`; }
    else { start = `${y}-01-01`; end=`${y}-05-31`; due=`${y-1}-11-30`; }
    if ($q('#c_label')) $q('#c_label').value = label;
    setDateValue('c_start', start);
    setDateValue('c_end', end);
    setDateValue('c_due', due);
  }

  function bindCreate(){
    // toggle S1/S2
    $$q('.seg-btn').forEach(b => b.addEventListener('click', ()=>{
      $$q('.seg-btn').forEach(x=> x.classList.remove('active'));
      b.classList.add('active');
      prefill();
    }));

    $q('#btnCreate')?.addEventListener('click', ()=>{
      const payload = {
        csrf : window.CSRF,
        label: $q('#c_label')?.value?.trim(),
        start: $q('#c_start')?.value,
        end  : $q('#c_end')?.value,
        due  : $q('#c_due')?.value
      };
      if (!payload.label || !payload.start || !payload.end || !payload.due){
        notify('Complète tous les champs.', 'err'); return;
      }
      const btn = $q('#btnCreate'); if (btn) btn.disabled = true;

      jq.post(API.create, payload, (res)=>{
        if (btn) btn.disabled = false;
        if (res?.ok){
          notify('Appel créé avec succès.');
          fetchList();
          window.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
          notify(res?.error || 'Création impossible', 'err');
        }
      }, 'json').fail(()=>{
        if (btn) btn.disabled = false;
        notify('Création impossible', 'err');
      });
    });
  }

  // ---------- Filters ----------
  function bindFilters(){
    $q('#q')?.addEventListener('input', e=>{
      FILTER_Q = e.target.value.trim();
      renderList(filterAll());
    });
    $q('#year')?.addEventListener('change', e=>{
      FILTER_YEAR = e.target.value;
      renderList(filterAll());
    });
  }

  function filterAll(){
    return ALL.filter(item=>{
      const byYear = !FILTER_YEAR || (new Date(item.start_date)).getFullYear().toString() === FILTER_YEAR;
      if (!byYear) return false;
      if (!FILTER_Q) return true;
      const s = [
        item.label, item.semestre, item.due_date, item.start_date, item.end_date,
        ...(item.preview||[]).map(p=> `${p.apartment} ${p.amount}`)
      ].join(' ').toLowerCase();
      return s.includes(FILTER_Q.toLowerCase());
    });
  }

  // ---------- Toast ----------
  function notify(msg, type){
    const el = document.createElement('div');
    el.className = 'toasty';
    el.textContent = msg;
    el.style.cssText = `
      position: fixed; top: 16px; right: 16px; z-index: 2000;
      background: ${type==='err'?'#fff5f5':'#ecfeff'};
      border:1px solid ${type==='err'?'#fecaca':'#a5f3fc'};
      color: ${type==='err'?'#991b1b':'#0c4a6e'};
      padding:10px 14px; border-radius: 12px; box-shadow: 0 10px 28px rgba(12,20,30,.08);
      font-weight:700;
    `;
    document.body.appendChild(el);
    setTimeout(()=> el.remove(), 1900);
  }

  // ---------- Boot ----------
  function boot(){
    if (!jq){ console.error('jQuery introuvable — charge-le avant funds_home.js'); return; }
    initDatePickers();
    prefill();
    bindCreate();
    bindFilters();
    fetchList();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

})();
