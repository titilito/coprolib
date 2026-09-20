(() => {
  const $ = (s, r = document) => r.querySelector(s);

  const input       = $('#pageSearchInput');
  const idle        = $('#searchIdle');
  const noResults   = $('#searchNoResults');
  const noResultsQ  = $('#noResultsQuery');
  const sections    = $('#searchSections');

  const docsResults     = $('#docsResults');
  const docsEmpty       = $('#docsEmpty');
  const docsCount       = $('#docsCount');
  const contactsResults = $('#contactsResults');
  const contactsEmpty   = $('#contactsEmpty');
  const contactsCount   = $('#contactsCount');
  const newsResults     = $('#newsResults');
  const newsEmpty       = $('#newsEmpty');
  const newsCount       = $('#newsCount');

  if (!input) return;

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));

  function setCount(el, n){ if (el) el.textContent = n > 0 ? String(n) : ''; }

  function renderDocs(items){
    docsResults.innerHTML = (items || []).map(d => `
      <a class="ss-item" href="${esc(d.url)}">
        <i class="fa-regular fa-file-lines ss-ico"></i>
        <span class="ss-main">
          <span class="ss-title">${esc(d.name)}</span>
        </span>
        <span class="badge ms-1">${esc(d.type || '')}</span>
        <span class="ss-meta">${esc(d.date || '')}</span>
      </a>
    `).join('');
    docsEmpty.hidden = !!(items && items.length);
    setCount(docsCount, items ? items.length : 0);
  }

  function renderContacts(items){
    contactsResults.innerHTML = (items || []).map(c => `
      <a class="ss-item" href="index.php?csearch=${encodeURIComponent(c.name)}#contactsCard">
        <i class="fa-regular fa-address-card ss-ico"></i>
        <span class="ss-main">
          <span class="ss-title">${esc(c.name)}</span>
          <span class="ss-sub">${[c.company, c.category].filter(Boolean).map(esc).join(' · ')}</span>
        </span>
        <span class="ss-meta">${esc(c.phone || c.email || '')}</span>
      </a>
    `).join('');
    contactsEmpty.hidden = !!(items && items.length);
    setCount(contactsCount, items ? items.length : 0);
  }

  function renderNews(items){
    newsResults.innerHTML = (items || []).map(n => `
      <a class="ss-item" href="${esc(n.link)}" target="_blank" rel="noopener">
        <i class="fa-regular fa-rss ss-ico"></i>
        <span class="ss-main">
          <span class="ss-title">${esc(n.title)}</span>
        </span>
        <span class="ss-meta">${esc(n.date || '')}</span>
      </a>
    `).join('');
    newsEmpty.hidden = !!(items && items.length);
    setCount(newsCount, items ? items.length : 0);
  }

  let timer = null;
  let lastQ = null;

  function runSearch(q){
    if (!q){
      sections.hidden = true;
      noResults.hidden = true;
      idle.hidden = false;
      return;
    }
    idle.hidden = true;

    const pDocs = fetch(`search_documents.php?q=${encodeURIComponent(q)}&limit=50`)
      .then(r => r.ok ? r.json() : [])
      .catch(() => []);

    const pContacts = fetch(`api/contacts_search.php?q=${encodeURIComponent(q)}&limit=25`)
      .then(r => r.ok ? r.json() : { items: [] })
      .then(j => Array.isArray(j.items) ? j.items : [])
      .catch(() => []);

    const pNews = fetch(`api/rss_search.php?q=${encodeURIComponent(q)}&limit=25`)
      .then(r => r.ok ? r.json() : { items: [] })
      .then(j => Array.isArray(j.items) ? j.items : [])
      .catch(() => []);

    Promise.all([pDocs, pContacts, pNews]).then(([docs, contacts, news]) => {
      if (q !== lastQ) return; // une recherche plus récente a déjà été lancée

      renderDocs(docs);
      renderContacts(contacts);
      renderNews(news);

      const total = (docs?.length || 0) + (contacts?.length || 0) + (news?.length || 0);
      sections.hidden = total === 0;
      noResults.hidden = total !== 0;
      if (total === 0) noResultsQ.textContent = `« ${q} »`;
    });
  }

  function updateUrl(q){
    const url = new URL(window.location.href);
    if (q) url.searchParams.set('q', q);
    else url.searchParams.delete('q');
    history.replaceState(null, '', url);
  }

  input.addEventListener('input', () => {
    const q = input.value.trim();
    clearTimeout(timer);
    timer = setTimeout(() => {
      lastQ = q;
      updateUrl(q);
      runSearch(q);
    }, 220);
  });

  // Garde la barre de recherche du header synchronisée
  const headerInput = document.getElementById('globalSearch');
  if (headerInput && input.value) headerInput.value = input.value;

  lastQ = input.value.trim();
  runSearch(lastQ);
})();
