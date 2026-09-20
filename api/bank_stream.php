<?php
require_once __DIR__.'/_bootstrap.php';
must_auth($conn);
session_write_close(); // libère le verrou de session pendant tout le stream (jusqu'à 60s), sinon ça bloque toutes les autres pages/requêtes du même utilisateur

ignore_user_abort(true);
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');

$lastId = 0;
$start  = time();
while(!connection_aborted()){
  // coupe après 60s pour éviter les connexions zombies (le front se reconnecte)
  if (time() - $start > 60) break;

  $q = $conn->query("SELECT id FROM bank_transactions WHERE account_id=1 AND source='invoice' ORDER BY id DESC LIMIT 1");
  $row = $q ? $q->fetch_assoc() : null;
  $cur = (int)($row['id'] ?? 0);

  if ($cur > $lastId && $lastId !== 0){
    echo "data: ".json_encode(['type'=>'tx:new','id'=>$cur])."\n\n";
    @ob_flush(); @flush();
  }
  if ($cur) $lastId = $cur;

  usleep(800000); // 0.8s
}
