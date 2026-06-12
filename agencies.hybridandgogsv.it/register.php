<?php
require_once 'head.php'; // Includo head.php (che include db.php, jQuery e Bootstrap)
require_once 'nav.php'; // Includo la navbar
?>

    <div class="page-content">
        <div class="col-4">
            <div class="card shadow-lg">
                <div class="card-body">
                    <h3 class="text-center mb-4">Registrati</h3>
                    <form id="registerForm">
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
                        <button type="submit" class="btn btn-success w-100">Registrati</button>
                    </form>
                    <div id="registerMessage" class="mt-3 text-center"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            $("#registerForm").on("submit", function(e) {
                e.preventDefault();

                var username = $("#username").val();
                var email = $("#email").val();
                var password = $("#password").val();

                $.ajax({
                    url: "api/v1/reg.php",
                    type: "POST",
                    data: { username: username, email: email, password: password },
                    dataType: "json",
                    success: function(response) {
                        if (response.success) {
                            $("#registerMessage").html('<div class="alert alert-success">Registrazione completata! Reindirizzamento...</div>');
                            setTimeout(function() {
                                window.location.href = "login.php";
                            }, 2000);
                        } else {
                            $("#registerMessage").html('<div class="alert alert-danger">' + response.message + '</div>');
                        }
                    },
                    error: function() {
                        $("#registerMessage").html('<div class="alert alert-danger">Errore di connessione. Riprova.</div>');
                    }
                });
            });
        });
    </script>

<?php
require_once 'footer.php'; // Includo il footer
?>