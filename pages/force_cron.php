<?php
if (isset($_GET['id'])) {
    $cron_id = $_GET['id'];

    require_once __DIR__.'/../db.php';

    // Exécuter manuellement la tâche cron
    $stmt = $conn->prepare("SELECT command FROM cron_jobs WHERE id = ?");
    $stmt->bind_param("i", $cron_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $cron = $result->fetch_assoc();

    // Exécuter la commande cron immédiatement
    shell_exec($cron['command']);

    // Mettre à jour la base de données pour enregistrer la dernière exécution
    $stmt = $conn->prepare("UPDATE cron_jobs SET last_run = NOW() WHERE id = ?");
    $stmt->bind_param("i", $cron_id);
    $stmt->execute();
    $stmt->close();

    // Rediriger vers la page d'administration
    header("Location: admin.php");
    exit();
}
?>
