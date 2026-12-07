<?php
// calendar.php — reset clean
session_start();
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
?><!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Calendrier — Copro</title>

  <!-- Inter + SF-like -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">

  <!-- FullCalendar core (global build) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.14/index.global.min.css">
  <link rel="stylesheet" href="css/calendar.css">
</head>
<body class="cal-body">
  <?php include __DIR__.'/../header.php'; ?>

  <!-- Glassy Topbar -->
  <header class="cal-topbar" role="banner">
    <div class="cal-topbar__inner">
      <button id="cal-today" class="chip ghost" aria-label="Aller à aujourd’hui">Aujourd’hui</button>

      <div class="cal-title">
        <div class="cal-title__h1">Calendrier</div>
        <div id="cal-subtitle" class="cal-title__sub">—</div>
      </div>

      <div class="segmented" role="tablist" aria-label="Changer de vue">
        <button class="segmented__btn is-active" data-view="dayGridMonth" role="tab" aria-selected="true">Mois</button>
        <button class="segmented__btn" data-view="timeGridWeek" role="tab" aria-selected="false">Semaine</button>
        <button class="segmented__btn" data-view="listWeek" role="tab" aria-selected="false">Agenda</button>
        <span class="segmented__thumb" aria-hidden="true"></span>
      </div>
    </div>

    <div class="cal-filters">
      <div class="cal-filters__inner">
        <div class="chips" role="toolbar" aria-label="Filtres catégories">
          <button class="chip is-selected" data-cat="all">Tout</button>
          <button class="chip" data-cat="copro">Copro</button>
          <button class="chip" data-cat="reunion">Réunion</button>
          <button class="chip" data-cat="travaux">Travaux</button>
          <button class="chip" data-cat="poubelles">Poubelles</button>
        </div>
        <label class="search">
          <input id="cal-search" type="search" placeholder="Rechercher titre/description…" aria-label="Recherche évènement">
          <svg viewBox="0 0 24 24" class="search__icon" aria-hidden="true"><path d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16a6.471 6.471 0 0 0 4.23-1.57l.27.28v.79L20 20.5 21.5 19 15.5 14zM9.5 14A4.5 4.5 0 1 1 14 9.5 4.5 4.5 0 0 1 9.5 14z"/></svg>
        </label>
      </div>
    </div>
  </header>

  <!-- Main Layout -->
  <main class="cal-main">
    <div class="cal-wrap">
      <!-- Left mini column (month scroller / optional) -->
      <aside class="mini hide-on-mobile">
        <div class="mini__month" id="mini-month"></div>
      </aside>

      <!-- Calendar -->
      <section class="board">
        <div class="glass-card">
          <div id="calendar"></div>
        </div>
      </section>

      <!-- Day Drawer -->
      <aside id="day-drawer" class="drawer" aria-live="polite" aria-label="Détail du jour" hidden>
        <header class="drawer__head">
          <div>
            <div id="drawer-date" class="drawer__title">—</div>
            <div id="drawer-year" class="drawer__sub">—</div>
          </div>
          <button id="drawer-close" class="iconbtn" aria-label="Fermer">✕</button>
        </header>
        <div id="drawer-list" class="drawer__list"></div>
      </aside>
    </div>
  </main>

  <!-- Floating Add -->
  <button id="fab-add" class="fab" aria-label="Ajouter un évènement">＋</button>

  <!-- Bottom Sheet (dialog) -->
  <dialog id="sheet" class="sheet">
    <form id="sheet-form" method="dialog">
      <header class="sheet__bar">
        <div class="drag-handle" aria-hidden="true"></div>
        <h3 id="sheet-title">Nouvel évènement</h3>
      </header>

      <div class="form">
        <label class="field">
          <span>Titre</span>
          <input id="f-title" type="text" placeholder="Ex. Réunion de copro" required>
        </label>

        <div class="grid-2">
          <label class="field">
            <span>Début</span>
            <input id="f-start" type="datetime-local" required>
          </label>
          <label class="field">
            <span>Fin</span>
            <input id="f-end" type="datetime-local" required>
          </label>
        </div>

        <label class="field">
          <span>Catégorie</span>
          <select id="f-cat">
            <option value="">Aucune</option>
            <option value="copro">Copro</option>
            <option value="reunion">Réunion</option>
            <option value="travaux">Travaux</option>
            <option value="poubelles">Poubelles</option>
          </select>
        </label>

        <label class="field">
          <span>Description</span>
          <textarea id="f-desc" rows="3" placeholder="Infos pratiques, visio, code d’entrée…"></textarea>
        </label>

        <label class="field">
          <span>Pièces jointes (PDF)</span>
          <input id="f-files" type="file" accept="application/pdf" multiple>
        </label>
      </div>

      <footer class="sheet__actions">
        <button type="button" class="btn ghost" id="sheet-cancel">Annuler</button>
        <button type="submit" class="btn" id="sheet-save">Enregistrer</button>
      </footer>
    </form>
  </dialog>

  <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.14/index.global.min.js"></script>
  <script src="js/calendar.js?v=<?= @filemtime(__DIR__ . '/../js/calendar.js') ?: 1 ?>"></script>

  <?php include __DIR__.'/../footer.php'; ?>
</body>
</html>
