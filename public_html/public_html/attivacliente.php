<?php
include 'res/conn.php';

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

$id_utente = (int) ($_GET['a'] ?? 0);
$token_registrazione = $_GET['b'] ?? '';

$utente_selezionato = array();
$sql_fetch_utente = "SELECT * FROM `clienti` WHERE id = $id_utente";
$result_fetch_utente = $con->query($sql_fetch_utente);
if ($result_fetch_utente->num_rows > 0) {
    while ($row_fetch_utente = $result_fetch_utente->fetch_assoc()) {
        array_push($utente_selezionato, $row_fetch_utente);
    }
}

if (isset($utente_selezionato[0]) && $utente_selezionato[0]['active'] == 0) {
    if ($utente_selezionato[0]['activation_token'] == $token_registrazione) {
        $sql_update_utente = "UPDATE `clienti` SET `active` = 1 WHERE id = $id_utente";
        if ($con->query($sql_update_utente) === TRUE) {
            $activation = 'success';
        } else {
            $activation = 'fail';
        }
    } else {
        $activation = 'token';
    }
} elseif (isset($utente_selezionato[0])) {
    $activation = 'active';
} else {
    $activation = 'fail';
}

switch ($activation) {
    case 'success':
        $title = "Hai attivato con successo il tuo account!";
        $text = "Ora potrai iniziare a navigare le funzioni avanzate dell'app.";
        break;
    case 'fail':
        $title = "Si è verificato un errore!";
        $text = "Riprova più tardi. Se il problema persiste, contatta un amministratore.";
        break;
    case 'active':
        $title = "Il tuo account è già attivo!";
        $text = "Puoi già usufruire delle funzioni avanzate dell'app.";
        break;
    case 'token':
        $title = "Il tuo Link di Attivazione è scaduto!";
        $text = "Te ne verrà inviato uno nuovo quando tenterai di effettuare nuovamente l'accesso all'app.";
    default:
        $title = "Si è verificato un errore!";
        $text = "Riprova più tardi. Se il problema persiste, contatta un amministratore.";
        break;
}

?>
<!DOCTYPE html>

<html>

<head>

    <meta charset="utf-8">

    <title>Attivazione Account</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="res/style.css" rel="stylesheet" type="text/css">
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>

    <style>
        .titolo {
            text-align: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 1.5em;
            font-weight: bold;
        }

        .super-container {
            display: flex;
            justify-items: center;
            align-items: center;
            justify-content: center;
            align-content: center;
            height: 100vh;
        }

        .container {
            max-width: 500px;
        }

        .paragrafo {
            text-align: center;
            margin-top: 30px;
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
        }

        .bottone:hover {
            background-color: #007000;
        }

        body {
            background-color: white;
        }
    </style>

</head>

<body>
    <div class="super-container">
        <div class="container">
            <h2 class="titolo"><?= $title ?></h2>
            <p class="paragrafo"><?= $text ?></p>
            <div class="bottone" id="bottone">HO CAPITO</div>
        </div>
    </div>
</body>

<script>
    var bottone = $("#bottone");
    bottone.click(function () {
        window.location.href = "https://www.google.it";
    });
</script>