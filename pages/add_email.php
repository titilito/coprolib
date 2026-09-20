<?php
require_once __DIR__.'/../db.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupération des données du formulaire
    $receivers = $_POST['receivers']; // Récupéré comme un tableau
    $object = $_POST['object'];
    $body = $_POST['body'];

    if (empty($receivers) || empty($object) || empty($body)) {
        echo "<script>
                localStorage.setItem('toastType', 'error');
                localStorage.setItem('toastMessage', 'Tous les champs sont requis.');
                window.history.back();
              </script>";
        exit;
    }

    // Convertir le tableau des destinataires en chaîne avec des virgules
    $receiversString = implode(',', $receivers);
    if ($conn->connect_error) {
        echo "<script>
                localStorage.setItem('toastType', 'error');
                localStorage.setItem('toastMessage', 'Erreur de connexion à la base de données.');
                window.history.back();
              </script>";
        exit;
    }

    // Échapper les données
    $receiversString = $conn->real_escape_string($receiversString);
    $object = $conn->real_escape_string($object);
    $body = $conn->real_escape_string($body);

    // Insérer dans la base de données
    $query = "INSERT INTO emails (receivers, object, body, status) VALUES ('$receiversString', '$object', '$body', 'pending')";
    if ($conn->query($query) === TRUE) {
        echo "<script>
                localStorage.setItem('toastType', 'success');
                localStorage.setItem('toastMessage', 'E-mail ajouté avec succès.');
                window.location.href = 'admin.php';
              </script>";
    } else {
        echo "<script>
                localStorage.setItem('toastType', 'error');
                localStorage.setItem('toastMessage', 'Erreur lors de l\'ajout de l\'e-mail.');
                window.history.back();
              </script>";
    }

    $conn->close();
}
?>
