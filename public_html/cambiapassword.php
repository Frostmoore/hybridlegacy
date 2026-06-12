<?php
include 'res/conn.php';

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

$id_utente = (int) ($_GET['a'] ?? 0);
$token_registrazione = $_GET['b'] ?? '';
$id_agenzia = (int) ($_GET['c'] ?? 0);

$utente_selezionato = array();
$sql_fetch_utente = "SELECT * FROM `clienti` WHERE id = $id_utente";
$result_fetch_utente = $con->query($sql_fetch_utente);
if ($result_fetch_utente->num_rows > 0) {
    while ($row_fetch_utente = $result_fetch_utente->fetch_assoc()) {
        array_push($utente_selezionato, $row_fetch_utente);
    }
}

?>
<!DOCTYPE html>

<html>

<head>

    <meta charset="utf-8">

    <title>Reset Password</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="res/style.css" rel="stylesheet" type="text/css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4"
        crossorigin="anonymous"></script>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>

    <style>
        .titolo {
            text-align: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 1.5em;
            font-weight: bold;
            margin-bottom: 15px;
        }

        .super-container {
            display: flex;
            flex-direction: column;
            justify-items: center;
            align-items: center;
            justify-content: center;
            align-content: center;
            height: 500px;
        }

        .container {
            max-width: 500px;
        }

        .paragrafo {
            text-align: center;
            margin-top: 15px;
        }

        .bottone {
            background-color: green;
            color: white;
            padding-top: 10px;
            padding-right: 30px;
            padding-bottom: 10px;
            padding-left: 30px;
            width: 100%;
            text-align: center;
            margin-top: 20px;
            border: none;
        }

        .bottone:hover {
            background-color: #007000;
        }

        body {
            background-color: white;
        }

        .hide {
            display: none;
        }

        #message {
            border: 1px solid red;
            background-color: lightcoral;
            padding-top: 20px;
            padding-bottom: 20px;
            padding-left: 20px;
            padding-right: 20px;
            margin-top: 50px;
        }

        label {
            text-align: left !important;
            font-weight: 500;
        }

        .immagine {
            margin: auto;
        }

        .img-container {
            text-align: center;
        }
    </style>

</head>

<body>
    <div class="super-container">
        <div class="container">
            <div class="ciao" id="form-container">
                <h2 class="titolo">Reimpostazione Password</h2>
                <p class="paragrafo">Compila il form di seguito per reimpostare la tua Password</p>
                <form action="" id="form-reimposta" class="form">
                    <div class="form-group">
                        <label for="inputPassword1">Password</label>
                        <input type="password" class="form-control" id="inputPassword" placeholder="Password"
                            name="password">
                    </div>
                    <div class="form-group">
                        <label for="ripetiPassword1">Ripeti Password</label>
                        <input type="password" class="form-control" id="ripetiPassword" placeholder="Ripeti Password">
                    </div>
                    <div id="bottone" class="bottone">INVIA</div>
                </form>
            </div>
        </div>

        <div id="message" class="hide"></div>

        <div id="success" class="hide">
            <h2 class="titolo">Complimenti!</h2>
            <div class="img-container"><img src="res/success.gif" width="150" class="immagine" /></div>
            <p class="paragrafo">Hai reimpostato con successo la tua Password. Potrai accedere al tuo profilo
                direttamente dall'app.</p>
            <div id="bottone_success" class="bottone">HO CAPITO</div>
        </div>

        <div id="error" class="hide">
            <h2 class="titolo">Attenzione!</h2>
            <div class="img-container"><img src="res/error.gif" width="150" class="immagine" /></div>
            <p class="paragrafo">Si è verificato un errore. Riprova più tardi o contatta la tua Agenzia.</p>
            <div id="bottone_error" class="bottone">HO CAPITO</div>
        </div>

        <div id="wait" class="hide">
            <h2 class="titolo">Reimpostazione in corso...</h2>
            <div class="img-container"><img src="res/loading.gif" width="150" class="immagine" /></div>
        </div>

    </div>
</body>

<script type="text/javascript">
    var bottone = $("#bottone");
    var success = $("#success");
    var error = $("#error");
    var wait = $("#wait");
    var message = $("#message");
    var bottone_success = $("#bottone_success");
    var bottone_error = $("#bottone_error");
    var inputPassword = $("#inputPassword");
    var ripetiPassword = $("#ripetiPassword");
    var container = $("#form-container");
    var regex = new RegExp("^(?=.*?[0-9])(?=.*?[A-Z])(?=.*?[#?!@$%^&*\\-_]).{8,}$");
    bottone.click(function () {
        console.log('vai');
        if (inputPassword.val() != ripetiPassword.val()) {
            message.html("<p><strong>Attenzione!</strong> Le password non combaciano</p>")
            message.show();
        } else {
            if (!regex.test(inputPassword.val())) {
                message.html("<p><strong>Attenzione!</strong> La password deve essere lunga minimo 8 caratteri e contenere almeno:<br>- Una lettera Maiuscola<br>- Una lettera Minuscola<br>- Un Numero<br>- Un Carattere Speciale (@ \$ ! % * ? &)</p>");
                message.show();
            } else {
                var dati = { id: '<?= $id_utente ?>', nuova_password: inputPassword.val(), id_agenzia: '<?= $id_agenzia ?>' }
                var url = "res/userpasswordhandler.php";
                container.hide();
                wait.show();
                console.log(JSON.stringify(dati));
                $.ajax({
                    url: url,
                    type: "POST",
                    data: {
                        json: JSON.stringify(dati)
                    },
                    dataType: 'json',
                    complete: function (data) {
                        if (data.responseText == 'success') {
                            wait.hide();
                            success.show();
                        } else {
                            wait.hide();
                            error.show();
                        }
                    }
                });
            }
        }
    });

    bottone_error.click(function () {
        window.location.replace("https://www.google.it");
    });
    bottone_success.click(function () {
        window.location.replace("https://www.google.it");
    });
</script>