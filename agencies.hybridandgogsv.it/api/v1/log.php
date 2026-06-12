<?php
require_once '../../res/db.php'; // Connessione al database
session_start(); // Avvio della sessione

// Imposta la durata massima della sessione (es. 30 minuti = 1800 secondi)
$session_lifetime = 1800; // 30 minuti

// Controllo se la sessione è attiva e aggiorno il timestamp di attività
if (isset($_SESSION['last_activity'])) {
    $session_age = time() - $_SESSION['last_activity'];

    if ($session_age > $session_lifetime) {
        // La sessione è scaduta, la distruggo e reindirizzo al login
        session_unset();
        session_destroy();
        header("Location: ../../login.php?session_expired=1");
        exit();
    }
}

// Aggiorno il timestamp di attività
$_SESSION['last_activity'] = time();

// Impostazione header JSON
header('Content-Type: application/json');

// Verifica se i dati sono stati inviati correttamente
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username'], $_POST['password'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    try {
        // Preparo la query per verificare l'utente
        $sql = "SELECT id, username, email, password, first_login, last_login, active, agid 
                FROM operatori 
                WHERE username = :valusername OR email = :valemail";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':valusername' => $username, ':valemail' => $username]);
        $user = $stmt->fetch();

        // Verifica se l'utente esiste e se è attivo
        if ($user && password_verify($password, $user['password'])) {
            if ($user['active'] == 1) {
                // Aggiorno il last_login
                $updateSql = "UPDATE operatori SET last_login = NOW() WHERE id = :valid";
                $updateStmt = $pdo->prepare($updateSql);
                $updateStmt->execute([':valid' => $user['id']]);

                // Imposto i dati nella sessione
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['first_login'] = $user['first_login'];
                $_SESSION['last_login'] = $user['last_login'];
                $_SESSION['active'] = $user['active'];
                $_SESSION['agid'] = $user['agid'];

                // Risposta JSON di successo
                echo json_encode(['success' => true, 'message' => 'Login riuscito']);
                exit();
            } else {
                echo json_encode(['success' => false, 'message' => 'Account disattivato']);
                exit();
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Credenziali non valide']);
            exit();
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Errore del server: ' . $e->getMessage()]);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Richiesta non valida']);
    exit();
}
?>
