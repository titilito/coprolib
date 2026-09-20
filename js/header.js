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

/* ---- Search (desktop) ---- */
/* ---- Search (desktop) ---- */
function initSearch(boot){
  const input = document.getElementById('globalSearch');
  const box   = document.getElementById('searchResults');
  const isAdmin = (boot?.user?.role === 'admin');
  if (!input || !box) return;

  // Pages rapides
  const navItems = [
    { label:'Accueil',       icon:'fa-solid fa-house',         url:'index.php'     },
    { label:'Documents',     icon:'fa-regular fa-folder-open', url:'documents.php' },
    { label:'Consommation eau',      icon:'fa-regular fa-water',url:'index.php#waterCard'  },
    { label:'Contacts',      icon:'fa-regular fa-address-book',url:'index.php#contactsCard'  },
    { label:'Météo',         icon:'fa-regular fa-sun',         url:'index.php#weatherCard'     },
    { label:'Actualités',    icon:'fa-regular fa-rss',         url:'index.php#rssCard'},
    { label:'Profil',        icon:'fa-regular fa-user',        url:'profile.php'   },
  ];
  if (isAdmin) navItems.push({ label:'Paramètres', icon:'fa-regular fa-gear', url:'admin.php' });

  let timer = null;
  let lastQ = '';

  const esc = (s)=>String(s??'').replace(/[&<>"']/g, m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;' }[m]));
  const escAttr = (s)=>esc(s).replace(/"/g,'&quot;');

  function truncateFileName(name, max = 56){
    const s = String(name || '');
    if (s.length <= max) return s;
    const dot = s.lastIndexOf('.');
    const ext = (dot > 0 && dot >= s.length - 12) ? s.slice(dot) : '';
    const base = ext ? s.slice(0, dot) : s;
    const keep = Math.max(8, max - 1 - ext.length);
    const left = Math.ceil(keep * 0.6);
    const right = keep - left;
    return base.slice(0, left) + '…' + base.slice(base.length - right) + ext;
  }

  function section(title, itemsHtml){
    if (!itemsHtml) return '';
    return `
      <div class="sep"></div>
      <div class="group-head small px-2 py-1 text-muted">${title}</div>
      ${itemsHtml}
    `;
  }

  function render(groups){
    const parts = [];

    // Pages (fonctions)
    if (groups.nav?.length){
      parts.push(`
        <div class="group-head small px-2 py-1 text-muted">Fonctionnalités</div>
        ${groups.nav.map(i => `
          <a class="item" href="${i.url}">
            <i class="${i.icon}"></i>
            <span>${esc(i.label)}</span>
          </a>`).join('')}
      `);
    }

    // Documents
    if (groups.docs?.length){
      const html = groups.docs.map(d => `
        <a class="item" href="${escAttr(d.url)}" title="${escAttr(d.name)}">
          <i class="fa-regular fa-file-lines"></i>
          <span class="flex-grow-1">
            ${esc(truncateFileName(d.name, 56))}
            <span class="badge ms-2">${esc(d.type)}</span>
          </span>
          <span class="small">${esc(d.date)}</span>
        </a>`).join('');
      parts.push(section('Documents', html));
    }

    // Contacts
    if (groups.contacts?.length){
      const html = groups.contacts.map(c => `
        <a class="item" href="index.php?csearch=${encodeURIComponent(c.name)}#contactsCard" title="${escAttr(c.name)}">
          <i class="fa-regular fa-address-card"></i>
          <span class="flex-grow-1">
            ${esc(c.name)} ${c.company ? `<span class="text-muted">· ${esc(c.company)}</span>`:''}
            ${c.category ? `<span class="badge ms-2">${esc(c.category)}</span>`:''}
          </span>
          <span class="small">${esc(c.phone || c.email || '')}</span>
        </a>
      `).join('');
      parts.push(section('Contacts', html));
    }

    // Actualités (flux RSS)
    if (groups.news?.length){
      const html = groups.news.map(n => `
        <a class="item" href="${escAttr(n.link)}" target="_blank" rel="noopener">
          <i class="fa-regular fa-rss"></i>
          <span class="flex-grow-1">
            ${esc(n.title)}
            ${n.date ? `<span class="badge ms-2">${esc(n.date)}</span>`:''}
          </span>
          <span class="small">${esc(n.source || 'Actualités')}</span>
        </a>
      `).join('');
      parts.push(section('Actualités', html));
    }

    if (groups.query){
      parts.push(`
        <div class="sep"></div>
        <a class="item all-results" href="search.php?q=${encodeURIComponent(groups.query)}">
          <i class="fa-solid fa-arrow-right"></i>
          <span>Voir tous les résultats pour « ${esc(groups.query)} »</span>
        </a>
      `);
    }

    if (!parts.length){ box.hidden = true; box.innerHTML=''; return; }
    box.innerHTML = parts.join('');
    // scroll doux si on clique sur une ancre #id de la même page
    box.querySelectorAll('a.item[href*="#"]').forEach(a=>{
      a.addEventListener('click', (e)=>{
        const href = a.getAttribute('href');
        if (href.startsWith('index.php#')) {
          e.preventDefault();
          const targetId = href.split('#')[1];
          const targetEl = document.getElementById(targetId);
          if (targetEl) {
            targetEl.scrollIntoView({ behavior:'smooth', block:'start' });
            box.hidden = true; // ferme la box résultats
          } else {
            // fallback → redirection
            window.location.href = href;
          }
        }
      });
    });

    box.hidden = false;
  }

  function goToResultsPage(){
    const q = input.value.trim();
    if (!q) return;
    window.location.href = `search.php?q=${encodeURIComponent(q)}`;
  }

  input.addEventListener('keydown', (e)=>{
    if (e.key === 'Enter'){
      e.preventDefault();
      goToResultsPage();
    }
  });

  input.addEventListener('input', ()=>{
    const q = input.value.trim().toLowerCase();
    clearTimeout(timer);

    if (!q){ box.hidden = true; box.innerHTML = ''; lastQ = ''; return; }

    // 1) Pages immédiates
    const navRes = navItems.filter(i => i.label.toLowerCase().includes(q));
    render({ nav: navRes, docs: [], contacts: [], news: [], query: q });

    // 2) Debounce puis fetch en // (docs + contacts + actu)
    timer = setTimeout(()=>{
      lastQ = q;

      const pDocs = fetch(`search_documents.php?q=${encodeURIComponent(q)}`)
        .then(r => r.ok ? r.json() : [])
        .catch(()=>[]);

      const pContacts = fetch(`api/contacts_search.php?q=${encodeURIComponent(q)}&limit=6`)
        .then(r => r.ok ? r.json() : { items:[] })
        .then(j => Array.isArray(j.items) ? j.items : [])
        .catch(()=>[]);

      const pNews = fetch(`api/rss_search.php?q=${encodeURIComponent(q)}&limit=6`)
        .then(r => r.ok ? r.json() : { items:[] })
        .then(j => Array.isArray(j.items) ? j.items : [])
        .catch(()=>[]);

      Promise.all([pDocs, pContacts, pNews]).then(([docs, contacts, news])=>{
        // anti-glitch si l’utilisateur a déjà retapé autre chose
        if (input.value.trim().toLowerCase() !== lastQ) return;
        render({ nav: navRes, docs: docs || [], contacts, news, query: q });
      });
    }, 180);
  });

  // ouverture au focus (suggestions)
  input.addEventListener('focus', ()=>{
    render({ nav: navItems, docs: [], contacts: [], news: [] });
  });

  // fermeture douce
  input.addEventListener('blur', ()=> setTimeout(()=>{ box.hidden = true; }, 150));
}


/* ---- Search (mobile panel) ---- */
function initMobileSearch(){
  const btnToggle   = document.getElementById('mobileSearchToggle');
  const panel       = document.getElementById('mobileSearch');        // wrapper
  const backdrop    = panel?.querySelector('.ms-backdrop');
  const input       = document.getElementById('mobileSearchInput');
  const btnClear    = document.getElementById('mobileSearchClear');
  const btnClose    = document.getElementById('mobileSearchClose');
  const form        = document.getElementById('mobileSearchForm');
  const resultsBox  = document.getElementById('mobileSearchResults');
  const desktopInput= document.getElementById('globalSearch');

  if (!btnToggle || !panel) return;

  function openPanel(){
    panel.hidden = false;
    requestAnimationFrame(()=>{
      panel.classList.add('show');
      btnToggle.setAttribute('aria-expanded','true');
      if (desktopInput && desktopInput.value && !input.value) {
        input.value = desktopInput.value;
      }
      input?.focus({ preventScroll:true });
      performSearch(input?.value || '');
      document.addEventListener('keydown', onEsc, true);
    });
  }
  function closePanel(){
    panel.classList.remove('show');
    btnToggle.setAttribute('aria-expanded','false');
    document.removeEventListener('keydown', onEsc, true);
    setTimeout(()=>{ panel.hidden = true; }, 180);
  }
  function onEsc(e){ if (e.key === 'Escape') closePanel(); }

  function clearQuery(){
    if (input) input.value = '';
    if (desktopInput) desktopInput.value = '';
    if (resultsBox) resultsBox.innerHTML = '';
    input?.focus();
  }

  function performSearch(q){
    if (!resultsBox) return;
    resultsBox.innerHTML = '';
    const query = String(q || '').trim();
    if (!query) return;

    // Démo : 3 liens “mockés” ; branche ton endpoint si tu en as un
    const mk = (href, icon, label) => {
      const a = document.createElement('a');
      a.href = href; a.className = 'item';
      a.innerHTML = `<i class="${icon}"></i><span>${escapeHtml(label)}</span>`;
      return a;
    };
    resultsBox.append(
      mk('documents.php', 'fa-regular fa-folder-open', `Documents contenant « ${query} »`),
      mk('messages.php', 'fa-regular fa-messages',     `Conversations avec « ${query} »`),
      mk('index.php',     'fa-solid fa-house',         'Retour à l’accueil')
    );
  }

  btnToggle.addEventListener('click', openPanel);
  btnClose?.addEventListener('click', closePanel);
  backdrop?.addEventListener('click', closePanel);
  btnClear?.addEventListener('click', clearQuery);

  input?.addEventListener('input', ()=>{
    if (desktopInput) desktopInput.value = input.value;
    performSearch(input.value);
  });

  form?.addEventListener('submit', (e)=>{
    e.preventDefault();
    const q = input?.value.trim();
    if (!q) return;
    window.location.href = `search.php?q=${encodeURIComponent(q)}`;
  });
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
      // sur mobile on ouvre le panneau, sinon focus input desktop
      if (window.matchMedia('(max-width: 768px)').matches) {
        document.getElementById('mobileSearchToggle')?.click();
      } else {
        document.getElementById('globalSearch')?.focus();
      }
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
  initSearch(boot);          // Desktop search
  initMobileSearch();        // Mobile search (nouveau)
  initNotifications(boot?.notifications || []);
  initShortcuts();
});
