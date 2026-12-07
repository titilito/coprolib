/* =========================================================
 * search_core.js — moteur commun de la recherche globale
 * Utilisé par la palette du header (header.js) et la page search.php.
 * Données : api/search.php (les champs *_html sont échappés côté serveur,
 * seules des balises <mark> y sont ajoutées).
 * ========================================================= */
(function () {
  const RECENT_KEY = 'copro_recent_searches';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
  const safeIcon = (ic, fb) => /^[a-z0-9\- ]+$/i.test(String(ic || '')) ? ic : fb;
  const safeUrl = (u) => {
    const s = String(u || '#');
    return /^(https?:|mailto:|tel:)/i.test(s) || /^[a-z0-9_\-./]+(\?[^"'<>]*)?(#[\w-]*)?$/i.test(s) ? s : '#';
  };

  /* ---------- API ---------- */
  let ctrl = null;
  async function query(q, { scope = 'all', limit = 5 } = {}) {
    ctrl?.abort();
    ctrl = new AbortController();
    const url = `api/search.php?q=${encodeURIComponent(q)}&scope=${encodeURIComponent(scope)}&limit=${limit}`;
    const r = await fetch(url, { credentials: 'same-origin', signal: ctrl.signal });
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    const j = await r.json();
    if (!j?.success) throw new Error(j?.message || 'Recherche indisponible');
    return j;
  }

  /* ---------- Recherches récentes ---------- */
  function recent() {
    try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]').filter(s => typeof s === 'string').slice(0, 6); }
    catch { return []; }
  }
  function remember(q) {
    q = String(q || '').trim();
    if (q.length < 2) return;
    const list = [q, ...recent().filter(x => x.toLowerCase() !== q.toLowerCase())].slice(0, 6);
    try { localStorage.setItem(RECENT_KEY, JSON.stringify(list)); } catch {}
  }
  function forget(q) {
    try { localStorage.setItem(RECENT_KEY, JSON.stringify(recent().filter(x => x !== q))); } catch {}
  }

  /* ---------- Rendu ---------- */
  let uid = 0;
  function item(it, i) {
    const id = `sr-opt-${++uid}`;
    const ext = it.external ? ' target="_blank" rel="noopener"' : '';
    const badges = [it.badge, it.badge2].filter(Boolean)
      .map(b => `<span class="sr-badge${b === 'À signer' ? ' sr-badge--warn' : ''}">${esc(b)}</span>`).join('');
    const amount = it.amount ? `<span class="sr-amount sr-amount--${it.amount_sign === 'pos' ? 'pos' : 'neg'}">${esc(it.amount)}</span>` : '';
    const actions = (it.actions || []).map(a =>
      `<a class="sr-action" href="${esc(safeUrl(a.url))}" title="${esc(a.label)}" aria-label="${esc(a.label)}"><i class="${safeIcon(a.icon, 'fa-solid fa-arrow-right')}"></i></a>`).join('');
    return `
      <div class="sr-row" style="--i:${i}">
        <a class="sr-item" id="${id}" role="option" href="${esc(safeUrl(it.url))}"${ext}>
          <span class="sr-ico"><i class="${safeIcon(it.icon, 'fa-regular fa-file')}"></i></span>
          <span class="sr-body">
            <span class="sr-line"><span class="sr-title">${it.title_html || ''}</span>${badges}</span>
            ${it.sub_html ? `<span class="sr-sub">${it.sub_html}</span>` : ''}
            ${it.snippet_html ? `<span class="sr-snippet">${it.snippet_html}</span>` : ''}
          </span>
          <span class="sr-aside">${amount}${it.meta ? `<span class="sr-meta">${esc(it.meta)}</span>` : ''}${it.external ? '<i class="fa-solid fa-arrow-up-right-from-square sr-ext"></i>' : ''}</span>
        </a>
        ${actions ? `<span class="sr-actions">${actions}</span>` : ''}
      </div>`;
  }

  /**
   * groups → HTML. options.moreHref(group) : lien « Tout voir » (null pour masquer).
   */
  function renderGroups(groups, { moreHref } = {}) {
    let n = 0;
    return groups.map(g => {
      const more = moreHref ? moreHref(g) : null;
      const rows = g.items.map(it => item(it, n++)).join('');
      return `
        <section class="sr-group" data-key="${esc(g.key)}" role="group" aria-label="${esc(g.label)}">
          <header class="sr-group__head">
            <i class="${safeIcon(g.icon, 'fa-solid fa-layer-group')}"></i>
            <span>${esc(g.label)}</span>
            <span class="sr-count">${g.total > g.items.length ? `${g.items.length} sur ${g.total}` : g.total}</span>
            ${more && g.total > g.items.length ? `<a class="sr-more" href="${esc(more)}">Tout voir <i class="fa-solid fa-arrow-right"></i></a>` : ''}
          </header>
          ${rows}
        </section>`;
    }).join('');
  }

  function renderSkeleton(rows = 4) {
    return `<div class="sr-skeleton" aria-hidden="true">${
      Array.from({ length: rows }, (_, i) => `<div class="sr-skel" style="--i:${i}"><span class="sr-skel__ico"></span><span class="sr-skel__lines"><span></span><span></span></span></div>`).join('')
    }</div>`;
  }

  function renderEmpty(q) {
    return `
      <div class="sr-empty">
        <div class="sr-empty__art"><i class="fa-solid fa-magnifying-glass"></i></div>
        <p class="sr-empty__title">Aucun résultat pour « ${esc(q)} »</p>
        <p class="sr-empty__hint">Essayez un autre mot, moins de mots, ou un montant (ex. 823,97).</p>
      </div>`;
  }

  function renderError(msg) {
    return `<div class="sr-empty sr-empty--error"><div class="sr-empty__art"><i class="fa-solid fa-plug-circle-exclamation"></i></div>
      <p class="sr-empty__title">Recherche momentanément indisponible</p><p class="sr-empty__hint">${esc(msg)}</p></div>`;
  }

  /* ---------- Navigation clavier dans une liste de résultats ---------- */
  function keyNav(container, input) {
    const items = () => Array.from(container.querySelectorAll('.sr-item'));
    let active = -1;
    function set(i, scroll = true) {
      const list = items();
      list.forEach(el => el.classList.remove('is-active'));
      active = list.length ? (i + list.length) % list.length : -1;
      const el = list[active];
      if (el) {
        el.classList.add('is-active');
        input?.setAttribute('aria-activedescendant', el.id);
        if (scroll) el.scrollIntoView({ block: 'nearest' });
      } else input?.removeAttribute('aria-activedescendant');
    }
    container.addEventListener('mousemove', (e) => {
      const el = e.target.closest('.sr-item');
      if (el) { const i = items().indexOf(el); if (i !== active) set(i, false); }
    });
    return {
      reset() { active = -1; input?.removeAttribute('aria-activedescendant'); },
      handle(e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); set(active + 1); return true; }
        if (e.key === 'ArrowUp')   { e.preventDefault(); set(active - 1); return true; }
        if (e.key === 'Enter' && active >= 0 && items()[active]) {
          e.preventDefault();
          items()[active].click();
          return true;
        }
        return false;
      },
    };
  }

  window.CoproSearch = { query, recent, remember, forget, renderGroups, renderSkeleton, renderEmpty, renderError, keyNav, esc };
})();
