// water_consumption.js
const BOOT = (()=>{ try{ return JSON.parse(document.getElementById('wc-boot').textContent); }catch{ return {}; } })();

let state = {
  granularity: 'month',      // 'day' | 'month' | 'year'
  cumule: false,
  compare: true,             // ⇦ comparaison active par défaut
  metersSelected: [],
  eurPerM3: BOOT?.ui?.eur_per_m3 || 4.2,
  range: null,
  chart: null,
  saveTimer: null,
  lastSavedEurPerM3: BOOT?.ui?.eur_per_m3 || 4.2,
  rangeSaveTimer: null,
  lastSavedRange: BOOT?.ui?.saved_range || null,
  _extrapolationMethods: new Set()
};

const METER_MAP = new Map((BOOT.meters||[]).map(m=>[m.meter_id, m]));

// Référence du compteur + sa description (si renseignée), pour l'afficher partout
// sans avoir à se souvenir de ce que chaque numéro de compteur désigne.
function meterLabel(mid){
  const m = METER_MAP.get(mid);
  const ref = m?.reference || `Compteur ${mid}`;
  return m?.description ? `${ref} — ${m.description}` : ref;
}

document.addEventListener('DOMContentLoaded', init);

/* ------------ INIT ------------ */
function init(){
  // 1) Sélectionne tous les compteurs
  state.metersSelected = (BOOT.meters||[]).map(m=>m.meter_id);

  // 2) Plage max (min→max sur tous les relevés)
  const {min, max} = getGlobalReadingBounds();
  let from = startOfDay(min || new Date());
  let to   = endOfDay(max || new Date());
  if (BOOT?.ui?.saved_range?.from && BOOT?.ui?.saved_range?.to){
    const sf = new Date(BOOT.ui.saved_range.from);
    const st = new Date(BOOT.ui.saved_range.to);
    if (!isNaN(sf) && !isNaN(st)){
      from = startOfDay(sf);
      to   = endOfDay(st);
    }
  }
  state.range = { from, to };

  // 3) UI
  setupHeader();
  setupMetersChips(true); // true -> tous sélectionnés
  syncSubtitle();

  // 4) Render
  renderChart();
  updateKpis();
}

/* ------------ UI HEADER ------------ */
function setupHeader(){
  const fromEl = document.getElementById('wcFrom');
  const toEl   = document.getElementById('wcTo');
  fromEl.value = isoDate(state.range.from);
  toEl.value   = isoDate(state.range.to);

  // Sélecteurs de date modernes (flatpickr) : affichage FR convivial, valeur ISO
  // conservée pour le reste du code, et bornes croisées pour empêcher une plage invalide.
  if (window.flatpickr){
    flatpickr.localize(flatpickr.l10ns.fr);
    const fpOpts = { dateFormat: 'Y-m-d', altInput: true, altFormat: 'j F Y', allowInput: true };
    const fpFrom = flatpickr(fromEl, { ...fpOpts, maxDate: toEl.value || null });
    const fpTo   = flatpickr(toEl,   { ...fpOpts, minDate: fromEl.value || null });
    fpFrom.set('onChange', (dates)=>{ if (dates[0]) fpTo.set('minDate', dates[0]); });
    fpTo.set('onChange',   (dates)=>{ if (dates[0]) fpFrom.set('maxDate', dates[0]); });
  }

  fromEl.addEventListener('change', ()=>{ state.range.from = startOfDay(new Date(fromEl.value)); syncSubtitle(); refreshAll(); });
  toEl.addEventListener('change',   ()=>{ state.range.to   = endOfDay(new Date(toEl.value));   syncSubtitle(); refreshAll(); });

  const onRangeChange = ()=>{
    if (!fromEl.value || !toEl.value) return;
    scheduleSaveRange(fromEl.value, toEl.value);
  };
  fromEl.addEventListener('change', onRangeChange);
  toEl.addEventListener('change', onRangeChange);

  // Segments granularité
  document.querySelectorAll('.wc-segment').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      document.querySelectorAll('.wc-segment').forEach(b=>b.classList.remove('is-active'));
      btn.classList.add('is-active');
      state.granularity = btn.dataset.granularity;
      refreshAll();
    });
  });

  // Switches
  const sCum = document.getElementById('wcModeCumule');
  const sCmp = document.getElementById('wcCompare');
  const eur  = document.getElementById('wcEurM3');
  sCum.checked = state.cumule;
  sCmp.checked = state.compare;            // ⇦ coché
  eur.value = state.eurPerM3.toFixed(2);

  sCum.addEventListener('change', ()=>{ state.cumule = sCum.checked; refreshAll(); });
  sCmp.addEventListener('change', ()=>{ state.compare = sCmp.checked; refreshAll(); });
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
      scheduleSaveEurPerM3(next);
    };
    eur.addEventListener('input', onEurChange);
    eur.addEventListener('change', onEurChange);
  }

  const toggleBtn = document.getElementById('wcToggleMeters');
  const panel = document.getElementById('wcMeters');
  if (toggleBtn && panel){
    toggleBtn.addEventListener('click', e=>{
      e.preventDefault();
      panel.classList.toggle('is-open');
    });
    document.addEventListener('click', e=>{
      if (!panel.contains(e.target) && e.target !== toggleBtn){
        panel.classList.remove('is-open');
      }
    });
  }
}

/* ------------ METERS CHIPS ------------ */
function setupMetersChips(selectAll=false){
  const box = document.getElementById('wcMeters');
  box.innerHTML = '';
  box.classList.add('wc-apt-list');
  if (selectAll) state.metersSelected = (BOOT.meters||[]).map(m=>m.meter_id);
  renderMetersByApartment(box);
  updateChipsActive();
}
function updateChipsActive(){
  // Sync checkboxes + "tout" par appartement
  document.querySelectorAll('.wc-meter-checkbox').forEach(cb=>{
    const mid = Number(cb.dataset.mid);
    cb.checked = state.metersSelected.includes(mid);
  });
  document.querySelectorAll('.wc-apt-selectall').forEach(cb=>{
    const key = cb.dataset.apt;
    const mids = Array.from(document.querySelectorAll(`.wc-meter-checkbox[data-apt="${key}"]`))
      .map(el=>Number(el.dataset.mid));
    const selectedCount = mids.filter(mid=>state.metersSelected.includes(mid)).length;
    cb.indeterminate = selectedCount > 0 && selectedCount < mids.length;
    cb.checked = mids.length > 0 && selectedCount === mids.length;
  });
  updateMetersToggleLabel();
}

/* ------------ RANGE & SUBTITLE ------------ */
function syncSubtitle(){
  const f = state.range.from, t = state.range.to;
  const fmt = (d)=> d.toLocaleDateString('fr-FR',{day:'2-digit',month:'short',year:'numeric'});
  setText('wcSubtitle', `${fmt(f)} → ${fmt(t)}`);
}
function refreshAll(){ renderChart(); updateKpis(); }

/* ------------ DATA ------------ */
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

function getSeriesForMeter(mid){
  const raw = (BOOT.readings?.[mid]||[])
    .map(r=>({date:new Date(r.date), value:Number(r.value)}))
    .filter(r=>!isNaN(r.value))
    .sort((a,b)=>a.date-b.date);

  const {from,to} = state.range;

  if (state.cumule){
    // Index cumulés (on garde les points dans la plage)
    return raw.filter(r => r.date>=from && r.date<=to);
  }else{
    // Consommation moyenne journalière entre relevés
    return getConsumptionSeries(mid);
  }
}

// Agrégation par granularité -> {labels[], values[], extrapolated[]}
// extrapolated[i] = true si la période contient au moins un point estimé (voir
// getExtrapolatedSeries) : le bucket est alors marqué comme (partiellement) estimé.
function aggregate(series, opts = {}){
  const map = new Map();
  const counts = new Map();
  const extraCounts = new Map();
  for (const p of series){
    const k = periodKey(p.date);
    map.set(k, (map.get(k)||0) + p.value);
    counts.set(k, (counts.get(k)||0) + 1);
    if (p.extrapolated) extraCounts.set(k, (extraCounts.get(k)||0) + 1);
  }
  const entries = Array.from(map.entries()).sort((a,b)=> comparePeriodKey(a[0], b[0]));
  const labels = [];
  const values = [];
  const extrapolated = [];
  const normalize = !!opts.normalizePartial && !state.cumule && state.granularity === 'month';
  const rangeStart = startOfDay(state.range.from);
  const rangeEnd = endOfDay(state.range.to);

  for (const [k, sum] of entries){
    let val = sum;
    if (normalize){
      const bounds = getPeriodBounds(k);
      const count = counts.get(k) || 0;
      const partial = bounds.start < rangeStart || bounds.end > rangeEnd;
      if (partial && count > 0 && bounds.days > 0){
        val = sum * (bounds.days / count);
      }
    }
    labels.push(k);
    values.push(Number(val.toFixed(3)));
    extrapolated.push((extraCounts.get(k) || 0) > 0);
  }
  return { labels, values, extrapolated };
}
function aggregateMultiple(mids, opts = {}){
  const all = [];
  mids.forEach(mid=>{
    const series = getSeriesForMeter(mid);
    for (const p of series) all.push(p);
  });
  return aggregate(all, opts);
}
function periodKey(d){
  if (state.granularity==='day')   return d.toISOString().slice(0,10);        // YYYY-MM-DD
  if (state.granularity==='year')  return String(d.getFullYear());            // YYYY
  return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}`;      // YYYY-MM
}
function comparePeriodKey(a,b){
  // Tri chronologique pour 'YYYY', 'YYYY-MM', 'YYYY-MM-DD'
  const pa = a.split('-').map(Number), pb = b.split('-').map(Number);
  if (pa[0]!==pb[0]) return pa[0]-pb[0];
  if ((pa[1]||0)!==(pb[1]||0)) return (pa[1]||0)-(pb[1]||0);
  return (pa[2]||0)-(pb[2]||0);
}
function getPeriodBounds(label){
  if (state.granularity === 'month'){
    const parts = label.split('-').map(Number);
    const y = parts[0];
    const m = parts[1];
    const start = new Date(y, m - 1, 1);
    const end = new Date(y, m, 0);
    return { start: startOfDay(start), end: endOfDay(end), days: end.getDate() };
  }
  if (state.granularity === 'year'){
    const y = Number(label);
    const start = new Date(y, 0, 1);
    const end = new Date(y, 11, 31);
    const days = Math.round((startOfDay(end) - startOfDay(start)) / 86400000) + 1;
    return { start: startOfDay(start), end: endOfDay(end), days };
  }
  const d = new Date(label);
  return { start: startOfDay(d), end: endOfDay(d), days: 1 };
}

/* ------------ CHART (AXE COMMUN) ------------ */
const WC_PALETTE = ['#0fb7b7', '#6366f1', '#f97316', '#ec4899', '#22c55e', '#eab308', '#0ea5e9', '#a855f7'];
function wcColor(i){ return WC_PALETTE[i % WC_PALETTE.length]; }
function wcRgba(hex, alpha){
  const m = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex);
  if (!m) return hex;
  const [r,g,b] = [1,2,3].map(i=> parseInt(m[i],16));
  return `rgba(${r},${g},${b},${alpha})`;
}

// Construit, pour un agrégat {labels,values,extrapolated} déjà aligné sur l'axe X
// commun, un dataset "réel" (plein) + un dataset "estimé" (pointillé, même couleur,
// masqué de la légende) qui se raccordent visuellement au point de bascule.
function splitRealAndEstimate(baseLabel, agg, color){
  const realData = [];
  const extraData = [];
  let lastRealIdx = -1;
  agg.labels.forEach((l, i) => {
    if (agg.extrapolated[i]) {
      realData.push(null);
      extraData.push(agg.values[i]);
    } else {
      realData.push(agg.values[i]);
      extraData.push(null);
      lastRealIdx = i;
    }
  });
  const hasExtra = extraData.some(v => v != null);
  if (hasExtra && lastRealIdx >= 0) extraData[lastRealIdx] = agg.values[lastRealIdx]; // raccorde les deux lignes

  const out = [{
    label: baseLabel,
    data: realData,
    spanGaps: true,
    tension: .3,
    fill: !state.cumule,
    pointRadius: 2,
    borderColor: color,
    backgroundColor: color ? wcRgba(color, .12) : undefined
  }];
  if (hasExtra){
    out.push({
      label: `${baseLabel} (estimé)`,
      data: extraData,
      spanGaps: true,
      tension: .3,
      fill: false,
      pointRadius: 2,
      borderDash: [6, 5],
      borderColor: color ? wcRgba(color, .55) : 'rgba(148,163,184,.8)',
      backgroundColor: 'transparent',
      wcEstimate: true
    });
  }
  return out;
}

function renderChart(){
  const ctx = document.getElementById('wcChart').getContext('2d');
  const mids = state.metersSelected.length ? state.metersSelected : (BOOT.meters||[]).slice(0,1).map(m=>m.meter_id);

  let labels = [];
  let datasets = [];
  state._extrapolationMethods = new Set();

  if (!state.compare) {
    const agg = state.cumule
      ? aggregateMultiple(mids, { normalizePartial: true })
      : aggregateChartMultiple(mids, { normalizePartial: true });
    labels = agg.labels;
    datasets = splitRealAndEstimate(`Total sélection ${state.cumule ? '(index)' : '(m³)'}`, agg, wcColor(0));
  } else {
    // 1) Agrège par compteur (série réelle + estimation de fin de période)
    const perMeter = mids.map(mid=>{
      const series = state.cumule ? getSeriesForMeter(mid) : getChartSeriesForMeter(mid);
      const agg = aggregate(series, { normalizePartial: true });
      return { mid, label: meterLabel(mid) + (state.cumule?' (index)':' (m³)'), agg };
    });

    // 2) Fabrique l’axe X commun (union triée)
    const labelsSet = new Set();
    perMeter.forEach(s=> s.agg.labels.forEach(l=> labelsSet.add(l)));
    labels = Array.from(labelsSet).sort(comparePeriodKey);

    // 3) Aligne chaque agrégat sur cet axe commun, puis sépare réel/estimé
    datasets = [];
    perMeter.forEach((s, i) => {
      const valMap = new Map(s.agg.labels.map((l,j)=>[l, s.agg.values[j]]));
      const exMap  = new Map(s.agg.labels.map((l,j)=>[l, s.agg.extrapolated[j]]));
      const aligned = {
        labels,
        values: labels.map(l => valMap.has(l) ? valMap.get(l) : null),
        extrapolated: labels.map(l => !!exMap.get(l))
      };
      datasets.push(...splitRealAndEstimate(s.label, aligned, wcColor(i)));
    });
  }

  if (state.chart) state.chart.destroy();

  state.chart = new Chart(ctx, {
    type: 'line',
    data: { labels, datasets },
    options: {
      responsive: true,
      scales: {
        x: { type: 'category', ticks:{ maxRotation:0, autoSkip:true } },
        y: { beginAtZero: true, title:{ display:true, text: state.cumule?'Index (m³)':'Consommation (m³)' } }
      },
      plugins:{
        legend:{
          position:'top',
          labels:{ filter: (item) => !item.text.endsWith('(estimé)') }, // une seule ligne par compteur dans la légende
          // Masquer/afficher un compteur doit aussi masquer/afficher son segment en pointillé (estimation) associé
          onClick: (e, legendItem, legend) => {
            const ci = legend.chart;
            const index = legendItem.datasetIndex;
            const meta = ci.getDatasetMeta(index);
            const hidden = !meta.hidden;
            meta.hidden = hidden;
            const label = ci.data.datasets[index].label;
            ci.data.datasets.forEach((ds, i) => {
              if (i !== index && ds.label === `${label} (estimé)`) {
                ci.getDatasetMeta(i).hidden = hidden;
              }
            });
            ci.update();
          }
        },
        tooltip:{
          callbacks:{
            label: (ctx)=>`${ctx.dataset.label}: ${Number(ctx.parsed.y).toFixed(3)} m³`
          }
        }
      }
    }
  });

  renderExtrapolationNotice(datasets.some(d => d.wcEstimate));
}

function renderExtrapolationNotice(show){
  const el = document.getElementById('wcExtraNote');
  if (!el) return;
  if (!show){ el.hidden = true; return; }
  const methods = state._extrapolationMethods;
  const parts = [];
  if (methods.has('year')) parts.push('la même période l’an dernier');
  if (methods.has('average')) parts.push('la moyenne de la période sélectionnée');
  const basis = parts.length ? parts.join(' ou ') : 'les données disponibles';
  el.textContent = `Les segments en pointillé sont une estimation (basée sur ${basis}), faute de relevé plus récent.`;
  el.hidden = false;
}

/* ------------ TABLE & KPIs ------------ */
function renderTable(){
  const tbody = document.querySelector('#wcTable tbody');
  tbody.innerHTML = '';

  const mids = state.metersSelected.length
    ? state.metersSelected
    : (BOOT.meters||[]).slice(0,1).map(m=>m.meter_id);

  mids.forEach(mid=>{
    const ref = (BOOT.meters||[]).find(m=>m.meter_id===mid);

    // Conso agrégée (toujours calculée à partir des deltas)
    const consAgg = aggregate(getConsumptionSeries(mid));

    // Index = dernier relevé du bucket
    const idxMap  = buildIndexMap(mid);
    const idxLabs = Array.from(idxMap.keys());

    // On aligne les 2 colonnes sur l'union des labels
    const labels = unionLabelsSorted(consAgg.labels, idxLabs);

    labels.forEach(label=>{
      const consIdx = consAgg.labels.indexOf(label);
      const consVal = consIdx >= 0 ? consAgg.values[consIdx] : 0;

      const idxRec  = idxMap.get(label);
      const idxVal  = idxRec ? Number(idxRec.value) : null;

      const tr = document.createElement('tr');
      tr.innerHTML =
        `<td>${escapeHtml(ref?.reference||('Compteur '+mid))}</td>
         <td>${prettyLabel(label)}</td>
         <td>${idxVal != null ? Number(idxVal).toFixed(3) : '—'}</td>
         <td>${Number(consVal||0).toFixed(3)}</td>`;
      tbody.appendChild(tr);
    });
  });

  document.getElementById('wcExportCsv').onclick = exportCsv;
  const printBtn = document.getElementById('wcPrint');
  if (printBtn) printBtn.onclick = ()=> window.print();
}

function renderApartmentTable(){
  const tbody = document.querySelector('#wcAptTable tbody');
  if (!tbody) return;
  tbody.innerHTML = '';

  const mids = state.metersSelected.length
    ? state.metersSelected
    : (BOOT.meters||[]).map(m=>m.meter_id);

  const rows = buildApartmentSummaries(mids);

  if (!rows.length){
    const tr = document.createElement('tr');
    tr.innerHTML = '<td colspan="4">Aucune donnée</td>';
    tbody.appendChild(tr);
  }else{
    rows.forEach(row=>{
      const tr = document.createElement('tr');
      tr.innerHTML =
        `<td>${escapeHtml(row.name)}</td>
         <td title="${escapeHtml(row.metersTitle)}">${escapeHtml(row.metersLabel)}</td>
         <td>${Number(row.total||0).toFixed(3)} m³</td>
         <td>${row.lastLabel ? escapeHtml(row.lastLabel) : '—'}</td>`;
      tbody.appendChild(tr);
    });
  }

  const btn = document.getElementById('wcExportAptCsv');
  if (btn) btn.onclick = exportApartmentCsv;
}

function updateKpis(){
  const mids = state.metersSelected.length ? state.metersSelected : (BOOT.meters||[]).slice(0,1).map(m=>m.meter_id);
  let total = 0, peak = 0, last = null, realDays = 0;

  mids.forEach(mid=>{
    const ser = getConsumptionSeries(mid);
    // Nombre de jours réellement couverts par des relevés (le meilleur des compteurs
    // sélectionnés) : évite de diluer la moyenne/jour si la période choisie dépasse
    // le dernier relevé (sinon "Moy./jour" serait artificiellement basse).
    if (ser.length > realDays) realDays = ser.length;
    ser.forEach(p=>{ total += p.value; if (p.value>peak) peak = p.value; });

    const raw = getRawSeries(mid);
    if (raw.length){
      const candidate = raw[raw.length-1];
      if (!last || candidate.date > last.date){
        last = { date: candidate.date, value: candidate.value, ref: meterLabel(mid) };
      }
    }
  });

  const rangeDays = Math.max(1, Math.ceil((state.range.to - state.range.from)/86400000));
  const days = Math.max(1, realDays || rangeDays);
  const avg = total / days;
  const cost = total * (state.eurPerM3||0);

  setText('kpiTotal', fmtM3(total));
  setText('kpiAvg', fmtM3(avg) + '/j');
  setText('kpiPeak', fmtM3(peak));
  setText('kpiCost', (cost||0).toFixed(2)+' €');
  setText('kpiLast', last ? `${last.date.toLocaleDateString('fr-FR')} • ${fmtM3(last.value)} index • ${last.ref}` : '—');
}

/* ------------ UTILS ------------ */
function isoDate(d){ const x=new Date(d); x.setHours(0,0,0,0); return x.toISOString().slice(0,10); }
function startOfDay(d){ const x=new Date(d); x.setHours(0,0,0,0); return x; }
function endOfDay(d){ const x=new Date(d); x.setHours(23,59,59,999); return x; }
function setText(id, text){ const el=document.getElementById(id); if(el) el.textContent=text; }
function fmtM3(v){ return (Number(v||0)).toFixed(3)+' m³'; }
function escapeHtml(s=''){ return s.replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])); }
function prettyLabel(k){
  if (/^\d{4}-\d{2}-\d{2}$/.test(k)){ const d=new Date(k); return d.toLocaleDateString('fr-FR',{weekday:'short',day:'2-digit',month:'short',year:'numeric'}); }
  if (/^\d{4}-\d{2}$/.test(k)){ const [y,m]=k.split('-').map(Number); const d=new Date(y,m-1,1); return d.toLocaleDateString('fr-FR',{month:'long',year:'numeric'}); }
  return k;
}
/* CSV */
function exportCsv(){
  const mids = state.metersSelected.length
    ? state.metersSelected
    : (BOOT.meters||[]).slice(0,1).map(m=>m.meter_id);

  const rows = [['Compteur','Période','Index (m3)','Consommation (m3)']];

  mids.forEach(mid=>{
    const ref = (BOOT.meters||[]).find(m=>m.meter_id===mid);
    const consAgg = aggregate(getConsumptionSeries(mid));
    const idxMap  = buildIndexMap(mid);
    const labels  = unionLabelsSorted(consAgg.labels, Array.from(idxMap.keys()));

    labels.forEach(lab=>{
      const consIdx = consAgg.labels.indexOf(lab);
      const consVal = consIdx >= 0 ? consAgg.values[consIdx] : 0;
      const idxRec  = idxMap.get(lab);
      const idxVal  = idxRec ? Number(idxRec.value).toFixed(3) : '';
      rows.push([ref?.reference||('Compteur '+mid), prettyLabel(lab), idxVal, String(consVal)]);
    });
  });

  const csv = rows.map(r=>r.map(cell=> `"${String(cell).replace(/"/g,'""')}"`).join(';')).join('\r\n');
  const blob = new Blob([csv],{type:'text/csv;charset=utf-8;'});
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url; a.download = 'consommation_eau.csv';
  document.body.appendChild(a); a.click(); a.remove();
  URL.revokeObjectURL(url);
}

function exportApartmentCsv(){
  const mids = state.metersSelected.length
    ? state.metersSelected
    : (BOOT.meters||[]).map(m=>m.meter_id);

  const rows = [['Appartement','Compteurs','Consommation (m3)','Dernier relevé']];
  buildApartmentSummaries(mids).forEach(r=>{
    rows.push([r.name, r.metersLabel, Number(r.total||0).toFixed(3), r.lastLabel || '']);
  });

  const csv = rows.map(r=>r.map(cell=> `"${String(cell).replace(/"/g,'""')}"`).join(';')).join('\r\n');
  const blob = new Blob([csv],{type:'text/csv;charset=utf-8;'});
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url; a.download = 'consommation_par_appartement.csv';
  document.body.appendChild(a); a.click(); a.remove();
  URL.revokeObjectURL(url);
}

// Renvoie la série brute (index cumulés) triée
function getRawSeries(mid){
  return (BOOT.readings?.[mid]||[])
    .map(r=>({date:new Date(r.date), value:Number(r.value)}))
    .filter(r=>!isNaN(r.value))
    .sort((a,b)=>a.date-b.date);
}

// Consommation quotidienne interpolée entre relevés réels consécutifs, restreinte
// à une fenêtre [boundStart, boundEnd] arbitraire (indépendante de state.range).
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
    if (delta < 0) continue; // ignore meter resets or corrections
    const rate = delta / days;
    if (!isFinite(rate)) continue;

    const day = new Date(start);
    day.setDate(day.getDate() + 1);
    while (day <= end){
      if (day >= boundStart && day <= boundEnd){
        out.push({date: new Date(day), value: rate});
      }
      day.setDate(day.getDate() + 1);
    }
  }
  return out;
}

// Série de consommation (delta) réelle, filtrée sur la période sélectionnée
function getConsumptionSeries(mid){
  return computeConsumptionSeries(mid, startOfDay(state.range.from), startOfDay(state.range.to));
}

// Moyenne journalière sur une fenêtre [from,to] à partir d'une série {date,value}
function averageDailyRate(points, from, to){
  const pts = points.filter(p => p.date >= from && p.date <= to);
  if (!pts.length) return null;
  return pts.reduce((s,p)=>s+p.value, 0) / pts.length;
}

// Points estimés pour prolonger la courbe jusqu'à la fin de la plage sélectionnée
// quand aucun relevé réel ne la couvre encore (ex : plage qui va jusqu'à aujourd'hui,
// alors que le dernier relevé date de plusieurs semaines). Priorité à une estimation
// "même période l'an dernier" si on a assez de recul, sinon repli sur la moyenne
// journalière de la période sélectionnée.
function getExtrapolatedSeries(mid){
  const raw = getRawSeries(mid);
  if (raw.length < 2) return { points: [], method: null };

  const lastReal = startOfDay(raw[raw.length - 1].date);
  const rangeEnd = startOfDay(state.range.to);
  const start = new Date(lastReal); start.setDate(start.getDate() + 1);
  if (start > rangeEnd) return { points: [], method: null }; // la plage ne dépasse pas les données réelles

  const farPast = startOfDay(raw[0].date);
  const fullConsumption = computeConsumptionSeries(mid, farPast, lastReal); // tout l'historique interpolé, sans dépendre de state.range

  let rate = null, method = 'average';

  const priorFrom = new Date(start); priorFrom.setFullYear(priorFrom.getFullYear() - 1);
  const priorTo   = new Date(rangeEnd); priorTo.setFullYear(priorTo.getFullYear() - 1);
  const neededDays = Math.max(1, Math.round((priorTo - priorFrom) / 86400000) + 1);
  const priorCoverage = fullConsumption.filter(p => p.date >= priorFrom && p.date <= priorTo).length;

  if (priorCoverage >= Math.min(20, neededDays * 0.6)) {
    rate = averageDailyRate(fullConsumption, priorFrom, priorTo);
    method = 'year';
  }
  if (rate == null) {
    rate = averageDailyRate(fullConsumption, startOfDay(state.range.from), lastReal);
    method = 'average';
  }
  if (rate == null || !isFinite(rate)) return { points: [], method: null };

  const out = [];
  const day = new Date(start);
  while (day <= rangeEnd){
    out.push({ date: new Date(day), value: rate, extrapolated: true });
    day.setDate(day.getDate() + 1);
  }
  return { points: out, method };
}

// Série utilisée pour LE GRAPHIQUE uniquement : consommation réelle + estimation de
// fin de période si besoin. Les KPI, le tableau et les exports restent basés sur les
// seules données réelles (getConsumptionSeries), afin de ne jamais gonfler artificiellement
// un total ou un coût avec une estimation.
function getChartSeriesForMeter(mid){
  if (state.cumule) return getSeriesForMeter(mid); // pas d'estimation en mode "cumulé/index"
  const real = getConsumptionSeries(mid);
  const { points: extra, method } = getExtrapolatedSeries(mid);
  if (extra.length) state._extrapolationMethods.add(method);
  return [...real, ...extra].sort((a,b)=>a.date-b.date);
}
function aggregateChartMultiple(mids, opts = {}){
  const all = [];
  mids.forEach(mid=>{ for (const p of getChartSeriesForMeter(mid)) all.push(p); });
  return aggregate(all, opts);
}

// Pour chaque période (jour/mois/année), on garde le DERNIER index relevé
function buildIndexMap(mid){
  const {from,to} = state.range;
  const idx = new Map(); // key -> {date,value}
  getRawSeries(mid).forEach(p=>{
    if (p.date<from || p.date>to) return;
    const k = periodKey(p.date);
    const cur = idx.get(k);
    if (!cur || p.date > cur.date){
      idx.set(k, {date:p.date, value:p.value});
    }
  });
  return idx; // Map(key -> {date,value})
}

// Union triée de 2 tableaux de labels "YYYY", "YYYY-MM" ou "YYYY-MM-DD"
function unionLabelsSorted(a, b){
  const set = new Set([...(a||[]), ...(b||[])]);
  return Array.from(set).sort(comparePeriodKey);
}

function buildApartmentSummaries(mids){
  const {from,to} = state.range;
  const map = new Map();

  mids.forEach(mid=>{
    const meter = METER_MAP.get(mid) || {};
    const aptId = (meter.apartment_id != null) ? String(meter.apartment_id) : `meter-${mid}`;
    const aptName = meter.apartment_name || (meter.apartment_id != null ? `Appartement ${meter.apartment_id}` : `Appartement ${mid}`);
    const ref = meter.reference || `Compteur ${mid}`;

    if (!map.has(aptId)){
      map.set(aptId, { name: aptName, meters: [], total: 0, last: null });
    }
    const rec = map.get(aptId);
    rec.meters.push(ref);
    rec.total += getConsumptionSeries(mid).reduce((sum,p)=>sum+p.value,0);

    const raw = getRawSeries(mid);
    if (raw.length){
      const inRange = raw.filter(r=> r.date>=from && r.date<=to);
      const candidate = (inRange.length ? inRange[inRange.length-1] : raw[raw.length-1]);
      const isOut = !inRange.length;
      if (!rec.last || candidate.date > rec.last.date){
        rec.last = { date: candidate.date, value: candidate.value, ref, out: isOut };
      }
    }
  });

  const rows = Array.from(map.values()).map(r=>{
    const list = r.meters.slice().sort((a,b)=>a.localeCompare(b,'fr'));
    const metersLabel = list.length > 3 ? `${list.length} compteurs` : list.join(', ');
    const metersTitle = list.join(', ');
    let lastLabel = '';
    if (r.last){
      const d = r.last.date.toLocaleDateString('fr-FR');
      lastLabel = `${d} • ${Number(r.last.value).toFixed(3)} m³ • ${r.last.ref}`;
      if (r.last.out) lastLabel += ' (hors période)';
    }
    return { name: r.name, metersLabel, metersTitle, total: r.total, lastLabel };
  });

  return rows.sort((a,b)=> a.name.localeCompare(b.name,'fr',{numeric:true,sensitivity:'base'}));
}

function updateMetersToggleLabel(){
  const btn = document.getElementById('wcToggleMeters');
  if (!btn) return;
  const total = (BOOT.meters||[]).length;
  const selected = state.metersSelected.length;
  btn.textContent = `Compteurs (${selected}/${total})`;
}

function scheduleSaveEurPerM3(value){
  clearTimeout(state.saveTimer);
  state.saveTimer = setTimeout(()=> saveEurPerM3(value), 600);
}

function saveEurPerM3(value){
  if (BOOT?.user?.right !== 'admin') return;
  if (Math.abs(value - state.lastSavedEurPerM3) < 0.0001) return;
  const payload = { value, csrf: BOOT?.csrf || '' };
  fetch('api/water_price.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF': BOOT?.csrf || '' },
    body: JSON.stringify(payload)
  })
    .then(r=>r.json())
    .then(res=>{
      if (res && res.success){
        state.lastSavedEurPerM3 = value;
      }else{
        console.warn('Erreur sauvegarde €/m3', res);
      }
    })
    .catch(err=> console.warn('Erreur sauvegarde €/m3', err));
}

function scheduleSaveRange(from, to){
  clearTimeout(state.rangeSaveTimer);
  state.rangeSaveTimer = setTimeout(()=> saveRange(from, to), 600);
}

function saveRange(from, to){
  if (!from || !to) return;
  if (state.lastSavedRange && state.lastSavedRange.from === from && state.lastSavedRange.to === to) return;
  const payload = { from, to, csrf: BOOT?.csrf || '' };
  fetch('api/water_range.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF': BOOT?.csrf || '' },
    body: JSON.stringify(payload)
  })
    .then(r=>r.json())
    .then(res=>{
      if (res && res.success){
        state.lastSavedRange = { from, to };
      }else{
        console.warn('Erreur sauvegarde plage', res);
      }
    })
    .catch(err=> console.warn('Erreur sauvegarde plage', err));
}

function renderMetersByApartment(container){
  const groups = getApartmentGroups();
  groups.forEach(group=>{
    const details = document.createElement('details');
    details.className = 'wc-apt';
    details.open = true;

    const summary = document.createElement('summary');
    summary.className = 'wc-apt-summary';

    const title = document.createElement('div');
    title.className = 'wc-apt-title';
    title.textContent = group.name;

    const actions = document.createElement('div');
    actions.className = 'wc-apt-actions';

    const selectWrap = document.createElement('label');
    selectWrap.className = 'wc-apt-selectall-label';
    const selectAll = document.createElement('input');
    selectAll.type = 'checkbox';
    selectAll.className = 'wc-apt-selectall';
    selectAll.dataset.apt = group.key;
    selectAll.addEventListener('click', e=>e.stopPropagation());
    selectWrap.addEventListener('click', e=>e.stopPropagation());
    selectAll.addEventListener('change', ()=>{
      const mids = group.meters.map(m=>m.meter_id);
      if (selectAll.checked){
        mids.forEach(mid=>{
          if (!state.metersSelected.includes(mid)) state.metersSelected.push(mid);
        });
      }else{
        state.metersSelected = state.metersSelected.filter(mid=>!mids.includes(mid));
        if (!state.metersSelected.length && mids.length){
          state.metersSelected = [mids[0]];
        }
      }
      updateChipsActive(); refreshAll();
    });
    selectWrap.appendChild(selectAll);
    selectWrap.appendChild(document.createTextNode('Tout'));

    const count = document.createElement('span');
    count.className = 'wc-apt-count';
    count.textContent = `${group.meters.length} compteur${group.meters.length>1?'s':''}`;

    actions.appendChild(selectWrap);
    actions.appendChild(count);
    summary.appendChild(title);
    summary.appendChild(actions);

    const list = document.createElement('div');
    list.className = 'wc-apt-meters';

    group.meters.forEach(m=>{
      const label = document.createElement('label');
      label.className = 'wc-meter-item';

      const cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.className = 'wc-meter-checkbox';
      cb.dataset.mid = m.meter_id;
      cb.dataset.apt = group.key;
      cb.addEventListener('change', ()=>{
        const mid = Number(cb.dataset.mid);
        if (cb.checked){
          if (!state.metersSelected.includes(mid)) state.metersSelected.push(mid);
        }else{
          state.metersSelected = state.metersSelected.filter(x=>x!==mid);
          if (!state.metersSelected.length){
            state.metersSelected = [mid];
          }
        }
        updateChipsActive(); refreshAll();
      });

      const ref = document.createElement('span');
      ref.className = 'wc-meter-ref';
      ref.textContent = m.reference || `Compteur ${m.meter_id}`;

      const desc = document.createElement('span');
      desc.className = 'wc-meter-desc';
      desc.textContent = m.description || '';

      label.appendChild(cb);
      label.appendChild(ref);
      if (desc.textContent) label.appendChild(desc);
      list.appendChild(label);
    });

    details.appendChild(summary);
    details.appendChild(list);
    container.appendChild(details);
  });
}

function getApartmentGroups(){
  const map = new Map();
  (BOOT.meters||[]).forEach(m=>{
    const key = (m.apartment_id != null) ? String(m.apartment_id) : 'none';
    const name = m.apartment_name || (m.apartment_id != null ? `Appartement ${m.apartment_id}` : 'Sans appartement');
    if (!map.has(key)) map.set(key, { key, name, meters: [] });
    map.get(key).meters.push(m);
  });
  const groups = Array.from(map.values());
  groups.forEach(g=> g.meters.sort((a,b)=>(a.reference||'').localeCompare(b.reference||'', 'fr', {numeric:true})));
  return groups.sort((a,b)=>a.name.localeCompare(b.name,'fr',{numeric:true,sensitivity:'base'}));
}
