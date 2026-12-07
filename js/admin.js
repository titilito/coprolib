// Petit helper global pour certains scripts qui loggent sur `output(...)`
if (typeof window !== 'undefined' && typeof window.output === 'undefined') {
  window.output = function(){ /* no-op */ };
}

// === FUNDS ===
(function(){
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  function escapeHtml(s){ return String(s ?? '').replace(/[&<>"']/g, c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;', "'":'&#39;' }[c])); }

  function loadFundsPeriods(){
    jQuery.getJSON('api/period_list.php', function(r){
      const tb = document.querySelector('#fundsPeriodsTable tbody');
      if (!tb) return;
      tb.innerHTML = '';
      const items = (r && r.items) ? r.items : [];
      if (!items.length){
        tb.innerHTML = '<tr><td colspan="6" class="text-muted">Aucune période pour le moment.</td></tr>';
        return;
      }
      for (const p of items){
        const badge = p.locked ? '<span class="badge bg-success">Verrouillé</span>'
                               : '<span class="badge bg-warning text-dark">Brouillon</span>';
        const canDel = !p.locked;
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td>${p.id}</td>
          <td>${escapeHtml(p.label)}</td>
          <td>${escapeHtml(p.start_date)} → ${escapeHtml(p.end_date)}</td>
          <td>${escapeHtml(p.due_date)}</td>
          <td>${badge}</td>
          <td class="text-end">
            <div class="btn-group">
              <button class="btn btn-outline-primary btn-sm js-open" data-id="${p.id}">
                <i class="fa-solid fa-folder-open"></i>
              </button>
              <a class="btn btn-outline-secondary btn-sm" href="funds_wizard.php">
                <i class="fa-solid fa-up-right-from-square"></i>
              </a>
              ${canDel ? `
                <button class="btn btn-outline-danger btn-sm js-fund-del" data-id="${p.id}" title="Supprimer ce brouillon">
                  <i class="fa-regular fa-trash-can"></i>
                </button>` : ''}
            </div>
          </td>
        `;
        tb.appendChild(tr);
      }
    }).fail(()=>{
      const tb = document.querySelector('#fundsPeriodsTable tbody');
      if (tb) tb.innerHTML = '<tr><td colspan="6" class="text-danger">Erreur de chargement.</td></tr>';
    });
  }

  const ocEl = document.getElementById('ocFunds');
  const btnNew = document.getElementById('btnFundsNew');
  const frame  = document.getElementById('fundsFrame');
  let oc = null;

  if (ocEl) oc = new bootstrap.Offcanvas(ocEl, { scroll:true, backdrop:true });

  btnNew?.addEventListener('click', ()=>{
    window.open('funds_wizard.php', '_blank', 'noopener');
  });

  document.addEventListener('click', (e)=>{
    const openBtn = e.target.closest('.js-open');
    const delBtn  = e.target.closest('.js-fund-del');

    if (openBtn){
      const id = Number(openBtn.getAttribute('data-id') || '0');
      const url = id ? `funds_wizard.php?period_id=${encodeURIComponent(id)}` : 'funds_wizard.php';
      window.open(url, '_blank', 'noopener');
      return;
    }

    if (delBtn){
      const id = Number(delBtn.getAttribute('data-id') || '0');
      if (!id) return;
      Swal.fire({
        title: 'Supprimer ce brouillon ?',
        text: 'Cette période et les calculs associés seront supprimés.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Supprimer',
        cancelButtonText: 'Annuler'
      }).then(async res=>{
        if (!res.isConfirmed) return;
        try{
          const resp = await fetch('api/period_delete.php', {
            method: 'POST',
            headers: { 'Content-Type':'application/json' },
            body: JSON.stringify({ csrf, id })
          });
          const j = await resp.json();
          if (j && j.success){
            Swal.fire({toast:true,position:'top-end',icon:'success',title:'Brouillon supprimé',showConfirmButton:false,timer:1500});
            loadFundsPeriods();
          } else {
            Swal.fire('Erreur', j?.message || 'Suppression impossible', 'error');
          }
        } catch (err){
          console.error(err);
          Swal.fire('Erreur', 'Erreur réseau', 'error');
        }
      });
    }
  });

  ocEl?.addEventListener('hidden.bs.offcanvas', ()=>{
    if (frame) frame.src = 'about:blank';
    loadFundsPeriods();
  });

  document.addEventListener('DOMContentLoaded', loadFundsPeriods);
})(); // <<< IMPORTANT: on ferme bien l’IIFE Funds


// === GENERAL ===
(function(){
  const qs  = (s,r=document)=>r.querySelector(s);
  const qsa = (s,r=document)=>Array.from(r.querySelectorAll(s));
  const CSRF = (document.querySelector('meta[name="csrf-token"]')||{}).content || (window.ADMIN_BOOT && ADMIN_BOOT.csrf);

  function toast(icon,title,ms=1800){
    return Swal.fire({toast:true, position:'top-end', icon, title, showConfirmButton:false, timer:ms, timerProgressBar:true});
  }

  // Sidebar active
  const links = qsa('.sidebar .nav-link');
  const sections = links.map(a=>qs(a.getAttribute('href'))).filter(Boolean);
  window.addEventListener('scroll', ()=>{
    const y = window.scrollY + 100;
    for (let i=sections.length-1;i>=0;i--){
      const s = sections[i];
      if (s && s.offsetTop <= y){
        links.forEach(l=>l.classList.remove('active'));
        const link = links[i];
        link && link.classList.add('active');
        break;
      }
    }
  });
  // ---------- Vendors init ----------
  jQuery(function(){
    const frURL = 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/fr-FR.json';
    const dtOpts = { language:{ url: frURL } };

    if (document.querySelector('#usersTable')) jQuery('#usersTable').DataTable(dtOpts);
    if (document.querySelector('#emailTable')) jQuery('#emailTable').DataTable(dtOpts);
    if (document.querySelector('#cronTable'))  jQuery('#cronTable').DataTable(dtOpts);

    if (document.querySelector('#agSlot')) {
      flatpickr('#agSlot', { enableTime:true, dateFormat:'Y-m-d H:i', time_24hr:true, locale:'fr' });
    }
  });


  // (… garde ici ton code Users / Email / Tesseract / Solde tel quel, en remplaçant les usages de $ helpers par qs/qsa si besoin …)
})();


// === METERS (water/electric) ===
(function(){
  const qs  = (s,r=document)=>r.querySelector(s);
  const qsa = (s,r=document)=>Array.from(r.querySelectorAll(s));
  const CSRF = (document.querySelector('meta[name="csrf-token"]')||{}).content || (window.ADMIN_BOOT && ADMIN_BOOT.csrf);

  function toast(icon,title,ms=1800){
    return Swal.fire({toast:true, position:'top-end', icon, title, showConfirmButton:false, timer:ms, timerProgressBar:true});
  }
  function escapeHtml(s){ return String(s ?? '').replace(/[&<>"']/g, c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;', "'":'&#39;' }[c])); }
  function fmtDate(d){
    if (!d) return '—';
    const dt = new Date(d);
    if (Number.isNaN(dt.getTime())) return String(d);
    return dt.toLocaleDateString('fr-FR');
  }

  let dtMeters = null;
  let choicesAppts = null;
  let pond = null;
  let metersCache = [];
  let apartmentsCache = [];
  let lastReadingsMap = null;

  async function loadLastReadings(){
    if (lastReadingsMap) return lastReadingsMap;
    try{
      const r = await fetch('api/water_readings_status.php');
      const j = await r.json();
      const map = new Map();
      (j.items || []).forEach(it=>{
        if (!map.has(it.meter_id)) {
          map.set(it.meter_id, { value: it.last_value, date: it.last_date });
        }
      });
      lastReadingsMap = map;
      return lastReadingsMap;
    }catch(e){
      console.error(e);
      lastReadingsMap = new Map();
      return lastReadingsMap;
    }
  }

  async function openReadingModal(m){
    if (!m) return;
    const today = new Date().toISOString().slice(0,10);
    const map = await loadLastReadings();
    const last = map.get(m.id);
    const lastValue = (last && last.value != null) ? String(last.value) : '—';
    const lastDate = last && last.date ? fmtDate(last.date) : '—';

    const html = `
      <div class="text-start">
        <div class="fw-semibold mb-1">${escapeHtml(m.reference || `Compteur ${m.id}`)}</div>
        ${m.description ? `<div class="text-muted small mb-2">${escapeHtml(m.description)}</div>` : ''}
        <div class="text-muted small mb-3">Dernier relevé: ${lastValue} m3 - ${lastDate}</div>
        <label class="form-label" for="meterReadingDate">Date</label>
        <input id="meterReadingDate" type="date" class="swal2-input" value="${today}">
        <label class="form-label" for="meterReadingValue">Index</label>
        <input id="meterReadingValue" type="number" step="0.01" min="0" class="swal2-input" placeholder="m3">
      </div>
    `;

    const res = await Swal.fire({
      title: 'Ajouter un relevé',
      html,
      showCancelButton: true,
      confirmButtonText: 'Enregistrer',
      cancelButtonText: 'Annuler',
      focusConfirm: false,
      preConfirm: ()=>{
        const date = document.getElementById('meterReadingDate')?.value || today;
        const raw = document.getElementById('meterReadingValue')?.value?.trim() || '';
        if (!raw) {
          Swal.showValidationMessage('Saisissez un index.');
          return false;
        }
        const value = Number(raw);
        if (Number.isNaN(value) || value < 0) {
          Swal.showValidationMessage('Valeur invalide.');
          return false;
        }
        return { date, value };
      }
    });

    if (!res.isConfirmed || !res.value) return;
    const payload = {
      csrf: CSRF,
      date: res.value.date,
      readings: [{ water_meter_id: m.id, meter_value: res.value.value }]
    };

    try{
      const r = await fetch('api/water_readings_save.php', {
        method:'POST',
        headers:{ 'Content-Type':'application/json' },
        body: JSON.stringify(payload)
      });
      const j = await r.json();
      if (j && j.success){
        toast('success','Relevé enregistré');
        if (!lastReadingsMap) lastReadingsMap = new Map();
        lastReadingsMap.set(m.id, { value: res.value.value, date: res.value.date });
      } else {
        const msg = j?.message || 'Enregistrement impossible';
        const details = Array.isArray(j?.errors) ? `\n${j.errors.join('\n')}` : '';
        Swal.fire('Erreur', msg + details, 'error');
      }
    }catch(e){
      console.error(e);
      Swal.fire('Erreur', 'Erreur réseau', 'error');
    }
  }

  // Bouton pour déclarer manuellement le relevé d'eau du semestre courant
  const btnDeclare = qs('#btnWaterDeclare');
  btnDeclare?.addEventListener('click', async ()=>{
    const now  = new Date();
    const mois = now.getMonth() + 1;
    const an   = now.getFullYear();
    const sem  = mois <= 6 ? 'S1' : 'S2';

    const ok = await Swal.fire({
      title: 'Déclarer le relevé d’eau ?',
      text: `Marquer le relevé d’eau du semestre ${sem} ${an} comme effectué.\n` +
            `Cela masquera le rappel « Compteurs sans relevé » pour ce semestre.`,
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Oui, déclarer',
      cancelButtonText: 'Annuler'
    }).then(r => r.isConfirmed);
    if (!ok) return;

    try{
      const r = await fetch('api/water_semester_declare.php', {
        method: 'POST',
        headers: { 'Content-Type':'application/json' },
        body: JSON.stringify({ csrf: CSRF, year: an, semester: sem })
      });
      const j = await r.json();
      if (j && j.success){
        toast('success','Relevé d’eau déclaré pour le semestre courant');
      }else{
        toast('error', j?.error || 'Déclaration impossible');
      }
    }catch(e){
      console.error(e);
      toast('error','Erreur réseau');
    }
  });

  async function loadMeters(){
    const tb = qs('#metersTable tbody');
    if (!tb) return;
    tb.innerHTML = '<tr><td colspan="7" class="text-muted">Chargement…</td></tr>';
    const r = await fetch('api/water_meters_list.php');
    const j = await r.json();
    metersCache = j.items || [];
    const lastMap = await loadLastReadings();

    tb.innerHTML = '';
    for (const m of metersCache){
      const appts = (m.apartments||[]).map(a=>`<span class="badge bg-light text-dark me-1 mb-1">${escapeHtml(a.name)}</span>`).join(' ');
      const last = lastMap.get(m.id);
      const lastDate = (last && last.date) ? fmtDate(last.date) : '—';
      tb.insertAdjacentHTML('beforeend', `
        <tr data-id="${m.id}" title="Double clic pour ajouter un relevé">
          <td>${m.id}</td>
          <td>${escapeHtml(m.reference)}</td>
          <td>${escapeHtml(m.description||'')}</td>
          <td>${lastDate}</td>
          <td>${appts || '<span class="text-muted">—</span>'}</td>
          <td>${m.photo_url ? `<a href="#" class="text-decoration-none js-photo-view" data-photo-url="${escapeHtml(m.photo_url)}" data-photo-title="${escapeHtml(m.reference)}">
                <i class="fa-regular fa-image me-1"></i>Voir
              </a>` : '<span class="text-muted">—</span>'}</td>
          <td class="text-end">
            <div class="btn-group">
              <button class="btn btn-outline-primary btn-sm js-meter-edit"><i class="fa-regular fa-pen-to-square"></i></button>
              <button class="btn btn-outline-danger btn-sm js-meter-del"><i class="fa-regular fa-trash-can"></i></button>
            </div>
          </td>
        </tr>
      `);
    }

    if (!dtMeters){
      const frURL = 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/fr-FR.json';
      dtMeters = jQuery('#metersTable')?.DataTable({ language:{ url: frURL } });
    } else {
      dtMeters.clear();
      qsa('#metersTable tbody tr').forEach(tr=>dtMeters.row.add(tr));
      dtMeters.draw();
    }

    renderMetersCards();
  }

  function renderMetersCards(){
    const wrap = qs('#metersCards');
    if (!wrap) return;
    wrap.innerHTML = '';
    metersCache.forEach(m=>{
      const appts = (m.apartments||[]).map(a=>`<span class="badge bg-white border me-1 mb-1">${escapeHtml(a.name)}</span>`).join(' ');
      wrap.insertAdjacentHTML('beforeend', `
        <div class="meter-card" data-id="${m.id}" title="Double clic pour ajouter un relevé">
          <div class="meter-photo ${m.photo_url ? 'has-photo js-photo-view' : ''}" ${m.photo_url ? `data-photo-url="${escapeHtml(m.photo_url)}" data-photo-title="${escapeHtml(m.reference)}"` : ''}>
            ${m.photo_url ? `<img src="${escapeHtml(m.photo_url)}" alt="">`
                           : `<div class="no-photo"><i class="fa-regular fa-image"></i></div>`}
          </div>
          <div class="meter-body">
            <div class="meter-ref">${escapeHtml(m.reference)}</div>
            <div class="meter-desc text-muted small">${escapeHtml(m.description||'')}</div>
            <div class="meter-appts mt-2">${appts || '<span class="text-muted small">Aucun appartement lié</span>'}</div>
          </div>
          <div class="meter-actions">
            <button class="btn btn-sm btn-outline-primary js-meter-edit"><i class="fa-regular fa-pen-to-square"></i></button>
            <button class="btn btn-sm btn-outline-danger js-meter-del"><i class="fa-regular fa-trash-can"></i></button>
          </div>
        </div>
      `);
    });
  }
  

  const btnCards = qs('#btnMetersViewCards');
  btnCards?.addEventListener('click', ()=>{
    const cards = qs('#metersCards');
    const table = qs('#metersTableWrap');
    const isCards = !cards.classList.contains('d-none');
    if (isCards){
      cards.classList.add('d-none');
      table.classList.remove('d-none');
      btnCards.innerHTML = '<i class="fa-regular fa-images me-2"></i>Vue cartes';
    } else {
      table.classList.add('d-none');
      cards.classList.remove('d-none');
      btnCards.innerHTML = '<i class="fa-solid fa-table me-2"></i>Vue tableau';
    }
  });

  async function loadApartments(){
    const r = await fetch('api/apartments_list.php');
    const j = await r.json();
    apartmentsCache = j.items || [];
    const sel = qs('#meterApartments');
    if (!sel) return;
    sel.innerHTML = '';
    for (const a of apartmentsCache){
      sel.insertAdjacentHTML('beforeend', `<option value="${a.id}">${escapeHtml(a.name)}</option>`);
    }
    choicesAppts?.destroy();
    choicesAppts = new Choices(sel, {
      removeItemButton: true,
      searchResultLimit: 50,
      shouldSort: false,
      placeholderValue: 'Sélectionnez des appartements'
    });
  }

  function initPond(){
    FilePond.registerPlugin(FilePondPluginFileValidateType, FilePondPluginFileValidateSize);
      pond = FilePond.create(document.querySelector('#meterPhoto'), {
        name: 'file',                 // <-- clé du champ côté PHP
        allowPaste: true,
        acceptedFileTypes: ['image/jpeg','image/png'],
        maxFileSize: '5MB',
        server: {
          process: {
            url: 'api/water_meters_upload.php',
            method: 'POST',
            withCredentials: true,    // <-- envoie les cookies de session
            headers: { 'X-CSRF': CSRF },
            onload: (res)=> {
              try {
                const j = JSON.parse(res);
                if (j && j.url) document.querySelector('#meterPhotoUrl').value = j.url;
                return res;
              } catch {
                console.error('Réponse upload non-JSON:', res);
                Swal.fire('Upload', 'Réponse invalide du serveur (voir console).', 'error');
                return res;
              }
            },
            onerror: (res)=> {
              console.error('Erreur upload:', res);
              Swal.fire('Upload', 'Échec de l’upload (voir console).', 'error');
            }
          },
          revert: null
        }
      });

  }
  

  const meterModalEl = qs('#meterModal');
  const meterModal = meterModalEl ? new bootstrap.Modal(meterModalEl) : null;

  document.querySelector('#btnPhotoRemove')?.addEventListener('click', async ()=>{
    const id = Number(document.querySelector('#meterId')?.value || '0');

    // Cas 1 : nouveau compteur (pas encore en BDD)
    if (!id){
      document.querySelector('#meterPhotoUrl').value = '';
      pond && pond.removeFiles();
      refreshPhotoPreview();
      Swal.fire({icon:'success', title:'Photo retirée du formulaire', timer:1200, showConfirmButton:false});
      return;
    }

    // Cas 2 : compteur existant -> on appelle l’API
    const ok = await Swal.fire({
      title:'Supprimer la photo ?',
      text:'Le fichier sera supprimé et détaché de ce compteur.',
      icon:'warning',
      showCancelButton:true,
      confirmButtonText:'Supprimer'
    }).then(r=>r.isConfirmed);
    if (!ok) return;

    try{
      const r = await fetch('api/water_meters_photo_delete.php', {
        method:'POST',
        headers:{ 'Content-Type':'application/json' },
        body: JSON.stringify({
          csrf: (document.querySelector('meta[name="csrf-token"]')||{}).content,
          id
        })
      });
      const j = await r.json();
      if (j && j.success){
        document.querySelector('#meterPhotoUrl').value = '';
        pond && pond.removeFiles();
        refreshPhotoPreview();
        Swal.fire({icon:'success', title:'Photo supprimée', timer:1200, showConfirmButton:false});
        loadMeters(); // rafraîchit tableau/cartes
      } else {
        Swal.fire('Erreur', j?.message || 'Suppression impossible', 'error');
      }
    } catch (e){
      console.error(e);
      Swal.fire('Erreur', 'Erreur réseau', 'error');
    }
  });


  qs('#btnMeterNew')?.addEventListener('click', async ()=>{
    qs('#meterForm')?.reset();
    qs('#meterId').value = '';
    qs('#meterPhotoUrl').value = '';
    qs('#meterModal .modal-title').textContent = 'Nouveau compteur';
    pond && pond.removeFiles();
    await loadApartments();
    refreshPhotoPreview();
    meterModal?.show();
  });

  function refreshPhotoPreview(){
    const url = document.querySelector('#meterPhotoUrl')?.value?.trim();
    const a = document.querySelector('#meterPhotoPreview');
    if (!a) return;
    if (url){
      a.classList.remove('d-none');
      a.dataset.photoUrl = url;
      a.dataset.photoTitle = qs('#meterRef')?.value || '';
    } else {
      a.classList.add('d-none');
      delete a.dataset.photoUrl;
    }
  }

  let photoLightboxModal = null;
  function openPhotoLightbox(url, title){
    if (!url) return;
    const modalEl = qs('#photoLightbox');
    if (!modalEl) return;
    const img = qs('#photoLightboxImg');
    const spinner = qs('#photoLightboxSpinner');
    const titleEl = qs('#photoLightboxTitle');
    const dl = qs('#photoLightboxDownload');

    img.classList.remove('is-loaded');
    spinner?.classList.remove('d-none');
    if (titleEl) titleEl.innerHTML = `<i class="fa-regular fa-image me-2"></i>${escapeHtml(title || '')}`;
    if (dl) dl.href = url;

    img.onload = ()=>{ img.classList.add('is-loaded'); spinner?.classList.add('d-none'); };
    img.onerror = ()=>{ spinner?.classList.add('d-none'); };
    img.src = url;

    if (!photoLightboxModal) photoLightboxModal = new bootstrap.Modal(modalEl);
    photoLightboxModal.show();
  }

  document.addEventListener('click', (e)=>{
    const trigger = e.target.closest('.js-photo-view');
    if (!trigger) return;
    e.preventDefault();
    openPhotoLightbox(trigger.dataset.photoUrl, trigger.dataset.photoTitle);
  });


  document.addEventListener('click', async (e)=>{
    const editBtn = e.target.closest('.js-meter-edit');
    const delBtn  = e.target.closest('.js-meter-del');

    if (editBtn){
      const root = editBtn.closest('tr') || editBtn.closest('.meter-card');
      const id = Number(root?.getAttribute('data-id'));
      const m = metersCache.find(x=>x.id===id);
      if (!m) return;
      qs('#meterId').value   = m.id;
      qs('#meterRef').value  = m.reference || '';
      qs('#meterDesc').value = m.description || '';
      qs('#meterPhotoUrl').value = m.photo_url || '';
      qs('#meterModal .modal-title').textContent = 'Éditer le compteur';

      pond && pond.removeFiles();
      await loadApartments();
      const ids = (m.apartments||[]).map(a=>String(a.id));
      choicesAppts?.removeActiveItems();
      ids.forEach(v=>choicesAppts?.setChoiceByValue(v));
      meterModal?.show();
    }

    if (delBtn){
      const root = delBtn.closest('tr') || delBtn.closest('.meter-card');
      const id = Number(root?.getAttribute('data-id'));
      Swal.fire({title:'Supprimer ce compteur ?', icon:'warning', showCancelButton:true, confirmButtonText:'Supprimer'})
        .then(async res=>{
          if (!res.isConfirmed) return;
          const r = await fetch('api/water_meters_delete.php', {
            method:'POST', headers:{'Content-Type':'application/json'},
            body: JSON.stringify({ csrf: CSRF, id })
          });
          const j = await r.json();
          if (j && j.success){ toast('success','Compteur supprimé'); loadMeters(); }
          else { toast('error', j.message || 'Suppression impossible'); }
        });
    }
  });

  document.addEventListener('dblclick', async (e)=>{
    if (e.target.closest('.js-meter-edit, .js-meter-del, .btn, a')) return;
    const row = e.target.closest('#metersTable tbody tr');
    const card = e.target.closest('.meter-card');
    const root = row || card;
    if (!root) return;
    const id = Number(root.getAttribute('data-id'));
    const m = metersCache.find(x=>x.id === id);
    if (!m) return;
    openReadingModal(m);
  });

  qs('#meterForm')?.addEventListener('submit', async (e)=>{
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const apptVals = (choicesAppts?.getValue(true) || []);
    fd.delete('apartments[]');
    (Array.isArray(apptVals)?apptVals:[apptVals]).forEach(v=>fd.append('apartments[]', v));
    const r = await fetch('api/water_meters_save.php', { method:'POST', body: fd });
    const j = await r.json();
    if (j && j.success){
      toast('success','Compteur enregistré');
      meterModal?.hide();
      loadMeters();
    } else {
      toast('error', j.message || 'Erreur lors de l’enregistrement');
    }
  });

  document.addEventListener('DOMContentLoaded', ()=>{
    initPond();
    loadApartments().catch(()=>{});
    loadMeters().catch(()=>{});
  });
})();


// === USERS <-> APARTMENTS ===
(function(){
  const qs  = (s,r=document)=>r.querySelector(s);
  const qsa = (s,r=document)=>Array.from(r.querySelectorAll(s));
  const CSRF = (document.querySelector('meta[name="csrf-token"]')||{}).content || (window.ADMIN_BOOT && ADMIN_BOOT.csrf);

  function toast(icon,title,ms=1800){
    return Swal.fire({toast:true, position:'top-end', icon, title, showConfirmButton:false, timer:ms, timerProgressBar:true});
  }

  const choicesByRow = new WeakMap();
  const saveTimers = new WeakMap();

  function setStatus(row, state){
    const el = row.querySelector('.user-apt-status');
    if (!el) return;
    if (state === 'saving'){ el.textContent = 'Enregistrement…'; el.className = 'user-apt-status text-muted small'; }
    else if (state === 'saved'){ el.textContent = 'Enregistré'; el.className = 'user-apt-status text-success small'; setTimeout(()=>{ if (el.textContent === 'Enregistré'){ el.textContent = '—'; el.className = 'user-apt-status text-muted small'; } }, 2000); }
    else if (state === 'error'){ el.textContent = 'Échec'; el.className = 'user-apt-status text-danger small'; }
    else { el.textContent = '—'; el.className = 'user-apt-status text-muted small'; }
  }

  async function saveRow(row){
    const userId = row.getAttribute('data-user-id');
    const sel = row.querySelector('.user-apt-select');
    const instance = choicesByRow.get(sel);
    const ids = instance ? instance.getValue(true) : Array.from(sel?.selectedOptions || []).map(o => o.value);

    const fd = new FormData();
    fd.append('csrf', CSRF);
    fd.append('user_id', userId);
    (Array.isArray(ids) ? ids : [ids]).forEach(id => fd.append('apartment_ids[]', id));

    setStatus(row, 'saving');
    try {
      const r = await fetch('api/user_apartments_save.php', { method:'POST', body: fd });
      const j = await r.json();
      if (j && j.success) setStatus(row, 'saved');
      else { setStatus(row, 'error'); toast('error', j.message || 'Erreur lors de l’enregistrement'); }
    } catch {
      setStatus(row, 'error');
      toast('error', 'Erreur réseau');
    }
  }

  function scheduleSave(row){
    clearTimeout(saveTimers.get(row));
    saveTimers.set(row, setTimeout(() => saveRow(row), 400));
  }

  function initUserApartmentSelects(){
    qsa('#userApartmentsTable .user-apt-select').forEach(sel => {
      if (choicesByRow.has(sel)) return;
      const instance = new Choices(sel, {
        removeItemButton: true,
        searchResultLimit: 50,
        shouldSort: false,
        placeholderValue: 'Sélectionnez des appartements'
      });
      choicesByRow.set(sel, instance);
      sel.addEventListener('change', () => {
        const row = sel.closest('tr[data-user-id]');
        if (row) scheduleSave(row);
      });
    });
  }

  document.addEventListener('DOMContentLoaded', initUserApartmentSelects);
})();
