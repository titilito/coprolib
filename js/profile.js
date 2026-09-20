/* global Swal */

// Boot
function boot(){ try{ return JSON.parse(document.getElementById('profile-boot')?.textContent || '{}'); }catch{ return {}; } }

document.addEventListener('DOMContentLoaded', ()=>{
  const b = boot();

  // Toast server
  if (b.toast && window.Swal) {
    const map = { success:'success', error:'error', info:'info', warn:'warning' };
    Swal.fire({ toast:true, position:'top-end', icon:map[b.toast.type]||'info', title:b.toast.msg||'', timer:2000, showConfirmButton:false });
  }

  // Color live
  const color = document.getElementById('colorPicker');
  const live  = document.getElementById('colorLive');
  const avatarWrap = document.querySelector('.avatar-wrap');
  const avatarFallback = document.getElementById('avatarFallback');
  if (color && live){
    const apply = (v)=>{ live.style.background = v; avatarWrap?.style.setProperty('--accent', v); };
    apply(color.value);
    color.addEventListener('input', e=> apply(e.target.value));
  }

  // Avatar change
  const file = document.getElementById('profile_picture');
  const edit = document.getElementById('avatarEdit');
  const drop = document.getElementById('dropZone');
  const removeBtn = document.getElementById('avatarRemove');

  edit?.addEventListener('click', ()=> file?.click());
  drop?.addEventListener('click', ()=> file?.click());
  drop?.addEventListener('keydown', (e)=>{ if (e.key==='Enter' || e.key===' ') file?.click(); });

  // DnD
  ;['dragenter','dragover'].forEach(ev=> drop?.addEventListener(ev, e=>{ e.preventDefault(); drop.classList.add('drag'); }));
  ;['dragleave','drop'].forEach(ev=> drop?.addEventListener(ev, e=>{ e.preventDefault(); drop.classList.remove('drag'); }));
  drop?.addEventListener('drop', (e)=>{ if (!file) return; file.files = e.dataTransfer.files; preview(); });

  file?.addEventListener('change', preview);

  function preview(){
    const f = file.files?.[0];
    if (!f) return;
    if (!/image\/(jpeg|png|webp)/.test(f.type)) {
      Swal.fire('Format non supporté','Choisis une image JPEG/PNG/WebP.','error');
      file.value=''; return;
    }
    if (f.size > 3*1024*1024) {
      Swal.fire('Trop volumineux','Max 3 Mo.','error');
      file.value=''; return;
    }
    const url = URL.createObjectURL(f);
    const img = document.getElementById('avatarImg');
    if (img) img.src = url;
    else {
      const wrap = document.querySelector('.avatar-wrap');
      const newImg = document.createElement('img'); newImg.id='avatarImg'; newImg.src=url;
      wrap.querySelector('#avatarFallback')?.remove();
      wrap.prepend(newImg);
    }
    removeBtn?.removeAttribute('hidden');
  }

  // Supprimer la photo (optionnel – nécessite l’endpoint ci‑dessous)
  removeBtn?.addEventListener('click', ()=>{
    Swal.fire({
      title:'Supprimer la photo ?',
      text:'Votre avatar repassera sur les initiales.',
      icon:'warning', showCancelButton:true, confirmButtonText:'Supprimer', cancelButtonText:'Annuler'
    }).then(r=>{
      if (!r.isConfirmed) return;
      fetch('profile_delete_avatar.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'} })
        .then(res=>res.json()).then(d=>{
          if (!d.success) throw 0;
          // UI back to fallback
          document.getElementById('avatarImg')?.remove();
          const wrap = document.querySelector('.avatar-wrap');
          const fb = document.createElement('div'); fb.id='avatarFallback'; fb.className='avatar-fallback'; fb.textContent = (boot().user?.initials||'U');
          wrap.prepend(fb);
          removeBtn.hidden = true;
          Swal.fire({ toast:true, position:'top-end', icon:'success', title:'Photo supprimée', timer:1500, showConfirmButton:false });
        })
        .catch(()=> Swal.fire('Erreur','Impossible de supprimer la photo.','error'));
    });
  });

  // Form validation
  const form = document.getElementById('profileForm');
  form?.addEventListener('submit', (e)=>{
    form.classList.add('was-validated');
    if (!form.checkValidity()){
      e.preventDefault(); e.stopPropagation();
    }
  });
});

// ---- Housing: apartment & meters ----
(function housingInit(){
  const b = boot();
  const ap = b?.housing?.apartment || null;
  const meters = b?.housing?.meters || [];

  const apBox = document.getElementById('apartmentBox');
  if (apBox){
    if (!ap) apBox.textContent = 'Aucun appartement rattaché.';
    else {
      const items = [];
      items.push(`<div><strong>${escapeHtml(ap.name || `Appartement #${ap.id}`)}</strong></div>`);
      if (ap.tantiemes != null) items.push(`<div class="muted">Tantièmes : ${escapeHtml(String(ap.tantiemes))}</div>`);
      const chips = [];
      if (ap.assurance != null)   chips.push(`<span class="chip ${ap.assurance? 'ok':'ko'}">Assurance ${ap.assurance?'✔':'✖'}</span>`);
      if (ap.electricite != null) chips.push(`<span class="chip ${ap.electricite? 'ok':'ko'}">Électricité ${ap.electricite?'✔':'✖'}</span>`);
      if (ap.eau != null)         chips.push(`<span class="chip ${ap.eau? 'ok':'ko'}">Eau ${ap.eau?'✔':'✖'}</span>`);
      if (chips.length) items.push(`<div class="mt-1">${chips.join(' ')}</div>`);
      apBox.innerHTML = items.join('');
    }
  }

  const list = document.getElementById('metersList');
  if (list){
    if (!meters.length) { list.innerHTML = `<div class="muted">Aucun compteur lié.</div>`; return; }
    list.innerHTML = meters.map(m => `
      <div class="meter-card">
        <i class="fa-solid fa-tachograph-digital"></i>
        <div>
          <div class="meter-ref">Ref. ${escapeHtml(m.reference||'—')}</div>
          <div class="meter-desc">${escapeHtml(m.description||'')}</div>
        </div>
      </div>
    `).join('');
  }
})();


// ---- Password change (toggle + strength + submit) ----
(function pwdInit(){
  const form = document.getElementById('pwdForm');
  const btn  = document.getElementById('pwdBtn');
  const meter= document.getElementById('pwdMeter');
  const newInput = document.getElementById('pwdNew');

  // toggle show/hide
  document.querySelectorAll('.pwd-field .pwd-toggle').forEach(tg=>{
    tg.addEventListener('click', ()=>{
      const input = tg.parentElement.querySelector('input');
      const eye = tg.querySelector('i');
      if (input.type === 'password') { input.type = 'text'; eye.classList.remove('fa-eye'); eye.classList.add('fa-eye-slash'); }
      else { input.type = 'password'; eye.classList.remove('fa-eye-slash'); eye.classList.add('fa-eye'); }
    });
  });

  // strength meter simple
  function score(pw){
    let s = 0;
    if (pw.length >= 10) s++;
    if (/[a-z]/.test(pw)) s++;
    if (/[A-Z]/.test(pw)) s++;
    if (/\d/.test(pw))    s++;
    return Math.min(s,4);
  }
  newInput?.addEventListener('input', e=>{
    const s = score(e.target.value);
    meter?.setAttribute('data-score', String(s));
    meter?.setAttribute('aria-hidden','false');
  });

  // submit AJAX
  form?.addEventListener('submit', (e)=>{
    e.preventDefault();
    const fd = new FormData(form);
    btn.disabled = true;

    fetch('profile_change_password.php', { method:'POST', body: fd })
      .then(r=>r.json())
      .then(d=>{
        const icon = d.ok ? 'success' : 'error';
        Swal.fire({ toast:true, position:'top-end', icon, title: d.msg||'', timer: 2200, showConfirmButton:false });
        if (d.ok) form.reset();
      })
      .catch(()=> Swal.fire({ toast:true, position:'top-end', icon:'error', title:'Erreur réseau', timer: 2000, showConfirmButton:false }))
      .finally(()=>{ btn.disabled = false; meter?.setAttribute('data-score','0'); });
  });
})();

// util from earlier
function escapeHtml(s){ return String(s ?? '').replace(/[&<>"']/g, m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m])); }
