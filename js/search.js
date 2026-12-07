/* Page de résultats (search.php) — s'appuie sur js/search_core.js */
(() => {
  const S = window.CoproSearch;
  const $ = (s, r = document) => r.querySelector(s);
  const main    = $('.sp');
  const input   = $('#pageSearchInput');
  const form    = $('#spForm');
  const clear   = $('#spClear');
  const tabsEl  = $('#spTabs');
  const summary = $('#spSummary');
  const box     = $('#spResults');
  if (!S || !input || !box) return;

  const LABELS = {
    all: 'Tout', docs: 'Documents', events: 'Calendrier', contacts: 'Contacts', bank: 'Banque',
    announces: 'Annonces', news: 'Actualités', pages: 'Pages',
  };
  let scope = main.dataset.scope || 'all';
  let counts = {};          // totaux par groupe (issus de la vue « Tout »)
  let countsFor = null;     // requête correspondant à ces totaux
  let timer = null, seq = 0;
  const nav = S.keyNav(box, input);

  function updateUrl(q){
    const u = new URL(location.href);
    q ? u.searchParams.set('q', q) : u.searchParams.delete('q');
    scope !== 'all' ? u.searchParams.set('scope', scope) : u.searchParams.delete('scope');
    history.replaceState(null, '', u);
    document.title = (q ? `${q} — ` : '') + 'Recherche';
  }

  function renderTabs(){
    const keys = Object.keys(counts);
    if (!keys.length){ tabsEl.hidden = true; return; }
    const all = keys.reduce((n, k) => n + counts[k], 0);
    const list = [['all', all], ...keys.map(k => [k, counts[k]])];
    tabsEl.innerHTML = list.map(([k, n]) => `
      <button type="button" class="sp-tab${k === scope ? ' is-active' : ''}" data-scope="${k}" aria-pressed="${k === scope}">
        ${S.esc(LABELS[k] || k)} <span class="sp-tab__n">${n}</span>
      </button>`).join('');
    tabsEl.hidden = false;
  }

  function renderIdle(){
    summary.textContent = '';
    tabsEl.hidden = true;
    const rec = S.recent();
    box.innerHTML = `
      <div class="sp-idle">
        <div class="sr-empty__art"><i class="fa-regular fa-compass"></i></div>
        <p class="sr-empty__title">Que cherchez-vous ?</p>
        <p class="sr-empty__hint">Le contenu des documents (OCR), les contacts, le compte bancaire, le calendrier, les annonces et les actus de la ville.</p>
        ${rec.length ? `<div class="sr-chips sp-idle__chips">${rec.map(r => `<span class="sr-chip-wrap"><button type="button" class="sr-chip" data-recent="${S.esc(r)}">${S.esc(r)}</button></span>`).join('')}</div>` : ''}
      </div>`;
  }

  async function run(q){
    const my = ++seq;
    main.classList.add('is-loading');
    if (!box.querySelector('.sr-group')) box.innerHTML = S.renderSkeleton(6);
    try{
      const res = await S.query(q, { scope, limit: scope === 'all' ? 6 : 50 });
      if (my !== seq) return;
      if (scope === 'all' || countsFor !== q){
        if (scope === 'all'){
          counts = Object.fromEntries(res.groups.map(g => [g.key, g.total]));
          countsFor = q;
        } else {
          // Arrivée directe sur un filtre : on récupère les totaux en arrière-plan
          S.query(q, { scope: 'all', limit: 1 }).then(all => {
            if (my !== seq) return;
            counts = Object.fromEntries(all.groups.map(g => [g.key, g.total]));
            countsFor = q; renderTabs();
          }).catch(() => {});
        }
      }
      renderTabs();
      nav.reset();
      const total = res.groups.reduce((n, g) => n + g.total, 0);
      if (!res.groups.length){
        box.innerHTML = S.renderEmpty(q);
        summary.textContent = '';
      } else {
        box.innerHTML = S.renderGroups(res.groups, {
          moreHref: scope === 'all' ? (g) => `#${g.key}` : null,
        });
        summary.textContent = `${total} résultat${total > 1 ? 's' : ''}` + (scope !== 'all' ? ` dans ${LABELS[scope] || scope}` : '');
      }
    }catch(err){
      if (err?.name === 'AbortError') return;
      if (my === seq) box.innerHTML = S.renderError(err?.message || 'Erreur réseau');
    }finally{
      if (my === seq) main.classList.remove('is-loading');
    }
  }

  function go(immediate = false){
    const q = input.value.trim();
    clear.hidden = !input.value;
    clearTimeout(timer);
    updateUrl(q);
    if (q.length < 2){ seq++; main.classList.remove('is-loading'); renderIdle(); return; }
    timer = setTimeout(() => run(q), immediate ? 0 : 200);
  }

  input.addEventListener('input', () => go());
  input.addEventListener('keydown', (e) => { nav.handle(e); });
  form.addEventListener('submit', (e) => { e.preventDefault(); S.remember(input.value); go(true); });
  clear.addEventListener('click', () => { input.value = ''; scope = 'all'; go(true); input.focus(); });

  tabsEl.addEventListener('click', (e) => {
    const b = e.target.closest('[data-scope]');
    if (!b || b.dataset.scope === scope) return;
    scope = b.dataset.scope;
    renderTabs();
    go(true);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });

  box.addEventListener('click', (e) => {
    const chip = e.target.closest('[data-recent]');
    if (chip){ input.value = chip.dataset.recent; go(true); return; }
    // « Tout voir » d'un groupe → bascule sur le filtre correspondant
    const more = e.target.closest('.sr-more');
    if (more && more.getAttribute('href')?.startsWith('#')){
      e.preventDefault();
      scope = more.getAttribute('href').slice(1);
      renderTabs(); go(true);
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }
    if (e.target.closest('a')) S.remember(input.value);
  });

  // La palette du header reprend la requête de la page
  const pal = document.getElementById('mobileSearchInput');
  if (pal && input.value) pal.value = input.value;

  go(true);
  if (!input.value) input.focus();
})();
