// Terms — scroll spy + acceptation (persistable)
(() => {
  const ready = (fn) => (document.readyState !== 'loading') ? fn() : document.addEventListener('DOMContentLoaded', fn);

  function scrollSpy() {
    const links = Array.from(document.querySelectorAll('#toc nav a'));
    if (!links.length) return;
    const sections = links.map(a => document.querySelector(a.getAttribute('href'))).filter(Boolean);

    const obs = new IntersectionObserver((entries)=>{
      entries.forEach(entry=>{
        const id = '#' + entry.target.id;
        const l = links.find(a => a.getAttribute('href') === id);
        if (!l) return;
        if (entry.isIntersecting) {
          links.forEach(x => x.classList.remove('active'));
          l.classList.add('active');
        }
      });
    }, { rootMargin: '0px 0px -65% 0px', threshold: 0.1 });

    sections.forEach(s => obs.observe(s));

    links.forEach(a=>{
      a.addEventListener('click', (e)=>{
        e.preventDefault();
        const t = document.querySelector(a.getAttribute('href'));
        if (!t) return;
        const headerH = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--header-h')) || 64;
        const top = t.getBoundingClientRect().top + window.scrollY - headerH - 6;
        window.scrollTo({ top, behavior: 'smooth' });
      });
    });
  }

  function acceptToggle() {
    const cb = document.getElementById('acceptTerms');
    const btn = document.getElementById('saveTerms');
    if (!cb || !btn) return;

    // état initial
    btn.disabled = !cb.checked;

    cb.addEventListener('change', ()=>{
      btn.disabled = !cb.checked;
    });

    btn.addEventListener('click', async ()=>{
      // Ici tu peux POST vers une route pour persister l'acceptation
      // fetch('accept_terms.php', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ accepted: cb.checked, at: new Date().toISOString() })})
      //   .catch(()=>{});
      btn.innerHTML = '<i class="fa-solid fa-check"></i> Enregistré';
      setTimeout(()=> btn.innerHTML = '<i class="fa-regular fa-circle-check"></i> Enregistrer', 1500);
    });
  }

  function gsapFx() {
    if (!window.gsap) return;
    const { gsap, ScrollTrigger } = window; if (ScrollTrigger) gsap.registerPlugin(ScrollTrigger);
    gsap.utils.toArray('.doc .block, .toc').forEach(el=>{
      gsap.from(el, {
        opacity: 0, y: 14, duration: .55, ease: 'power2.out',
        scrollTrigger: { trigger: el, start: 'top 85%' }
      });
    });
    gsap.to('.orb-1', { y: -12, repeat: -1, yoyo: true, duration: 3.0, ease: 'sine.inOut' });
    gsap.to('.orb-2', { y:  8, repeat: -1, yoyo: true, duration: 2.6, ease: 'sine.inOut' });
    gsap.to('.orb-3', { y: -6, repeat: -1, yoyo: true, duration: 2.2, ease: 'sine.inOut' });
  }

  ready(()=>{ scrollSpy(); acceptToggle(); gsapFx(); });
})();
