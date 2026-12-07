// water_consumption.js
const BOOT = (()=>{ try{ return JSON.parse(document.getElementById('wc-boot').textContent); }catch{ return {}; } })();

let state = {
  granularity: 'month',      // 'day' | 'month' | 'year'
  groupBy: 'apartment',      // 'apartment' | 'meter' | 'total'
  metersSelected: [],
  eurPerM3: BOOT?.ui?.eur_per_m3 || 4.2,
  range: null,
  chart: null,
  priceSaveTimer: null,
  rangeSaveTimer: null,
};

const METER_MAP = new Map((BOOT.meters||[]).map(m=>[m.meter_id, m]));

function meterLabel(mid){
  if (BOOT.official && mid === BOOT.official.meter_id) return 'Compteur officiel (Eau IDF)';
  const m = METER_MAP.get(mid);
  const ref = m?.reference || `Compteur ${mid}`;
  return m?.description ? `${ref} — ${m.description}` : ref;
}

document.addEventListener('DOMContentLoaded', init);

/* ------------ INIT ------------ */
function init(){
  state.metersSelected = (BOOT.meters||[]).map(m=>m.meter_id);

  const {min, max} = getGlobalReadingBounds();
  let from = startOfDay(min || new Date());
  let to   = endOfDay(max || new Date());
  if (BOOT?.ui?.saved_range?.from && BOOT?.ui?.saved_range?.to){
    const sf = new Date(BOOT.ui.saved_range.from);
    const st = new Date(BOOT.ui.saved_range.to);
    if (!isNaN(sf) && !isNaN(st)){ from = startOfDay(sf); to = endOfDay(st); }
  }
  state.range = { from, to };

  setupHeader();
  setupPresets();
  setupFilterToggle();
  renderFilterPanel();
  setupDeclareModal();
  setupEauidfSyncButton();
  renderEauidfSyncInfo();
  syncSubtitle();

  renderChart();
  updateKpis();
}

function refreshAll(){ renderChart(); updateKpis(); }

/* ------------ Eau IDF (relevé officiel) ------------ */
function renderEauidfSyncInfo(){
  const el = document.getElementById('wcSyncInfo');
  if (!el) return;
  const last = BOOT?.ui?.eauidf_last_sync;
  if (!last){ el.textContent = ''; return; }
  const d = new Date(last+'T00:00:00');
  const days = Math.round((startOfDay(new Date()) - d) / 86400000);
  el.textContent = days <= 0 ? '— données à jour' : `— dernier relevé il y a ${days} j`;
}

function showToast(message, type='default', ms=3200){
  let el = document.getElementById('wcToast');
  if (!el){
    el = document.createElement('div');
    el.id = 'wcToast';
    el.className = 'wc-toast';
    document.body.appendChild(el);
  }
  el.textContent = message;
  el.className = `wc-toast is-visible ${type==='error'?'is-error':type==='success'?'is-success':''}`;
  clearTimeout(el._hideTimer);
  el._hideTimer = setTimeout(()=> el.classList.remove('is-visible'), ms);
}

function setupEauidfSyncButton(){
  const btn = document.getElementById('wcSyncBtn');
  if (!btn) return;
  const icon = btn.querySelector('.wc-sync-icon');
  const spinner = btn.querySelector('.wc-btn-spinner');
  const label = btn.querySelector('span:last-child');
  const original = label.textContent;

  function setLoading(on){
    btn.disabled = on;
    icon.hidden = on;
    spinner.hidden = !on;
    label.textContent = on ? 'Synchronisation…' : original;
  }

  btn.addEventListener('click', async ()=>{
    setLoading(true);
    try{
      const r = await fetch('api/eauidf_sync.php', {
        method:'POST', headers:{'Content-Type':'application/json'},
        body: JSON.stringify({ csrf: BOOT.csrf })
      });
      const j = await r.json();
      if (j.success && j.synced > 0){
        showToast(`✓ ${j.synced} jour(s) synchronisé(s) (jusqu'au ${j.to})`, 'success', 1500);
        setTimeout(()=>location.reload(), 900);
        return;
      } else if (j.success){
        showToast(j.message || 'Déjà à jour.');
      } else {
        showToast(j.message || 'Échec de la synchronisation.', 'error');
      }
    }catch(e){
      showToast('Erreur réseau pendant la synchronisation.', 'error');
    }
    setLoading(false);
  });
}

/* ------------ UI HEADER ------------ */
function setupHeader(){
  const fromEl = document.getElementById('wcFrom');
  const toEl   = document.getElementById('wcTo');
  fromEl.value = isoDate(state.range.from);
  toEl.value   = isoDate(state.range.to);

  if (window.flatpickr){
    flatpickr.localize(flatpickr.l10ns.fr);
    const fpOpts = { dateFormat: 'Y-m-d', altInput: true, altFormat: 'j F Y', allowInput: true };
    const fpFrom = flatpickr(fromEl, { ...fpOpts, maxDate: toEl.value || null });
    const fpTo   = flatpickr(toEl,   { ...fpOpts, minDate: fromEl.value || null });
    fpFrom.set('onChange', (dates)=>{ if (dates[0]) fpTo.set('minDate', dates[0]); });
    fpTo.set('onChange',   (dates)=>{ if (dates[0]) fpFrom.set('maxDate', dates[0]); });
  }

  const onRangeChange = ()=>{
    if (!fromEl.value || !toEl.value) return;
    state.range.from = startOfDay(new Date(fromEl.value));
    state.range.to   = endOfDay(new Date(toEl.value));
    document.querySelectorAll('.wc-preset').forEach(b=>b.classList.remove('is-active'));
    syncSubtitle();
    refreshAll();
    scheduleSaveRange(fromEl.value, toEl.value);
  };
  fromEl.addEventListener('change', onRangeChange);
  toEl.addEventListener('change', onRangeChange);

  // Regroupement (appartement / compteur / total)
  document.querySelectorAll('[data-groupby]').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      document.querySelectorAll('[data-groupby]').forEach(b=>b.classList.remove('is-active'));
      btn.classList.add('is-active');
      state.groupBy = btn.dataset.groupby;
      renderFilterPanel();
      refreshAll();
    });
  });

  // Granularité (jour / mois / année)
  document.querySelectorAll('[data-granularity]').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      document.querySelectorAll('[data-granularity]').forEach(b=>b.classList.remove('is-active'));
      btn.classList.add('is-active');
      state.granularity = btn.dataset.granularity;
      refreshAll();
    });
  });

  // Prix €/m³ (admin uniquement)
  const eur = document.getElementById('wcEurM3');
  eur.value = state.eurPerM3.toFixed(2);
  const isAdmin = (BOOT?.user?.right === 'admin');
  if (!isAdmin){
    eur.disabled = true;
    eur.title = 'Réservé administrateur';
  }else{
    const onEurChange = ()=>{
      const next = parseFloat(eur.value || '0');
      if (Number.isNaN(next)) return;
      state.eurPerM3 = next;
      updateKpis();
      schedulePriceSave(next);
    };
    eur.addEventListener('input', onEurChange);
    eur.addEventListener('change', onEurChange);
  }
}

/* ------------ Présélections de période ------------ */
function setupPresets(){
  document.querySelectorAll('.wc-preset').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      document.querySelectorAll('.wc-preset').forEach(b=>b.classList.remove('is-active'));
      btn.classList.add('is-active');
      applyPreset(btn.dataset.preset);
    });
  });
}

function applyPreset(name){
  const today = new Date();
  let from, to = endOfDay(today), granularity;

  if (name === 'month'){
    from = startOfDay(new Date(today.getFullYear(), today.getMonth(), 1));
    granularity = 'day';
  } else if (name === 'semester'){
    const half = today.getMonth() < 6 ? 0 : 6;
    from = startOfDay(new Date(today.getFullYear(), half, 1));
    granularity = 'month';
  } else if (name === 'year'){
    from = startOfDay(new Date(today.getFullYear(), 0, 1));
    granularity = 'month';
  } else {
    const bounds = getGlobalReadingBounds();
    from = startOfDay(bounds.min || today);
    to   = endOfDay(bounds.max || today);
    granularity = 'month';
  }

  state.range = { from, to };
  state.granularity = granularity;

  const fromEl = document.getElementById('wcFrom');
  const toEl   = document.getElementById('wcTo');
  fromEl.value = isoDate(from);
  toEl.value   = isoDate(to);
  if (fromEl._flatpickr) fromEl._flatpickr.setDate(from);
  if (toEl._flatpickr)   toEl._flatpickr.setDate(to);

  document.querySelectorAll('[data-granularity]').forEach(b=>{
    b.classList.toggle('is-active', b.dataset.granularity === granularity);
  });

  syncSubtitle();
  refreshAll();
  scheduleSaveRange(isoDate(from), isoDate(to));
}

function syncSubtitle(){
  const el = document.getElementById('wcSubtitle');
  if (!el) return;
  const f = state.range.from, t = state.range.to;
  el.textContent = `${f.toLocaleDateString('fr-FR')} → ${t.toLocaleDateString('fr-FR')}`;
}

/* ------------ Filtrer les compteurs ------------ */
function setupFilterToggle(){
  const btn = document.getElementById('wcToggleFilters');
  const panel = document.getElementById('wcFilterPanel');
  if (!btn || !panel) return;
  btn.addEventListener('click', ()=>{
    panel.hidden = !panel.hidden;
    btn.classList.toggle('is-active', !panel.hidden);
  });
}

function renderFilterPanel(){
  const panel = document.getElementById('wcFilterPanel');
  if (!panel) return;

  const groups = new Map();
  (BOOT.meters||[]).forEach(m=>{
    const key = m.apartment_id != null ? String(m.apartment_id) : 'none';
    if (!groups.has(key)) groups.set(key, { label: m.apartment_name || 'Sans appartement', meters: [] });
    groups.get(key).meters.push(m);
  });
  const showHeaders = groups.size > 1;

  panel.innerHTML = '';

  const actions = document.createElement('div');
  actions.className = 'wc-filter-actions';
  const allBtn = document.createElement('button');
  allBtn.type = 'button'; allBtn.className = 'wc-link-btn'; allBtn.textContent = 'Tout sélectionner';
  const noneBtn = document.createElement('button');
  noneBtn.type = 'button'; noneBtn.className = 'wc-link-btn'; noneBtn.textContent = 'Tout désélectionner';
  allBtn.addEventListener('click', ()=>{ state.metersSelected = (BOOT.meters||[]).map(m=>m.meter_id); renderFilterPanel(); refreshAll(); });
  noneBtn.addEventListener('click', ()=>{ state.metersSelected = []; renderFilterPanel(); refreshAll(); });
  actions.appendChild(allBtn); actions.appendChild(noneBtn);
  panel.appendChild(actions);

  Array.from(groups.values())
    .sort((a,b)=>a.label.localeCompare(b.label,'fr',{numeric:true}))
    .forEach(g=>{
      const wrap = document.createElement('div');
      wrap.className = 'wc-filter-group';
      if (showHeaders){
        const h = document.createElement('div');
        h.className = 'wc-filter-group-label';
        h.textContent = g.label;
        wrap.appendChild(h);
      }
      const row = document.createElement('div');
      row.className = 'wc-filter-group-row';
      g.meters.forEach(m=>{
        const label = document.createElement('label');
        label.className = 'wc-chip-check';
        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = state.metersSelected.includes(m.meter_id);
        cb.addEventListener('change', ()=>{
          if (cb.checked){ if (!state.metersSelected.includes(m.meter_id)) state.metersSelected.push(m.meter_id); }
          else { state.metersSelected = state.metersSelected.filter(x=>x!==m.meter_id); }
          refreshAll();
        });
        const span = document.createElement('span');
        span.textContent = m.reference || `Compteur ${m.meter_id}`;
        label.appendChild(cb); label.appendChild(span);
        row.appendChild(label);
      });
      wrap.appendChild(row);
      panel.appendChild(wrap);
    });
}

/* ------------ DONNÉES ------------ */
function getGlobalReadingBounds(){
  let min=null, max=null;
  for (const list of Object.values(BOOT.readings||{})){
    for (const r of list){
      const d = new Date(r.date);
      if (!min || d < min) min = d;
      if (!max || d > max) max = d;
    }
  }
  return {min, max};
}

function getRawSeries(mid){
  return (BOOT.readings?.[mid]||[])
    .map(r=>({date:new Date(r.date), value:Number(r.value)}))
    .filter(r=>!isNaN(r.value))
    .sort((a,b)=>a.date-b.date);
}

// Consommation quotidienne interpolée entre relevés réels consécutifs, restreinte
// à une fenêtre [boundStart, boundEnd].
function computeConsumptionSeries(mid, boundStart, boundEnd){
  const all = getRawSeries(mid);
  if (all.length < 2) return [];

  const out = [];
  for (let i=1;i<all.length;i++){
    const prev = all[i-1], cur = all[i];
    const start = startOfDay(prev.date);
    const end = startOfDay(cur.date);
    const days = Math.floor((end - start) / 86400000);
    if (days <= 0) continue;

    const delta = cur.value - prev.value;
    if (delta < 0) continue; // ignore remise à zéro / erreur de saisie
    const rate = delta / days;
    if (!isFinite(rate)) continue;

    const day = new Date(start);
    day.setDate(day.getDate() + 1);
    while (day <= end){
      if (day >= boundStart && day <= boundEnd) out.push({date: new Date(day), value: rate});
      day.setDate(day.getDate() + 1);
    }
  }
  return out;
}

function getConsumptionSeries(mid){
  return computeConsumptionSeries(mid, startOfDay(state.range.from), startOfDay(state.range.to));
}

/* ------------ Regroupement ------------ */
function buildGroups(){
  const meters = (BOOT.meters||[]).filter(m => state.metersSelected.includes(m.meter_id));

  if (state.groupBy === 'total'){
    return [{ key:'total', label:'Total sélection', meterIds: meters.map(m=>m.meter_id) }];
  }
  if (state.groupBy === 'meter'){
    return meters.map(m => ({ key:String(m.meter_id), label: meterLabel(m.meter_id), meterIds:[m.meter_id] }));
  }
  // apartment
  const map = new Map();
  meters.forEach(m=>{
    const key = m.apartment_id != null ? String(m.apartment_id) : 'none';
    const label = m.apartment_name || 'Sans appartement';
    if (!map.has(key)) map.set(key, { key, label, meterIds: [] });
    map.get(key).meterIds.push(m.meter_id);
  });
  return Array.from(map.values()).sort((a,b)=>a.label.localeCompare(b.label,'fr',{numeric:true}));
}

/* ------------ Agrégation par granularité ------------ */
function periodKey(d){
  if (state.granularity==='day')   return d.toISOString().slice(0,10);
  if (state.granularity==='year')  return String(d.getFullYear());
  return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}`;
}
function comparePeriodKey(a,b){
  const pa = a.split('-').map(Number), pb = b.split('-').map(Number);
  if (pa[0]!==pb[0]) return pa[0]-pb[0];
  if ((pa[1]||0)!==(pb[1]||0)) return (pa[1]||0)-(pb[1]||0);
  return (pa[2]||0)-(pb[2]||0);
}
function prettyLabel(k){
  if (state.granularity === 'year') return k;
  if (state.granularity === 'month'){
    const [y,m] = k.split('-');
    return new Date(Number(y), Number(m)-1, 1).toLocaleDateString('fr-FR', { month:'short', year:'numeric' });
  }
  return new Date(k+'T00:00:00').toLocaleDateString('fr-FR', { day:'2-digit', month:'short' });
}
function aggregate(series){
  const map = new Map();
  for (const p of series) map.set(periodKey(p.date), (map.get(periodKey(p.date))||0) + p.value);
  const labels = Array.from(map.keys()).sort(comparePeriodKey);
  return { labels, values: labels.map(k=>Number(map.get(k).toFixed(3))) };
}

const WC_PALETTE = ['#0fb7b7', '#6366f1', '#f97316', '#ec4899', '#22c55e', '#eab308', '#0ea5e9', '#a855f7'];
function wcColor(i){ return WC_PALETTE[i % WC_PALETTE.length]; }

/* ------------ Chart : barres empilées (groupes) + ligne (officiel) ------------ */
function renderChart(){
  const ctx = document.getElementById('wcChart').getContext('2d');
  const groups = buildGroups();

  const groupAggs = groups.map(g=>{
    const series = [];
    g.meterIds.forEach(mid => series.push(...getConsumptionSeries(mid)));
    return { ...g, agg: aggregate(series) };
  });

  let officialAgg = null;
  if (BOOT.official) officialAgg = aggregate(getConsumptionSeries(BOOT.official.meter_id));

  const labelsSet = new Set();
  groupAggs.forEach(g => g.agg.labels.forEach(l=>labelsSet.add(l)));
  if (officialAgg) officialAgg.labels.forEach(l=>labelsSet.add(l));
  const labels = Array.from(labelsSet).sort(comparePeriodKey);

  const datasets = groupAggs.map((g,i)=>{
    const valMap = new Map(g.agg.labels.map((l,j)=>[l, g.agg.values[j]]));
    return {
      type: 'bar',
      label: g.label,
      data: labels.map(l => valMap.has(l) ? valMap.get(l) : 0),
      backgroundColor: wcColor(i),
      stack: 'sel',
      borderRadius: 3,
      maxBarThickness: 46,
    };
  });

  if (officialAgg){
    const valMap = new Map(officialAgg.labels.map((l,j)=>[l, officialAgg.values[j]]));
    datasets.push({
      type: 'line',
      label: 'Compteur officiel (Eau IDF)',
      data: labels.map(l => valMap.has(l) ? valMap.get(l) : null),
      borderColor: '#f59e0b',
      backgroundColor: 'transparent',
      borderWidth: 2.5,
      borderDash: [6,4],
      pointRadius: 3,
      pointBackgroundColor: '#f59e0b',
      tension: .25,
      spanGaps: true,
      order: -1,
    });
  }

  if (state.chart) state.chart.destroy();
  state.chart = new Chart(ctx, {
    type: 'bar',
    data: { labels: labels.map(prettyLabel), datasets },
    options: {
      responsive: true,
      scales: {
        x: { stacked: true, ticks:{ maxRotation:0, autoSkip:true } },
        y: { stacked: true, beginAtZero:true, title:{ display:true, text:'m³' } }
      },
      plugins:{
        legend:{ position:'top' },
        tooltip:{ callbacks:{ label: (c)=> `${c.dataset.label}: ${Number(c.parsed.y ?? 0).toFixed(2)} m³` } }
      }
    }
  });
}

/* ------------ KPIs ------------ */
function updateKpis(){
  const groups = buildGroups();
  let total = 0;
  let lastDate = null;

  groups.forEach(g=> g.meterIds.forEach(mid=>{
    total += getConsumptionSeries(mid).reduce((s,p)=>s+p.value, 0);
    const raw = getRawSeries(mid);
    if (raw.length){ const d = raw[raw.length-1].date; if (!lastDate || d > lastDate) lastDate = d; }
  }));

  setText('kpiTotal', `${total.toFixed(2)} m³`);

  const note = document.getElementById('wcExtraNote');
  const diffKpi = document.getElementById('kpiDiff');

  if (BOOT.official){
    const officialTotal = getConsumptionSeries(BOOT.official.meter_id).reduce((s,p)=>s+p.value, 0);
    const raw = getRawSeries(BOOT.official.meter_id);
    if (raw.length){ const d = raw[raw.length-1].date; if (!lastDate || d > lastDate) lastDate = d; }

    setText('kpiOfficial', `${officialTotal.toFixed(2)} m³`);
    const diff = officialTotal - total;
    const pct = officialTotal > 0 ? (diff/officialTotal*100) : null;
    diffKpi.textContent = `${diff>=0?'+':''}${diff.toFixed(2)} m³${pct!=null?` (${pct>=0?'+':''}${pct.toFixed(1)}%)`:''}`;
    diffKpi.classList.toggle('is-bad', diff < 0);
    if (note) note.hidden = false;
  } else {
    setText('kpiOfficial', '—');
    diffKpi.textContent = '—';
    diffKpi.classList.remove('is-bad');
    if (note) note.hidden = true;
  }

  setText('kpiCost', `${(total*state.eurPerM3).toFixed(2)} €`);
  setText('kpiLast', lastDate ? lastDate.toLocaleDateString('fr-FR') : '—');
}

/* ------------ Prix €/m³ & plage (persistance) ------------ */
function schedulePriceSave(value){
  clearTimeout(state.priceSaveTimer);
  state.priceSaveTimer = setTimeout(()=>savePrice(value), 500);
}
async function savePrice(value){
  try{
    await fetch('api/water_price.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ value, csrf: BOOT.csrf })
    });
  }catch(e){ console.error(e); }
}

function scheduleSaveRange(from, to){
  clearTimeout(state.rangeSaveTimer);
  state.rangeSaveTimer = setTimeout(()=>saveRange(from,to), 600);
}
async function saveRange(from, to){
  try{
    await fetch('api/water_range.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ from, to, csrf: BOOT.csrf })
    });
  }catch(e){ console.error(e); }
}

/* ------------ Utils ------------ */
function isoDate(d){ const x=new Date(d); x.setHours(0,0,0,0); return x.toISOString().slice(0,10); }
function startOfDay(d){ const x=new Date(d); x.setHours(0,0,0,0); return x; }
function endOfDay(d){ const x=new Date(d); x.setHours(23,59,59,999); return x; }
function setText(id, text){ const el=document.getElementById(id); if(el) el.textContent=text; }

/* ================= DÉCLARER UN RELEVÉ ================= */
let declareState = { meterId: null, lastValue: null, lastDate: null, submitting: false };

function setupDeclareModal(){
  const btn = document.getElementById('wcDeclareBtn');
  const overlay = document.getElementById('wcOverlay');
  const closeBtn = document.getElementById('wcModalClose');
  const cancelBtn = document.getElementById('wcModalCancel');
  if (!btn || !overlay) return;

  btn.addEventListener('click', openDeclareModal);
  closeBtn.addEventListener('click', closeDeclareModal);
  cancelBtn.addEventListener('click', closeDeclareModal);
  overlay.addEventListener('click', (e)=>{ if (e.target === overlay) closeDeclareModal(); });
  document.addEventListener('keydown', (e)=>{
    if (e.key === 'Escape' && !overlay.hidden) closeDeclareModal();
  });

  setupMeterListbox();

  document.getElementById('wcNewValue').addEventListener('input', onValueInput);
  document.getElementById('wcModalSubmit').addEventListener('click', submitReading);
}

function openDeclareModal(){
  const overlay = document.getElementById('wcOverlay');
  overlay.hidden = false;
  overlay.classList.remove('is-closing');
  document.getElementById('wcStepForm').hidden = false;
  document.getElementById('wcStepSuccess').hidden = true;
  document.body.style.overflow = 'hidden';
  resetDeclareForm();
}

function closeDeclareModal(){
  const overlay = document.getElementById('wcOverlay');
  if (overlay.hidden) return;
  overlay.classList.add('is-closing');
  document.getElementById('wcMeterListbox').hidden = true;
  document.getElementById('wcMeterToggleBtn').classList.remove('is-open');
  setTimeout(()=>{
    overlay.hidden = true;
    overlay.classList.remove('is-closing');
    document.body.style.overflow = '';
  }, 180);
}

function resetDeclareForm(){
  declareState = { meterId: null, lastValue: null, lastDate: null, submitting: false };

  const textEl = document.getElementById('wcMeterSelectText');
  textEl.textContent = 'Sélectionner un compteur…';
  textEl.classList.add('is-placeholder');

  document.getElementById('wcLastCard').hidden = true;
  document.getElementById('wcValueField').hidden = true;
  document.getElementById('wcDateField').hidden = true;
  document.getElementById('wcDeltaPreview').hidden = true;
  document.getElementById('wcFieldError').hidden = true;

  const valueInput = document.getElementById('wcNewValue');
  valueInput.value = '';
  valueInput.classList.remove('is-invalid');

  document.getElementById('wcModalSubmit').disabled = true;
  const spinner = document.getElementById('wcBtnSpinner');
  spinner.hidden = true;
  document.getElementById('wcModalSubmit').querySelector('.wc-btn-label').textContent = 'Enregistrer';

  document.getElementById('wcMeterSearch').value = '';
  renderMeterOptions('');

  const dateEl = document.getElementById('wcReadingDate');
  const today = localIsoDate(new Date());
  if (dateEl._flatpickr) dateEl._flatpickr.destroy();
  dateEl.value = today;
  if (window.flatpickr){
    flatpickr(dateEl, { dateFormat:'Y-m-d', altInput:true, altFormat:'j F Y', allowInput:true, maxDate:'today', defaultDate: today });
  }
}

function setupMeterListbox(){
  const toggleBtn = document.getElementById('wcMeterToggleBtn');
  const listbox = document.getElementById('wcMeterListbox');
  const search = document.getElementById('wcMeterSearch');

  toggleBtn.addEventListener('click', (e)=>{
    e.stopPropagation();
    const isOpen = !listbox.hidden;
    if (isOpen){
      listbox.hidden = true;
      toggleBtn.classList.remove('is-open');
      toggleBtn.setAttribute('aria-expanded','false');
    } else {
      listbox.hidden = false;
      toggleBtn.classList.add('is-open');
      toggleBtn.setAttribute('aria-expanded','true');
      search.value = '';
      renderMeterOptions('');
      setTimeout(()=>search.focus(), 30);
    }
  });

  search.addEventListener('input', ()=> renderMeterOptions(search.value));

  document.addEventListener('click', (e)=>{
    if (!listbox.hidden && !listbox.contains(e.target) && e.target !== toggleBtn){
      listbox.hidden = true;
      toggleBtn.classList.remove('is-open');
      toggleBtn.setAttribute('aria-expanded','false');
    }
  });
}

// YYYY-MM-DD en heure LOCALE (contrairement à isoDate(), qui passe par l'UTC
// et peut décaler d'un jour selon le fuseau — inadapté pour comparer "aujourd'hui").
function localIsoDate(d){
  const x = new Date(d);
  const y = x.getFullYear();
  const m = String(x.getMonth()+1).padStart(2,'0');
  const day = String(x.getDate()).padStart(2,'0');
  return `${y}-${m}-${day}`;
}

// Un relevé (quelconque) a-t-il déjà été saisi aujourd'hui pour ce compteur ?
function hasReadingToday(mid){
  const today = localIsoDate(new Date());
  return (BOOT.readings?.[mid]||[]).some(r => String(r.date).slice(0,10) === today);
}

function renderMeterOptions(filter){
  const box = document.getElementById('wcMeterOptions');
  box.innerHTML = '';
  const isAdmin = (BOOT?.user?.right === 'admin');
  const q = (filter||'').trim().toLowerCase();
  const meters = (BOOT.meters||[]).filter(m=>{
    if (!q) return true;
    const hay = `${m.reference||''} ${m.description||''} ${m.apartment_name||''}`.toLowerCase();
    return hay.includes(q);
  });

  if (!meters.length){
    const empty = document.createElement('div');
    empty.className = 'wc-meter-empty';
    empty.textContent = 'Aucun compteur trouvé';
    box.appendChild(empty);
    return;
  }

  meters.forEach(m=>{
    const doneToday = hasReadingToday(m.meter_id);

    const opt = document.createElement('div');
    opt.className = 'wc-meter-option' + (doneToday ? ' is-done-today' : '');
    opt.setAttribute('role','option');
    if (declareState.meterId === m.meter_id) opt.classList.add('is-active');

    const refRow = document.createElement('div');
    refRow.className = 'wc-meter-option-ref';
    refRow.textContent = m.reference || `Compteur ${m.meter_id}`;
    if (isAdmin && m.apartment_name){
      const badge = document.createElement('span');
      badge.className = 'wc-meter-option-apt';
      badge.textContent = m.apartment_name;
      refRow.appendChild(badge);
    }
    if (doneToday){
      const doneBadge = document.createElement('span');
      doneBadge.className = 'wc-meter-option-done';
      doneBadge.title = 'Relevé déjà fait aujourd’hui';
      doneBadge.innerHTML = '<svg viewBox="0 0 24 24" width="12" height="12" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg> Fait aujourd’hui';
      refRow.appendChild(doneBadge);
    }
    opt.appendChild(refRow);

    if (m.description){
      const desc = document.createElement('div');
      desc.className = 'wc-meter-option-desc';
      desc.textContent = m.description;
      opt.appendChild(desc);
    }

    opt.addEventListener('click', ()=> selectMeterForDeclare(m.meter_id));
    box.appendChild(opt);
  });
}

function selectMeterForDeclare(mid){
  declareState.meterId = mid;

  document.getElementById('wcMeterListbox').hidden = true;
  document.getElementById('wcMeterToggleBtn').classList.remove('is-open');

  const textEl = document.getElementById('wcMeterSelectText');
  textEl.textContent = meterLabel(mid);
  textEl.classList.remove('is-placeholder');

  const raw = getRawSeries(mid);
  const last = raw.length ? raw[raw.length-1] : null;
  declareState.lastValue = last ? last.value : null;
  declareState.lastDate = last ? last.date : null;

  const lastCard = document.getElementById('wcLastCard');
  if (last){
    lastCard.hidden = false;
    animateCountUp(document.getElementById('wcLastCardValue'), last.value);
    document.getElementById('wcLastCardDate').textContent = `Relevé le ${last.date.toLocaleDateString('fr-FR')}`;
  } else {
    lastCard.hidden = true;
  }

  document.getElementById('wcValueField').hidden = false;
  document.getElementById('wcDateField').hidden = false;

  const valueInput = document.getElementById('wcNewValue');
  valueInput.value = '';
  valueInput.classList.remove('is-invalid');
  document.getElementById('wcFieldError').hidden = true;
  document.getElementById('wcDeltaPreview').hidden = true;
  document.getElementById('wcModalSubmit').disabled = true;

  setTimeout(()=>valueInput.focus(), 60);
}

function animateCountUp(el, target){
  const start = 0, duration = 500, t0 = performance.now();
  function tick(now){
    const p = Math.min(1, (now - t0)/duration);
    const eased = 1 - Math.pow(1-p, 3);
    el.textContent = (start + (target-start)*eased).toFixed(3);
    if (p < 1) requestAnimationFrame(tick);
    else el.textContent = Number(target).toFixed(3);
  }
  requestAnimationFrame(tick);
}

function onValueInput(){
  const valueInput = document.getElementById('wcNewValue');
  const errorEl = document.getElementById('wcFieldError');
  const deltaEl = document.getElementById('wcDeltaPreview');
  const badgeEl = document.getElementById('wcDeltaBadge');
  const submitBtn = document.getElementById('wcModalSubmit');
  const raw = valueInput.value.trim();

  valueInput.classList.remove('is-invalid');
  errorEl.hidden = true;
  deltaEl.hidden = true;

  if (!declareState.meterId || raw === ''){ submitBtn.disabled = true; return; }
  const val = Number(raw);
  if (Number.isNaN(val) || val < 0){ submitBtn.disabled = true; return; }

  if (declareState.lastValue != null && val < declareState.lastValue){
    valueInput.classList.add('is-invalid');
    errorEl.textContent = `La valeur doit être ≥ au dernier index (${Number(declareState.lastValue).toFixed(3)} m³).`;
    errorEl.hidden = false;
    submitBtn.disabled = true;
    return;
  }

  if (declareState.lastValue != null){
    const delta = val - declareState.lastValue;
    badgeEl.textContent = `+${delta.toFixed(3)} m³`;
    deltaEl.hidden = false;
  }
  submitBtn.disabled = false;
}

function submitReading(){
  if (declareState.submitting) return;
  const valueInput = document.getElementById('wcNewValue');
  const dateEl = document.getElementById('wcReadingDate');
  const val = Number(valueInput.value);
  const date = dateEl.value;
  if (!declareState.meterId || Number.isNaN(val) || !date) return;

  declareState.submitting = true;
  const submitBtn = document.getElementById('wcModalSubmit');
  const spinner = document.getElementById('wcBtnSpinner');
  const label = submitBtn.querySelector('.wc-btn-label');
  submitBtn.disabled = true;
  spinner.hidden = false;
  label.textContent = 'Enregistrement…';

  const payload = {
    csrf: BOOT?.csrf || '',
    date,
    readings: [{ water_meter_id: declareState.meterId, meter_value: val }]
  };

  fetch('api/water_readings_save.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF': BOOT?.csrf || '' },
    body: JSON.stringify(payload)
  })
    .then(r=>r.json())
    .then(res=>{
      spinner.hidden = true;
      label.textContent = 'Enregistrer';
      if (res && res.success){
        applySavedReading(declareState.meterId, date, val);
        showDeclareSuccess(declareState.meterId, val);
      } else {
        submitBtn.disabled = false;
        const errorEl = document.getElementById('wcFieldError');
        const msg = res?.message || (Array.isArray(res?.errors) ? res.errors.join(' ') : 'Enregistrement impossible.');
        errorEl.textContent = msg;
        errorEl.hidden = false;
        valueInput.classList.add('is-invalid');
      }
      declareState.submitting = false;
    })
    .catch(err=>{
      console.warn('Erreur sauvegarde relevé', err);
      spinner.hidden = true;
      label.textContent = 'Enregistrer';
      submitBtn.disabled = false;
      declareState.submitting = false;
      const errorEl = document.getElementById('wcFieldError');
      errorEl.textContent = 'Erreur réseau, veuillez réessayer.';
      errorEl.hidden = false;
    });
}

function applySavedReading(mid, date, value){
  if (!BOOT.readings) BOOT.readings = {};
  if (!BOOT.readings[mid]) BOOT.readings[mid] = [];
  const existing = BOOT.readings[mid].find(r=>r.date === date);
  if (existing) existing.value = value;
  else BOOT.readings[mid].push({ date, value });
  BOOT.readings[mid].sort((a,b)=> new Date(a.date) - new Date(b.date));

  // Étend la plage affichée si le nouveau relevé la dépasse.
  const d = endOfDay(new Date(date));
  if (d > state.range.to){
    state.range.to = d;
    document.getElementById('wcTo').value = isoDate(d);
    syncSubtitle();
  }
  refreshAll();
}

function showDeclareSuccess(mid, value){
  document.getElementById('wcStepForm').hidden = true;
  document.getElementById('wcStepSuccess').hidden = false;
  document.getElementById('wcSuccessDetail').textContent = `${meterLabel(mid)} · ${Number(value).toFixed(3)} m³`;

  if (window.Swal){
    Swal.fire({ toast:true, position:'top-end', icon:'success', title:'Relevé enregistré', showConfirmButton:false, timer:2200, timerProgressBar:true });
  }

  setTimeout(()=> closeDeclareModal(), 1400);
}
