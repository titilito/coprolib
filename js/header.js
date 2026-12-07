/* ===== Header JS (propre & robuste) ===== */

/* ---- Boot data ---- */
function getHeaderBoot(){
  try { return JSON.parse(document.getElementById('header-boot')?.textContent || '{}'); }
  catch { return {}; }
}

/* ---- Utils ---- */
function escapeHtml(s){ return String(s ?? '').replace(/[&<>"']/g, c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c])); }
function escapeAttr(s){ return escapeHtml(s).replace(/"/g,'&quot;'); }
function safeColor(c){ return c && /^#[0-9a-f]{3,8}$/i.test(c) ? c : 'var(--brand)'; }
function safeIcon(ic){ const v = String(ic || '').trim(); return v && /^[a-z0-9\- ]+$/i.test(v) ? v : 'fa-regular fa-bell'; }
function timeAgoFR(ts){
  const d = new Date(ts); const diff = (Date.now() - d.getTime())/1000;
  if (!Number.isFinite(diff)) return '';
  if (diff < 60) return "à l'instant";
  if (diff < 3600) return Math.floor(diff/60)+" min";
  if (diff < 86400) return Math.floor(diff/3600)+" h";
  return d.toLocaleDateString('fr-FR',{ day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit' });
}

/* ---- Theme switch (checkbox in dropdown) ---- */
function initThemeSwitch(){
  const KEY = 'app_theme';
  const sw  = document.getElementById('themeSwitch');

  function apply(v){
    document.body.setAttribute('data-theme', v);
    try { localStorage.setItem(KEY, v); } catch {}
  }

  const init = (()=>{ try { return localStorage.getItem(KEY) || 'light'; } catch { return 'light'; } })();
  apply(init);
  if (sw) sw.checked = (init === 'dark');

  sw?.addEventListener('change', ()=> apply(sw.checked ? 'dark' : 'light'));

  // Empêche la fermeture du dropdown quand on clique sur le switch
  sw?.closest('.theme-switch')?.addEventListener('click', (e)=> e.stopPropagation());
}

/* ---- User dropdown (desktop) ---- */
function initUserDropdown(){
  const root = document.getElementById('userDropdownRoot');
  const btn  = document.getElementById('userDropdownBtn');
  const menu = document.getElementById('userDropdownMenu');
  if (!root || !btn || !menu) return;

  // Fallback pur JS
  function closeAll(){
    menu.classList.remove('show');
    menu.style.display = '';
    btn.setAttribute('aria-expanded','false');
    document.removeEventListener('click', outsideClose, true);
    document.removeEventListener('keydown', escClose, true);
  }
  function outsideClose(e){ if (!root.contains(e.target)) closeAll(); }
  function escClose(e){ if (e.key === 'Escape') closeAll(); }
  function fallbackToggle(){
    const open = menu.classList.toggle('show');
    menu.style.display = open ? 'block' : '';
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open){
      document.addEventListener('click', outsideClose, true);
      document.addEventListener('keydown', escClose, true);
    } else {
      document.removeEventListener('click', outsideClose, true);
      document.removeEventListener('keydown', escClose, true);
    }
  }

  // Si Bootstrap est là, on instancie
  let bs = null;
  if (window.bootstrap?.Dropdown){
    try { bs = window.bootstrap.Dropdown.getOrCreateInstance(btn, { autoClose: 'outside' }); } catch {}
  }

  // Un seul gestionnaire, qui marche dans les 2 cas
  btn.addEventListener('click', (e)=>{
    e.preventDefault();
    if (bs) { try { bs.toggle(); return; } catch {} }
    fallbackToggle();
  });
}

/* ---- Recherche globale : palette (bouton loupe / touche « / ») ----
 * Plein écran sur mobile, fenêtre centrée sur grand écran.
 * Moteur et rendu partagés : js/search_core.js (window.CoproSearch).
 */
function initSearchPalette(boot){
  const S = window.CoproSearch;
  const btnToggle = document.getElementById('mobileSearchToggle');
  const panel     = document.getElementById('mobileSearch');
  const input     = document.getElementById('mobileSearchInput');
  const btnClear  = document.getElementById('mobileSearchClear');
  const btnClose  = document.getElementById('mobileSearchClose');
  const form      = document.getElementById('mobileSearchForm');
  const box       = document.getElementById('mobileSearchResults');
  const status    = document.getElementById('mobileSearchStatus');
  const allLink   = document.getElementById('mobileSearchAll');
  if (!btnToggle || !panel || !input || !box || !S) return;

  const isAdmin = boot?.user?.role === 'admin';
  const quick = [
    { label:'Documents',   icon:'fa-regular fa-folder-open',  url:'documents.php' },
    { label:'Calendrier',  icon:'fa-regular fa-calendar',     url:'calendar.php' },
    { label:'Eau',         icon:'fa-solid fa-faucet-drip',    url:'water_consumption.php' },
    { label:'Électricité', icon:'fa-solid fa-bolt',           url:'electricity_consumption.php' },
    { label:'Banque',      icon:'fa-solid fa-building-columns', url:'bank.php' },
    { label:'Profil',      icon:'fa-regular fa-user',         url:'profile.php' },
  ];
  if (isAdmin) quick.push({ label:'Paramètres', icon:'fa-solid fa-gear', url:'admin.php' });

  const nav = S.keyNav(box, input);
  let timer = null;
  let seq = 0;
  let lastOpener = null;

  const resultsUrl = (q, scope) => `search.php?q=${encodeURIComponent(q)}${scope && scope !== 'all' ? `&scope=${encodeURIComponent(scope)}` : ''}`;

  function setLoading(on){ panel.classList.toggle('is-loading', on); }

  function renderIdle(){
    nav.reset();
    allLink.hidden = true;
    const rec = S.recent();
    box.innerHTML = `
      ${rec.length ? `
        <section class="sr-group sr-group--plain">
          <header class="sr-group__head"><i class="fa-solid fa-clock-rotate-left"></i><span>Recherches récentes</span></header>
          <div class="sr-chips">
            ${rec.map(r => `<span class="sr-chip-wrap"><button type="button" class="sr-chip" data-recent="${S.esc(r)}">${S.esc(r)}</button><button type="button" class="sr-chip-x" data-forget="${S.esc(r)}" aria-label="Oublier « ${S.esc(r)} »"><i class="fa-solid fa-xmark"></i></button></span>`).join('')}
          </div>
        </section>` : ''}
      <section class="sr-group sr-group--plain">
        <header class="sr-group__head"><i class="fa-solid fa-bolt-lightning"></i><span>Accès rapide</span></header>
        <div class="sr-quick">
          ${quick.map((q, i) => `<a class="sr-quick__item" href="${q.url}" style="--i:${i}"><i class="${q.icon}"></i><span>${S.esc(q.label)}</span></a>`).join('')}
        </div>
      </section>
      <p class="sr-tip"><i class="fa-regular fa-lightbulb"></i> Cherche dans le <strong>contenu</strong> des documents (texte OCR), les contacts, le compte bancaire (montants compris), le calendrier, les annonces et les actus.</p>`;
    status.textContent = '';
  }

  async function run(q){
    const my = ++seq;
    setLoading(true);
    if (!box.querySelector('.sr-group:not(.sr-group--plain)')) box.innerHTML = S.renderSkeleton(4);
    try{
      const res = await S.query(q, { limit: 4 });
      if (my !== seq) return;
      nav.reset();
      const total = res.groups.reduce((n, g) => n + g.total, 0);
      if (!res.groups.length){
        box.innerHTML = S.renderEmpty(q);
        allLink.hidden = true;
        status.textContent = 'Aucun résultat';
      } else {
        box.innerHTML = S.renderGroups(res.groups, { moreHref: g => resultsUrl(q, g.key) });
        allLink.hidden = false;
        allLink.href = resultsUrl(q);
        allLink.innerHTML = `Tous les résultats (${total}) <i class="fa-solid fa-arrow-right"></i>`;
        status.textContent = `${total} résultat${total > 1 ? 's' : ''}`;
        box.scrollTop = 0;
      }
    }catch(err){
      if (err?.name === 'AbortError') return;
      if (my === seq) box.innerHTML = S.renderError(err?.message || 'Erreur réseau');
    }finally{
      if (my === seq) setLoading(false);
    }
  }

  function onInput(){
    const q = input.value.trim();
    btnClear.hidden = !input.value;
    clearTimeout(timer);
    if (q.length < 2){ seq++; setLoading(false); renderIdle(); return; }
    timer = setTimeout(() => run(q), 160);
  }

  function openPanel(prefill){
    lastOpener = document.activeElement;
    panel.hidden = false;
    panel.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('ms-lock');
    if (typeof prefill === 'string') input.value = prefill;
    requestAnimationFrame(() => {
      panel.classList.add('show');
      btnToggle.setAttribute('aria-expanded', 'true');
      input.focus({ preventScroll: true });
      input.select();
      onInput();
    });
  }
  function closePanel(){
    if (panel.hidden) return;
    panel.classList.remove('show');
    panel.setAttribute('aria-hidden', 'true');
    btnToggle.setAttribute('aria-expanded', 'false');
    document.documentElement.classList.remove('ms-lock');
    setTimeout(() => { panel.hidden = true; }, 200);
    (lastOpener && lastOpener.focus) ? lastOpener.focus({ preventScroll: true }) : btnToggle.focus();
  }

  btnToggle.addEventListener('click', () => openPanel());
  btnClose?.addEventListener('click', closePanel);
  panel.querySelector('.ms-backdrop')?.addEventListener('click', closePanel);
  btnClear?.addEventListener('click', () => { input.value = ''; onInput(); input.focus(); });
  input.addEventListener('input', onInput);

  input.addEventListener('keydown', (e) => {
    if (nav.handle(e)) return;
    if (e.key === 'Escape'){ e.preventDefault(); closePanel(); }
  });
  panel.addEventListener('keydown', (e) => {
    if (e.key === 'Escape'){ e.preventDefault(); closePanel(); return; }
    // Piège à focus simple : Tab reste dans la palette
    if (e.key === 'Tab'){
      const f = Array.from(panel.querySelectorAll('input, button:not([hidden]), a[href]:not([hidden])')).filter(el => el.offsetParent !== null);
      if (!f.length) return;
      const first = f[0], last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first){ e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last){ e.preventDefault(); first.focus(); }
    }
  });

  // Clic sur un résultat → mémorise la recherche
  box.addEventListener('click', (e) => {
    const chip = e.target.closest('[data-recent]');
    if (chip){ input.value = chip.dataset.recent; onInput(); input.focus(); return; }
    const x = e.target.closest('[data-forget]');
    if (x){ S.forget(x.dataset.forget); renderIdle(); input.focus(); return; }
    if (e.target.closest('a')) S.remember(input.value);
  });
  allLink?.addEventListener('click', () => S.remember(input.value));

  form?.addEventListener('submit', (e) => {
    e.preventDefault();
    const q = input.value.trim();
    if (q.length < 2) return;
    S.remember(q);
    window.location.href = resultsUrl(q);
  });

  // API pour les autres scripts (ex. raccourci « / »)
  window.openGlobalSearch = openPanel;
}

/* ---- Notifications panel ---- */
function initNotifications(list){
  const toggle = document.getElementById('notifToggle');
  const panel  = document.getElementById('notifPanel');
  const close  = document.getElementById('closeNotif');
  const markAll= document.getElementById('markAllRead');
  const badge  = document.getElementById('notifBadge');
  const ul     = document.getElementById('notifList');
  const empty  = panel?.querySelector('.notif-empty');

  let notif = Array.isArray(list) ? list.slice() : [];

  function render(){
    const count = notif.length;
    if (badge){
      badge.hidden = count <= 0;
      if (count > 0) badge.textContent = String(count);
    }
    if (!ul) return;
    if (!count){ ul.innerHTML=''; if (empty) empty.hidden=false; return; }
    if (empty) empty.hidden=true;

    ul.innerHTML = notif.map(n => `
      <div class="notif-item" data-id="${n.id}">
        <div class="notif-icon" style="color:${safeColor(n.color)}">
          <i class="${safeIcon(n.icon)}"></i>
        </div>
        <div class="notif-body">
          <div class="notif-title">${escapeHtml(n.title || n.type || 'Notification')}</div>
          <div class="notif-meta">${timeAgoFR(n.created_at)}</div>
          <p class="mb-0">${escapeHtml(n.message || '')}</p>
        </div>
        <div class="notif-action">
          <a class="btn btn-ghost" href="${escapeAttr(n.url || '#')}" data-id="${n.id}">Ouvrir</a>
        </div>
      </div>
    `).join('');
  }

  function openPanel(){
    if (!panel) return;
    panel.hidden = false;
    panel.classList.add('open');
    document.addEventListener('click', outsideClose, { capture:true });
  }
  function closePanel(){
    if (!panel) return;
    panel.hidden = true;
    panel.classList.remove('open');
    document.removeEventListener('click', outsideClose, { capture:true });
  }
  function outsideClose(e){
    if (!panel) return;
    if (!panel.contains(e.target) && !toggle?.contains(e.target)) closePanel();
  }

  toggle?.addEventListener('click', ()=>{
    const expanded = toggle.getAttribute('aria-expanded') === 'true';
    if (expanded) {
      toggle.setAttribute('aria-expanded', 'false');
      closePanel();
    } else {
      toggle.setAttribute('aria-expanded', 'true');
      openPanel();
    }
  });
  close?.addEventListener('click', closePanel);

  // Delegate: open link + mark one read
  ul?.addEventListener('click', (e)=>{
    const a = e.target.closest('a[data-id]');
    if (!a) return;
    e.preventDefault();
    const id = Number(a.getAttribute('data-id'));
    const href = a.getAttribute('href') || '#';

    // optimistic UI
    notif = notif.filter(x => Number(x.id) !== id);
    render();

    fetch(`mark_notification_as_read.php?id=${encodeURIComponent(id)}`, { method:'POST' })
      .catch(()=>{})
      .finally(()=>{ window.location.href = href; });
  });

  // Mark all read
  markAll?.addEventListener('click', ()=>{
    if (!notif.length) return;
    const ids = notif.map(n => n.id);
    notif = [];
    render();
    fetch('mark_notification_as_read.php?all=1', {
      method:'POST',
      headers:{ 'Content-Type':'application/json' },
      body: JSON.stringify({ ids })
    }).catch(()=>{});
  });

  render();
}

/* ---- Keyboard shortcuts ---- */
function initShortcuts(){
  document.addEventListener('keydown', (e)=>{
    const tag = (e.target?.tagName || '').toLowerCase();
    const typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target?.isContentEditable;

    if (!typing && e.key === '/'){
      e.preventDefault();
      // Barre de recherche inline masquée à toutes les tailles : le
      // panneau de recherche (bouton loupe) est l'unique point d'entrée.
      document.getElementById('mobileSearchToggle')?.click();
    }
    if (!typing && (e.key === 'n' || e.key === 'N')){
      e.preventDefault();
      document.getElementById('notifToggle')?.click();
    }
  });
}

/* ---- Init ---- */
document.addEventListener('DOMContentLoaded', ()=>{
  const boot = getHeaderBoot();
  initThemeSwitch();
  initUserDropdown();
  initSearchPalette(boot);   // Recherche globale (palette)
  initNotifications(boot?.notifications || []);
  initShortcuts();
});
