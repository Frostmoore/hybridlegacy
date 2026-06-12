<?php
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');


require_once 'head.php'; // Includo head.php (che include db.php, jQuery e Bootstrap)
require_once 'nav.php'; // Includo la navbar



// Avvio la sessione solo se non è già attiva
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Controllo se l'utente è autenticato
if (!isset($_SESSION['user_id']) && $_SESSION['active'] != 1) {
    header("Location: login");
    exit();
}

// Recupero l'ID dell'agenzia dell'utente loggato
$agenzia_id = $_SESSION['agid'];

try {
    // Recupero gli utenti della stessa agenzia dal database
    $sql = "SELECT id, username, email, telefono, nome, cognome, cf, datadinascita, firstlogin, lastlogin, active, playerid 
            FROM clienti 
            WHERE agenziaid = :valagenzia_id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':valagenzia_id' => $agenzia_id]);
    $utenti = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Errore nel recupero utenti: " . $e->getMessage());
}
// var_dump($utenti); // Debug: mostra gli utenti recuperati
// var_dump($_SESSION); // Debug: mostra la sessione corrente
?>

<div class="container mt-5">
    <div class="row">
        <h1 class="mb-4">Gestione Utenti</h1>
        <a href="export_utenti.php" class="btn btn-success mb-3">
            <i class="fas fa-file-csv"></i> Scarica CSV Utenti
        </a>
    </div>
    
    <table class="table table-striped table-bordered shadow-lg">
        <thead class="table-dark">
            <tr>
                <th><input type="checkbox" id="select-all"></th>
                <th>ID</th>
                <th>Username</th>
                <th>Email</th>
                <th>Telefono</th>
                <th>Primo Accesso</th>
                <th>Ultimo Accesso</th>
                <th>Stato</th>
                <th>Azioni</th>
            </tr>
        </thead>

        <tbody>
            <?php if ($utenti): ?>
                <?php foreach ($utenti as $utente): ?>
                    <?php if ($utente['playerid']): ?>
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="select-user" name="selected_users[]" value="<?php echo htmlspecialchars($utente['playerid']); ?>">
                            </td>
                            <td><?php echo htmlspecialchars($utente['id']); ?></td>
                            <td><?php echo htmlspecialchars($utente['playerid']); ?></td>
                            <td><?php echo htmlspecialchars($utente['email']); ?></td>
                            <td><?php echo htmlspecialchars($utente['telefono']) ?? '-'; ?></td>
                            <td><?php echo htmlspecialchars($utente['firstlogin']); ?></td>
                            <td><?php echo htmlspecialchars($utente['lastlogin']); ?></td>
                            <td>
                                <?php echo $utente['active'] == 1 
                                    ? '<span class="badge bg-success">Attivo</span>' 
                                    : '<span class="badge bg-danger">Disattivato</span>'; ?>
                            </td>
                            <td class="text-center">
                                <a href="new_notification_private.php?playerid=<?php echo urlencode($utente['playerid']); ?>" 
                                   class="btn btn-info btn-sm">
                                    <i class="fas fa-bell"></i>
                                </a>
                            </td>
                        </tr>

                    <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="9" class="text-center">Nessun utente trovato</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <!-- Bottone invio notifiche -->
    <div class="text-end mt-3">
        <button id="send-massive-notification" class="btn btn-primary" style="margin-bottom: 20px!important;">
            <i class="fas fa-paper-plane"></i> Invia agli Utenti selezionati
        </button>
    </div>
</div>

<script>
    document.getElementById('select-all').addEventListener('change', function () {
        document.querySelectorAll('.select-user').forEach(cb => cb.checked = this.checked);
    });

    document.getElementById('send-massive-notification').addEventListener('click', function () {
        const selected = Array.from(document.querySelectorAll('.select-user:checked'))
            .map(cb => encodeURIComponent(cb.value));

        if (selected.length === 0) {
            alert('Seleziona almeno un utente.');
            return;
        }

        const queryString = selected.map(id => 'playerid[]=' + id).join('&');
        window.location.href = 'new_notification_selected.php?' + queryString;
    });
</script>




<?php
require_once 'footer.php'; // Includo il footer
?>