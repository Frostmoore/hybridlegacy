<?php

require_once 'head.php'; // Includo head.php (che include db.php, jQuery e Bootstrap)
require_once 'nav.php'; // Includo la navbar

// Avvio la sessione solo se non è già attiva
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Controllo se l'utente è autenticato
if (!isset($_SESSION['user_id']) && $_SESSION['active'] != 1) {
    header("Location: login.php");
    exit();
} else {
    header("Location: home.php");
}
require_once 'footer.php'; // Includo il footer