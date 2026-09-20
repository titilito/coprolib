<?php
if (isset($_GET['id'])) {
    $cron_id = $_GET['id'];
    require_once __DIR__.'/../db.php';

    // Mettre à jour le statut de la tâche dans la base de données
    $stmt = $conn->prepare("UPDATE cron_jobs SET status = 'paused' WHERE id = ?");
    $stmt->bind_param("i", $cron_id);
    $stmt->execute();
    $stmt->close();

    // Logique pour désactiver la tâche cron sur le serveur (crontab)
    // Vous pouvez exécuter une commande shell pour modifier la crontab
    // ex: `shell_exec("crontab -l | grep -v 'your_cron_command' | crontab -")`

    // Rediriger vers la page d'administration
    header("Location: admin.php");
    exit();
}
?>