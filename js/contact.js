// Contact — dynamique & joli : erreurs après submit, drag&drop, preview, autosize, autosave
(() => {
  const ready = (fn) => (document.readyState !== 'loading') ? fn() : document.addEventListener('DOMContentLoaded', fn);
  const lsKey = 'contact_draft_v2';

  function autosizeTextarea(el){
    const resize = () => {
      el.style.height = 'auto';
      el.style.height = Math.min(el.scrollHeight, 700) + 'px';
    };
    ['input','change','keydown'].forEach(ev => el.addEventListener(ev, resize));
    resize();
  }

  function updateCounter(el, out){
    const set = () => { out.textContent = String(el.value.length); };
    ['input','change','keydown'].forEach(ev => el.addEventListener(ev, set));
    set();
  }

  function restoreDraft(form){
    try{
      const raw = localStorage.getItem(lsKey);
      if (!raw) return;
      const data = JSON.parse(raw);
      ['name','email','phone','subject','message'].forEach(k=>{
        if (typeof data[k] === 'string' && form[k]) form[k].value = data[k];
      });
    }catch{}
  }
  function saveDraft(form){
    try{
      const data = {
        name: form.name?.value || '',
        email: form.email?.value || '',
        phone: form.phone?.value || '',
        subject: form.subject?.value || '',
        message: form.message?.value || ''
      };
      localStorage.setItem(lsKey, JSON.stringify(data));
    }catch{}
  }

  function humanSize(bytes){
    const units = ['o','Ko','Mo','Go']; let i=0; let v=bytes;
    while (v >= 1024 && i < units.length-1){ v/=1024; i++; }
    return (Math.round(v*10)/10) + ' ' + units[i];
  }

  ready(() => {
    const form = document.getElementById('contactForm');
    if (!form) return;

    // restore draft
    restoreDraft(form);

    const msg = form.querySelector('#f_message');
    const cnt = document.getElementById('msgCount');
    if (msg) autosizeTextarea(msg);
    if (msg && cnt) updateCounter(msg, cnt);

    let triedSubmit = false;
    function isEmail(v){ return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v); }
    function validateNow(){
      const req = [
        form.querySelector('[name="name"]'),
        form.querySelector('[name="email"]'),
        form.querySelector('[name="message"]'),
      ].filter(Boolean);

      let ok = true;
      req.forEach(inp => {
        const wrap = inp.closest('.field');
        let valid = !!inp.value.trim();
        if (inp.name === 'email' && valid) valid = isEmail(inp.value.trim());

        if (triedSubmit) {
          wrap?.classList.toggle('has-error', !valid);
          wrap?.classList.toggle('ok', valid);
        }
        ok = ok && valid;
      });
      return ok;
    }

    // Submit
    form.addEventListener('submit', (e)=>{
      triedSubmit = true;
      form.classList.add('was-attempted');
      const ok = validateNow();
      if (!ok) e.preventDefault();
      saveDraft(form);
    });

    // Live après tentative + autosave
    let t;
    form.addEventListener('input', ()=>{
      if (triedSubmit) validateNow();
      clearTimeout(t); t=setTimeout(()=> saveDraft(form), 300);
    }, true);

    // Si succès, vider le brouillon
    if (document.querySelector('.form-toast.success')) {
      try { localStorage.removeItem(lsKey); } catch {}
    }

    /* ===== Drag & Drop & Previews ===== */
    const dz = document.getElementById('dz');
    const fileInput = document.getElementById('fileInput');
    const pickBtn = document.getElementById('pickFiles');
    const previews = document.getElementById('previews');

    pickBtn?.addEventListener('click', ()=> fileInput?.click());
    fileInput?.addEventListener('change', ()=> renderPreviews());

    function preventDefaults(e){ e.preventDefault(); e.stopPropagation(); }
    ['dragenter','dragover','dragleave','drop'].forEach(ev=>{
      dz?.addEventListener(ev, preventDefaults, false);
    });
    dz?.addEventListener('dragover', ()=> dz.classList.add('dragover'));
    dz?.addEventListener('dragleave', ()=> dz.classList.remove('dragover'));
    dz?.addEventListener('drop', (e)=>{
      dz.classList.remove('dragover');
      if (!fileInput) return;
      const dt = e.dataTransfer;
      if (!dt?.files?.length) return;
      // fusionner avec existants
      const list = new DataTransfer();
      Array.from(fileInput.files || []).forEach(f => list.items.add(f));
      Array.from(dt.files).forEach(f => list.items.add(f));
      fileInput.files = list.files;
      renderPreviews();
    });

    function renderPreviews(){
      if (!previews || !fileInput) return;
      previews.innerHTML = '';
      const files = Array.from(fileInput.files || []);
      if (!files.length) return;

      files.forEach((f, idx)=>{
        const el = document.createElement('div');
        el.className = 'preview';
        const isImg = /^image\//.test(f.type);
        el.innerHTML = `
          <div class="thumb">${isImg ? '' : '<span>PDF</span>'}</div>
          <div class="name" title="${f.name}">${f.name}</div>
          <div class="size muted small">${humanSize(f.size)}</div>
          <button type="button" class="remove" aria-label="Retirer">×</button>
        `;
        // vignette image
        if (isImg) {
          const img = document.createElement('img');
          img.alt = f.name;
          const reader = new FileReader();
          reader.onload = e => { img.src = e.target.result; el.querySelector('.thumb')?.appendChild(img); };
          reader.readAsDataURL(f);
        }
        // retirer
        el.querySelector('.remove')?.addEventListener('click', ()=>{
          const list = new DataTransfer();
          files.forEach((ff, i)=>{ if (i !== idx) list.items.add(ff); });
          fileInput.files = list.files;
          renderPreviews();
        });

        previews.appendChild(el);
      });
    }
  });
})();
