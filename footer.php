<?php // footer.php (rooter bas de page, non-sticky) ?>
    <footer class="site-footer border-top bg-body-tertiary">
      <div class="container py-3 d-flex flex-wrap align-items-center gap-3 justify-content-between">
        <div class="d-flex align-items-center gap-3 flex-wrap">
          <a href="/" class="d-inline-flex align-items-center text-decoration-none link-body-emphasis">
            <i class="fa-solid fa-building-shield me-2"></i>
            <span class="fw-semibold">Copro <?= htmlspecialchars(COPRO_NAME) ?></span>
          </a>
          <span class="vr d-none d-md-inline"></span>

          <p class="small text-muted mb-0">© <?= date('Y') ?> — Tous droits réservés.</p>

          <span class="vr d-none d-md-inline"></span>

          <span class="small text-muted" id="liveClock" aria-live="polite">--:--</span>

          <span id="netStatus" class="status-dot" title="Statut réseau" aria-label="Statut réseau"></span>

        </div>

        <ul class="nav small">
          <li class="nav-item"><a class="nav-link link-secondary px-2" href="/about.php">À propos</a></li>
          <li class="nav-item"><a class="nav-link link-secondary px-2" href="/privacy.php">Confidentialité</a></li>
          <li class="nav-item"><a class="nav-link link-secondary px-2" href="/terms.php">Mentions légales</a></li>
          <li class="nav-item"><a class="nav-link link-secondary px-2" href="/contact.php">Contact</a></li>
        </ul>
      </div>

      <button class="btn btn-primary to-top" id="toTopBtn" aria-label="Remonter">
        <i class="fa-solid fa-arrow-up"></i>
      </button>
    </footer>

    <!-- Styles du footer -->
    <style>
      html, body { height: 100%; }
      body { display: flex; flex-direction: column; }
      .site-footer { margin-top: auto; position: relative; }
      .site-footer .to-top{
        position: absolute; right: 1rem; bottom: 1rem;
        border-radius: 999px; width: 42px; height: 42px; padding:0;
        display:grid; place-items:center;
        box-shadow: 0 .4rem 1rem rgba(0,0,0,.12);
      }
      .status-dot{
        width: .75rem; height: .75rem; border-radius: 50%;
        display:inline-block; box-shadow: inset 0 0 0 2px color-mix(in srgb, var(--bs-body-color) 20%, transparent);
        background: #aaa; position: relative;
      }
      .status-dot.online { background: #28a745; box-shadow: 0 0 .6rem rgba(40,167,69,.4); }
      .status-dot.offline{ background: #dc3545; box-shadow: 0 0 .6rem rgba(220,53,69,.35); }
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
