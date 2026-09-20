<?php
require_once '../boot_api.php'; csrfValidate();
$pid=(int)($_POST['period_id']??0);
$conn->query("UPDATE call_periods SET status='locked' WHERE id=$pid");
json(['ok'=>true]);
