<?php
require_once 'head.php'; // Includo head.php (che include db.php, jQuery e Bootstrap)
require_once 'nav.php'; // Includo la navbar
?>

    <div class="page-content">
            <div class="col-4">
                <div class="card shadow-lg">
                    <div class="card-body">
                        <h3 class="text-center mb-4">Accedi</h3>
                        <form id="loginForm">
                            <div class="mb-3">
                                <label for="username" class="form-label">Email / Username</label>
                                <input type="text" class="form-control" id="username" name="username" required>
                            </div>
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Login</button>
                        </form>
                        <div id="loginMessage" class="mt-3 text-center"></div>
                    </div>
                </div>
            </div>
    </div>

    <script>
        $(document).ready(function() {
            $("#loginForm").on("submit", function(e) {
                e.preventDefault();

                var username = $("#username").val();
                var password = $("#password").val();

                $.ajax({
                    url: "https://agencies.hybridandgogsv.it/api/v1/log.php",
                    type: "POST",
                    data: { username: username, password: password },
                    dataType: "json",
                    success: function(response) {
                        if (response.success) {
                            $("#loginMessage").html('<div class="alert alert-success">Login riuscito! Reindirizzamento...</div>');
                            setTimeout(function() {
                                window.location.href = "home.php";
                            }, 2000);
                        } else {
                            $("#loginMessage").html('<div class="alert alert-danger">' + response.message + '</div>');
                        }
                    },
                    error: function() {
                        $("#loginMessage").html('<div class="alert alert-danger">Errore di connessione. Riprova.</div>');
                    }
                });
            });
        });
    </script>
<?php
require_once 'footer.php'; // Includo il footer
?>