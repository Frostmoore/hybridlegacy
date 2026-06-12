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
}

$username = $_SESSION['username']; // Recupero il nome utente dalla sessione
?>

<?php 
if($_SESSION['username'] == 'Sara Appolloni' || $_SESSION['username'] == 'smp-webmaster'){

    echo('
    <div class="text-center mt-5">
        <h1 class="mb-4">Pannello Utente</h1>
        <p class="lead">Benvenuto, <strong>'.htmlspecialchars($username).'</strong>!</p>

        <div class="row justify-content-center mt-4">
            <div class="col-md-3">
                <a href="utenti.php" class="btn btn-primary btn-lg w-100 py-4 shadow-lg">
                    <i class="fas fa-users fa-3x mb-2"></i><br>Gestione Utenti
                </a>
            </div>
            <div class="col-md-3">
                <a href="new_notification_all.php" class="btn btn-warning btn-lg w-100 py-4 shadow-lg">
                    <i class="fas fa-bell fa-3x mb-2"></i><br>Notifiche
                </a>
            </div>
            <div class="col-md-3">
                <a href="operators.php" class="btn btn-info btn-lg w-100 py-4 shadow-lg">
                    <i class="fas fa-gear fa-3x mb-2"></i><br>Operatori
                </a>
            </div>
        </div>
    </div>');
} else {
    echo('
    <div class="text-center mt-5">
        <h1 class="mb-4">Pannello Utente</h1>
        <p class="lead">Benvenuto, <strong>'.htmlspecialchars($username).'</strong>!</p>

        <div class="row justify-content-center mt-4">
            <div class="col-md-5">
                <a href="utenti.php" class="btn btn-primary btn-lg w-100 py-4 shadow-lg">
                    <i class="fas fa-users fa-3x mb-2"></i><br>Gestione Utenti
                </a>
            </div>
            <div class="col-md-5">
                <a href="new_notification_all.php" class="btn btn-warning btn-lg w-100 py-4 shadow-lg">
                    <i class="fas fa-bell fa-3x mb-2"></i><br>Notifiche
                </a>
            </div>
        </div>
    </div>');
}

    ?>

<?php
require_once 'footer.php'; // Includo il footer
?>
