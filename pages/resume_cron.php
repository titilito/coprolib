<?php
if (isset($_GET['id'])) {
    $cron_id = $_GET['id'];

    require_once __DIR__.'/../db.php';

    // Mettre à jour le statut de la tâche dans la base de données
    $stmt = $conn->prepare("UPDATE cron_jobs SET status = 'active' WHERE id = ?");
    $stmt->bind_param("i", $cron_id);
    $stmt->execute();
    $stmt->close();

    // Logique pour réactiver la tâche cron sur le serveur (crontab)
    // ex: `shell_exec("echo '0 0 * * * your_cron_command' | crontab -")`

    // Rediriger vers la page d'administration
    header("Location: admin.php");
    exit();
}
?>