// electricity_consumption.js
const BOOT = (()=>{ try{ return JSON.parse(document.getElementById('ec-boot').textContent); }catch{ return {}; } })();

let state = {
  granularity: 'month',      // 'day' | 'month' | 'year'
  eurPerKwh: BOOT?.ui?.eur_per_kwh || 0.25,
  range: null,
  chart: null,
  priceSaveTimer: null,
  rangeSaveTimer: null,
};

const isAdmin = !!BOOT?.user?.is_admin;

document.addEventListener('DOMContentLoaded', init);

function init(){
  const bounds = getGlobalDayBounds();
  let from = startOfDay(bounds.min || new Date());
  let to   = endOfDay(bounds.max || new Date());
  if (BOOT?.ui?.saved_range?.from && BOOT?.ui?.saved_range?.to){
    const sf = new Date(BOOT.ui.saved_range.from);
    const st = new Date(BOOT.ui.saved_range.to);
    if (!isNaN(sf) && !isNaN(st)){ from = startOfDay(sf); to = endOfDay(st); }
  }
  state.range = { from, to };

  setupHeader();
  if (isAdmin){
    setupPriceInput();
    setupDeclareModal();
    setupSyncButton();
  }
  syncSubtitle();
  renderSyncInfo();

  renderChart();
  updateKpis();
}

/* ------------ Données brutes : explosion des périodes en jours ------------ */
// Chaque relevé {period_start, period_end, kwh, source} est réparti uniformément
// sur les jours qu'il couvre (utile pour les relevés manuels multi-jours, ex.
// une facture bimestrielle). Les relevés Enedis couvrent déjà un seul jour.
function getDailySeries(){
  const byDay = new Map(); // 'YYYY-MM-DD' -> { kwh, sources:Set }
  const readingsByMeter = BOOT.readings || {};
  Object.values(readingsByMeter).forEach(list=>{
    (list||[]).forEach(r=>{
      const start = new Date(r.period_start + 'T00:00:00');
      const end   = new Date(r.period_end + 'T00:00:00');
      const days = Math.round((end - start) / 86400000) + 1;
      if (days <= 0) return;
      const share = r.kwh / days;
      for (let i=0;i<days;i++){
        const d = new Date(start); d.setDate(d.getDate()+i);
        const key = isoDate(d);
        if (!byDay.has(key)) byDay.set(key, { kwh:0, sources:new Set() });
        const bucket = byDay.get(key);
        bucket.kwh += share;
        bucket.sources.add(r.source);
      }
    });
  });
  return byDay;
}

function getGlobalDayBounds(){
  const byDay = getDailySeries();
  const keys = Array.from(byDay.keys()).sort();
  if (!keys.length) return { min:null, max:null };
  return { min: new Date(keys[0]+'T00:00:00'), max: new Date(keys[keys.length-1]+'T00:00:00') };
}

/* ------------ Agrégation par granularité ------------ */
function periodKeyFor(dateStr, granularity){
  if (granularity === 'day') return dateStr;
  if (granularity === 'year') return dateStr.slice(0,4);
  return dateStr.slice(0,7); // month YYYY-MM
}

function prettyLabel(key, granularity){
  if (granularity === 'year') return key;
  if (granularity === 'month'){
    const [y,m] = key.split('-');
    const d = new Date(Number(y), Number(m)-1, 1);
    return d.toLocaleDateString('fr-FR', { month:'short', year:'numeric' });
  }
  const d = new Date(key+'T00:00:00');
  return d.toLocaleDateString('fr-FR', { day:'2-digit', month:'short' });
}

function aggregateForRange(range, granularity){
  const byDay = getDailySeries();
  const buckets = new Map(); // key -> { kwh, hasManual, hasEnedis }
  const from = startOfDay(range.from), to = endOfDay(range.to);

  Array.from(byDay.keys()).sort().forEach(dateStr=>{
    const d = new Date(dateStr+'T00:00:00');
    if (d < from || d > to) return;
    const key = periodKeyFor(dateStr, granularity);
    if (!buckets.has(key)) buckets.set(key, { kwh:0, hasManual:false, hasEnedis:false });
    const b = buckets.get(key);
    const day = byDay.get(dateStr);
    b.kwh += day.kwh;
    if (day.sources.has('manual')) b.hasManual = true;
    if (day.sources.has('enedis')) b.hasEnedis = true;
  });

  const labels = Array.from(buckets.keys()).sort();
  return {
    labels,
    display: labels.map(k=>prettyLabel(k, granularity)),
    values: labels.map(k=>Math.round(buckets.get(k).kwh*1000)/1000),
    hasManual: labels.some(k=>buckets.get(k).hasManual),
  };
}

/* ------------ UI HEADER ------------ */
function setupHeader(){
  const fromEl = document.getElementById('ecFrom');
  const toEl   = document.getElementById('ecTo');

  const fp = window.flatpickr;
  let fpFrom, fpTo;
  if (fp){
    fpFrom = fp(fromEl, { dateFormat:'d/m/Y', locale:'fr', defaultDate: state.range.from,
      onChange: (sel)=>{ if(sel[0]){ state.range.from = startOfDay(sel[0]); onRangeChanged(); } } });
    fpTo = fp(toEl, { dateFormat:'d/m/Y', locale:'fr', defaultDate: state.range.to,
      onChange: (sel)=>{ if(sel[0]){ state.range.to = endOfDay(sel[0]); onRangeChanged(); } } });
  }

  document.querySelectorAll('.ec-segment').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      document.querySelectorAll('.ec-segment').forEach(b=>b.classList.remove('is-active'));
      btn.classList.add('is-active');
      state.granularity = btn.dataset.granularity;
      renderChart();
      updateKpis();
    });
  });
}

function onRangeChanged(){
  syncSubtitle();
  renderChart();
  updateKpis();
  scheduleSaveRange(state.range.from, state.range.to);
}

function syncSubtitle(){
  const el = document.getElementById('ecSubtitle');
  if (!el) return;
  const f = state.range.from, t = state.range.to;
  el.textContent = `Parties communes · ${f.toLocaleDateString('fr-FR')} → ${t.toLocaleDateString('fr-FR')}`;
}

function renderSyncInfo(){
  const el = document.getElementById('ecSyncInfo');
  if (!el) return;
  const last = BOOT?.ui?.last_sync;
  if (!last){ el.textContent = ''; return; }
  const d = new Date(last+'T00:00:00');
  const days = Math.round((startOfDay(new Date()) - d) / 86400000);
  el.textContent = days <= 0 ? 'Données Enedis à jour' : `Dernière donnée Enedis : il y a ${days} j`;
}

/* ------------ Chart ------------ */
function renderChart(){
  const ctx = document.getElementById('ecChart').getContext('2d');
  const agg = aggregateForRange(state.range, state.granularity);

  if (state.chart) state.chart.destroy();
  state.chart = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: agg.display,
      datasets: [{
        label: 'Consommation (kWh)',
        data: agg.values,
        backgroundColor: 'rgba(245,158,11,.55)',
        borderColor: '#f59e0b',
        borderWidth: 1,
        borderRadius: 4,
        maxBarThickness: 42,
      }]
    },
    options: {
      responsive: true,
      scales: {
        x: { ticks:{ maxRotation:0, autoSkip:true } },
        y: { beginAtZero:true, title:{ display:true, text:'kWh' } }
      },
      plugins: {
        legend: { display:false },
        tooltip: { callbacks: { label: (c)=>`${Number(c.parsed.y).toFixed(2)} kWh` } }
      }
    }
  });

  const note = document.getElementById('ecExtraNote');
  if (note){
    if (agg.hasManual){
      note.hidden = false;
      note.textContent = 'Certaines périodes incluent des relevés saisis manuellement (réparti uniformément sur la période déclarée).';
    } else {
      note.hidden = true;
    }
  }
}

/* ------------ KPIs ------------ */
function updateKpis(){
  const agg = aggregateForRange(state.range, state.granularity);
  const total = agg.values.reduce((a,b)=>a+b,0);
  const days = Math.max(1, Math.round((endOfDay(state.range.to) - startOfDay(state.range.from)) / 86400000) + 1);
  const avgPerDay = total / days;
  const peak = agg.values.length ? Math.max(...agg.values) : 0;
  const cost = total * state.eurPerKwh;

  setText('kpiTotal', `${total.toFixed(2)} kWh`);
  setText('kpiAvg', `${avgPerDay.toFixed(2)} kWh`);
  setText('kpiPeak', `${peak.toFixed(2)} kWh`);
  setText('kpiCost', `${cost.toFixed(2)} €`);

  const last = BOOT?.ui?.last_sync;
  setText('kpiLast', last ? new Date(last+'T00:00:00').toLocaleDateString('fr-FR') : '—');
}

/* ------------ Admin : prix ------------ */
function setupPriceInput(){
  const el = document.getElementById('ecEurKwh');
  if (!el) return;
  el.addEventListener('input', ()=>{
    const v = parseFloat(el.value);
    if (!isNaN(v) && v >= 0){
      state.eurPerKwh = v;
      updateKpis();
      schedulePriceSave(v);
    }
  });
}

function schedulePriceSave(value){
  clearTimeout(state.priceSaveTimer);
  state.priceSaveTimer = setTimeout(()=>savePrice(value), 500);
}

async function savePrice(value){
  try{
    await fetch('api/electricity_price_save.php', {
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
    await fetch('api/electricity_range.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ from: isoDate(from), to: isoDate(to), csrf: BOOT.csrf })
    });
  }catch(e){ console.error(e); }
}

function showToast(message, type='default', ms=3200){
  let el = document.getElementById('ecToast');
  if (!el){
    el = document.createElement('div');
    el.id = 'ecToast';
    el.className = 'ec-toast';
    document.body.appendChild(el);
  }
  el.textContent = message;
  el.className = `ec-toast is-visible ${type==='error'?'is-error':type==='success'?'is-success':''}`;
  clearTimeout(el._hideTimer);
  el._hideTimer = setTimeout(()=> el.classList.remove('is-visible'), ms);
}

/* ------------ Admin : synchronisation Enedis ------------ */
function setupSyncButton(){
  const btn = document.getElementById('ecSyncBtn');
  if (!btn) return;
  const icon = btn.querySelector('.ec-sync-icon');
  const spinner = btn.querySelector('.ec-btn-spinner');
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
      const r = await fetch('api/electricity_sync.php', {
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

/* ------------ Admin : modale déclaration manuelle ------------ */
function setupDeclareModal(){
  const overlay = document.getElementById('ecOverlay');
  const btn = document.getElementById('ecDeclareBtn');
  const closeBtn = document.getElementById('ecModalClose');
  const cancelBtn = document.getElementById('ecModalCancel');
  const submitBtn = document.getElementById('ecModalSubmit');
  if (!overlay || !btn) return;

  const startEl = document.getElementById('ecPeriodStart');
  const endEl   = document.getElementById('ecPeriodEnd');
  const fp = window.flatpickr;
  if (fp){
    fp(startEl, { dateFormat:'d/m/Y', locale:'fr' });
    fp(endEl, { dateFormat:'d/m/Y', locale:'fr' });
  }

  function open(){ overlay.hidden = false; }
  function close(){ overlay.hidden = true; document.getElementById('ecFieldError').hidden = true; }

  btn.addEventListener('click', open);
  closeBtn.addEventListener('click', close);
  cancelBtn.addEventListener('click', close);
  overlay.addEventListener('click', (e)=>{ if (e.target === overlay) close(); });

  submitBtn.addEventListener('click', async ()=>{
    const errEl = document.getElementById('ecFieldError');
    errEl.hidden = true;

    const ps = parseFrDate(startEl.value);
    const pe = parseFrDate(endEl.value);
    const kwh = parseFloat(document.getElementById('ecKwhValue').value);

    if (!ps || !pe || ps > pe){
      errEl.textContent = 'Merci de renseigner une période valide.';
      errEl.hidden = false; return;
    }
    if (isNaN(kwh) || kwh < 0){
      errEl.textContent = 'Merci de renseigner une consommation valide (kWh).';
      errEl.hidden = false; return;
    }

    const spinner = document.getElementById('ecBtnSpinner');
    submitBtn.disabled = true; spinner.hidden = false;
    try{
      const r = await fetch('api/electricity_readings_save.php', {
        method:'POST', headers:{'Content-Type':'application/json'},
        body: JSON.stringify({ period_start: isoDate(ps), period_end: isoDate(pe), kwh, csrf: BOOT.csrf })
      });
      const j = await r.json();
      if (j.success){
        location.reload();
      } else {
        errEl.textContent = j.message || 'Erreur lors de l\'enregistrement.';
        errEl.hidden = false;
      }
    }catch(e){
      errEl.textContent = 'Erreur réseau.';
      errEl.hidden = false;
    }finally{
      submitBtn.disabled = false; spinner.hidden = true;
    }
  });
}

/* ------------ Utils ------------ */
function isoDate(d){ const x=new Date(d); x.setHours(0,0,0,0); return x.toISOString().slice(0,10); }
function startOfDay(d){ const x=new Date(d); x.setHours(0,0,0,0); return x; }
function endOfDay(d){ const x=new Date(d); x.setHours(23,59,59,999); return x; }
function setText(id, text){ const el=document.getElementById(id); if (el) el.textContent = text; }
function parseFrDate(s){
  if (!s) return null;
  const m = String(s).trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
  if (!m) return null;
  return new Date(Number(m[3]), Number(m[2])-1, Number(m[1]));
}
