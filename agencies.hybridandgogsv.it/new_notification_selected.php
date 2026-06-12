<?php
require_once 'head.php';
require_once 'nav.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) && $_SESSION['active'] != 1) {
    header("Location: login");
    exit();
}

$agenzia_id = $_SESSION['agid'];
$playerids = $_GET['playerid'] ?? [];

if (empty($playerids)) {
    echo '<div class="alert alert-danger">Nessun utente selezionato.</div>';
    require_once 'footer.php';
    exit();
}
?>

<div class="container mt-5">
    <h1 class="mb-4">Invia Notifica a Utenti Selezionati</h1>

    <form id="notification-form" enctype="multipart/form-data">
        <!-- Hidden playerid[] fields -->
        <?php foreach ($playerids as $pid): ?>
            <input type="hidden" name="playerid[]" value="<?php echo htmlspecialchars($pid); ?>">
        <?php endforeach; ?>

        <input type="hidden" name="agenziaid" value="<?php echo htmlspecialchars($agenzia_id); ?>">

        <div class="mb-3">
            <label for="titolo" class="form-label">Titolo Notifica</label>
            <input type="text" name="titolo" id="titolo" class="form-control" required>
        </div>

        <div class="mb-3">
            <label for="testo" class="form-label">Testo Notifica</label>
            <textarea name="testo" id="testo" class="form-control" rows="4" required></textarea>
        </div>

        <div class="mb-3">
            <label for="link" class="form-label">Link (opzionale)</label>
            <input type="url" name="link" id="link" class="form-control">
        </div>

        <div class="mb-3">
            <label for="media" class="form-label">Immagine (opzionale)</label>
            <input type="file" name="media" id="media" class="form-control" accept="image/png,image/jpeg,image/webp">
        </div>

        <button type="submit" class="btn btn-primary">
            <i class="fas fa-paper-plane"></i> Invia Notifiche
        </button>
    </form>
</div>

<script>
document.getElementById('notification-form').addEventListener('submit', function (e) {
    e.preventDefault();

    const form = e.target;
    const formData = new FormData(form);

    fetch('api/v1/send_notification_selected.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(response => {
        if (response.success) {
            alert('Notifica inviata con successo!');
            window.location.href = 'utenti.php';
        } else {
            alert('Errore: ' + (response.message || 'Errore sconosciuto'));
        }
    })
    .catch(err => {
        alert('Errore di rete o server.');
        console.error(err);
    });
});
</script>


<?php require_once 'footer.php'; ?>