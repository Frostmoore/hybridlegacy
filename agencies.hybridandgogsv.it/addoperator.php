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
?>

<div class="container mt-5">
    <h1 class="mb-4">Aggiungi Operatore</h1>

    <form id="addOperatorForm">
        <div class="mb-3">
            <label for="username" class="form-label">Username</label>
            <input type="text" class="form-control" id="username" name="username" required>
        </div>

        <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <input type="email" class="form-control" id="email" name="email" required>
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input type="password" class="form-control" id="password" name="password" required>
        </div>

        <button type="submit" class="btn btn-primary w-100">Aggiungi Operatore</button>
    </form>

    <div id="operatorMessage" class="mt-3 text-center"></div>
</div>

<script>
    $(document).ready(function () {
        $("#addOperatorForm").on("submit", function (event) {
            event.preventDefault();
            
            var formData = $(this).serialize();

            $.ajax({
                url: "api/v1/addop.php",
                type: "POST",
                data: formData,
                dataType: "json",
                success: function (response) {
                    if (response.success) {
                        $("#operatorMessage").html('<div class="alert alert-success">Operatore aggiunto con successo!</div>');
                        $("#addOperatorForm")[0].reset();
                    } else {
                        $("#operatorMessage").html('<div class="alert alert-danger">' + response.message + '</div>');
                    }
                },
                error: function () {
                    $("#operatorMessage").html('<div class="alert alert-danger">Errore di connessione. Riprova.</div>');
                }
            });
        });
    });
</script>

<?php
require_once 'footer.php'; // Includo il footer
?>