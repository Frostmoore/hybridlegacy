<?php
require_once '../../res/db.php'; // Connessione al database

// Avvio la sessione solo se non è già attiva
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Reset delle variabili di sessione
$_SESSION = array();

// Cancella il cookie di sessione, se esiste
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Distrugge la sessione
session_destroy();

// Reindirizzamento alla pagina di login
header("Location: ../../login.php");
exit();