<?php
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $right = $_POST['right'];

    require_once __DIR__.'/../db.php';


    // Insertion dans la base de données
    $stmt = $conn->prepare("INSERT INTO users (username, email, password, `right`) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $username, $email, $password, $right);
    $stmt->execute();
    $stmt->close();

    // Rediriger vers la page d'administration
    header("Location: admin.php");
    exit();
}
?>