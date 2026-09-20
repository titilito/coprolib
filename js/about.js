// About copro — interactions & animations
(() => {
  const onReady = (fn) => (document.readyState !== 'loading') ? fn() : document.addEventListener('DOMContentLoaded', fn);

  function animateCounters() {
    const els = document.querySelectorAll('[data-counter]');
    if (!els.length) return;

    const obs = new IntersectionObserver((entries)=>{
      entries.forEach(entry=>{
        if (!entry.isIntersecting) return;
        const el = entry.target;
        const target = parseFloat(el.dataset.counter || '0');
        const suffix = el.dataset.suffix || '';
        const duration = 1200;
        const start = performance.now();
        const decimals = (String(target).split('.')[1] || '').length;

        function tick(now){
          const t = Math.min(1, (now - start)/duration);
          const val = target * t;
          el.textContent = val.toFixed(decimals) + suffix;
          if (t < 1) requestAnimationFrame(tick);
        }
        requestAnimationFrame(tick);
        obs.unobserve(el);
      });
    }, { threshold: 0.4 });

    els.forEach(el=>obs.observe(el));
  }

  function tiltCard() {
    const card = document.querySelector('.card3d-inner');
    if (!card) return;
    const damp = 18; let raf = null;

    function onMove(e){
      const r = card.getBoundingClientRect();
      const cx = r.left + r.width/2;
      const cy = r.top + r.height/2;
      const x = ((e.clientX - cx)/r.width) * damp;
      const y = ((e.clientY - cy)/r.height) * -damp;
      if (raf) cancelAnimationFrame(raf);
      raf = requestAnimationFrame(()=> { card.style.transform = `rotateX(${y}deg) rotateY(${x}deg)`; });
    }
    function onLeave(){ if (raf) cancelAnimationFrame(raf); card.style.transform = 'rotateX(0) rotateY(0)'; }

    card.parentElement.addEventListener('mousemove', onMove);
    card.parentElement.addEventListener('mouseleave', onLeave);
  }

  function gsapAnimations(){
    if (!window.gsap) return;
    const { gsap, ScrollTrigger } = window;
    if (ScrollTrigger) gsap.registerPlugin(ScrollTrigger);

    gsap.utils.toArray('.values .v, .stat-card, .tli, .b').forEach((el)=> {
      gsap.from(el, {
        opacity: 0, y: 16, duration: .6, ease: 'power2.out',
        scrollTrigger: { trigger: el, start: 'top 85%' }
      });
    });

    gsap.to('.orb-1', { y: -14, repeat: -1, yoyo: true, duration: 3.2, ease: 'sine.inOut' });
    gsap.to('.orb-2', { y: 10,  repeat: -1, yoyo: true, duration: 2.8, ease: 'sine.inOut' });
    gsap.to('.orb-3', { y: -8,  repeat: -1, yoyo: true, duration: 2.4, ease: 'sine.inOut' });

    gsap.from('.hero h1', { opacity:0, y:12, duration:.7, delay:.1, ease:'power2.out' });
    gsap.from('.hero .lead', { opacity:0, y:10, duration:.6, delay:.2, ease:'power2.out' });
    gsap.from('.hero .cta', { opacity:0, y:8, duration:.6, delay:.3, ease:'power2.out' });
    gsap.from('.hero .hero-meta .meta-item', {
      opacity:0, y:8, stagger:.08, duration:.5, delay:.35, ease:'power2.out'
    });
  }

  onReady(()=>{
    animateCounters();
    tiltCard();
    gsapAnimations();
  });
})();
