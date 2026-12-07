(() => {
  "use strict";

  /* =================== Slides engine =================== */
  Reveal.initialize({
    hash: true,
    transition: 'fade',
    backgroundTransition: 'slide',
    slideNumber: false,
    progress: false
  });

  /* =================== Timeline (fil d’Ariane) =================== */
  const STEPS = [
    { id:'rapport',   label:'Rapport'   },
    { id:'comptes',   label:'Comptes'   },
    { id:'quitus',    label:'Quitus'    },
    { id:'budget',    label:'Budget'    },
    { id:'syndic',    label:'Syndic'    },
    { id:'cs',        label:'Conseil'   },
    { id:'travaux',   label:'Travaux'   },
    { id:'marches',   label:'Marchés'   },
    { id:'questions', label:'Questions' }
  ];

  const stepsRoot = document.getElementById('crumbsSteps');
  const fillBar   = document.getElementById('crumbsFill');

  if (stepsRoot) {
    stepsRoot.innerHTML = STEPS.map(s =>
      `<li data-id="${s.id}" role="button" tabindex="0" aria-label="${s.label}">
         <span class="bullet"></span><span class="lbl">${s.label}</span>
       </li>`).join('');

    stepsRoot.querySelector('li[data-id="rapport"]')?.classList.add('sticky');

    // Hauteur réelle du fil d'Ariane → décalage de la zone des diapos (voir ag.css)
    const crumbsEl = document.getElementById('agCrumbs');
    const syncCrumbsHeight = () => {
      document.documentElement.style.setProperty('--crumbs-h', crumbsEl.offsetHeight + 'px');
      Reveal.layout();
    };
    syncCrumbsHeight();
    // Suit aussi les changements de contenu (ex. bouton Notes ajouté plus bas)
    new ResizeObserver(syncCrumbsHeight).observe(crumbsEl);

    const goTo = id => {
      const idx = STEPS.findIndex(x => x.id === id);
      if (idx >= 0) Reveal.slide(idx + 1); // +1 car intro = slide 0
    };

    stepsRoot.addEventListener('click', (e) => {
      const li = e.target.closest('li[data-id]');
      if (li) goTo(li.dataset.id);
    });
    stepsRoot.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      const li = e.target.closest('li[data-id]');
      if (!li) return;
      e.preventDefault();
      goTo(li.dataset.id);
    });
  }

  // Sous-diapos verticales (ex. comptes-detail) : rattachées au même step
  // que leur diapo parente pour le fil d'Ariane / la parallax.
  const STEP_ALIASES = { 'comptes-detail': 'comptes', 'travaux-detail': 'travaux' };
  const resolveStepId = id => STEP_ALIASES[id] || id;

  function updateTimelineById(rawId){
    if (!stepsRoot || !fillBar) return;
    const id = resolveStepId(rawId);
    const idx = STEPS.findIndex(s => s.id === id);
    stepsRoot.querySelectorAll('li').forEach(li => {
      li.classList.toggle('active', li.dataset.id === id);
    });
    stepsRoot.querySelectorAll('li').forEach((li,i) => {
      li.classList.toggle('done', i < idx);
    });
    const pct = idx < 0 ? 0 : (idx / (STEPS.length - 1)) * 100;
    fillBar.style.width = pct + '%';
  }

  /* =================== Animations =================== */
  function animateSlide(el){
    const items = el?.querySelectorAll?.('[data-anim]') ?? [];
    if (!items.length) return;
    if (!window.gsap){
      items.forEach((node, i) => {
        node.classList.remove('in');
        setTimeout(() => node.classList.add('in'), 60 + i*90);
      });
      return;
    }
    gsap.killTweensOf(items);
    gsap.set(items, { opacity: 0, y: 16 });
    gsap.to(items, { opacity: 1, y: 0, duration: .65, ease: 'power2.out', stagger: .08 });
  }

  /* =================== Parallax BG =================== */
  const layers = Array.from(document.querySelectorAll('.ag-parallax .layer'));
  let mouseX = 0.5, mouseY = 0.5;
  window.addEventListener('mousemove', (e) => {
    mouseX = e.clientX / window.innerWidth;
    mouseY = e.clientY / window.innerHeight;
    applyParallax(getStepIndexBySlide(Reveal.getCurrentSlide()?.id));
  });
  function applyParallax(stepIdx = 0){
    const depth = [18, 28, 20];
    layers.forEach((lay, i) => {
      const dx = (mouseX - .5) * depth[i];
      const dy = (mouseY - .5) * depth[i];
      const slideOffset = (stepIdx % 2 === 0 ? 1 : -1) * (i+1) * 2;
      lay.style.transform = `translate(${dx + slideOffset}px, ${dy}px)`;
    });
  }
  function getStepIndexBySlide(rawId){
    if (!rawId) return 0;
    const idx = STEPS.findIndex(s => s.id === resolveStepId(rawId));
    return Math.max(0, idx);
  }

  /* =================== Comptes: données (période 01/09/2025 → 31/08/2026) =================== */
  const PERIOD_START = '2025-09-01';
  const PERIOD_END   = '2026-08-31';
  const fmtEuro = n => (Number(n)||0).toLocaleString('fr-FR',{minimumFractionDigits:2,maximumFractionDigits:2}) + ' €';

  // Relevé réel du compte — extrait de la table bank_transactions (compte n°1)
  const BANK_TX = [
    { d:'2025-09-08', lbl:'Francilienne EAU IDF', amt:-418.69 },
    { d:'2025-09-30', lbl:'EDF', amt:-30.68 },
    { d:'2025-10-01', lbl:'Commission mouvement', amt:-15.00 },
    { d:'2025-10-27', lbl:'EDF', amt:-30.68 },
    { d:'2025-10-29', lbl:'Vir. Thierry GUYOT', amt:+100.00 },
    { d:'2025-11-03', lbl:'Francilienne EAU IDF', amt:-600.61 },
    { d:'2025-11-13', lbl:'Commission annuelle tenue de compte', amt:-39.96 },
    { d:'2025-11-25', lbl:'EDF', amt:-30.68 },
    { d:'2025-11-25', lbl:'Commission mouvement', amt:-8.00 },
    { d:'2025-12-16', lbl:'Vir. Thierry GUYOT', amt:+50.00 },
    { d:'2025-12-29', lbl:'EDF', amt:-30.68 },
    { d:'2025-12-29', lbl:'Commission mouvement', amt:-8.00 },
    { d:'2025-12-31', lbl:'Commission mouvement', amt:-27.00 },
    { d:'2025-12-31', lbl:'Commission mouvement', amt:-26.26 },
    { d:'2026-01-01', lbl:'Remboursement EDF 2025', amt:+30.68 },
    { d:'2026-01-08', lbl:'EDF', amt:-30.68 },
    { d:'2026-01-18', lbl:'Provision S1 2026 GUYOT', amt:+604.00 },
    { d:'2026-01-24', lbl:'Provision S1 2026 Thamissian', amt:+214.00 },
    { d:'2026-01-24', lbl:'Provision S1 2026 Brochot', amt:+483.25 },
    { d:'2026-01-26', lbl:'EDF', amt:-22.00 },
    { d:'2026-01-27', lbl:'Eau Île-de-France', amt:-345.46 },
    { d:'2026-02-09', lbl:'Provision de charges 1er semestre 26 CHENOY', amt:+543.19 },
    { d:'2026-02-25', lbl:'EDF', amt:-22.00 },
    { d:'2026-03-25', lbl:'EDF', amt:-22.00 },
    { d:'2026-04-01', lbl:'Frais compte bancaire', amt:-15.00 },
    { d:'2026-04-10', lbl:'MACIF', amt:-905.91 },
    { d:'2026-04-27', lbl:'EDF', amt:-22.00 },
    { d:'2026-05-04', lbl:'Eau Île-de-France', amt:-337.72 },
    { d:'2026-05-26', lbl:'EDF', amt:-22.00 },
    { d:'2026-06-25', lbl:'EDF', amt:-22.00 },
    { d:'2026-07-03', lbl:'Frais compte bancaire', amt:-15.00 },
    { d:'2026-07-23', lbl:'Provision de charges 2nd semestre 26 GUYOT', amt:+355.34 },
    { d:'2026-07-24', lbl:'Provision de charges 2nd semestre 26 BROCHOT', amt:+174.58 },
    { d:'2026-07-27', lbl:'EDF', amt:-22.00 },
    { d:'2026-07-29', lbl:'Provision de charges 2nd semestre 26 CHENOY', amt:+254.96 },
    { d:'2026-08-04', lbl:'Provision de charges 2nd semestre 26 GUYOT bis', amt:+30.00 },
    { d:'2026-08-04', lbl:'Eau Île-de-France', amt:-823.97 },
    { d:'2026-08-10', lbl:'Provision de charges 2nd semestre 26 THAMISSIAN', amt:+238.72 },
    { d:'2026-08-14', lbl:'EDF', amt:+126.51 },
  ];

  // Solde de clôture 2024–2025 = solde d'ouverture de cet exercice
  const OPENING_BALANCE = 1063.52;

  // Réalisé 2024–2025 (exercice précédent), par poste — pour comparaison
  const PRIOR_BY_CAT = {
    'Eau': 1373.08,
    'Assurance': 839.95,
    'EDF': 263.58,
    'Frais bancaires': 99.96
  };
  const PRIOR_PERIOD_LABEL = '24–25';

  // Répartition S1/S2 des appels de fonds : ratio réel constaté sur les
  // provisions encaissées (libellés "Vir. …" / "Provision …") des 2 derniers
  // exercices, par semestre calendaire (S1 = jan-juin, S2 = juil-déc) —
  // 24-25 : 2 317,95 € (S1) / 892,37 € (S2) ; 25-26 : 1 844,44 € (S1) /
  // 1 203,60 € (S2). On applique ce ratio au lieu d'un simple /2.
  const S1_RATIO = (2317.95 + 1844.44) / (2317.95 + 892.37 + 1844.44 + 1203.60); // ≈ 66,5 %

  // Rattachement par exercice (pour la RÉPARTITION PAR POSTE uniquement) :
  // le prélèvement Eau du 08/09/2025 (418,69€) est le 2e essai, réussi, de la
  // facture d'août 2025 — rejetée le 02/08/2025 (12€ de frais), cf. transactions
  // du 01/08, 02/08 et 05/08/2025. Cette facture couvre une consommation
  // antérieure au 31/08/2025 : elle appartient à l'exercice 2024-2025, déjà
  // compté dans PRIOR_BY_CAT.Eau. On l'exclut donc ici de la répartition par
  // poste 2025-2026 pour ne pas la compter deux fois sur les deux exercices.
  // Le solde bancaire réel (entrées/sorties/clôture) n'est PAS modifié : cet
  // argent est bien sorti du compte en septembre 2025.
  const CATEGORY_PERIOD_OVERRIDE = new Set([
    '2025-09-08|Francilienne EAU IDF',
  ]);
  const isReattributedToPriorPeriod = t => CATEGORY_PERIOD_OVERRIDE.has(`${t.d}|${t.lbl}`);

  const monthKey = s => s.slice(0,7);
  const inRange = (d, a, b) => d >= a && d <= b;

  function catOf(lbl, amt){
    if (amt >= 0) return null;
    const L = lbl.toLowerCase();
    if (L.includes('eau')) return 'Eau';
    if (L.includes('macif')) return 'Assurance';
    if (L.includes('edf')) return 'EDF';
    if (L.includes('commission') || L.includes('frais')) return 'Frais bancaires';
    return 'Autres';
  }

  function computeAccounts(){
    const start = PERIOD_START, end = PERIOD_END;
    const tx = BANK_TX.filter(t => inRange(t.d, start, end));

    const totals = tx.reduce((acc, t) => {
      if (t.amt > 0) acc.in += t.amt; else acc.out += -t.amt;
      return acc;
    }, { in:0, out:0 });

    const closing = OPENING_BALANCE + (totals.in - totals.out);

    // mois Sep 2025 → Aug 2026
    const months = [];
    {
      let y = +PERIOD_START.slice(0,4), m = +PERIOD_START.slice(5,7);
      const endY = +PERIOD_END.slice(0,4), endM = +PERIOD_END.slice(5,7);
      while (y < endY || (y === endY && m <= endM)) {
        const key = `${y}-${String(m).padStart(2,'0')}`;
        months.push({
          key,
          lbl: new Date(y, m-1).toLocaleString('fr-FR', { month:'short', year:'2-digit' })
        });
        m++; if (m > 12) { m = 1; y++; }
      }
    }


    const perMonth = months.map(({key}) => {
      const ins  = tx.filter(t => monthKey(t.d) === key && t.amt > 0).reduce((s,t)=>s+t.amt,0);
      const outs = tx.filter(t => monthKey(t.d) === key && t.amt < 0).reduce((s,t)=>s+(-t.amt),0);
      return { key, ins, outs };
    });

    const byCat = {};
    tx.forEach(t => {
      if (isReattributedToPriorPeriod(t)) return;
      const c = catOf(t.lbl, t.amt);
      if (!c) return;
      byCat[c] = (byCat[c] || 0) + (-t.amt);
    });

    return { totals, closing, months, byCat };
  }

  function computeMonthlyExpensesByCategory(){
    const catOrder = ['Eau','Assurance','EDF','Frais bancaires','Autres'];
    // fabrique la liste des clés AAAA-MM de PERIOD_START à PERIOD_END
    const keys = [];
    {
      let y = +PERIOD_START.slice(0,4), m = +PERIOD_START.slice(5,7);
      const endY = +PERIOD_END.slice(0,4), endM = +PERIOD_END.slice(5,7);
      while (y < endY || (y === endY && m <= endM)) {
        keys.push(`${y}-${String(m).padStart(2,'0')}`);
        m++; if (m > 12) { m = 1; y++; }
      }
    }
    const res = {};
    keys.forEach(k => (res[k] = Object.fromEntries(catOrder.map(c => [c,0]))));
    BANK_TX.forEach(t => {
      if (t.d < PERIOD_START || t.d > PERIOD_END) return;
      if (t.amt >= 0) return;
      if (isReattributedToPriorPeriod(t)) return;
      const key = t.d.slice(0,7);
      if (!res[key]) return;
      const c = catOf(t.lbl, t.amt) || 'Autres';
      res[key][c] += (-t.amt);
    });
    return res;
  }


  /* =================== Comptes: rendu =================== */

  function injectKpis({ totals, closing, byCat }){
    const host = document.querySelector('#comptes');
    const detailHost = document.querySelector('#comptes-detail') || host;
    if (!host) return;

    const subt = host.querySelector('.subtitle');
    if (subt) subt.innerHTML = `Suivi <strong>Entrées</strong> / <strong>Sorties</strong> & Solde`;

    if (!host.querySelector('.kpi-wrap')) {
      const wrap = document.createElement('div');
      wrap.className = 'kpi-wrap';
      wrap.style.cssText = 'display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:.75rem 0 1rem';
      wrap.innerHTML = `
        <div class="card kpi-card"><p class="kpi-label">Solde d’ouverture</p><p class="kpi-val">${fmtEuro(OPENING_BALANCE)}</p></div>
        <div class="card kpi-card"><p class="kpi-label">Entrées</p><p class="kpi-val text-emerald-600">+${fmtEuro(totals.in)}</p></div>
        <div class="card kpi-card"><p class="kpi-label">Sorties</p><p class="kpi-val text-rose-600">-${fmtEuro(totals.out)}</p></div>
        <div class="card kpi-card"><p class="kpi-label">Solde de clôture</p><p class="kpi-val">${fmtEuro(closing)}</p></div>
      `;
      host.insertBefore(wrap, host.querySelector('.chart-container') || host.lastChild);

      const period = document.createElement('div');
      period.className = 'subtitle slim';
      period.style.marginTop = '-6px';
      period.innerHTML = `<em>Période : 01/09/2025 → 31/08/2026</em>`;
      host.insertBefore(period, wrap);
    }

    if (!detailHost.querySelector('.charges-wrap')) {
      const catList = ['Eau','Assurance','EDF','Frais bancaires'];
      const wrap = document.createElement('div');
      wrap.className = 'charges-wrap';
      wrap.innerHTML = catList.map(k => {
        const cur   = byCat[k] || 0;
        const prior = PRIOR_BY_CAT[k] || 0;
        const delta = cur - prior;
        const pct   = prior ? (delta / prior * 100) : null;
        const flat  = Math.abs(delta) < 0.005;
        const sign  = flat ? '' : (delta > 0 ? '+' : '–');
        const pctTxt = (flat || pct === null) ? '' : `${sign}${Math.abs(pct).toFixed(0)}%`;
        return `
          <div class="card kpi-card">
            <p class="kpi-label">${k}</p>
            <p class="kpi-val">${fmtEuro(cur)}</p>
            <p class="kpi-delta">${pctTxt || '='}<span class="nowrap"> vs ${PRIOR_PERIOD_LABEL}</span></p>
          </div>`;
      }).join('');
      detailHost.appendChild(wrap);

      if (!detailHost.querySelector('.charges-note')) {
        const note = document.createElement('p');
        note.className = 'hint charges-note';
        detailHost.appendChild(note);
      }
    }
  }

  // Netteté : Reveal agrandit les diapos (zoom/transform). On dessine donc les
  // graphiques à la résolution réellement affichée, sinon le canvas est étiré et flou.
  function chartDPR(){
    const scale = (window.Reveal && typeof Reveal.getScale === 'function') ? Reveal.getScale() : 1;
    return Math.min(4, (window.devicePixelRatio || 1) * Math.max(1, scale || 1));
  }
  function resharpenCharts(){
    if (!window.Chart) return;
    Object.values(Chart.instances || {}).forEach(ch => {
      ch.options.devicePixelRatio = chartDPR();
      ch.resize(ch.width, ch.height);
    });
  }
  Reveal.on('resize', resharpenCharts);

  // util: verrouille surface de rendu (évite toute boucle responsive)
  // forceW/forceH : à utiliser quand le canvas partage son parent avec d'autres
  // canvas (ex. grille 2 colonnes) — la largeur du PARENT n'est alors pas la
  // largeur réelle allouée au canvas.
  function lockCanvasSize(canvas, fallbackW, fallbackH, forceW, forceH){
    const host = canvas.parentElement;
    const w = Math.max(320, Math.floor(forceW || host?.clientWidth  || fallbackW || 600));
    const h = Math.max(200, Math.floor(forceH || host?.clientHeight || fallbackH || 360));
    // Attributs = surface de rendu, pas seulement CSS
    canvas.width  = w;
    canvas.height = h;
    // Optionnel: cohérence visuelle
    canvas.style.width  = w + 'px';
    canvas.style.height = h + 'px';
    try { canvas._chartInstance?.destroy(); } catch {}
    return { w, h };
  }

  function buildCharts(){
    const { totals, closing, months, byCat } = computeAccounts();
    injectKpis({ totals, closing, byCat });

    // 1) Barres empilées (comptes)
    const byMonthCat = computeMonthlyExpensesByCategory();
    const catOrder   = ['Eau','Assurance','EDF','Frais bancaires','Autres'];
    const catColors  = {
      'Eau':'#3b82f6','Assurance':'#f59e0b','EDF':'#ef4444','Frais bancaires':'#64748b','Autres':'#10b981'
    };

    const stacked = document.getElementById('chartComptes');
    if (stacked && window.Chart){
      lockCanvasSize(stacked, 900, 420);
      const datasets = catOrder.map(cat => ({
        label: cat,
        data: months.map(m => +(byMonthCat[m.key]?.[cat] ?? 0).toFixed(2)),
        backgroundColor: catColors[cat],
        borderRadius: 10,
        borderSkipped: false,
        stack: 'dep'
      }));

      stacked._chartInstance = new Chart(stacked.getContext('2d'), {
        type:'bar',
        data:{ labels: months.map(m => m.lbl), datasets },
        options:{
          responsive:false,                // <-- clé anti-boucle
          devicePixelRatio: chartDPR(),
          maintainAspectRatio:false,
          layout:{ padding:{ bottom:18 } },
          plugins:{
            legend:{ position:'top' },
            tooltip:{ callbacks:{ label:(ctx)=> `${ctx.dataset.label}: ${ctx.parsed.y?.toLocaleString('fr-FR',{minimumFractionDigits:2,maximumFractionDigits:2})} €` } }
          },
          scales:{
            x:{ stacked:true, grid:{ display:false }, ticks:{ padding:6 } },
            y:{ stacked:true, beginAtZero:true, grid:{ color:'#e5e7eb' }, ticks:{ padding:6 } }
          },
          animation:{ duration:900, easing:'easeOutCubic' }
        }
      });
    }

    // 2) Donut répartition dépenses (pieCharges) + 3) Totaux (barTotals)
    const comptesSec = document.querySelector('#comptes-detail') || document.querySelector('#comptes');
    let wrap = comptesSec.querySelector('.repart-wrap');
    if (!wrap){
      wrap = document.createElement('div');
      wrap.className = 'repart-wrap';
      wrap.style.display = 'grid';
      wrap.style.gap = '16px';
      wrap.style.gridTemplateColumns = '1fr 1fr';
      wrap.style.marginTop = '14px';
      comptesSec.appendChild(wrap);
    }

    function ensureCanvas(id){
      let canvas = wrap.querySelector('#'+id);
      if (!canvas){
        canvas = document.createElement('canvas');
        canvas.id = id;
        wrap.appendChild(canvas);
      }
      return canvas;
    }

    // Largeur réelle d'une colonne de la grille 2 colonnes (pas la largeur du
    // wrap entier, sinon Chart.js dessine 2x trop large et le rendu final,
    // écrasé dans la colonne par le CSS, paraît étiré verticalement).
    const repartColW = Math.max(240, Math.floor(((wrap.clientWidth || 960) - 16) / 2));

    // 2) Donut dépenses
    if (window.Chart){
      const pie = ensureCanvas('pieCharges');
      lockCanvasSize(pie, null, 360, repartColW);
      const donutLabels = catOrder;
      const donutData   = donutLabels.map(k => +(byCat[k]||0).toFixed(2));

      pie._chartInstance = new Chart(pie.getContext('2d'), {
        type:'doughnut',
        data:{
          labels: donutLabels,
          datasets:[{ data: donutData, backgroundColor: donutLabels.map(k => catColors[k]) }]
        },
        options:{
          responsive:false,               // <-- clé anti-boucle
          devicePixelRatio: chartDPR(),
          maintainAspectRatio:false,
          cutout:'68%',
          plugins:{ legend:{ position:'right' } },
          animation:{ duration:900, easing:'easeOutCubic' }
        }
      });
    }

    // 3) Barres horizontales Recettes vs Dépenses
    if (window.Chart){
      const tb = ensureCanvas('barTotals');
      lockCanvasSize(tb, null, 220, repartColW);
      tb._chartInstance = new Chart(tb.getContext('2d'), {
        type:'bar',
        data:{
          labels:['Recettes','Dépenses'],
          datasets:[{
            label:'Total sur la période',
            data:[ +(totals.in.toFixed(2)), +(totals.out.toFixed(2)) ],
            backgroundColor:['#10b981','#ef4444'],
            borderRadius:12, borderSkipped:false
          }]
        },
        options:{
          responsive:false,               // <-- clé anti-boucle
          devicePixelRatio: chartDPR(),
          maintainAspectRatio:false,
          indexAxis:'y',
          layout:{ padding:{ bottom:12 } },
          plugins:{ legend:{ display:false }, tooltip:{ callbacks:{ label:(ctx)=> `${ctx.parsed.x?.toLocaleString('fr-FR',{minimumFractionDigits:2,maximumFractionDigits:2})} €` } } },
          scales:{ x:{ beginAtZero:true, grid:{ color:'#e5e7eb' } }, y:{ grid:{ display:false } } },
          animation:{ duration:900, easing:'easeOutCubic' }
        }
      });
    }
  }

  /* =================== BUDGET (table + donut) =================== */

  // helpers budget
  function debitCat(lbl){
    const L = (lbl||'').toLowerCase();
    if (L.includes('eau')) return 'Eau';
    if (L.includes('macif')) return 'Assurance';
    if (L.includes('edf')) return 'EDF';
    if (L.includes('commission') || L.includes('frais')) return 'Frais bancaires';
    return 'Autres';
  }
  function isNeutralizingCredit(lbl){
    const L = (lbl||'').toLowerCase();
    return L.includes('avoir') || L.includes('rejet');
  }
  const inRangeBudget = (d,a,b)=> d>=a && d<=b;
  const periodTx = () => BANK_TX.filter(t=>inRangeBudget(t.d, PERIOD_START, PERIOD_END));

  // % d'évolution formaté, ex: "+17 %" / "–5 %" / "stable"
  function fmtEvol(prevVal, nextVal){
    if (!prevVal) return '—';
    const pct = (nextVal / prevVal - 1) * 100;
    if (Math.abs(pct) < 0.5) return 'stable';
    return `${pct > 0 ? '+' : '–'}${Math.abs(pct).toFixed(0)} %`;
  }

  // Recettes réalisées 2025-2026, par semestre calendaire (S1 = jan-juin,
  // S2 = juil-déc) — sert de base de comparaison pour le prévisionnel.
  function realizedReceiptsBySemester(){
    const out = { s1:0, s2:0 };
    periodTx().forEach(t => {
      if (t.amt <= 0) return;
      const L = (t.lbl||'').toLowerCase().trim();
      if (!(L.startsWith('vir') || L.startsWith('provision'))) return;
      const month = +t.d.slice(5,7);
      if (month <= 6) out.s1 += t.amt; else out.s2 += t.amt;
    });
    return out;
  }

  function realizedChargesByCat(){
    const init = { EDF:0, Eau:0, 'Assurance':0, 'Frais bancaires':0, 'Autres':0 };
    return periodTx().reduce((acc,t)=>{
      if (isReattributedToPriorPeriod(t)) return acc;
      const c = debitCat(t.lbl);
      if (!c) return acc;
      if (t.amt < 0) acc[c] += -t.amt;
      else if (t.amt > 0 && isNeutralizingCredit(t.lbl)) acc[c] -= t.amt;
      return acc;
    }, {...init});
  }
  function buildBudget(){
    const realized = realizedChargesByCat();
    // Hausses reconduites sur le même principe que l'an dernier (comparaison
    // réalisé 24-25 -> 25-26, cf. slide Comptes) : EDF +17%, Assurance +8%
    // (arrondi à +10% par sécurité), Frais bancaires stables, Eau +10%.
    const prev = {
      EDF: Math.max(0, realized.EDF) * 1.17,
      Eau: Math.max(0, realized.Eau) * 1.10,
      'Assurance': Math.max(0, realized['Assurance']) * 1.10,
      'Frais bancaires': Math.max(0, realized['Frais bancaires']) * 1.00,
      'Autres': 0
    };
    const ORDER = ['EDF','Eau','Assurance','Frais bancaires'];
    const LABELS = { EDF:'EDF', Eau:'Eau Île-de-France', 'Assurance':'Assurance MACIF', 'Frais bancaires':'Frais bancaires' };

    // Tableau
    const tbody = document.getElementById('budgetRows');
    if (tbody){
      tbody.innerHTML = ORDER.map(k=>{
        const r = realized[k]||0, p = prev[k]||0;
        return `<tr>
          <td style="padding:.35rem .5rem;border-bottom:1px solid #f1f5f9">${LABELS[k]}</td>
          <td style="text-align:right;padding:.35rem .5rem;border-bottom:1px solid #f1f5f9">${fmtEuro(r)}</td>
          <td style="text-align:right;padding:.35rem .5rem;border-bottom:1px solid #f1f5f9"><strong>${fmtEuro(p)}</strong></td>
          <td class="kpi-delta" style="text-align:right;padding:.35rem .5rem;border-bottom:1px solid #f1f5f9;white-space:nowrap">${fmtEvol(r,p)}</td>
        </tr>`;
      }).join('');
      const sumReal = ORDER.reduce((s,k)=> s + (realized[k]||0), 0);
      const sumPrev = ORDER.reduce((s,k)=> s + (prev[k]||0), 0);
      document.getElementById('sumReal').textContent = fmtEuro(sumReal);
      document.getElementById('sumPrev').textContent = fmtEuro(sumPrev);
      document.getElementById('sumEvol').textContent = fmtEvol(sumReal, sumPrev);

      // Budget équilibré : les recettes appelées couvrent le total des charges
      // prévisionnelles (sumPrev) — pas un calcul indépendant sur le réalisé.
      const recettesPrev = sumPrev;
      const s1Prev = sumPrev * S1_RATIO;
      const s2Prev = sumPrev * (1 - S1_RATIO);
      const { s1: s1Real, s2: s2Real } = realizedReceiptsBySemester();
      const recettesReal = s1Real + s2Real;

      document.getElementById('kpiRecettes').textContent = fmtEuro(recettesPrev);
      document.getElementById('kpiS1').textContent = fmtEuro(s1Prev);
      document.getElementById('kpiS2').textContent = fmtEuro(s2Prev);
      document.getElementById('kpiRecettesDelta').textContent = fmtEvol(recettesReal, recettesPrev);
      document.getElementById('kpiS1Delta').textContent = fmtEvol(s1Real, s1Prev);
      document.getElementById('kpiS2Delta').textContent = fmtEvol(s2Real, s2Prev);
    }

    // Donut budget — verrouiller la taille AVANT Chart.js
    const cnv = document.getElementById('budgetDonut');
    if (cnv && window.Chart){
      // surface maîtrisée (évite la croissance infinie)
      const host = cnv.parentElement;
      const w = Math.max(280, Math.min(540, Math.floor(host?.clientWidth || 506)));
      const h = Math.max(260, Math.min(420, Math.floor(host?.clientHeight || 320)));
      cnv.width  = w;
      cnv.height = h;
      cnv.style.width  = w + 'px';
      cnv.style.height = h + 'px';

      const dataForDonut = ORDER.map(k => Math.max(0, prev[k]||0));
      const colors = ['#3b82f6','#f59e0b','#ef4444','#64748b'];

      try { cnv._chartInstance?.destroy(); } catch {}
      cnv._chartInstance = new Chart(cnv.getContext('2d'), {
        type:'doughnut',
        data:{
          labels: ORDER.map(k=>LABELS[k]),
          datasets:[{ data: dataForDonut, backgroundColor: colors }]
        },
        options:{
          responsive:false,               // <-- clé anti-boucle
          devicePixelRatio: chartDPR(),
          maintainAspectRatio:false,
          cutout:'68%',
          plugins:{
            legend:{ position:'right' },
            title:{ display:true, text:'Répartition prévisionnelle 2026–2027', font:{ size:13, weight:'normal' }, color:'#64748b', padding:{ bottom:10 } }
          },
          animation:{ duration:900, easing:'easeOutCubic' }
        }
      });
    }
  }

  /* =================== Travaux (Synthèse + Détail & Votes) =================== */
  const store = {
    get(k, fb){ try { return JSON.parse(localStorage.getItem(k) || JSON.stringify(fb)); } catch { return fb; } },
    set(k, v){ localStorage.setItem(k, JSON.stringify(v)); }
  };
  const uid = () => 'w_' + Math.random().toString(36).slice(2,8) + Date.now().toString(36).slice(-6);
  const _escMap = { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' };
  const escapeHtml = (s='') => (s||'').replace(/[&<>"']/g, m => _escMap[m]);

  let allowDetailNav = false;

  const Travaux = (() => {
    const KEY_ITEMS = 'ag_travaux_items_v2';
    const KEY_VOTES = 'ag_travaux_votes_v2';

    const DEFAULT_ITEMS = [
      { id: uid(), title: "Sablage des persiennes",     note: "Devis en cours",   category: 'esthetique' },
      { id: uid(), title: "Ravalement de la façade",    note: "Devis en cours",   category: 'esthetique' }
    ];
    // Points ajoutés après coup : id fixe pour les injecter aussi dans les listes déjà en localStorage
    const SEEDED_ITEMS = [
      { id: 'seed_detect_cave',    title: "Détecteurs de présence - cave et parties communes des étages",
        note: " ~ 150 €",
        category: 'energie', budget: 150 },
    ];
    const KEY_SEEDED = 'ag_travaux_seeded_v2';
    const VOTERS = ["Evelyne", "Nadine", "Agathe & Thierry"];

    const CATS = {
      technique:  { label: 'Technique'  },
      securite:   { label: 'Sécurité'   },
      energie:    { label: 'Énergie'    },
      esthetique: { label: 'Esthétique' },
      exterieur:  { label: 'Extérieur'  },
      autre:      { label: 'Autre'      }
    };
    const formatEUR = (n) => new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(n) + ' €';

    let listEl, dTitle, dNote, dVotesWrap, dBack, dDelete, dSave, dTally;
    let items = [];
    let votes = {};
    let currentId = null;

    function init(){
      listEl     = document.getElementById('travauxList');
      dTitle     = document.getElementById('tdetailTitle');
      dNote      = document.getElementById('tdetailNote');
      dVotesWrap = document.getElementById('tdetailVotes');
      dBack      = document.getElementById('tdetailBack');
      dDelete    = document.getElementById('tdetailDelete');
      dSave      = document.getElementById('tdetailSave');
      dTally     = document.getElementById('tdetailTally');

      if (!listEl && !dTitle) return;

      items = store.get(KEY_ITEMS, []);
      votes = store.get(KEY_VOTES, {});
      if (!items.length) { items = [...DEFAULT_ITEMS]; store.set(KEY_ITEMS, items); }
      const seeded = store.get(KEY_SEEDED, []);
      const toSeed = SEEDED_ITEMS.filter(it => !seeded.includes(it.id) && !items.some(x => x.id === it.id));
      if (toSeed.length) { items.push(...toSeed.map(it => ({ ...it }))); store.set(KEY_ITEMS, items); }
      store.set(KEY_SEEDED, SEEDED_ITEMS.map(it => it.id));
      mergeDetecteurs();

      if (listEl) renderList();

      dBack?.addEventListener('click', () => { allowDetailNav = false; Reveal.slide(findSlideIndexById('travaux')); });
      dSave?.addEventListener('click', handleSave);
      dDelete?.addEventListener('click', handleDelete);

      document.addEventListener('keydown', (e) => {
        const cur = Reveal.getCurrentSlide();
        if (!cur || cur.id !== 'travaux') return;
        if (e.shiftKey && (e.key === 'r' || e.key === 'R')) { e.preventDefault(); resetAllVotes(); }
        if (!e.shiftKey && (e.key === 'a' || e.key === 'A')) { e.preventDefault(); handleAdd(); }
      });
    }

    // Regroupe tous les points « Détecteurs de présence » (cave, étages…) en une seule ligne
    function mergeDetecteurs(){
      const SEED_ID = 'seed_detect_cave';
      const seedDef = SEEDED_ITEMS.find(it => it.id === SEED_ID);
      const isDetect = it => /d[ée]tecteurs?\s+de\s+pr[ée]sence/i.test(it.title || '');
      let main = items.find(it => it.id === SEED_ID);
      const others = items.filter(it => it.id !== SEED_ID && isDetect(it));
      if (!main && !others.length) return;
      if (!main) { main = { ...seedDef }; items.push(main); }
      main.title = seedDef.title;
      if (!others.length) { store.set(KEY_ITEMS, items); return; }

      const notes = [main.note, ...others.map(o => o.note)].map(n => (n || '').trim()).filter(Boolean);
      main.note = [...new Set(notes)].join(' · ');
      const budget = [main, ...others].reduce((sum, it) => sum + (Number(it.budget) || 0), 0);
      if (budget) main.budget = budget;
      // Les votes déjà saisis sur un autre point sont repris si la ligne principale n'en a pas
      others.forEach(o => {
        if (votes[o.id]) votes[SEED_ID] = { ...votes[o.id], ...(votes[SEED_ID] || {}) };
        delete votes[o.id];
      });
      items = items.filter(it => !others.includes(it));
      store.set(KEY_ITEMS, items);
      store.set(KEY_VOTES, votes);
    }

    function renderList(){
      if (!listEl) return;
      const rows = items.map(it => {
        const tall = computeTally(it.id);
        return `
          <li class="t-row" data-id="${it.id}" role="button" tabindex="0" aria-label="Ouvrir ${escapeHtml(it.title)}">
            <div class="t-row-main">
              <div class="t-row-title">${escapeHtml(it.title)}</div>
              ${it.note ? `<div class="t-row-note">${escapeHtml(it.note)}</div>` : ""}
            </div>
            <div class="t-row-meta">
              ${tall.total
                ? `<span class="badge">${tall.pour} ✓</span><span class="badge badge-warn">${tall.contre} ✗</span><span class="badge badge-info">${tall.abs} Abs</span>`
                : `<span class="badge badge-muted">Non voté</span>`
              }
              <i class="fa-solid fa-chevron-right t-row-ico" aria-hidden="true"></i>
            </div>
          </li>`;
      }).join('');

      listEl.innerHTML = rows + `
        <li class="t-row add" id="tRowAdd" role="button" tabindex="0" aria-label="Ajouter une idée">
          <div class="t-row-main"><div class="t-row-title">Ajouter une idée…</div></div>
          <div class="t-row-meta"><i class="fa-solid fa-plus t-row-ico" aria-hidden="true"></i></div>
        </li>
      `;

      listEl.querySelectorAll('.t-row[data-id]').forEach(li => {
        li.addEventListener('click', () => openDetail(li.dataset.id));
        li.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openDetail(li.dataset.id); } });
      });
      const addLi = document.getElementById('tRowAdd');
      addLi?.addEventListener('click', handleAdd);
      addLi?.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); handleAdd(); } });
    }

    function openIdeaModal(){
      return new Promise((resolve) => {
        let dlg = document.getElementById('ideaModal');
        if (!dlg) {
          dlg = document.createElement('dialog');
          dlg.id = 'ideaModal';
          dlg.className = 'idea-modal';
          const optionsHtml = Object.entries(CATS).map(([key, c]) => `<option value="${key}">${c.label}</option>`).join('');
          dlg.innerHTML = `
            <form method="dialog" class="im-wrap">
              <div class="im-head"><h3>Nouvelle idée de travaux</h3></div>
              <div class="im-body">
                <label class="im-label" for="im-title">Titre <span class="req">*</span></label>
                <input id="im-title" class="im-input" type="text" placeholder="Ex. Rénovation cage d'escalier" required maxlength="120">

                <div class="im-grid2">
                  <div>
                    <label class="im-label" for="im-category">Catégorie</label>
                    <select id="im-category" class="im-select">${optionsHtml}</select>
                  </div>
                  <div>
                    <label class="im-label" for="im-budget">Budget <span class="im-optional">(facultatif)</span></label>
                    <div class="im-input-affix">
                      <input id="im-budget" class="im-input" type="number" min="0" step="100" placeholder="0" inputmode="numeric">
                      <span class="im-affix">€</span>
                    </div>
                  </div>
                </div>

                <label class="im-label" for="im-author">Proposé par <span class="im-optional">(facultatif)</span></label>
                <input id="im-author" class="im-input" type="text" placeholder="Votre nom">

                <label class="im-label" for="im-note">Notes <span class="im-optional">(facultatif)</span></label>
                <textarea id="im-note" class="im-textarea" rows="3" placeholder="Détails, devis, échéance…"></textarea>
              </div>
              <div class="im-actions">
                <button type="submit" value="cancel" formnovalidate class="btn btn-light im-btn">Annuler</button>
                <button type="submit" value="ok" class="btn btn-primary im-btn im-ok">Ajouter</button>
              </div>
            </form>`;
          document.body.appendChild(dlg);
        }

        const titleEl  = dlg.querySelector('#im-title');
        const noteEl   = dlg.querySelector('#im-note');
        const budgetEl = dlg.querySelector('#im-budget');
        const authorEl = dlg.querySelector('#im-author');
        const catEl    = dlg.querySelector('#im-category');

        titleEl.value = ''; noteEl.value = ''; budgetEl.value = ''; authorEl.value = ''; catEl.value = 'technique';

        if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open','');

        const onClose = () => {
          dlg.removeEventListener('close', onClose);
          if (dlg.returnValue !== 'ok') return resolve(null);
          const title = (titleEl.value || '').trim();
          if (!title) return resolve(null);
          const category     = catEl.value || 'autre';
          const budget       = budgetEl.value ? Number(budgetEl.value) : null;
          const proposedBy   = (authorEl.value || '').trim();
          const note         = (noteEl.value || '').trim();
          resolve({ title, note, category, budget, proposedBy });
        };
        dlg.addEventListener('close', onClose);
        titleEl.focus();
      });
    }

    async function handleAdd(){
      const value = await openIdeaModal();
      if (!value || !value.title) return;
      const it = { id: uid(), ...value };
      items.push(it); store.set(KEY_ITEMS, items);
      const listEl = document.getElementById('travauxList');
      if (listEl) renderList();
      openDetail(it.id);
    }

    function openDetail(id){
      currentId = id;
      const it = items.find(x => x.id === id);
      if (!it) return;
      const dTitle = document.getElementById('tdetailTitle');
      const dNote  = document.getElementById('tdetailNote');
      if (dTitle) dTitle.textContent = it.title;
      if (dNote)  dNote.value = it.note || '';
      renderMeta(it);
      renderVotesFor(id);
      updateTallyUI(id);
      allowDetailNav = true;
      Reveal.slide(findSlideIndexById('travaux-detail'));
    }

    function renderMeta(it){
      const wrap = document.getElementById('tdetailMeta');
      if (!wrap) return;
      const cat  = CATS[it.category];
      const items = [
        cat ? { k: 'Catégorie', v: escapeHtml(cat.label) } : null,
        it.budget     ? { k: 'Budget estimé', v: formatEUR(it.budget) }         : null,
        it.proposedBy ? { k: 'Proposé par',   v: escapeHtml(it.proposedBy) }    : null
      ].filter(Boolean);
      wrap.innerHTML = items.map(m => `<div class="meta-item"><span class="meta-k">${m.k}</span><span class="meta-v">${m.v}</span></div>`).join('');
    }

    function renderVotesFor(id){
      if (!dVotesWrap) return;
      const v = votes[id] || {};
      dVotesWrap.innerHTML = ["Evelyne","Nadine","Agathe & Thierry"].map(name => `
        <div class="vote-row" data-voter="${name}">
          <span class="voter">${name}</span>
          <div class="seg" role="tablist" aria-label="Vote ${name}">
            <button class="seg-btn ${v[name]==='pour'?'active':''}"   data-choice="pour">Pour</button>
            <button class="seg-btn ${v[name]==='contre'?'active':''}" data-choice="contre">Contre</button>
            <button class="seg-btn ${v[name]==='abs'?'active':''}"    data-choice="abs">Abs</button>
          </div>
        </div>`).join('');

      dVotesWrap.querySelectorAll('.seg-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const row = btn.closest('.vote-row');
          const voter = row.dataset.voter;
          const choice = btn.dataset.choice;
          setVote(currentId, voter, choice);
          row.querySelectorAll('.seg-btn').forEach(b => b.classList.toggle('active', b === btn));
          updateTallyUI(currentId);
        });
      });
    }

    function handleSave(){
      if (!currentId) return;
      const it = items.find(x => x.id === currentId);
      if (!it) return;
      const dNote  = document.getElementById('tdetailNote');
      it.note = (dNote?.value || '').trim();
      store.set(KEY_ITEMS, items);
      const listEl = document.getElementById('travauxList');
      if (listEl) renderList();
      toast('Enregistré');
    }

    async function handleDelete(){
      if (!currentId) return;
      if (!confirm('Supprimer ce point ?')) return;
      items = items.filter(x => x.id !== currentId);
      delete votes[currentId];
      store.set(KEY_ITEMS, items);
      store.set(KEY_VOTES, votes);
      const listEl = document.getElementById('travauxList');
      if (listEl) renderList();
      allowDetailNav = false;
      Reveal.slide(findSlideIndexById('travaux'));
      toast('Supprimé');
    }

    function resetAllVotes(){
      if (!confirm('Réinitialiser tous les votes ?')) return;
      votes = {};
      store.set(KEY_VOTES, votes);
      const listEl = document.getElementById('travauxList');
      if (listEl) renderList();
      if (dVotesWrap && currentId) renderVotesFor(currentId);
      updateTallyUI(currentId);
      toast('Votes réinitialisés');
    }

    function setVote(id, voter, choice){
      votes[id] = votes[id] || {};
      votes[id][voter] = choice;
      store.set(KEY_VOTES, votes);
    }

    function computeTally(id){
      const v = votes[id] || {};
      const counts = { pour:0, contre:0, abs:0 };
      Object.values(v).forEach(c => { if (c in counts) counts[c]++; });
      const total = counts.pour + counts.contre + counts.abs;
      return { ...counts, total };
    }

    function updateTallyUI(id){
      const dTally = document.getElementById('tdetailTally');
      if (!dTally) return;
      if (!id){ dTally.textContent = 'Non voté'; return; }
      const c = computeTally(id);
      if (!c.total){ dTally.textContent = 'Non voté'; return; }
      const parts = [];
      if (c.pour)   parts.push(`${c.pour} Pour`);
      if (c.contre) parts.push(`${c.contre} Contre`);
      if (c.abs)    parts.push(`${c.abs} Abs`);
      dTally.textContent = parts.join(' · ');
    }

    return { init, resetAllVotes };
  })();

  /* =================== Utils =================== */
  function toast(msg){
    try {
      if (window.Swal){
        Swal.fire({ toast:true, position:'top-end', icon:'success', title:msg, timer:1200, showConfirmButton:false });
        return;
      }
    } catch {}
    console.log('[INFO]', msg);
  }
  function findSlideIndexById(id){
    const sections = Array.from(document.querySelectorAll('.reveal .slides > section'));
    const idx = sections.findIndex(s => s.id === id);
    return Math.max(0, idx);
  }

  /* =================== Reveal hooks (fusionnés) =================== */
  Reveal.on('slidechanged', (e) => {
    const id  = e.currentSlide.id;
    const pid = e.previousSlide?.id;

    if (id === 'travaux-detail' && pid === 'travaux' && !allowDetailNav) {
      Reveal.slide(findSlideIndexById('marches'));
      return;
    }

    const idx = getStepIndexBySlide(id);
    animateSlide(e.currentSlide);
    updateTimelineById(id);
    applyParallax(idx);
  });

  /* =================== Notes + Prévisualisation envoi ChatGPT =================== */
/* =================== Notes + Prévisualisation envoi ChatGPT (FIX) =================== */
(function Notes(){
  const KEY = 'ag_notes_by_slide';
  const store = {
    get(){ try{ return JSON.parse(localStorage.getItem(KEY)||'{}'); }catch{ return {}; } },
    set(v){ localStorage.setItem(KEY, JSON.stringify(v)); }
  };

  // Bouton barre supérieure
  const nav = document.getElementById('agCrumbs')?.querySelector('.crumbs-inner');
  if (nav && !document.getElementById('notesBtn')) {
    const btn = document.createElement('button');
    btn.id = 'notesBtn';
    btn.className = 'btn btn-light';
    btn.innerHTML = '📝 Notes';
    nav.appendChild(btn);
    btn.addEventListener('click', openNotes);
  }

  // Modale
  let dlg;
  function ensureDialog(){
    if (dlg) return dlg;
    dlg = document.createElement('dialog');
    dlg.id = 'notesDialog';
    dlg.className = 'idea-modal';
    dlg.innerHTML = `
      <form method="dialog" class="im-wrap">
        <div class="im-head"><h3>Notes du slide</h3></div>
        <div class="im-body">
          <div style="font-size:.9rem;color:#64748b;margin-bottom:.35rem" id="notesForTitle">—</div>
          <p style="margin:.25rem 0 .4rem;color:#64748b;font-size:.9rem">
            Chaque slide repart d’une note vide. Tape ta nouvelle note ci-dessous.
          </p>
          <textarea id="notesArea" class="im-textarea" placeholder="Ta note pour CE slide (repart à zéro)."></textarea>
        </div>
        <div class="im-actions" style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end">
          <button value="preview" class="btn btn-light">🔎 Prévisualiser ce qui sera envoyé</button>
          <button value="export"  class="btn btn-light">⬇️ Exporter TOUTES les notes (Markdown)</button>
          <button value="send"    class="btn btn-primary">📤 Envoyer (quand tu seras prêt)</button>
          <button value="close"   class="btn btn-light">Fermer</button>
        </div>
      </form>`;
    document.body.appendChild(dlg);

    const area = dlg.querySelector('#notesArea');
    area.addEventListener('input', throttle(saveCurrent, 250));

    // ⚠️ écouter le DIALOG (pas le form)
    dlg.addEventListener('close', async () => {
      const action = dlg.returnValue;
      if (action === 'preview') {
        const req = await buildChatRequest();
        openPreview(JSON.stringify(req, null, 2));
      } else if (action === 'export') {
        const md = await buildMarkdown();
        await copyToClipboard(md);
        toast('Notes exportées en Markdown (presse-papiers)');
      } else if (action === 'send') {
        const req = await buildChatRequest();
        console.log('[Pré-envoi ChatGPT]', req);
        toast('Prêt à envoyer (voir console).');
      }
    });

    return dlg;
  }

  // Ouvrir : toujours note vide
  function openNotes(){
    const d = ensureDialog();
    const { id, title } = getCurrentSlideRef();
    d.querySelector('#notesForTitle').textContent = title || id || '—';
    const area = d.querySelector('#notesArea');
    area.value = ''; // on repart à zéro
    if (typeof d.showModal === 'function') d.showModal(); else d.setAttribute('open','');
    area.focus();
  }

  function getCurrentSlideRef(){
    const cur = Reveal.getCurrentSlide();
    const id = cur?.id || ('slide_' + Reveal.getIndices().h);
    const title = cur?.querySelector('h1,h2,h3')?.textContent?.trim() || '';
    return { id, title };
  }

  // Sauvegarder seulement si non vide
  function saveCurrent(){
    const area = dlg?.querySelector('#notesArea');
    if (!area) return;
    const value = (area.value || '').trim();
    const { id } = getCurrentSlideRef();
    const all = store.get();
    if (value) { all[id] = value; } else { delete all[id]; }
    store.set(all);
  }

  function throttle(fn, ms){
    let t=0; return function(){ const now=Date.now(); if(now-t>ms){ t=now; fn.apply(this, arguments); } };
  }

  async function copyToClipboard(text){ await navigator.clipboard.writeText(text); }

  // Payload (texte + notes)
  async function buildPayload(){
    const slides = Array.from(document.querySelectorAll('.reveal .slides > section'));
    const notes = store.get();
    const items = slides.map((s, i) => {
      const id = s.id || ('slide_'+i);
      const title = s.querySelector('h1,h2,h3')?.textContent?.trim() || '';
      const text = s.innerText.replace(/\n{3,}/g, '\n\n').trim();
      const note = (notes[id] || '').trim();
      return { id, title, text, notes: note };
    });
    return {
      meeting: window.COPRO_MEETING_TITLE || 'AG Copro — Septembre 2026',
      generated_at: new Date().toISOString(),
      items
    };
  }

  // Requête ChatGPT (prévisualisation)
  async function buildChatRequest(){
    const payload = await buildPayload();
    const systemPrompt =
      "Tu es secrétaire de séance et tu rédiges un procès-verbal d’assemblée générale."+
"Tu disposes du support projeté (slides) et de notes orales."+
"RÈGLE ABSOLUE : si une note contredit ou complète le texte, la NOTE PRIME."+
"Consignes :"+
"- Ne recopie jamais les slides."+
"- Utilise les slides uniquement comme contexte pour comprendre les thèmes abordés."+
"- Rédige un texte narratif et continu, clair, complet, comme un procès-verbal officiel."+
"- Le style doit être professionnel et administratif, comme un document destiné au registre de copropriété."+
"- Évite les listes à puces ; formule en phrases complètes et fluides."+
"- Développe les points, ajoute des transitions et du liant."+
"- Termine toujours par une section « Décisions et Actions » qui résume les votes et choix.";

    const userContent = [
      "Données de l’AG (JSON). Respecte la règle : les notes priment sur le texte.",
      "```json",
      JSON.stringify(payload, null, 2),
      "```"
    ].join('\n');

    return {
      url: 'https://api.openai.com/v1/chat/completions',
      method: 'POST',
      headers: {
        'Authorization': 'Bearer <TA_CLE_API_ICI>',
        'Content-Type': 'application/json'
      },
      body: {
        model: 'gpt-4o-mini',
        temperature: 0.2,
        messages: [
          { role: 'system', content: systemPrompt },
          { role: 'user',   content: userContent }
        ]
      }
    };
  }

  // Preview JSON
  let prevDlg;
  function openPreview(text){
    if (!prevDlg) {
      prevDlg = document.createElement('dialog');
      prevDlg.className = 'idea-modal';
      prevDlg.innerHTML = `
        <form method="dialog" class="im-wrap">
          <div class="im-head" style="display:flex;justify-content:space-between;align-items:center;gap:8px">
            <h3 style="margin:0">Prévisualisation — Requête ChatGPT</h3>
            <div style="display:flex;gap:8px">
              <button value="copy" class="btn btn-light">Copier</button>
              <button value="close" class="btn btn-light">Fermer</button>
            </div>
          </div>
          <div class="im-body">
            <pre id="previewJson" style="white-space:pre-wrap;max-height:60vh;overflow:auto;border:1px solid #e2e8f0;border-radius:10px;padding:10px;background:#fff"></pre>
          </div>
        </form>`;
      document.body.appendChild(prevDlg);
      prevDlg.addEventListener('close', async () => {
        if (prevDlg.returnValue === 'copy') {
          const txt = prevDlg.querySelector('#previewJson')?.textContent || '';
          await copyToClipboard(txt);
          toast('Copié dans le presse-papiers');
          if (typeof prevDlg.showModal === 'function') prevDlg.showModal();
        }
      });
    }
    prevDlg.querySelector('#previewJson').textContent = text || '';
    if (typeof prevDlg.showModal === 'function') prevDlg.showModal(); else prevDlg.setAttribute('open','');
  }

  // Export Markdown (optionnel)
  async function buildMarkdown(){
    const p = await buildPayload();
    const lines = [
      `# CR — ${p.meeting}`,
      `*Généré le ${new Date(p.generated_at).toLocaleString('fr-FR')}*`,
      ''
    ];
    p.items.forEach(it => {
      if (!it.title && !it.notes) return;
      lines.push(`## ${it.title || it.id}`);
      if (it.notes) { lines.push('', `**Notes :**`, '', it.notes, ''); }
    });
    return lines.join('\n');
  }

  // Quand on change de slide : si la modale est ouverte, on la met au bon titre et on VIDE la zone
  Reveal.on('slidechanged', () => {
    if (dlg && dlg.open) {
      const { id, title } = getCurrentSlideRef();
      dlg.querySelector('#notesForTitle').textContent = title || id || '—';
      const area = dlg.querySelector('#notesArea');
      area.value = ''; // repart à zéro
    }
  });
})();



  Reveal.on('ready', e => {
    buildCharts();   // Comptes (avec canvas lock, pas de responsive)
    buildBudget();   // Budget (donut verrouillé aussi)
    animateSlide(e.currentSlide);
    updateTimelineById(e.currentSlide.id);
    applyParallax(getStepIndexBySlide(e.currentSlide.id));
    Travaux.init();
    if (typeof QA !== 'undefined' && QA.init) QA.init();
  });

})();
