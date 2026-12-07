/* =========================================================
 * ocr_fx.js — animation « scan » pendant la relance de l'OCR
 *
 *   const fx = OcrFx.open({ image: '/documents/x.jpg', name: 'x.jpg' });
 *   fx.success({ chars, words, seconds, text })  → résolu au clic sur « Voir le texte »
 *   fx.error('message')
 *
 * Aucune dépendance. Respecte prefers-reduced-motion.
 * ========================================================= */
(function () {
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
  const GLYPHS = 'AÉBCDEÈFGHIJKLMNOPQRSTUVWXYZabcdeéèfghijklmnopqrstuvwxyz0123456789€%&@';

  const STEPS = [
    [0,    'Préparation du fichier'],
    [0.14, 'Redressement et nettoyage de l’image'],
    [0.32, 'Détection de l’orientation du texte'],
    [0.52, 'Reconnaissance des caractères'],
    [0.80, 'Indexation pour la recherche'],
  ];

  function open({ image = null, name = '', expectedSeconds = 8 } = {}) {
    const root = document.createElement('div');
    root.className = 'ocrx';
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.setAttribute('aria-label', 'Reconnaissance du texte en cours');
    root.innerHTML = `
      <div class="ocrx__backdrop"></div>
      <canvas class="ocrx__confetti" aria-hidden="true"></canvas>
      <div class="ocrx__card">
        <div class="ocrx__stage" aria-hidden="true">
          <div class="ocrx__halo"></div>
          <div class="ocrx__doc">
            ${image
              ? `<img src="${esc(image)}" alt="" draggable="false">`
              : `<div class="ocrx__paper">${'<i></i>'.repeat(11)}</div>`}
            <div class="ocrx__grid"></div>
            <div class="ocrx__boxes"></div>
            <div class="ocrx__beam"></div>
          </div>
          <div class="ocrx__glyphs"></div>
          <div class="ocrx__badge">
            <svg viewBox="0 0 52 52" class="ocrx__check"><circle cx="26" cy="26" r="24"/><path d="M15 27 l7 7 l15 -16"/></svg>
            <svg viewBox="0 0 52 52" class="ocrx__cross"><circle cx="26" cy="26" r="24"/><path d="M18 18 l16 16 M34 18 l-16 16"/></svg>
          </div>
        </div>

        <div class="ocrx__title">Lecture du document…</div>
        <div class="ocrx__step" aria-live="polite"><span class="ocrx__dot"></span><span class="ocrx__steptxt">${STEPS[0][1]}</span></div>
        <div class="ocrx__bar"><span></span></div>
        <div class="ocrx__pct">0 %</div>

        <div class="ocrx__stats" hidden>
          <div><b data-k="chars">0</b><span>caractères</span></div>
          <div><b data-k="words">0</b><span>mots</span></div>
          <div><b data-k="seconds">0</b><span>secondes</span></div>
        </div>
        <pre class="ocrx__preview" hidden></pre>
        <div class="ocrx__actions" hidden>
          <button type="button" class="ocrx__btn ocrx__btn--ghost" data-act="close">Fermer</button>
          <button type="button" class="ocrx__btn ocrx__btn--primary" data-act="view"><i class="fa-regular fa-file-lines"></i> Voir le texte</button>
        </div>
      </div>`;
    document.body.appendChild(root);
    document.documentElement.classList.add('ocrx-lock');
    requestAnimationFrame(() => root.classList.add('is-in'));

    const $ = (s) => root.querySelector(s);
    const doc = $('.ocrx__doc'), boxes = $('.ocrx__boxes'), glyphs = $('.ocrx__glyphs');
    const bar = $('.ocrx__bar span'), pct = $('.ocrx__pct'), stepTxt = $('.ocrx__steptxt');
    const timers = [];
    let raf = 0, done = false, progress = 0;
    const t0 = performance.now();

    /* Progression : asymptotique (on ne connaît pas la durée réelle), plafonnée à 93 % */
    let stepIdx = 0;
    function tick(now) {
      if (done) return;
      const t = (now - t0) / 1000;
      progress = 0.93 * (1 - Math.exp(-t / (expectedSeconds * 0.75)));
      bar.style.transform = `scaleX(${progress})`;
      pct.textContent = `${Math.round(progress * 100)} %`;
      while (stepIdx + 1 < STEPS.length && progress >= STEPS[stepIdx + 1][0]) {
        stepIdx++;
        swapStep(STEPS[stepIdx][1]);
      }
      raf = requestAnimationFrame(tick);
    }
    raf = requestAnimationFrame(tick);

    function swapStep(txt) {
      stepTxt.classList.remove('is-in');
      void stepTxt.offsetWidth;
      stepTxt.textContent = txt;
      stepTxt.classList.add('is-in');
    }

    /* Cadres de « mots détectés » sur le document */
    function spawnBox() {
      const b = document.createElement('span');
      const w = 12 + Math.random() * 34, h = 3 + Math.random() * 3.5;
      b.style.cssText = `left:${6 + Math.random() * (88 - w)}%;top:${6 + Math.random() * 86}%;width:${w}%;height:${h}%`;
      boxes.appendChild(b);
      setTimeout(() => b.remove(), 1600);
    }
    /* Lettres qui s'envolent du document */
    function spawnGlyph() {
      const g = document.createElement('span');
      g.textContent = GLYPHS[Math.floor(Math.random() * GLYPHS.length)];
      const rect = doc.getBoundingClientRect(), host = glyphs.getBoundingClientRect();
      g.style.left = `${rect.left - host.left + Math.random() * rect.width}px`;
      g.style.top = `${rect.top - host.top + rect.height * (0.2 + Math.random() * 0.7)}px`;
      g.style.setProperty('--dx', `${(Math.random() - 0.5) * 120}px`);
      g.style.setProperty('--rot', `${(Math.random() - 0.5) * 70}deg`);
      g.style.fontSize = `${12 + Math.random() * 14}px`;
      glyphs.appendChild(g);
      setTimeout(() => g.remove(), 1800);
    }
    if (!reduce) {
      timers.push(setInterval(spawnBox, 220));
      timers.push(setInterval(spawnGlyph, 110));
    }

    function stopLoops() {
      done = true;
      cancelAnimationFrame(raf);
      timers.forEach(clearInterval);
    }

    let resolveView;
    const viewed = new Promise(r => { resolveView = r; });

    function close(result = 'close') {
      stopLoops();
      root.classList.remove('is-in');
      root.classList.add('is-out');
      document.documentElement.classList.remove('ocrx-lock');
      document.removeEventListener('keydown', onKey, true);
      setTimeout(() => root.remove(), 320);
      resolveView(result);
    }
    function onKey(e) {
      if (e.key === 'Escape' && root.classList.contains('is-final')) { e.preventDefault(); close('close'); }
      if (e.key === 'Enter' && root.classList.contains('is-ok')) { e.preventDefault(); close('view'); }
    }
    document.addEventListener('keydown', onKey, true);
    root.addEventListener('click', (e) => {
      const act = e.target.closest('[data-act]')?.dataset.act;
      if (act) close(act);
      else if (e.target.classList.contains('ocrx__backdrop') && root.classList.contains('is-final')) close('close');
    });

    function countUp(el, to, ms = 900, decimals = 0) {
      if (reduce) { el.textContent = to.toLocaleString('fr-FR', { maximumFractionDigits: decimals }); return; }
      const start = performance.now();
      (function step(now) {
        const k = Math.min(1, (now - start) / ms);
        const e = 1 - Math.pow(1 - k, 3);
        el.textContent = (to * e).toLocaleString('fr-FR', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
        if (k < 1) requestAnimationFrame(step);
      })(start);
    }

    function typeOut(el, text, cps = 90) {
      const clean = text.replace(/\n{3,}/g, '\n\n').trim().slice(0, 220) + (text.length > 220 ? '…' : '');
      if (reduce) { el.textContent = clean; return; }
      let i = 0;
      const tmr = setInterval(() => {
        i += 2;
        el.textContent = clean.slice(0, i);
        if (i >= clean.length) clearInterval(tmr);
      }, 1000 / cps * 2);
    }

    function success({ chars = 0, words = 0, seconds = 0, text = '' } = {}) {
      stopLoops();
      bar.style.transform = 'scaleX(1)';
      pct.textContent = '100 %';
      root.classList.add('is-ok', 'is-final');
      root.setAttribute('aria-label', 'Texte reconnu');
      $('.ocrx__title').textContent = 'Texte reconnu !';
      swapStep('Le document est maintenant cherchable');
      const stats = $('.ocrx__stats');
      stats.hidden = false;
      countUp(stats.querySelector('[data-k="chars"]'), chars);
      countUp(stats.querySelector('[data-k="words"]'), words);
      countUp(stats.querySelector('[data-k="seconds"]'), seconds, 900, 1);
      if (text) {
        const pre = $('.ocrx__preview');
        pre.hidden = false;
        setTimeout(() => typeOut(pre, text), 350);
      }
      $('.ocrx__actions').hidden = false;
      setTimeout(() => $('[data-act="view"]')?.focus(), 400);
      if (!reduce) confetti(root.querySelector('.ocrx__confetti'), $('.ocrx__badge'));
      return viewed;
    }

    function error(msg) {
      stopLoops();
      root.classList.add('is-err', 'is-final');
      bar.style.transform = 'scaleX(1)';
      pct.textContent = '';
      $('.ocrx__title').textContent = 'La lecture a échoué';
      swapStep(msg || 'Erreur inconnue');
      const actions = $('.ocrx__actions');
      actions.hidden = false;
      actions.querySelector('[data-act="view"]').remove();
      setTimeout(() => actions.querySelector('[data-act="close"]')?.focus(), 300);
      return viewed;
    }

    return { success, error, close };
  }

  /* Confettis : petit système de particules sur canvas */
  function confetti(canvas, origin) {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const W = window.innerWidth, H = window.innerHeight;
    canvas.width = W * dpr; canvas.height = H * dpr;
    const ctx = canvas.getContext('2d');
    ctx.scale(dpr, dpr);
    const o = origin.getBoundingClientRect();
    const cx = o.left + o.width / 2, cy = o.top + o.height / 2;
    const styles = getComputedStyle(document.body);
    const brand = styles.getPropertyValue('--brand').trim() || '#2563eb';
    const colors = [brand, '#22c55e', '#f59e0b', '#ec4899', '#06b6d4', '#a855f7'];
    const parts = Array.from({ length: 140 }, () => {
      const a = Math.random() * Math.PI * 2, v = 4 + Math.random() * 9;
      return {
        x: cx, y: cy, vx: Math.cos(a) * v, vy: Math.sin(a) * v - 5,
        w: 5 + Math.random() * 6, h: 3 + Math.random() * 5,
        r: Math.random() * Math.PI, vr: (Math.random() - 0.5) * 0.4,
        c: colors[Math.floor(Math.random() * colors.length)], life: 0,
      };
    });
    const t0 = performance.now();
    (function frame(now) {
      const t = now - t0;
      ctx.clearRect(0, 0, W, H);
      for (const p of parts) {
        p.vx *= 0.985; p.vy = p.vy * 0.985 + 0.32;
        p.x += p.vx; p.y += p.vy; p.r += p.vr;
        ctx.save();
        ctx.globalAlpha = Math.max(0, 1 - t / 2200);
        ctx.translate(p.x, p.y); ctx.rotate(p.r);
        ctx.fillStyle = p.c;
        ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h * Math.abs(Math.cos(p.r * 2)));
        ctx.restore();
      }
      if (t < 2200 && canvas.isConnected) requestAnimationFrame(frame);
      else ctx.clearRect(0, 0, W, H);
    })(t0);
  }

  window.OcrFx = { open };
})();
