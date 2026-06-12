<?php
require_once 'head.php';
require_once 'nav.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Controllo se l'utente è autenticato
if (!isset($_SESSION['user_id']) || $_SESSION['active'] != 1) {
    header("Location: login.php");
    exit();
}

// Recupera agid (che corrisponde all'id dell'agenzia) dal DB in base all'user_id
$agidQuery = $pdo->prepare("SELECT agid FROM operatori WHERE id = :uid");
$agidQuery->execute([':uid' => $_SESSION['user_id']]);
$agRow = $agidQuery->fetch(PDO::FETCH_ASSOC);
$agid = $agRow['agid'] ?? null;
?>

<div class="container mt-5">
    <h1 class="mb-4">Invia Notifica a Tutti</h1>

    <form id="notificationForm" enctype="multipart/form-data">
        <input type="hidden" name="agenziaid" value="<?= htmlspecialchars($agid) ?>">

        <div class="mb-3">
            <label for="titolo" class="form-label">Titolo</label>
            <input type="text" class="form-control" id="titolo" name="titolo" required>
        </div>

        <div class="mb-3">
            <label for="testo" class="form-label">Testo</label>
            <textarea class="form-control" id="testo" name="testo" rows="4" required></textarea>
        </div>

        <div class="mb-3">
            <label for="data_scadenza" class="form-label">Data di Scadenza</label>
            <input type="date" class="form-control" id="data_scadenza" name="data_scadenza" required>
        </div>
        <div class="mb-3">
            <label for="ora_scadenza" class="form-label">Ora di Scadenza</label>
            <input type="time" class="form-control" id="ora_scadenza" name="ora_scadenza" required step="60">
            <div class="form-text">I secondi saranno automaticamente impostati a :00.</div>
        </div>

        <div class="mb-3">
            <label for="notifica_immagine" class="form-label">Immagine Notifica</label>
            <input type="file" class="form-control" id="notifica_immagine" name="notifica_immagine" accept="image/png, image/jpeg, image/webp">
            <div class="form-text">Formati consentiti: .jpg, .jpeg, .png, .webp</div>
        </div>

        <div class="mb-3">
            <label for="link" class="form-label">Link</label>
            <input type="url" class="form-control" id="link" name="link" pattern="https?://.*" placeholder="https://esempio.com">
        </div>

        <button type="submit" class="btn btn-primary w-100">Invia Notifica a Tutti</button>
    </form>

    <div id="notificationMessage" class="mt-3 text-center"></div>
</div>

<script>
$(document).ready(function () {
    $("#notificationForm").on("submit", function (event) {
        event.preventDefault();

        const formElement = this;
        const formData = new FormData(formElement);

        const testo = formData.get("testo")?.trim() ?? '';
        const data = $("#data_scadenza").val();
        const ora = $("#ora_scadenza").val();

        if (!testo || !data || !ora) {
            $("#notificationMessage").html('<div class="alert alert-danger">Testo, data e ora di scadenza sono obbligatori.</div>');
            return;
        }

        // Format: "YYYY-MM-DD HH:MM:00"
        let scadenzaFormatted = `${data} ${ora}:00`;

        formData.set("notifica_scadenza", scadenzaFormatted);

        // Se vuoi, elimina i campi separati (opzionale)
        // formData.delete("data_scadenza");
        // formData.delete("ora_scadenza");

        $.ajax({
            url: "api/v1/send_notification_all.php",
            type: "POST",
            data: formData,
            contentType: false,
            processData: false,
            dataType: "json",
            success: function (response) {
                if (response.success) {
                    $("#notificationMessage").html('<div class="alert alert-success">Notifica inviata!</div>');
                    formElement.reset();
                } else {
                    $("#notificationMessage").html('<div class="alert alert-danger">' + response.message + '</div>');
                }
            },
            error: function () {
                $("#notificationMessage").html('<div class="alert alert-danger">Errore di comunicazione con il server.</div>');
            }
        });
    });
});
</script>

<?php require_once 'footer.php'; ?>