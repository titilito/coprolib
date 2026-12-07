<?php // footer.php (footer moderne, non-sticky) ?>
    <footer class="app-footer">
      <div class="app-footer-inner">
        <div class="af-brand">
          <span class="af-brand-ico"><i class="fa-solid fa-building-shield"></i></span>
          <div>
            <div class="af-brand-name">Copro <?= htmlspecialchars(COPRO_NAME) ?></div>
            <div class="af-brand-sub">Espace copropriétaires</div>
          </div>
        </div>

        <nav class="af-links" aria-label="Liens de pied de page">
          <a href="/about.php">À propos</a>
          <a href="/privacy.php">Confidentialité</a>
          <a href="/terms.php">Mentions légales</a>
          <a href="/contact.php">Contact</a>
        </nav>

        <div class="af-status">
          <span class="af-clock" id="liveClock" aria-live="polite">--:--</span>
          <span class="af-dot-wrap" title="Statut réseau">
            <span id="netStatus" class="status-dot" aria-label="Statut réseau"></span>
            <span class="af-dot-label">Statut réseau</span>
          </span>
        </div>
      </div>

      <div class="app-footer-bottom">
        <span>© <?= date('Y') ?> <?= htmlspecialchars(COPRO_NAME) ?> — Tous droits réservés.</span>
      </div>

      <button class="to-top" id="toTopBtn" aria-label="Remonter en haut de page">
        <i class="fa-solid fa-arrow-up"></i>
      </button>
    </footer>

    <!-- Styles du footer -->
    <style>
      html, body { height: 100%; }
      body { display: flex; flex-direction: column; }

      .app-footer{
        margin-top: auto;
        position: relative;
        border-top: 1px solid var(--stroke, rgba(15,24,38,.10));
        background: var(--panel, #fff);
      }
      .app-footer-inner{
        max-width: 1600px; margin: 0 auto;
        padding: 28px 20px 18px;
        display: flex; flex-wrap: wrap; align-items: center;
        justify-content: space-between; gap: 20px;
      }
      .af-brand{ display: flex; align-items: center; gap: 12px; }
      .af-brand-ico{
        width: 40px; height: 40px; border-radius: 12px;
        display: grid; place-items: center; flex: 0 0 auto;
        color: var(--bg, #f6f6f7); font-size: 1rem;
        background: var(--ink, #18181b);
      }
      .af-brand-name{ font-weight: 800; color: var(--ink, #0f1826); font-size: .95rem; }
      .af-brand-sub{ font-size: .78rem; color: var(--muted, #5b6a7a); }

      .af-links{ display: flex; flex-wrap: wrap; gap: 4px 4px; }
      .af-links a{
        padding: 8px 12px; border-radius: 999px;
        color: var(--muted, #5b6a7a); text-decoration: none; font-size: .82rem; font-weight: 600;
      }
      .af-links a:hover{ background: var(--tone, rgba(15,24,38,.04)); color: var(--ink, #0f1826); }

      .af-status{ display: flex; align-items: center; gap: 14px; }
      .af-clock{ font-size: .8rem; color: var(--muted, #5b6a7a); font-variant-numeric: tabular-nums; }
      .af-dot-wrap{ display: inline-flex; align-items: center; gap: 6px; }
      .af-dot-label{ font-size: .78rem; color: var(--muted, #5b6a7a); }

      .app-footer-bottom{
        border-top: 1px solid var(--stroke, rgba(15,24,38,.10));
        padding: 12px 20px;
        text-align: center;
        font-size: .76rem;
        color: var(--muted, #5b6a7a);
      }

      .to-top{
        position: absolute; right: 20px; top: -22px;
        width: 44px; height: 44px; padding: 0;
        border: 1px solid var(--stroke, #e4e4e7);
        border-radius: 999px;
        display: grid; place-items: center;
        color: var(--bg, #f6f6f7);
        background: var(--ink, #18181b);
      }
      .to-top:hover{ filter: brightness(1.15); }

      .status-dot{
        width: .7rem; height: .7rem; border-radius: 50%;
        display:inline-block; box-shadow: inset 0 0 0 2px color-mix(in srgb, var(--ink, #0f1826) 15%, transparent);
        background: #aaa; position: relative;
      }
      .status-dot.online { background: #22c55e; box-shadow: 0 0 .6rem rgba(34,197,94,.4); }
      .status-dot.offline{ background: #ef4444; box-shadow: 0 0 .6rem rgba(239,68,68,.35); }

      @media (max-width: 640px){
        .app-footer-inner{ justify-content: center; text-align: center; }
        .to-top{ right: 16px; }
      }
    </style>

    <!-- Scripts (ordre propre, defer) -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js" defer></script>

    <!-- DataTables + extensions -->
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js" defer></script>
    <script src="https://cdn.datatables.net/colreorder/1.5.5/js/dataTables.colReorder.min.js" defer></script>
    <script src="https://cdn.datatables.net/buttons/2.2.2/js/dataTables.buttons.min.js" defer></script>
    <script src="https://cdn.datatables.net/buttons/2.2.2/js/buttons.colVis.min.js" defer></script>

    <!-- Libs UI -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>

    <!-- Initialisation footer -->
    <script defer>
      (function(){
        // Horloge en direct (FR)
        const clock = document.getElementById('liveClock');
        function tick(){
          try{
            const d = new Date();
            const s = d.toLocaleString('fr-FR', { dateStyle:'medium', timeStyle:'short' });
            if (clock) clock.textContent = s;
          }catch{}
        }
        tick(); setInterval(tick, 15000);

        // Statut réseau
        const dot = document.getElementById('netStatus');
        function setStatus(){
          const on = navigator.onLine;
          dot?.classList.toggle('online',  on);
          dot?.classList.toggle('offline', !on);
          dot?.setAttribute('aria-label', on ? 'En ligne' : 'Hors ligne');
          dot?.setAttribute('title', on ? 'En ligne' : 'Hors ligne');
        }
        setStatus();
        window.addEventListener('online', setStatus);
        window.addEventListener('offline', setStatus);

        // Bouton haut de page
        document.getElementById('toTopBtn')?.addEventListener('click', ()=> {
          window.scrollTo({ top: 0, behavior: 'smooth' });
        });

        // Flatpickr FR auto si des inputs .datepick existent
        window.addEventListener('load', ()=>{
          if (window.flatpickr && document.querySelector('.datepick')){
            flatpickr.localize(flatpickr.l10ns.fr);
            document.querySelectorAll('.datepick').forEach(el=> flatpickr(el, { dateFormat: 'd/m/Y' }));
          }
        });
      })();
    </script>
  </body>
</html>
