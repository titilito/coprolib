// js/bank.js
(() => {
  const $ = (s,r=document)=>r.querySelector(s);
  const $$= (s,r=document)=>Array.from(r.querySelectorAll(s));
  const fmt = n => (Number(n)||0).toLocaleString('fr-FR',{ minimumFractionDigits:2, maximumFractionDigits:2 });
  const toast = (icon,title,ms=1400)=> window.Swal?.fire({toast:true,position:'top-end',icon,title,showConfirmButton:false,timer:ms,timerProgressBar:true});

  const bhAmount = $('#bhAmount');
  const bhDelta  = $('#bhDelta');
  const bhStatus = $('#bhStatus');
  const bhThreshold = $('#bhThreshold');
  const bhRing  = $('#bhRing');
  const bhRingTx= $('#bhRingText');

  const fltFrom = $('#fltFrom');
  const fltTo   = $('#fltTo');
  const fltType = $('#fltType');
  const fltMin  = $('#fltMin');
  const fltMax  = $('#fltMax');
  const fltQ    = $('#fltQ');

  const btnApply= $('#btnApply');
  const btnReset= $('#btnReset');
  const btnRefresh = $('#btnRefresh');
  const btnDeclare = $('#bnkDeclare');
  const btnExport  = $('#bnkExport');

  let dt = null;

  // --- Init widgets
  document.addEventListener('DOMContentLoaded', ()=>{
    if (window.flatpickr){
      window.flatpickr(fltFrom, { dateFormat:'Y-m-d', altInput:true, altFormat:'j M Y', locale:'fr' });
      window.flatpickr(fltTo,   { dateFormat:'Y-m-d', altInput:true, altFormat:'j M Y', locale:'fr' });
    }
    // Lien direct depuis la recherche globale : bank.php?q=…
    const q0 = new URLSearchParams(location.search).get('q');
    if (q0 && fltQ) fltQ.value = q0;
    initTable();
    loadSummary();
  });

  // --- Summary
  async function loadSummary(){
    try{
      const r = await fetch('api/bank_summary.php');
      const j = await r.json();
      if (!j?.success) throw 0;

      bhAmount.textContent = fmt(j.account.calc_balance);
      bhThreshold.textContent = fmt(j.account.threshold) + ' €';

      const delta = j.account.manual_balance != null
        ? (j.account.calc_balance - j.account.manual_balance) : null;
      bhDelta.textContent = (delta===null) ? '—' : ((delta>=0?'+':'')+fmt(delta)+' €');

      if (j.alert?.low){ bhStatus.textContent='Sous seuil'; bhStatus.classList.add('text-bg-warning'); }
      else { bhStatus.textContent='OK'; bhStatus.classList.remove('text-bg-warning'); }

      const th = Math.max(1, Number(j.account.threshold)||1);
      const ratio = Math.max(0, Math.min(1, (j.account.calc_balance / th)));
      const pct = Math.round(ratio*100);
      bhRing.setAttribute('stroke-dasharray', `${pct},100`);
      bhRingTx.textContent = pct + '%';

    }catch{
      bhStatus.textContent = 'Erreur';
      bhStatus.classList.add('text-bg-danger');
    }
  }

  // --- DataTable (client-side render ; server JSON)
  function initTable(){
    dt = window.jQuery?.fn?.DataTable && window.jQuery('#bankTable').DataTable({
      paging: false,                    // on enlève la pagination
      scrollY: 'calc(100vh - 300px)',   // hauteur visible (peut être 50vh, 60rem, etc.)
      scrollCollapse: true,
      lengthChange: false,
      searching: false,
      info: false,
      ordering: true,
      order: [[0,'desc']],
      language:{ url:'https://cdn.datatables.net/plug-ins/1.13.8/i18n/fr-FR.json' },
      columns: [
        { data:'op_date',
          render:(v, type)=> {
            if (!v) return type === 'sort' ? '' : '—';
            if (type === 'sort' || type === 'type') return v; // YYYY-MM-DD pour tri fiable
            return new Date(v + 'T00:00:00').toLocaleDateString('fr-FR');
          }
        },
        { data:null, render:(row)=> {
            const lbl = (row.label||'—').replace(/</g,'&lt;');
            const src = row.source ? `<span class="badge ms-1 bg-light text-dark">${row.source}</span>` : '';
            return `<div class="text-truncate" title="${lbl}">${lbl}${src}</div>`;
          }
        },
        { data:'type', render:(v)=> {
            const map = { income:['Entrée','success'], expense:['Sortie','danger'], adjustment:['Ajustement','secondary'], invoice:['Facture','warning'] };
            const m = map[v] || [v||'—','light'];
            return `<span class="badge text-bg-${m[1]}">${m[0]}</span>`;
          }
        },
        { data:'amount', className:'text-end', render:(v)=> {
            const n = Number(v)||0;
            const cls = n>=0 ? 'text-success' : 'text-danger';
            const sign= n>=0 ? '+' : '';
            return `<span class="${cls}">${sign}${fmt(n)} €</span>`;
          }
        },
        { data:'balance', className:'text-end', render:(v)=> `${fmt(v)} €` },
        { data:'doc_id', render:(v)=> v ? `<a class="btn btn-xs btn-outline-secondary" href="document.php?id=${v}" title="Pièce jointe"><i class="fa-solid fa-paperclip"></i></a>` : '—' }
      ],
      data: [], // rempli après fetch
      createdRow: (row, data)=>{
        row.setAttribute('data-id', data.id);
      }
    });

    // Premier chargement
    applyFilters();

    // Events
    btnApply?.addEventListener('click', applyFilters);
    btnReset?.addEventListener('click', ()=>{
      fltFrom.value=''; fltFrom._flatpickr?.clear();
      fltTo.value='';   fltTo._flatpickr?.clear();
      fltType.value=''; fltMin.value=''; fltMax.value=''; fltQ.value='';
      applyFilters();
    });
    btnRefresh?.addEventListener('click', ()=>{ applyFilters(); loadSummary(); });

    // Déclarer solde
    btnDeclare?.addEventListener('click', async ()=>{
      const { value: val } = await Swal.fire({
        title:'Déclarer le solde réel',
        input:'number', inputAttributes:{ step:'0.01' },
        inputLabel:'Montant constaté sur le compte (€)',
        showCancelButton:true, confirmButtonText:'Enregistrer'
      });
      if (val === undefined) return;
      const amount = parseFloat(val);
      if (Number.isNaN(amount)) return;
      const r = await fetch('api/bank_update_manual.php',{
        method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ amount })
      });
      const j = await r.json().catch(()=>({success:false}));
      if (j?.success){ toast('success','Solde déclaré'); loadSummary(); applyFilters(); }
      else Swal.fire({icon:'error',title:'Échec',text:j?.message||'Impossible d’enregistrer'});
    });

    // Export CSV
    btnExport?.addEventListener('click', ()=>{
      const params = new URLSearchParams(getFilters());
      window.location.href = 'api/bank_export_csv.php?'+params.toString();
    });
  }

  function getFilters(){
    return {
      from: fltFrom.value.trim() || '',
      to:   fltTo.value.trim()   || '',
      type: fltType.value || '',
      q:    fltQ.value.trim() || '',
      min:  fltMin.value.trim() || '',
      max:  fltMax.value.trim() || ''
    };
  }

  async function applyFilters(){
  // 1) on appelle la liste brute qui marche déjà
  const url = 'api/bank_tx_list.php';

  // petit squelette
  const tbody = document.querySelector('#bankTable tbody');
  if (tbody) tbody.innerHTML = `<tr><td colspan="6" class="text-muted">Chargement…</td></tr>`;

  try{
    const r = await fetch(url);
    const j = await r.json();
    if (!j?.success) throw new Error('API failed');

    // 2) on NORMALISE les items (ajout type + solde cumulé + champs attendus)
    //    -> tri ASC pour calcul du solde, DataTables remettra en DESC
    const sorted = [...(j.items||[])].sort((a,b)=>{
      if (a.op_date === b.op_date) return Number(a.id) - Number(b.id);
      return a.op_date < b.op_date ? -1 : 1;
    });

    let running = 0;
    const norm = sorted.map((r)=>{
      const amount = Number(r.amount) || 0;
      let meta = {};
      if (r.meta) {
        try { meta = JSON.parse(r.meta); } catch {}
      }
      const metaType = typeof meta?.type === 'string' ? meta.type : '';
      const srcType = r.source === 'invoice' ? 'invoice' : (r.source === 'adjust' ? 'adjustment' : '');
      running += amount;
      const type = ('type' in r && r.type) ? r.type
        : (metaType || srcType || (amount >= 0 ? 'income' : 'expense'));
      return {
        id: String(r.id ?? ''),
        op_date: String(r.op_date ?? ''),
        label: String(r.label ?? ''),
        type,
        amount,
        balance: running,
        doc_id: r.doc_id ?? null,
        doc_name: r.doc_name ?? '',
        doc_file: r.doc_file ?? '',
        source: r.source ?? '',
        notes: typeof meta?.notes === 'string' ? meta.notes : ''
      };
    });

    // 3) on applique les filtres côté client (puisque list.php ne filtre pas)
    const f = getFilters();
    const min = f.min ? Number(f.min) : null;
    const max = f.max ? Number(f.max) : null;
    const from = f.from || null;
    const to   = f.to   || null;
    const q    = (f.q||'').toLowerCase();
    const want = f.type || null;

    const filtered = norm.filter(it=>{
      if (from && it.op_date < from) return false;
      if (to   && it.op_date > to)   return false;
      if (want && it.type !== want)  return false;
      if (min !== null && it.amount <  min) return false;
      if (max !== null && it.amount >  max) return false;
      if (q && !it.label.toLowerCase().includes(q)) return false;
      return true;
    });

    // 4) on envoie à DataTables
    dt.clear();
    dt.rows.add(filtered);
    dt.draw();

    if (!filtered.length && tbody){
      tbody.innerHTML = `<tr><td colspan="6" class="text-muted">Aucune opération pour ces critères.</td></tr>`;
    }
  }catch(e){
    if (tbody) tbody.innerHTML = `<tr><td colspan="6" class="text-danger">Erreur de chargement.</td></tr>`;
    console.error('bank applyFilters error:', e);
  }
}

})();

async function reloadTransactions(){
  const r = await fetch('api/bank_tx_search.php', {
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body: JSON.stringify({ limit: 8 })
  });
  const j = await r.json();
  if (!j?.success) return;
  // …réinjecte j.items dans ta table/liste…
}

document.getElementById('btnRefresh')?.addEventListener('click', reloadTransactions);


// --- Ajout manuel d'une opération
document.addEventListener('DOMContentLoaded', ()=>{
  const btnAdd = document.getElementById('btnAddTx');
  const modalEl = document.getElementById('txAddModal');
  const form = document.getElementById('txAddForm');
  const txId = document.getElementById('txId');
  const txDate = document.getElementById('txDate');
  const txLabel = document.getElementById('txLabel');
  const txType = document.getElementById('txType');
  const txAmount = document.getElementById('txAmount');
  const docId = document.getElementById('txDocId');
  const docLink = document.getElementById('txDocLink');
  const txNotes = document.getElementById('txNotes');
  const titleEl = modalEl?.querySelector('.modal-title');
  const submitBtn = form?.querySelector('button[type="submit"]');
  const saveText = submitBtn?.querySelector('.save-text');
  const saveSpin = submitBtn?.querySelector('.save-spin');

  // flatpickr sur la date
  if (window.flatpickr){
    window.flatpickr('#txDate', { dateFormat:'Y-m-d', altInput:true, altFormat:'j M Y', defaultDate: new Date(), locale:'fr' });
  }

  // aperçu inline du fichier lié (image/PDF) dans la modale
  const docPreview = document.getElementById('txDocPreview');
  const docPreviewName = document.getElementById('txDocPreviewName');
  const docPreviewImg = document.getElementById('txDocPreviewImg');
  const docPreviewFrame = document.getElementById('txDocPreviewFrame');
  const docPreviewEmpty = document.getElementById('txDocPreviewEmpty');

  function extOf(name){
    const m = /\.([a-z0-9]+)$/i.exec(String(name || ''));
    return m ? m[1].toLowerCase() : '';
  }

  function renderDocPreview(fileUrl, name){
    if (!docPreview) return;
    docPreviewImg?.classList.add('d-none'); if (docPreviewImg) docPreviewImg.src = '';
    docPreviewFrame?.classList.add('d-none'); if (docPreviewFrame) docPreviewFrame.src = '';
    docPreviewEmpty?.classList.add('d-none');

    if (!fileUrl){
      docPreview.classList.add('d-none');
      return;
    }
    docPreview.classList.remove('d-none');
    if (docPreviewName) docPreviewName.textContent = name || '';

    const ext = extOf(name || fileUrl);
    if (['jpg','jpeg','png','gif','bmp','webp'].includes(ext)){
      if (docPreviewImg){ docPreviewImg.src = fileUrl; docPreviewImg.classList.remove('d-none'); }
    } else if (ext === 'pdf'){
      if (docPreviewFrame){ docPreviewFrame.src = fileUrl; docPreviewFrame.classList.remove('d-none'); }
    } else {
      docPreviewEmpty?.classList.remove('d-none');
    }
  }

  // ouvre/ferme le lien + l'aperçu du doc
  function updateDocPreview(row){
    const v = Number(docId.value);
    if (v > 0){
      docLink.href = `document.php?id=${v}`;
      docLink.style.display = '';
    } else {
      docLink.style.display = 'none';
    }
    const fileUrl = row?.doc_file ? (row.doc_file.startsWith('/') ? row.doc_file : '/'+row.doc_file) : '';
    renderDocPreview(fileUrl, row?.doc_name || '');
  }
  docId?.addEventListener('input', () => updateDocPreview());

  function setMode(mode, row){
    if (!form) return;
    if (mode === 'edit' && row){
      if (txId) txId.value = row.id || '';
      if (titleEl) titleEl.innerHTML = '<i class="fa-regular fa-pen-to-square me-2"></i>Modifier l\'opération';
      if (saveText) saveText.innerHTML = '<i class="fa-regular fa-floppy-disk me-1"></i> Enregistrer';
      if (txDate) {
        txDate.value = row.op_date || '';
        txDate._flatpickr?.setDate(row.op_date || '', true);
      }
      if (txLabel) txLabel.value = row.label || '';
      if (txType) txType.value = row.type || 'expense';
      const amountVal = row.type === 'adjustment' ? row.amount : Math.abs(Number(row.amount) || 0);
      if (txAmount) txAmount.value = amountVal;
      if (docId) docId.value = row.doc_id ?? '';
      if (txNotes) txNotes.value = row.notes ?? '';
      updateDocPreview(row);
      return;
    }

    if (txId) txId.value = '';
    if (titleEl) titleEl.innerHTML = '<i class="fa-regular fa-plus me-2"></i>Nouvelle opération';
    if (saveText) saveText.innerHTML = '<i class="fa-regular fa-floppy-disk me-1"></i> Enregistrer';
  }

  btnAdd?.addEventListener('click', ()=>{
    // reset simple
    form.reset();
    setMode('add');
    updateDocPreview(null);
    new bootstrap.Modal(modalEl).show();
  });

  // Click sur une ligne => édition
  const tableEl = document.getElementById('bankTable');
  tableEl?.addEventListener('click', (e)=>{
    if (e.target.closest('a')) return; // laisse les liens fonctionner
    const tr = e.target.closest('tr');
    if (!tr) return;
    const row = window.jQuery?.fn?.DataTable ? window.jQuery('#bankTable').DataTable().row(tr).data() : null;
    if (!row) return;
    setMode('edit', row);
    new bootstrap.Modal(modalEl).show();
  });

  form?.addEventListener('submit', async (e)=>{
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    btn.querySelector('.save-text')?.classList.add('d-none');
    btn.querySelector('.save-spin')?.classList.remove('d-none');

    // payload
    const fd = new FormData(form);
    const payload = Object.fromEntries(fd.entries());

    // ✅ montant: accepte "123,45"
    payload.amount = parseFloat(String(payload.amount).replace(',', '.'));

    if (Number.isNaN(payload.amount)) {
      Swal.fire({icon:'error',title:'Montant invalide',text:'Saisis un nombre, ex: 123,45'});
      btn.querySelector('.save-text')?.classList.remove('d-none');
      btn.querySelector('.save-spin')?.classList.add('d-none');
      return;
    }

    if (payload.doc_id === '') delete payload.doc_id;
    else payload.doc_id = parseInt(payload.doc_id, 10);

    if (payload.notes === '') delete payload.notes;


    const isEdit = !!payload.id;
    if (!isEdit) delete payload.id;

    try{
      const r = await fetch(isEdit ? 'api/bank_tx_update.php' : 'api/bank_tx_add.php', {
        method:'POST',
        headers:{ 'Content-Type':'application/json' },
        body: JSON.stringify(payload)
      });
      const j = await r.json().catch(()=>({success:false}));
      if (j?.success){
        // ferme + refresh
        bootstrap.Modal.getInstance(modalEl)?.hide();
        Swal.fire({toast:true,position:'top-end',icon:'success',title: isEdit ? 'Opération modifiée' : 'Opération ajoutée',showConfirmButton:false,timer:1400});
        // recharge la table + bandeau
        const refreshBtn = document.getElementById('btnRefresh');
        refreshBtn?.click(); // réutilise ton listener existant (applyFilters + loadSummary)
      } else {
        Swal.fire({icon:'error',title:'Échec',text:j?.message || (isEdit ? 'Impossible de modifier l’opération' : 'Impossible d’ajouter l’opération')});
      }
    } catch {
      Swal.fire({icon:'error',title:'Erreur réseau'});
    } finally {
      btn.querySelector('.save-text')?.classList.remove('d-none');
      btn.querySelector('.save-spin')?.classList.add('d-none');
    }
  });
});
