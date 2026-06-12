<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: index.html');
    exit;
}
include_once "res/fetchagenzie.php";

?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Home Page</title>
    <link href="res/style.css" rel="stylesheet" type="text/css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css" integrity="sha512-xh6O/CkQoPOWDdYTDqeRdPCVd1SpvCA9XXcUnZS2FmJNp1coAFzvtCN9BmamE+4aHK8yyUHUSCcJHgXloTyT2A==" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/css/bootstrap.min.css" integrity="sha384-ggOyR0iXCbMQv3Xipma34MD+dH/1fQ784/j6cY/iJTQUOhcWr7x9JvoRxT2MZw1T" crossorigin="anonymous">

    <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/popper.js@1.14.7/dist/umd/popper.min.js" integrity="sha384-UO2eT0CpHqdSJQ6hJty5KVphtPhzWj9WO1clHTMGa3JDZwrnQq4sF86dIHNDz0W1" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/js/bootstrap.min.js" integrity="sha384-JjSmVgyd0p3pXB1rRibZUAYoIIy6OrQ6VrjIEaFf/nJGzIxFDsf4x0xIM+B07jRM" crossorigin="anonymous"></script>
</head>

<body class="loggedin">
    <nav class="navtop">
        <div>
            <h1>Hybrid&Go - Notifiche</h1>
            <a href="#"><?= $_SESSION['name']; ?></a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i>Logout</a>
        </div>
    </nav>
    <div class="page">
        <h1>Notifiche</h1>
    </div>
    <div class="container-age">

        <div class="container mt-5">
        <h1>Invia una Notifica</h1>
        <form id="notificationForm">
            <!-- Select Gruppo Utenti -->
            <div class="mb-3">
                <label for="userGroup" class="form-label">Seleziona il Gruppo di Utenti</label>
                <select class="form-select" id="userGroup" name="userGroup" required>
                    <option value="" disabled selected>Seleziona un gruppo...</option>
                    <option value="iscritti">Iscritti</option>
                    <option value="nonIscritti">Non Iscritti</option>
                </select>
            </div>

            <!-- Titolo della Notifica -->
            <div class="mb-3">
                <label for="notificationTitle" class="form-label">Titolo della Notifica</label>
                <input type="text" class="form-control" id="notificationTitle" name="notificationTitle" placeholder="Inserisci il titolo" required>
            </div>

            <!-- Testo della Notifica -->
            <div class="mb-3">
                <label for="notificationText" class="form-label">Testo della Notifica</label>
                <textarea class="form-control" id="notificationText" name="notificationText" rows="4" placeholder="Scrivi il testo della notifica" required></textarea>
            </div>

            <!-- Link opzionale -->
            <div class="mb-3">
                <label for="notificationLink" class="form-label">Link (opzionale)</label>
                <input type="url" class="form-control" id="notificationLink" name="notificationLink" placeholder="https://esempio.com">
            </div>

            <!-- Immagine opzionale -->
            <div class="mb-3">
                <label for="notificationImage" class="form-label">Immagine (opzionale)</label>
                <input type="file" class="form-control" id="notificationImage" name="notificationImage" accept="image/*">
            </div>

            <!-- Pulsante di Invio -->
            <button type="button" class="btn btn-primary" id="submitNotification">Invia Notifica</button>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('submitNotification').addEventListener('click', function() {
            // Raccogli i dati dal form
            const userGroup = document.getElementById('userGroup').value;
            const notificationTitle = document.getElementById('notificationTitle').value;
            const notificationText = document.getElementById('notificationText').value;
            const notificationLink = document.getElementById('notificationLink').value;
            const notificationImage = document.getElementById('notificationImage').files[0];

            // Verifica che i campi obbligatori siano compilati
            if (!userGroup) {
                alert('Seleziona un gruppo di utenti.');
                return;
            }

            if (!notificationTitle) {
                alert('Inserisci il titolo della notifica.');
                return;
            }

            if (!notificationText) {
                alert('Inserisci il testo della notifica.');
                return;
            }

            // Crea un oggetto FormData per includere i dati
            const formData = new FormData();
            formData.append('userGroup', userGroup);
            formData.append('notificationTitle', notificationTitle);
            formData.append('notificationText', notificationText);
            if (notificationLink) {
                formData.append('notificationLink', notificationLink);
            }
            if (notificationImage) {
                formData.append('notificationImage', notificationImage);
            }

            // Invia i dati all'API utilizzando AJAX
            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'res/api/v1/notify.php', true);
            xhr.onload = function() {
                if (xhr.status === 200) {
                    const response = JSON.parse(xhr.responseText);
                    alert('Notifica inviata con successo!');
                } else {
                    alert('Si è verificato un errore durante l\'invio della notifica.');
                    console.error('Errore:', xhr.responseText);
                }
            };
            xhr.onerror = function() {
                alert('Errore di rete. Riprova più tardi.');
            };
            xhr.send(formData);
        });
    </script>
    </div>
</body>

</html>