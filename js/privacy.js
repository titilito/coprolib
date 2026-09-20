// Privacy — TOC scroll spy, accordéons, petites interactions
(() => {
  const ready = (fn) => (document.readyState !== 'loading') ? fn() : document.addEventListener('DOMContentLoaded', fn);

  function scrollSpy() {
    const links = Array.from(document.querySelectorAll('#toc nav a'));
    if (!links.length) return;

    const sections = links
      .map(a => document.querySelector(a.getAttribute('href')))
      .filter(Boolean);

    const obs = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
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

    // Smooth scroll
    links.forEach(a => {
      a.addEventListener('click', (e) => {
        e.preventDefault();
        const t = document.querySelector(a.getAttribute('href'));
        if (!t) return;
        const top = t.getBoundingClientRect().top + window.scrollY - (parseInt(getComputedStyle(document.documentElement).getPropertyValue('--header-h')) || 64) - 6;
        window.scrollTo({ top, behavior: 'smooth' });
      });
    });
  }

  function accordions() {
    document.querySelectorAll('[data-acc]').forEach(btn => {
      btn.addEventListener('click', () => {
        const item = btn.closest('.acc-item');
        if (!item) return;
        const open = item.classList.toggle('open');
        // icon rotate
        const icon = btn.querySelector('.fa-chevron-down');
        if (icon) icon.style.transform = open ? 'rotate(180deg)' : 'rotate(0deg)';
      });
      // empêche fermeture du dropdown si jamais inclus dedans
      btn.addEventListener('click', (e)=> e.stopPropagation());
    });
  }

  function copyEmail() {
    document.querySelectorAll('[data-copy]').forEach(btn => {
      btn.addEventListener('click', async () => {
        try {
          await navigator.clipboard.writeText(btn.dataset.copy || '');
          btn.innerHTML = '<i class="fa-solid fa-check"></i> Copié';
          setTimeout(() => btn.innerHTML = '<i class="fa-regular fa-copy"></i> Copier', 1200);
        } catch {}
      });
    });
  }

  function gsapFx(){
    if (!window.gsap) return;
    const { gsap, ScrollTrigger } = window;
    if (ScrollTrigger) gsap.registerPlugin(ScrollTrigger);

    gsap.utils.toArray('.doc .block, .toc, .cards .cardi, .processors .p, .rights .r').forEach(el=>{
      gsap.from(el, {
        opacity: 0, y: 14, duration: .55, ease: 'power2.out',
        scrollTrigger: { trigger: el, start: 'top 85%' }
      });
    });

    gsap.to('.orb-1', { y: -12, repeat: -1, yoyo: true, duration: 3.0, ease: 'sine.inOut' });
    gsap.to('.orb-2', { y: 8,  repeat: -1, yoyo: true, duration: 2.6, ease: 'sine.inOut' });
    gsap.to('.orb-3', { y: -6, repeat: -1, yoyo: true, duration: 2.2, ease: 'sine.inOut' });
  }

  ready(()=>{
    scrollSpy();
    accordions();
    copyEmail();
    gsapFx();
  });
})();
