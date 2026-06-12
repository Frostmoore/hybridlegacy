<?php
require_once 'head.php';
require_once 'nav.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['active'] != 1) {
    header("Location: login.php");
    exit();
}

$sqlAgenzia = "SELECT * FROM agenzie_new WHERE id = :agid";
$stmtAgenzia = $pdo->prepare($sqlAgenzia);
$stmtAgenzia->execute([':agid' => $_SESSION['agid']]);
$agenzia = $stmtAgenzia->fetch();

$playerid = $_GET['playerid'] ?? null;
if (!$playerid) {
    header("Location: utenti.php");
    exit();
}
?>

<div class="container mt-5">
    <h1 class="mb-4">Invia Notifica Privata</h1>

    <form id="notificationForm" enctype="multipart/form-data">
        <input type="hidden" name="playerid" value="<?php echo $playerid; ?>">
        <input type="hidden" name="agenziaid" value="<?php echo $_SESSION['agid']; ?>">

        <div class="mb-3">
            <label for="titolo" class="form-label">Titolo</label>
            <input type="text" class="form-control" id="titolo" name="titolo" required>
        </div>

        <div class="mb-3">
            <label for="testo" class="form-label">Testo</label>
            <textarea class="form-control" id="testo" name="testo" rows="4" required></textarea>
        </div>

        <div class="mb-3">
            <label for="media" class="form-label">Carica Immagine (facoltativo)</label>
            <input type="file" class="form-control" id="media" name="media" accept=".jpg,.jpeg,.png,.webp">
        </div>

        <div class="mb-3">
            <label for="link" class="form-label">Link (facoltativo)</label>
            <input type="url" class="form-control" id="link" name="link" pattern="https?://.*" placeholder="https://esempio.com">
        </div>

        <button type="submit" class="btn btn-primary w-100">Invia Notifica</button>
    </form>

    <div id="notificationMessage" class="mt-3 text-center"></div>
</div>

<script>
    $(document).ready(function () {
        $("#notificationForm").on("submit", function (event) {
            event.preventDefault();

            const formData = new FormData(this);

            $.ajax({
                url: "api/v1/send_notification_private.php",
                type: "POST",
                data: formData,
                processData: false,
                contentType: false,
                dataType: "json",
                success: function (response) {
                    if (response.success) {
                        $("#notificationMessage").html('<div class="alert alert-success">Notifica inviata con successo!</div>');
                        $("#notificationForm")[0].reset();
                    } else {
                        $("#notificationMessage").html('<div class="alert alert-danger">' + response.message + '</div>');
                    }
                },
                error: function () {
                    $("#notificationMessage").html('<div class="alert alert-danger">Errore di connessione. Riprova.</div>');
                }
            });
        });
    });
</script>

<?php require_once 'footer.php'; ?>