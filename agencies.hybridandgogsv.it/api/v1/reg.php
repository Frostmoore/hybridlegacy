<?php
require_once '../../res/db.php'; // Connessione al database

// Impostazione header JSON
header('Content-Type: application/json');

// Controllo se i dati sono stati inviati correttamente
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username'], $_POST['email'], $_POST['password'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    // Verifica che i campi non siano vuoti
    if (!$username || !$email || !$password) {
        echo json_encode(['success' => false, 'message' => 'Tutti i campi sono obbligatori']);
        exit();
    }

    // Verifica se l'email è già registrata
    try {
        $checkEmail = $pdo->prepare("SELECT id FROM operatori WHERE email = :valemail");
        $checkEmail->execute([':valemail' => $email]);
        
        if ($checkEmail->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Email già in uso']);
            exit();
        }

        // Hash della password
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Inserimento del nuovo utente
        $sql = "INSERT INTO operatori (username, email, password, first_login, last_login, active) 
                VALUES (:valusername, :valemail, :valpassword, NOW(), NOW(), 0)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':valusername' => $username,
            ':valemail' => $email,
            ':valpassword' => $hashedPassword
        ]);

        // Sync verso il NUOVO server (transizione v1→v2), non bloccante
        require_once __DIR__ . '/../../res/sync_to_new.php';
        sync_to_new('operatore', [
            'id' => (int) $pdo->lastInsertId(), 'username' => $username, 'email' => $email,
            'password' => $hashedPassword, 'active' => '0',
        ]);

        echo json_encode(['success' => true, 'message' => 'Registrazione completata']);
        exit();
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Errore del server: ' . $e->getMessage()]);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Richiesta non valida']);
    exit();
}
?>