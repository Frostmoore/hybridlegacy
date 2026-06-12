<?php
// Includo head.php (che a sua volta include db.php)
require_once 'head.php';

// Includo la navbar
require_once 'nav.php';

// Avvio la sessione per gestire l'autenticazione
session_start();

// Controllo se l'utente è autenticato
if (isset($_SESSION['user_id'])) {
    // L'utente è autenticato, includo il pannello utente
    require_once 'user_panel.php';
} else {
    // L'utente NON è autenticato, reindirizzo a login.php
    header("Location: login.php");
    exit();
}
?>