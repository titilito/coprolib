// document.js — version robuste (copyToClipboard + guards)
(() => {
  const $  = (s, r=document) => r.querySelector(s);
  const $$ = (s, r=document) => Array.from(r.querySelectorAll(s));

  // --- BOOT state depuis <script id="doc-boot">
  const BOOT = (() => {
    try { return JSON.parse($('#doc-boot')?.textContent || '{}'); }
    catch { return {}; }
  })();
  const DOC = BOOT.DOC || {};
  const IS_ADMIN = !!BOOT.IS_ADMIN;

  // --- Helpers SweetAlert (sans dépendance forte)
  function toast(icon, title, ms=1800){
    if (window.Swal) return Swal.fire({toast:true, position:'top-right', icon, title, showConfirmButton:false, timer:ms, timerProgressBar:true});
    console.log(`[${icon}] ${title}`);
  }
  function alertSwal(icon, title, text){
    if (window.Swal) return Swal.fire({icon, title, text});
    alert(`${title}\n\n${text||''}`);
  }

  // --- Copier dans le presse-papiers (HTTPS + fallback)
  async function copyToClipboard(text, okMsg='Lien copié'){
    try{
      if (navigator.clipboard && window.isSecureContext){
        await navigator.clipboard.writeText(text);
      } else {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly','');
        ta.style.position='fixed';
        ta.style.top='-9999px';
        document.body.appendChild(ta);
        ta.focus(); ta.select(); ta.setSelectionRange(0, ta.value.length);
        const ok = document.execCommand('copy');
        document.body.removeChild(ta);
        if (!ok) throw new Error('execCommand failed');
      }
      toast('success', okMsg);
    }catch(err){
      alertSwal('error','Copie impossible',`Copiez manuellement :\n${text}`);
    }
  }

  // --- URLs utiles
  function getDocumentPageUrl(){
    return new URL(`/document.php?id=${encodeURIComponent(DOC.id)}`, window.location.origin).href;
  }
  function getDirectFileUrl(){
    return new URL(DOC.path || '', window.location.origin).href;
  }

  // ----- Header actions -----
  function initHead(){
    // Ouvrir le fichier dans un onglet
    $('#wow-btn-open')?.addEventListener('click', () => {
      if (!DOC.path) return alertSwal('error','Erreur','Fichier introuvable.');
      const w = window.open(DOC.path, '_blank', 'noopener,noreferrer');
      if (!w) alertSwal('info','Onglet bloqué','Autorisez les popups pour ce site, ou Ctrl/Cmd + clic.');
    });

    // Télécharger (si tu gardes les boutons de DL)
    const doDl = () => {
      if (!DOC.path) return alertSwal('error','Erreur','Fichier introuvable.');
      const a = document.createElement('a');
      a.href = DOC.path;
      a.download = DOC.name || '';
      document.body.appendChild(a);
      a.click();
      a.remove();
      toast('success','Téléchargement démarré');
    };
    $('#wow-btn-download')?.addEventListener('click', doDl);
    $('#wow-btn-download-2')?.addEventListener('click', doDl);

    // Supprimer
    $('#wow-btn-delete')?.addEventListener('click', () => {
      if (!IS_ADMIN) return;
      (window.Swal ? Swal.fire({
        title:'Supprimer ce document ?',
        icon:'warning', showCancelButton:true, confirmButtonText:'Oui'
      }) : Promise.resolve({isConfirmed: confirm('Supprimer ?')})).then(res => {
        if (!res.isConfirmed) return;
        fetch('delete_document.php', {
          method:'POST',
          headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body:new URLSearchParams({ document_id:String(DOC.id) })
        })
        .then(r=>r.json())
        .then(j=>{
          if (j?.success){ toast('success','Supprimé'); setTimeout(()=>location.href='documents.php', 600); }
          else alertSwal('error','Erreur','Impossible de supprimer.');
        })
        .catch(()=> alertSwal('error','Erreur','Suppression échouée.'));
      });
    });

    // Générer / partager un lien sécurisé
    async function shareFlow(){
      try{
        const r = await fetch('generate_secure_link.php', {
          method:'POST',
          headers:{'Content-Type':'application/json'},
          body: JSON.stringify({ document_id: DOC.id })
        });
        const j = await r.json();
        if (!j?.success) return alertSwal('error','Erreur', j.error || 'Impossible de générer le lien.');
        const secureUrl = j.link;

        // Choix action
        let action = 'copy';
        if (window.Swal){
          const ans = await Swal.fire({
            title:'Lien sécurisé',
            input:'select',
            inputOptions:{
              copy:'Copier le lien',
              copyFile:'Copier le lien direct du fichier',
              mail:'Envoyer par e-mail'
            },
            inputValue:'copy',
            inputPlaceholder:'Choisissez…',
            showCancelButton:true
          });
          if (!ans.isConfirmed) return;
          action = ans.value;
        }

        if (action === 'copy')       return copyToClipboard(secureUrl);
        if (action === 'copyFile')   return copyToClipboard(getDirectFileUrl());

        if (action === 'mail'){
          if (!window.Swal){
            // fallback sans UI
            const mailto = `mailto:?subject=${encodeURIComponent('Lien sécurisé du document')}&body=${encodeURIComponent(secureUrl)}`;
            window.location.href = mailto;
            return;
          }
          const ans2 = await Swal.fire({
            title:'Envoyer par e-mail',
            input:'email',
            inputPlaceholder:'destinataire@example.com',
            showCancelButton:true,
            inputValidator:(v)=> !v ? 'Email requis' : undefined
          });
          if (!ans2.isConfirmed || !ans2.value) return;
          const fd = new FormData();
          fd.append('receivers[]', ans2.value);
          fd.append('object','Lien sécurisé de téléchargement');
          fd.append('body', `Bonjour,\n\nVoici le lien sécurisé :\n${secureUrl}\n\nCe lien est à usage unique.`);
          const mail = await fetch('add_email.php',{ method:'POST', body: fd });
          if (mail.ok) toast('success','E-mail enregistré');
          else alertSwal('error','Erreur',"Impossible d'enregistrer l’e-mail.");
        }
      }catch(e){
        alertSwal('error','Erreur', String(e));
      }
    }
    $('#wow-btn-share')?.addEventListener('click', shareFlow);

    // Relancer OCR — animation plein écran (js/ocr_fx.js)
    const IMG_EXT = ['jpg','jpeg','png','gif','bmp','webp','tif','tiff'];
    let ocrBusy = false;
    const runOCR = async () => {
      if (!IS_ADMIN || ocrBusy) return;
      ocrBusy = true;
      const isImg = IMG_EXT.includes(String(DOC.ext || '').toLowerCase());
      const fx = window.OcrFx?.open({ image: isImg ? DOC.path : null, name: DOC.name, expectedSeconds: isImg ? 8 : 5 });
      const minShow = new Promise(r => setTimeout(r, 2400)); // laisse le temps de voir le scan
      try{
        const r = await fetch('relancer_ocr.php', {
          method:'POST',
          headers:{'Content-Type':'application/json'},
          body: JSON.stringify({ document_id: DOC.id })
        });
        const j = await r.json().catch(() => null);
        await minShow;
        if (!j?.success) throw new Error(j?.error || `Le serveur a répondu ${r.status}`);
        updateOcrPanel(j.text || '');
        DOC.hasOCR = true;
        if (!fx){ toast('success', `OCR terminé (${j.chars} caractères)`); return; }
        const choice = await fx.success(j);
        if (choice === 'view') showOcrTab();
      }catch(err){
        await minShow;
        const msg = err instanceof Error ? err.message : String(err);
        fx ? fx.error(msg) : alertSwal('error', 'Erreur', msg);
      }finally{
        ocrBusy = false;
      }
    };

    function updateOcrPanel(text){
      const panel = document.querySelector('.wow-panel[data-panel="ocr"]');
      if (!panel) return;
      let ta = panel.querySelector('#wow-ocr-text');
      if (!ta){
        panel.innerHTML = `
          <div class="doc-ocr__bar">
            <span class="doc-ocr__hint">Texte reconnu automatiquement (OCR)</span>
            <button type="button" id="wow-ocr-copy" class="doc-btn doc-btn--sm"><i class="fa-regular fa-copy"></i><span>Copier</span></button>
          </div>
          <textarea id="wow-ocr-text" readonly aria-label="Texte OCR"></textarea>`;
        ta = panel.querySelector('#wow-ocr-text');
        panel.querySelector('#wow-ocr-copy')?.addEventListener('click', () => { if (ta.value) copyToClipboard(ta.value, 'Texte copié'); });
      }
      ta.value = text;
    }

    function showOcrTab(){
      document.querySelector('.wow-tab[data-tab="ocr"]')?.click();
      const ta = document.getElementById('wow-ocr-text');
      const side = document.getElementById('wow-side');
      side?.scrollIntoView({ behavior:'smooth', block:'start' });
      if (ta){
        ta.scrollTop = 0;
        ta.classList.remove('is-fresh'); void ta.offsetWidth; ta.classList.add('is-fresh');
      }
    }
    $('#wow-btn-ocr')?.addEventListener('click', runOCR);

    // Signature (ouvre la modale Bootstrap)
    $('#wow-btn-sign')?.addEventListener('click', (e)=>{
      e.preventDefault();
      const el = document.getElementById('signatureModal');
      if (!el) return;
      const bs = bootstrap.Modal.getOrCreateInstance(el);
      bs.show();
    });
  }


function initSignatureFlow(){
  const form = document.getElementById('signatureForm');
  if (!form) return;
  const modalEl = document.getElementById('signatureModal');
  const submitBtn = form.querySelector('[type="submit"]');

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(form);
    const targets = fd.getAll('signataires[]');
    if (!targets.length) {
      alertSwal('info', 'Signature', 'Sélectionnez au moins un appartement.');
      return;
    }
    submitBtn?.setAttribute('disabled', 'disabled');
    submitBtn?.classList.add('disabled');
    try {
      const r = await fetch('process_signature.php', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
      const payload = await r.json().catch(() => null);
      if (!r.ok || !payload) throw new Error('Réponse invalide du serveur.');
      if (!payload.success) throw new Error(payload.error || "Impossible de préparer la signature.");

      if (window.Swal) {
        await Swal.fire({ icon: 'success', title: 'Signatures préparées', text: 'Le document est prêt à être signé.' });
      } else {
        toast('success', 'Signatures préparées');
      }

      const instance = modalEl ? window.bootstrap?.Modal?.getInstance(modalEl) || window.bootstrap?.Modal?.getOrCreateInstance(modalEl) : null;
      instance?.hide();

      const targetId = payload.signed_document_id || fd.get('document_id');
      if (targetId) window.location.href = `sign_document.php?document_id=${encodeURIComponent(targetId)}`;
    } catch (err) {
      const msg = err instanceof Error ? err.message : String(err);
      alertSwal('error', 'Erreur', msg || "Impossible de préparer la signature.");
    } finally {
      submitBtn?.removeAttribute('disabled');
      submitBtn?.classList.remove('disabled');
    }
  });
}

  // ----- Tabs -----
  function initTabs(){
    const tabs = $$('.wow-tab');
    const panels = $$('.wow-panel');
    tabs.forEach(t => {
      t.addEventListener('click', () => {
        const k = t.dataset.tab;
        activate(k);
      });
    });
    function activate(k){
      tabs.forEach(x => { const on = x.dataset.tab === k; x.classList.toggle('is-active', on); x.setAttribute('aria-selected', on ? 'true' : 'false'); });
      panels.forEach(p => p.classList.toggle('is-active', p.dataset.panel === k));
    }
    const fromHash = location.hash.replace('#','');
    if (fromHash && tabs.some(t => t.dataset.tab === fromHash)){
      activate(fromHash);
      history.replaceState(null, '', location.pathname + location.search);
    }

    $('#wow-ocr-copy')?.addEventListener('click', () => {
      const txt = $('#wow-ocr-text')?.value || '';
      if (txt) copyToClipboard(txt, 'Texte copié');
    });
  }

  // ----- Menu « Plus » (dropdown desktop / bottom sheet mobile) -----
  function initMoreMenu(){
    const wrap   = $('#doc-more');
    const toggle = $('#doc-more-toggle');
    if (!wrap || !toggle) return;
    const items = () => $$('.doc-menuitem', wrap);

    const open = () => {
      wrap.classList.add('is-open');
      toggle.setAttribute('aria-expanded', 'true');
      setTimeout(() => items()[0]?.focus({ preventScroll:true }), 50);
    };
    const close = (refocus=false) => {
      if (!wrap.classList.contains('is-open')) return;
      wrap.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
      if (refocus) toggle.focus();
    };

    toggle.addEventListener('click', (e) => {
      e.stopPropagation();
      wrap.classList.contains('is-open') ? close() : open();
    });
    $$('[data-more-close]', wrap).forEach(el => el.addEventListener('click', () => close()));
    // Une action choisie ferme le menu (le handler propre au bouton s'exécute aussi)
    items().forEach(it => it.addEventListener('click', () => close()));
    document.addEventListener('click', (e) => { if (!wrap.contains(e.target)) close(); });
    document.addEventListener('keydown', (e) => {
      if (!wrap.classList.contains('is-open')) return;
      if (e.key === 'Escape'){ e.preventDefault(); close(true); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp'){
        e.preventDefault();
        const list = items();
        const i = list.indexOf(document.activeElement);
        const n = e.key === 'ArrowDown' ? (i + 1) % list.length : (i - 1 + list.length) % list.length;
        list[n]?.focus();
      }
    });
  }

  // ----- Type de facture (auto-save) -----
  function initFactureType(){
    const sel = $('#wow-facture-type');
    const status = $('#wow-facture-type-status');
    if (!sel) return;

    sel.addEventListener('change', async () => {
      status && (status.textContent = 'Enregistrement…');
      try {
        const fd = new FormData();
        fd.append('document_id', DOC.id);
        fd.append('type_facture', sel.value);
        const r = await fetch('update_facture_type.php', { method:'POST', body: fd });
        const j = await r.json().catch(() => ({success:false}));
        if (j && j.success) {
          status && (status.textContent = 'Enregistré');
          toast('success','Type de facture enregistré');
        } else {
          status && (status.textContent = 'Échec');
          alertSwal('error','Erreur', j?.message || "Impossible d'enregistrer.");
        }
      } catch {
        status && (status.textContent = 'Échec');
        alertSwal('error','Erreur réseau', "Impossible d'enregistrer.");
      } finally {
        setTimeout(() => { if (status) status.textContent = ''; }, 2000);
      }
    });
  }

  // ----- Metadata inline edit -----
  function initMeta(){
    const form = $('#wow-meta-form');
    if (!form) return;

    const btnSave   = $('#wow-meta-save');
    const btnCancel = $('#wow-meta-cancel');
    let edited = new Set();

    $$('.wow-iconbtn[data-edit]').forEach(btn => {
      btn.addEventListener('click', () => {
        const key = btn.dataset.edit;
        const field = $(`.wow-field[data-key="${CSS.escape(key)}"]`);
        const input = field?.querySelector('.wow-input');
        if (!input) return;
        input.disabled = !input.disabled;
        if (!input.disabled){ input.focus(); edited.add(key); }
        else { edited.delete(key); }
        btnSave && (btnSave.disabled = edited.size===0);
        btnCancel && (btnCancel.disabled = edited.size===0);
      });
    });

    btnCancel?.addEventListener('click', () => {
      $$('#wow-meta-list .wow-input').forEach(inp => {
        const m = inp.name.match(/^meta\[(.+)\]$/);
        const key = m && m[1];
        if (key && DOC.metas && Object.prototype.hasOwnProperty.call(DOC.metas, key)){
          inp.value = DOC.metas[key] ?? '';
          inp.disabled = true;
        }
      });
      edited.clear();
      if (btnSave)   btnSave.disabled   = true;
      if (btnCancel) btnCancel.disabled = true;
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      try{
        const fd = new FormData(form);
      fd.delete('redirect');
        const r  = await fetch('update_metadata.php', { method:'POST', body: fd });
        if (!r.ok) throw new Error('HTTP '+r.status);
        await r.text();

        // maj cache
        const metas = {};
        [...new URLSearchParams(new FormData(form).toString()).entries()].forEach(([k,v])=>{
          const m = k.match(/^meta\[(.+)\]$/); if (m) metas[m[1]] = v;
        });
        DOC.metas = metas;
        edited.clear();
        if (btnSave)   btnSave.disabled   = true;
        if (btnCancel) btnCancel.disabled = true;
        $$('#wow-meta-list .wow-input').forEach(i => i.disabled = true);
        toast('success','Métadonnées enregistrées');
      }catch{
        alertSwal('error','Erreur',"Une erreur s'est produite lors de l'enregistrement.");
      }
    });
  }

  // Le PDF est affiché dans un pdf.js "maison" (même origine), donc on peut
  // forcer sa mise à l'échelle réelle plutôt que d'espérer que #zoom=page-width
  // dans l'URL suffise : sur un PDF volumineux (scan haute résolution), pdf.js
  // peut restaurer un ancien zoom/position (historique par fichier) après coup
  // et écraser le réglage de l'URL — d'où l'effet « coin haut-gauche, pas de
  // zoom appliqué » signalé sur mobile.
  function wirePdfFit(frame){
    const applyFit = () => {
      try { frame.contentWindow.PDFViewerApplication.pdfViewer.currentScaleValue = 'page-width'; }
      catch { /* pdf.js pas encore prêt ou cross-origin : le hash #zoom= prend le relais */ }
    };
    frame.addEventListener('load', () => {
      try {
        const app = frame.contentWindow?.PDFViewerApplication;
        if (!app) return;
        app.initializedPromise.then(() => {
          app.eventBus.on('pagesinit', applyFit);
          // Un historique de lecture (position/zoom sauvegardés pour ce
          // fichier) peut se restaurer juste après `pagesinit` : on réaffirme
          // page-width une fois l'affichage stabilisé.
          setTimeout(applyFit, 400);
        });
      } catch { /* cross-origin : rien à faire de plus */ }
    });
  }

  // ----- Viewer (zoom/fit/rotate pour IMG + commandes PDF via postMessage) -----
  function initViewer(){
    const img   = $('#wow-image');
    const frame = $('#wow-frame');
    if (frame && DOC.ext === 'pdf') wirePdfFit(frame);

    let scale=1, originX=0, originY=0, isPanning=false, startX=0, startY=0, angle=0;

    function applyImg(){
      if (!img) return;
      img.style.transformOrigin = `${originX}px ${originY}px`;
      img.style.transform = `translate(${originX}px, ${originY}px) scale(${scale}) rotate(${angle}deg)`;
      img.style.transition = 'transform .04s linear';
    }

    const coarse = window.matchMedia('(pointer: coarse)').matches;
    if (img && coarse){
      img.addEventListener('click', () => { if (DOC.path) window.open(DOC.path, '_blank', 'noopener'); });
    }
    if (img && !coarse){
      img.addEventListener('wheel', (e)=>{
        e.preventDefault();
        const factor = e.deltaY > 0 ? 0.9 : 1.1;
        scale = Math.max(0.2, Math.min(6, scale * factor));
        applyImg();
      }, {passive:false});
      img.addEventListener('mousedown', (e)=>{ isPanning=true; startX=e.clientX-originX; startY=e.clientY-originY; img.style.cursor='grabbing'; });
      window.addEventListener('mouseup', ()=>{ isPanning=false; img.style.cursor='default'; });
      window.addEventListener('mousemove', (e)=>{ if (!isPanning) return; originX=e.clientX-startX; originY=e.clientY-startY; applyImg(); });
    }

    function cmd(action){
      if (action==='zoom-in'){
        if (img){ scale=Math.min(6,scale*1.15); applyImg(); }
        else if (frame){ frame.contentWindow?.postMessage({type:'zoomIn'}, '*'); }
      }
      if (action==='zoom-out'){
        if (img){ scale=Math.max(0.2,scale/1.15); applyImg(); }
        else if (frame){ frame.contentWindow?.postMessage({type:'zoomOut'}, '*'); }
      }
      if (action==='fit-width' && frame){ frame.contentWindow?.postMessage({type:'pageFit','scale':'page-width'}, '*'); }
      if (action==='fit-page'  && frame){ frame.contentWindow?.postMessage({type:'pageFit','scale':'page-fit'}, '*'); }
      if (action==='rotate'){
        if (img){ angle=(angle+90)%360; applyImg(); }
        else if (frame){ frame.contentWindow?.postMessage({type:'rotateCw'}, '*'); }
      }
    }

    $$('.wow-tool').forEach(b => b.addEventListener('click', () => cmd(b.dataset.action)));
    window.addEventListener('keydown', (e)=>{
      const tgt = e.target;
      if (tgt && (tgt.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(tgt.tagName))) return;
      if (e.altKey || ((e.ctrlKey||e.metaKey) && !['=','-'].includes(e.key))) return;
      if (['W','w'].includes(e.key)) cmd('fit-width');
      if (['P','p'].includes(e.key)) cmd('fit-page');
      if (['R','r'].includes(e.key)) cmd('rotate');
      if ((e.key==='+') || (e.key==='=' && (e.ctrlKey||e.metaKey))) cmd('zoom-in');
      if (e.key==='-' && (e.ctrlKey||e.metaKey)) cmd('zoom-out');
    });

    // Split drag
    const split = $('#wow-split');
    const grid  = $('#wow-grid');
    let dragging=false, startX2=0, col1=0;

    split?.addEventListener('mousedown', (e)=>{
      dragging=true;
      startX2=e.clientX;
      const cs = getComputedStyle(grid);
      col1 = parseInt(cs.gridTemplateColumns.split(' ')[0]);
      document.body.style.userSelect='none';
    });
    window.addEventListener('mousemove', (e)=>{
      if(!dragging) return;
      const dx   = e.clientX - startX2;
      const newW = Math.max(320, col1 + dx);
      grid.style.gridTemplateColumns = `${newW}px 8px minmax(340px, 1fr)`;
    });
    window.addEventListener('mouseup', ()=>{
      dragging=false;
      document.body.style.userSelect='';
    });
  }

  // ----- Boot -----
  const ready = (fn)=> document.readyState !== 'loading' ? fn() : document.addEventListener('DOMContentLoaded', fn);
  // Une init qui plante ne doit pas empêcher les suivantes de s'exécuter.
  const safeInit = (fn) => { try { fn(); } catch (err) { console.error(`[document.js] ${fn.name || 'init'} a échoué:`, err); } };
  ready(() => {
    safeInit(initHead);
    safeInit(initSignatureFlow);
    safeInit(initTabs);
    safeInit(initMeta);
    safeInit(initFactureType);
    safeInit(initViewer);
    safeInit(initMoreMenu);
  });
})();
