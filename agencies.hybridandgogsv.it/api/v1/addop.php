<?php
require_once '../../res/db.php'; // Connessione al database

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    // Validazione base
    if (!$username || !$email || !$password) {
        echo json_encode(['success' => false, 'message' => 'Tutti i campi sono obbligatori.']);
        exit();
    }

    // Controllo formato email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Email non valida.']);
        exit();
    }

    // Controllo se l'email esiste già
    try {
        $stmtCheck = $pdo->prepare("SELECT id FROM operatori WHERE email = :valemail");
        $stmtCheck->execute([':valemail' => $email]);

        if ($stmtCheck->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Email già in uso.']);
            exit();
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Errore nel controllo email: ' . $e->getMessage()]);
        exit();
    }

    // Hash della password
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    try {
        // Inserimento operatore nel database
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

        echo json_encode(['success' => true, 'message' => 'Operatore aggiunto con successo!']);
        exit();
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Errore del server: ' . $e->getMessage()]);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Richiesta non valida.']);
    exit();
}
?>
