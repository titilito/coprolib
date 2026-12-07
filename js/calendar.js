// calendar.js — iOS-like dynamic calendar
let calendar;
let currentCategory = 'all';
let currentQuery = '';
const qs = (s, r=document)=>r.querySelector(s);
const qsa = (s, r=document)=>Array.from(r.querySelectorAll(s));
const pad = n => String(n).padStart(2,'0');

const COLORS = {
  copro: css('--cat-copro') || '#0ea5e9',
  reunion: css('--cat-reunion') || '#8b5cf6',
  travaux: css('--cat-travaux') || '#f59e0b',
  poubelles: css('--cat-poubelles') || '#22c55e'
};

function css(varName){
  return getComputedStyle(document.documentElement).getPropertyValue(varName).trim();
}
function fmtLocal(dt){
  const d = (dt instanceof Date) ? dt : new Date(dt);
  return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
function tcaseFR(date){
  const s = date.toLocaleDateString('fr-FR', { month:'long', year:'numeric' });
  return s.charAt(0).toUpperCase()+s.slice(1);
}
function esc(s=''){ return s.replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m])); }

document.addEventListener('DOMContentLoaded', () => {
  // FullCalendar
  const el = qs('#calendar');
  calendar = new FullCalendar.Calendar(el, {
    locale: 'fr',
    firstDay: 1,
    initialView: 'dayGridMonth',
    height: 'auto',
    stickyHeaderDates: true,
    nowIndicator: true,
    fixedWeekCount: false,
    dayMaxEventRows: 3,
    selectable: true,
    selectMirror: true,
    editable: true,
    eventResizableFromStart: true,
    eventTimeFormat: { hour: '2-digit', minute: '2-digit', meridiem:false },
    headerToolbar: false,

    events(fetchInfo, success, failure){
      const params = new URLSearchParams({ start: fetchInfo.startStr, end: fetchInfo.endStr });
      if (currentCategory && currentCategory !== 'all') params.append('category', currentCategory);
      if (currentQuery) params.append('q', currentQuery);

      fetch(`get_events.php?${params}`, { credentials:'same-origin' })
        .then(r => r.ok ? r.json() : Promise.reject(r.status))
        .then(data => success(data))
        .catch(err => failure(err));
    },

    datesSet(){
      qs('#cal-subtitle').textContent = tcaseFR(calendar.view.currentStart);
      moveSegmentThumb(calendar.view.type);
      renderMiniMonth();
    },

    dayCellDidMount(info){
      // clickable day number -> open drawer
      const num = info.el.querySelector('.fc-daygrid-day-number');
      if (!num) return;
      num.classList.add('is-clickable');
      num.addEventListener('click', () => openDrawer(info.date));
    },

    eventContent(arg){
      const cat = arg.event.extendedProps?.category;
      const color = COLORS[cat] || arg.backgroundColor || arg.borderColor || '#6aa9';
      const time = arg.timeText ? `<span class="pill__time">${arg.timeText}</span>` : '';
      const dot  = `<span class="pill__dot" style="background:${color}"></span>`;
      const title= `<span class="pill__title">${esc(arg.event.title||'')}</span>`;
      const pill = `<span class="pill">${dot}${time}${title}</span>`;

      if (arg.view.type.startsWith('list') && cat){
        const badge = `<span class="badge" style="--badge:${color}">${cat}</span>`;
        return { html: `${pill} ${badge}` };
      }
      return { html: pill };
    },

    select(info){
      openSheet({ start: info.start, end: info.end });
      calendar.unselect();
    },

    eventClick(info){
      openDrawer(info.event.start || new Date());
      info.el.addEventListener('contextmenu', (e)=>{
        e.preventDefault(); exportICS(info.event);
      }, { once: true });
    },

    eventDrop(){ calendar.refetchEvents(); },
    eventResize(){ calendar.refetchEvents(); },
  });

  // Lien direct depuis la recherche globale : calendar.php?date=AAAA-MM-JJ
  const d0 = new URLSearchParams(location.search).get('date');
  if (d0 && /^\d{4}-\d{2}-\d{2}$/.test(d0)) calendar.gotoDate(d0);
  calendar.render();
  wireUI();
  qs('#cal-subtitle').textContent = tcaseFR(calendar.view.currentStart);
  renderMiniMonth();
});

/* ---------- UI Wiring ---------- */
function wireUI(){
  // Segments
  qsa('.segmented__btn').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      const view = btn.dataset.view;
      calendar.changeView(view);
      qsa('.segmented__btn').forEach(b=>{
        const active = b === btn;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-selected', active? 'true':'false');
      });
      moveSegmentThumb(view);
    });
  });

  // Today
  qs('#cal-today')?.addEventListener('click', ()=>{
    calendar.today();
    qs('#cal-subtitle').textContent = tcaseFR(calendar.view.currentStart);
    renderMiniMonth();
  });

  // Search
  let t;
  qs('#cal-search')?.addEventListener('input', (e)=>{
    clearTimeout(t);
    t = setTimeout(()=>{
      currentQuery = e.target.value.trim();
      calendar.refetchEvents();
    }, 200);
  });

  // Category chips
  qsa('.chip[data-cat]').forEach(ch=>{
    ch.addEventListener('click', ()=>{
      qsa('.chip[data-cat]').forEach(c=>c.classList.remove('is-selected'));
      ch.classList.add('is-selected');
      currentCategory = ch.dataset.cat || 'all';
      calendar.refetchEvents();
    });
  });

  // Drawer
  qs('#drawer-close')?.addEventListener('click', closeDrawer);

  // FAB
  qs('#fab-add')?.addEventListener('click', ()=>{
    const now = new Date(), in1h = new Date(now.getTime()+3600e3);
    openSheet({ start: now, end: in1h });
  });

  // Sheet
  qs('#sheet-cancel')?.addEventListener('click', ()=> closeSheet());
  qs('#sheet-form')?.addEventListener('submit', onSheetSubmit);

  // Shortcuts
  document.addEventListener('keydown', (e)=>{
    // n => new event
    if (e.key.toLowerCase() === 'n' && !qs('#sheet')?.open) {
      e.preventDefault();
      const now = new Date(), in1h = new Date(now.getTime()+3600e3);
      openSheet({ start: now, end: in1h });
    }
    // t => today
    if (e.key.toLowerCase() === 't') { calendar.today(); }
  });
}

/* ---------- Drawer (day detail) ---------- */
function openDrawer(date){
  const d = (date instanceof Date) ? date : new Date(date);
  const start = new Date(d); start.setHours(0,0,0,0);
  const end = new Date(d);   end.setHours(23,59,59,999);

  qs('#drawer-date').textContent = d.toLocaleDateString('fr-FR', { weekday:'long', day:'2-digit', month:'long' });
  qs('#drawer-year').textContent = d.toLocaleDateString('fr-FR', { year:'numeric' });

  const events = calendar.getEvents()
    .filter(e => (e.start||new Date(0)) >= start && (e.start||new Date(0)) <= end)
    .sort((a,b)=>(a.start||0)-(b.start||0));

  const list = qs('#drawer-list');
  list.innerHTML = events.length ? '' : `<div class="drawer__item empty">Aucun évènement.</div>`;

  events.forEach(e=>{
    const cat = e.extendedProps?.category;
    const color = COLORS[cat] || '#999';
    const time = e.allDay ? 'Toute la journée' :
      `${pad((e.start||d).getHours())}h${pad((e.start||d).getMinutes())}`;
    const item = document.createElement('div');
    item.className = 'drawer__item';
    item.innerHTML = `
      <div class="drawer__line">
        <span class="dot" style="background:${color}"></span>
        <div class="drawer__title">${esc(e.title||'Évènement')}</div>
      </div>
      <div class="drawer__meta">${time}${e.extendedProps?.location ? ' — '+esc(e.extendedProps.location) : ''}</div>
      <div class="drawer__desc">${esc(e.extendedProps?.description||'')}</div>
      <div class="drawer__actions">
        <button class="btn ghost" data-act="ics">Exporter .ics</button>
        <button class="btn ghost" data-act="open">Voir semaine</button>
      </div>
    `;
    item.querySelector('[data-act="ics"]').addEventListener('click', ()=>exportICS(e));
    item.querySelector('[data-act="open"]').addEventListener('click', ()=>{
      calendar.gotoDate(e.start || d);
      calendar.changeView('timeGridWeek');
      moveSegmentThumb('timeGridWeek');
      qsa('.segmented__btn').forEach(b=>b.classList.toggle('is-active', b.dataset.view==='timeGridWeek'));
    });
    list.appendChild(item);
  });

  const drawer = qs('#day-drawer');
  drawer.hidden = false;
  drawer.classList.add('is-open');
}
function closeDrawer(){
  const drawer = qs('#day-drawer');
  drawer.classList.remove('is-open');
  setTimeout(()=> drawer.hidden = true, 150);
}

/* ---------- Bottom Sheet ---------- */
function openSheet({ start=null, end=null }={}){
  qs('#f-title').value = '';
  qs('#f-start').value = fmtLocal(start || new Date());
  qs('#f-end').value   = fmtLocal(end   || new Date());
  qs('#f-cat').value   = '';
  qs('#f-desc').value  = '';
  qs('#f-files').value = '';
  qs('#sheet-title').textContent = 'Nouvel évènement';

  const dialog = qs('#sheet');
  dialog.showModal();
  dialog.classList.add('is-open');
}
function closeSheet(){
  const dialog = qs('#sheet');
  dialog.classList.remove('is-open');
  setTimeout(()=> dialog.close(), 120);
}
async function onSheetSubmit(e){
  e.preventDefault();
  const fd = new FormData();
  fd.append('eventName', qs('#f-title').value.trim());
  fd.append('startDate', qs('#f-start').value);
  fd.append('endDate',   qs('#f-end').value);
  const desc = qs('#f-desc').value;
  const cat  = qs('#f-cat').value;
  fd.append('eventDescription', cat ? `${desc}\n[cat:${cat}]` : desc);

  const files = qs('#f-files').files;
  for (const f of files) fd.append('files[]', f);

  try{
    const r = await fetch('add_event.php', { method:'POST', body: fd, credentials:'same-origin' });
    if (!r.ok) throw new Error('HTTP '+r.status);
  }catch(err){
    console.warn('add_event.php error:', err);
  }finally{
    closeSheet();
    calendar.refetchEvents();
  }
}

/* ---------- Segmented thumb animation ---------- */
function moveSegmentThumb(view){
  const group = qs('.segmented');
  const thumb = qs('.segmented__thumb', group);
  const active = qs(`.segmented__btn[data-view="${view}"]`, group) || qs('.segmented__btn.is-active', group);
  if (!thumb || !active) return;
  const {left: gl, width: gw} = group.getBoundingClientRect();
  const {left: al, width: aw} = active.getBoundingClientRect();
  thumb.style.transform = `translateX(${al - gl}px)`;
  thumb.style.width = `${aw}px`;
}

/* ---------- Mini month (decorative/anchor) ---------- */
function renderMiniMonth(){
  const d = calendar.view.currentStart;
  qs('#mini-month').textContent = tcaseFR(d); // placeholder simple; hook pour mini-cal si besoin
}

/* ---------- ICS export ---------- */
function exportICS(event){
  const dt = (d)=> d ? d.toISOString().replace(/[-:]/g,'').replace(/\.\d{3}Z$/,'Z') : '';
  const uid = `${event.id || Math.random().toString(36).slice(2)}@copro.local`;
  const ics = [
    'BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Copro//Calendar//FR','CALSCALE:GREGORIAN',
    'BEGIN:VEVENT',
    `UID:${uid}`,
    `DTSTAMP:${dt(new Date())}`,
    event.start ? `DTSTART:${dt(event.start)}` : '',
    event.end ?   `DTEND:${dt(event.end)}`   : '',
    `SUMMARY:${(event.title||'Évènement').replace(/\n/g,' ')}`,
    `DESCRIPTION:${(event.extendedProps?.description||'').replace(/\n/g,' ')}`,
    'END:VEVENT','END:VCALENDAR'
  ].filter(Boolean).join('\r\n');

  const url = URL.createObjectURL(new Blob([ics], {type:'text/calendar'}));
  const a = document.createElement('a'); a.href = url; a.download = (event.title||'evenement')+'.ics';
  document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(url);
}
