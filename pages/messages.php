<?php
// messages.php — page de messagerie (structure HTML + Boot JSON)
ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);
session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
require_once __DIR__.'/../db.php';

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
$CSRF   = $_SESSION['csrf_token'];
$USERID = (int)$_SESSION['user_id'];

// (optionnel) récupérer des infos basiques utilisateur courant
$USER = ['id'=>$USERID,'name'=>'','avatar'=>''];
if ($stmt=$conn->prepare('SELECT username, profile_picture FROM users WHERE id=? LIMIT 1')){
  $stmt->bind_param('i',$USERID); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
  if ($row){ $USER['name']=$row['username']??('Utilisateur #'.$USERID); $USER['avatar']=$row['profile_picture']??''; }
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Messagerie</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/css/messages.css?v=2" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <style>body{margin:0}</style>
</head>
<body>
<?php if (is_file(__DIR__.'/../header.php')) include __DIR__.'/../header.php'; ?>

<main id="messagingApp" class="msg-app">
  <!-- Sidebar: Conversations -->
  <aside class="msg-sidebar" aria-label="Conversations">
    <div class="sb-head">
      <div class="sb-title"><i class="fa-regular fa-messages"></i><span>Conversations</span></div>
      <div class="sb-actions">
        <button id="btnNewConv" class="btn-ghost" title="Nouvelle conversation"><i class="fa-regular fa-plus"></i></button>
      </div>
    </div>
    <div class="sb-search">
      <i class="fa-regular fa-magnifying-glass"></i>
      <input id="convSearch" type="search" placeholder="Rechercher…" autocomplete="off" />
      <kbd class="kbd">⌘K</kbd>
    </div>
    <div id="convList" class="sb-list" role="listbox" aria-label="Liste des conversations">
      <div class="conv-skel"></div><div class="conv-skel"></div><div class="conv-skel"></div>
    </div>
  </aside>

  <!-- Panel: Thread de messages -->
  <section class="msg-panel">
    <header class="th-head">
      <div class="th-meta">
        <img id="thAvatar" class="th-avatar" src="<?= e($USER['avatar']) ?>" alt=""/>
        <div class="th-txt">
          <h1 id="thTitle">Messagerie</h1>
          <div id="thSubtitle" class="th-sub">Sélectionnez une conversation à gauche.</div>
        </div>
      </div>
      <div class="th-actions">
        <button id="btnMarkRead" class="btn-ghost" title="Tout marquer comme lu"><i class="fa-regular fa-envelope-open"></i></button>
        <button id="btnMore" class="btn-ghost" title="Options"><i class="fa-regular fa-ellipsis"></i></button>
      </div>
    </header>

    <div id="thread" class="thread" aria-live="polite" aria-busy="false">
      <div class="thread-empty">
        <i class="fa-regular fa-message" style="font-size:28px"></i>
        <p>Choisissez une conversation pour commencer.</p>
      </div>
    </div>

    <footer class="composer-wrap">
      <form id="composerForm" class="composer" autocomplete="off">
        <button type="button" id="btnAttach" class="btn-ghost" title="Joindre"><i class="fa-regular fa-paperclip"></i></button>
        <textarea id="composerInput" name="body" rows="1" placeholder="Écrire un message… (Entrée = envoyer, ⇧+Entrée = retour)"></textarea>
        <button type="submit" id="btnSend" class="btn-primary" title="Envoyer"><i class="fa-regular fa-paper-plane"></i></button>
      </form>
      <div id="typingBar" class="typing" style="display:none"><span class="dot"></span><span class="dot"></span><span class="dot"></span> saisie en cours…</div>
    </footer>
  </section>
</main>

<!-- Modal: Nouvelle conversation (sélection d'utilisateur) -->
<div class="modal" id="newConvModal" style="display:none" aria-hidden="true" role="dialog">
  <div class="modal-backdrop" data-close></div>
  <div class="modal-dialog" role="document">
    <div class="modal-card">
      <div class="modal-head">
        <strong>Nouvelle conversation</strong>
        <button class="btn-ghost" data-close><i class="fa-regular fa-xmark"></i></button>
      </div>
      <div class="modal-body">
        <label class="field">Destinataire</label>
        <div class="user-search">
          <i class="fa-regular fa-magnifying-glass"></i>
          <input id="userSearch" type="search" placeholder="Nom, email…" autocomplete="off" />
        </div>
        <div id="userResults" class="user-results"></div>
      </div>
      <div class="modal-foot">
        <button class="btn-ghost" data-close>Annuler</button>
        <button id="btnCreateConv" class="btn-primary" disabled>Créer</button>
      </div>
    </div>
  </div>
</div>

<style>
/* mini modal vanilla */
.modal{ position:fixed; inset:0; z-index:2000; }
.modal-backdrop{ position:absolute; inset:0; background:rgba(15,23,42,.35); }
.modal-dialog{ position:relative; max-width:560px; margin:8vh auto; padding:10px; }
.modal-card{ background:#fff; border:1px solid #e8edf5; border-radius:14px; box-shadow:0 18px 36px rgba(15,23,42,.18); overflow:hidden; }
.modal-head{ display:flex; align-items:center; justify-content:space-between; padding:.7rem .9rem; border-bottom:1px solid #eef2f7; }
.modal-body{ padding:.9rem; display:grid; gap:.6rem; }
.modal-foot{ display:flex; justify-content:flex-end; gap:.5rem; padding:.7rem .9rem; border-top:1px solid #eef2f7; }
.field{ font:700 13px/1 Inter; color:#0f172a; }
.user-search{ display:grid; grid-template-columns:18px 1fr; gap:.45rem; align-items:center; border:1px solid #e8edf5; border-radius:10px; padding:.4rem .6rem; background:#fff; }
.user-search input{ border:0; outline:0; padding:.3rem; font:500 14px/1.2 Inter; }
.user-results{ max-height:45vh; overflow:auto; display:grid; gap:.35rem; border:1px dashed #e8edf5; padding:.45rem; border-radius:10px; background:#fbfdff; }
.user-item{ display:grid; grid-template-columns:36px 1fr auto; gap:.5rem; align-items:center; padding:.45rem .55rem; border:1px solid #e8edf5; border-radius:10px; background:#fff; }
.user-item:hover{ background:#f8fbff; }
.user-av{ width:36px; height:36px; border-radius:50%; overflow:hidden; background:#e5edff; display:grid; place-items:center; font-weight:800; color:#334155; border:1px solid #e8edf5; }
.user-name{ font-weight:700; color:#0f172a; }
.user-mail{ font:600 12px/1 Inter; color:#64748b; }
.user-select{ padding:.28rem .5rem; border-radius:10px; border:1px solid #cfe1ff; background:linear-gradient(180deg,#fff,#f0f7ff); }
.hidden{ display:none !important; }
</style>

<script id="boot-data" type="application/json">
<?= json_encode([
  'USER'=>$USER,
  'CSRF'=>$CSRF,
  'ENDPOINTS'=>[
    'conversations'=>'/api/conversations.php',
    'messages'=>'/api/messages.php',
    'send'=>'/api/messages_send.php',
    'markRead'=>'/api/messages_mark_read.php',
    'typing'=>'/api/messages_typing.php',
    'usersSearch'=>'/api/users_search.php',
    'convCreate'=>'/api/conversations_create.php'
  ]
], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); ?>
</script>
<script src="/js/messages.js?v=2"></script>
</body>
</html>