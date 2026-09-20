(()=>{
  const $ = (s,r=document)=>r.querySelector(s);
  const $$ = (s,r=document)=>Array.from(r.querySelectorAll(s));
  const BOOT = (()=>{ try{ return JSON.parse($('#boot-data')?.textContent||'{}'); }catch{ return {}; } })();
  const EP   = BOOT.ENDPOINTS||{}; const CSRF = BOOT.CSRF||''; const ME = (BOOT.USER||{}).id;

  // --- State ---
  const state = { convs:[], convMap:new Map(), current:null, messages:new Map(), cursors:new Map(), loading:false };
  const toast = (title)=> console.log('[msg]', title);

  // --- Fetch helpers ---
  const qs = (o)=> Object.entries(o).filter(([,v])=>v!=null&&v!=='').map(([k,v])=>`${encodeURIComponent(k)}=${encodeURIComponent(v)}`).join('&');
  const getJSON = async (url, params={})=>{ const u = Object.keys(params).length? `${url}?${qs(params)}`:url; const res = await fetch(u,{headers:{'X-Requested-With':'XMLHttpRequest'}}); if(!res.ok) throw new Error('HTTP '+res.status); return res.json(); };
  const postJSON = async (url, body)=>{ const res = await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':CSRF}, body: JSON.stringify(body||{})}); if(!res.ok) throw new Error('HTTP '+res.status); return res.json(); };

  // --- Conversations ---
  async function loadConversations(){
    try{
      const data = await getJSON(EP.conversations, { limit: 50 });
      state.convs = data.items||[]; state.convMap.clear(); state.convs.forEach(c=> state.convMap.set(c.id,c));
      renderConversations();
      if (!state.current && state.convs[0]) openConversation(state.convs[0].id);
    }catch(e){ console.error(e); renderConversations(); }
  }

  function renderConversations(filter=''){
    const list = $('#convList'); if (!list) return; list.innerHTML='';
    const q = filter.trim().toLowerCase();
    const items = q? state.convs.filter(c=> (c.name||'').toLowerCase().includes(q) || (c.preview||'').toLowerCase().includes(q)) : state.convs;
    if (!items.length){ list.innerHTML = '<div class="thread-empty">Aucune conversation</div>'; return; }
    for (const c of items){
      const el = document.createElement('button'); el.type='button'; el.className='conv'; el.dataset.id=c.id; if (c.id===state.current) el.classList.add('active');
      el.innerHTML = `
        <div class="conv-av">${ c.avatar? `<img src="${c.avatar}" alt="">` : initials(c.name) }</div>
        <div class="conv-bd">
          <div class="conv-row">
            <strong class="conv-name">${escapeHTML(c.name||'Sans titre')}</strong>
            <span class="conv-time">${fmtTime(c.updated_at)}</span>
          </div>
          <div class="conv-msg">${escapeHTML(c.preview||'')}</div>
        </div>
        <div>${ c.unread_count? `<span class="conv-unread">${c.unread_count}</span>`:'' }</div>`;
      el.addEventListener('click', ()=> openConversation(c.id));
      list.appendChild(el);
    }
  }

  function initials(name){ const s=(name||'').trim(); if(!s) return '<span class="avatar">?</span>'; const [a,b]=s.split(/\s+/); const ini=(a?.[0]||'')+(b?.[0]||''); return `<span class="avatar">${escapeHTML(ini.toUpperCase())}</span>`; }
  const fmtTime = (iso)=>{ if(!iso) return ''; const d=new Date(iso); const now=new Date(); const same=d.toDateString()===now.toDateString(); const y=new Date(Date.now()-86400000); const yy=d.toDateString()===y.toDateString(); const hh=d.toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}); if(same) return hh; if(yy) return 'Hier '+hh; return d.toLocaleDateString([],{day:'2-digit',month:'2-digit'})+' '+hh; };
  const dayKey = (iso)=> new Date(iso).toDateString();
  const humanDay = (ts)=>{ const d=new Date(ts), now=new Date(); const ds=d.toDateString(), ns=now.toDateString(); const y=new Date(Date.now()-86400000).toDateString(); if(ds===ns) return "Aujourd'hui"; if(ds===y) return 'Hier'; return d.toLocaleDateString([],{weekday:'long',day:'2-digit',month:'long'}); };
  function escapeHTML(s){ return (s||'').replace(/[&<>"']/g, c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;' }[c])); }
  const linkify = (t)=> t.replace(/((https?:\/\/)[^\s]+)/g,'<a href="$1" target="_blank" rel="noopener">$1</a>');

  // --- Open conversation & messages ---
  async function openConversation(id){ state.current=id; renderConversations($('#convSearch').value||'');
    const c = state.convMap.get(id)||{}; $('#thTitle').textContent=c.name||'Conversation'; $('#thSubtitle').textContent=c.preview||''; if(c.avatar) $('#thAvatar').src=c.avatar;
    $('#thread').setAttribute('aria-busy','true'); $('#thread').innerHTML=''; state.messages.set(id, []); state.cursors.set(id,{before:''});
    await loadMessages(id);
    scrollToBottom(); markConversationRead(id);
  }

  async function loadMessages(convId, older=false){
    try{ const cursor=state.cursors.get(convId)||{}; const params={conversation_id:convId, limit:30}; if(older && cursor.before) params.before=cursor.before;
      const data = await getJSON(EP.messages, params);
      const list = state.messages.get(convId)||[]; const items=data.items||[]; if(items.length){ state.cursors.set(convId,{before:items[0].created_at}); } else { state.cursors.set(convId,{before:null}); }
      const merged = older? [...items, ...list] : [...list, ...items]; state.messages.set(convId, merged); renderThread(convId,{prepend:older});
    }catch(e){ console.error(e); $('#thread').innerHTML='<div class="thread-empty">Impossible de charger les messages</div>'; }
    finally{ $('#thread')?.setAttribute('aria-busy','false'); }
  }

  function renderThread(convId,{prepend=false}={}){
    const holder=$('#thread'); const msgs=state.messages.get(convId)||[]; if(!msgs.length){ holder.innerHTML='<div class="thread-empty">Aucun message.</div>'; return; }
    const frag=document.createDocumentFragment(); let lastDay='';
    for(const m of msgs){ const dk=dayKey(m.created_at); if(dk!==lastDay){ const sep=document.createElement('div'); sep.className='day-sep'; sep.textContent=humanDay(dk); frag.appendChild(sep); lastDay=dk; }
      frag.appendChild(renderMsg(m)); }
    if(prepend){ const sc=holder.scrollHeight; holder.prepend(frag); const diff=holder.scrollHeight-sc; holder.scrollTop=diff+holder.scrollTop; } else { holder.innerHTML=''; holder.appendChild(frag); }
  }

  function renderMsg(m){
    const el=document.createElement('div'); el.className='msg'+(m.sender_id===ME?' is-me':''); el.dataset.id=m.id;
    const av=document.createElement('div'); av.className='avatar'; if(m.sender_avatar) av.innerHTML=`<img src="${m.sender_avatar}" alt="">`; else av.textContent=(m.sender_name||'?').trim().charAt(0).toUpperCase();
    const bubble=document.createElement('div'); bubble.className='bubble'; bubble.innerHTML=`<div class="content">${linkify(escapeHTML(m.body||''))}</div><div class="meta"><span>${fmtTime(m.created_at)}</span>${m.sender_id===ME?`<span class="status">${statusIcon(m.status)}</span>`:''}</div>`;
    if(m.sender_id===ME){ el.appendChild(bubble); el.appendChild(av);} else { el.appendChild(av); el.appendChild(bubble);} return el;
  }
  function statusIcon(st){ if(st==='sending')return'<i class="fa-regular fa-clock"></i>'; if(st==='sent')return'<i class="fa-regular fa-check"></i>'; if(st==='read')return'<i class="fa-regular fa-check-double"></i>'; if(st==='error')return'<i class="fa-regular fa-triangle-exclamation" title="Échec"></i>'; return''; }

  // Infinite older
  const thread=$('#thread'); thread?.addEventListener('scroll',()=>{ if(thread.scrollTop<60){ const cur=state.current; const cursor=state.cursors.get(cur)||{}; if(cursor.before) loadMessages(cur,true); } });
  function scrollToBottom(){ const t=$('#thread'); t.scrollTop=t.scrollHeight; }

  // Read all in current
  async function markConversationRead(convId){ if(!convId) return; try{ await postJSON(EP.markRead,{conversation_id:convId}); const c=state.convMap.get(convId); if(c){ c.unread_count=0; renderConversations($('#convSearch').value||''); } }catch(e){} }

  // Composer
  const composer=$('#composerInput'); composer?.addEventListener('input', autoSize);
  function autoSize(){ this.style.height='auto'; this.style.height=Math.min(this.scrollHeight,180)+'px'; }
  $('#composerForm')?.addEventListener('submit', async (e)=>{ e.preventDefault(); const body=composer.value.trim(); if(!body) return; const convId=state.current; if(!convId) return;
    const tmpId='tmp_'+Date.now(); const mine={ id:tmpId, sender_id:ME, sender_name:'Vous', sender_avatar:(BOOT.USER||{}).avatar, body, created_at:new Date().toISOString(), status:'sending' };
    const list=state.messages.get(convId)||[]; list.push(mine); state.messages.set(convId,list); renderThread(convId); scrollToBottom(); composer.value=''; autoSize.call(composer);
    try{ const res=await postJSON(EP.send,{conversation_id:convId, body}); const arr=state.messages.get(convId)||[]; const idx=arr.findIndex(x=>x.id===tmpId); if(idx>-1){ arr[idx]={...mine,id:res.id,created_at:res.created_at||mine.created_at,status:res.read?'read':'sent'}; state.messages.set(convId,arr); renderThread(convId); scrollToBottom(); } }
    catch(e){ const arr=state.messages.get(convId)||[]; const idx=arr.findIndex(x=>x.id===tmpId); if(idx>-1){ arr[idx].status='error'; renderThread(convId); }
    }
  });
  composer?.addEventListener('keydown',(e)=>{ if(e.key==='Enter'&&!e.shiftKey){ e.preventDefault(); $('#composerForm').dispatchEvent(new Event('submit',{cancelable:true})); } });

  // Search convs (⌘K)
  $('#convSearch')?.addEventListener('input', (e)=> renderConversations(e.target.value));
  window.addEventListener('keydown',(e)=>{ if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='k'){ e.preventDefault(); $('#convSearch')?.focus(); }});

  // === New conversation modal ===
  const modal=$('#newConvModal'); const userSearch=$('#userSearch'); const userResults=$('#userResults'); const btnCreate=$('#btnCreateConv'); let selectedUser=null;
  function openModal(){ modal.style.display='block'; userResults.innerHTML=''; btnCreate.disabled=true; selectedUser=null; userSearch.value=''; userSearch.focus(); }
  function closeModal(){ modal.style.display='none'; }
  $('#btnNewConv')?.addEventListener('click', openModal);
  modal?.addEventListener('click', (e)=>{ if(e.target.matches('[data-close]')) closeModal(); });

  let userAbort;
  userSearch?.addEventListener('input', async ()=>{
    const q=userSearch.value.trim(); userResults.innerHTML=''; btnCreate.disabled=true; selectedUser=null; if(q.length<2) return;
    try{
      userAbort?.abort(); userAbort=new AbortController();
      const data=await getJSON(EP.usersSearch,{ q, limit:10, exclude: ME }, { signal:userAbort.signal });
      const items=data.items||[]; if(!items.length){ userResults.innerHTML='<div class="thread-empty">Aucun résultat</div>'; return; }
      for(const u of items){
        const row=document.createElement('div'); row.className='user-item'; row.innerHTML=`
          <div class="user-av">${ u.avatar? `<img src="${u.avatar}" alt="">` : (u.name||'?')[0].toUpperCase() }</div>
          <div>
            <div class="user-name">${escapeHTML(u.name||'')}</div>
            <div class="user-mail">${escapeHTML(u.email||'')}</div>
          </div>
          <div><button type="button" class="user-select">Sélectionner</button></div>`;
        row.querySelector('.user-select').addEventListener('click',()=>{ selectedUser=u; btnCreate.disabled=false; $$('.user-item',userResults).forEach(x=>x.classList.remove('active')); row.classList.add('active'); });
        userResults.appendChild(row);
      }
    }catch(e){ if(e.name!=='AbortError') console.error(e); }
  });

  btnCreate?.addEventListener('click', async ()=>{
    if(!selectedUser) return; btnCreate.disabled=true;
    try{
      const res=await postJSON(EP.convCreate,{ user_id: selectedUser.id });
      if(res?.id){ closeModal(); // Inject/refresh conv list
        const newConv={ id:res.id, name:selectedUser.name, avatar:selectedUser.avatar, preview:'', unread_count:0, updated_at:new Date().toISOString() };
        state.convs.unshift(newConv); state.convMap.set(newConv.id,newConv); renderConversations($('#convSearch').value||''); openConversation(newConv.id);
      }
    }catch(e){ console.error(e); btnCreate.disabled=false; }
  });

  // Init
  loadConversations();
})();