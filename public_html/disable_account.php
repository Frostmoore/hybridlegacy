<?php
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(0);
include_once 'res/conn.php';

// Se il form è stato inviato
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    

    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    if (!$email) {
        echo "Inserisci un indirizzo email valido.";
        exit;
    }
    
    // Controlla se l'email esiste nella tabella clienti (opzionale)
    $stmt = $con->prepare("SELECT id FROM clienti WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();
    $cliente_exists = $stmt->num_rows > 0;
    $stmt->close();

    if (!$cliente_exists) {
        echo "Nessun account associato a questa email.";
        exit;
    }
    
    // Genera un token casuale e la data di scadenza (60 minuti)
    $token = bin2hex(random_bytes(16));
    $expiration = date('Y-m-d H:i:s', time() + 3600);
    
    // Inserisci la richiesta di cancellazione in una tabella dedicata
    // Assicurati che la tabella `delete_requests` esista con le colonne: id, email, token, expiration
    $stmt = $con->prepare("INSERT INTO delete_requests (email, token, expiration) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $email, $token, $expiration);
    $stmt->execute();
    $stmt->close();
    
    // Componi il link per il reset
    // Sostituisci "http://tuodominio.com" con il dominio corretto
    $link = "https://hybridandgogsv.it/remove_account.php?token=" . $token;
    
    // Componi l'email
    $subject = "Conferma richiesta cancellazione account";
    $message = "Clicca sul seguente link per confermare la cancellazione del tuo account (valido per 60 minuti):\n\n" . $link;
    $headers = "From: no-reply@tuodominio.com\r\n";
    
    // Invia l'email
    if (mail($email, $subject, $message, $headers)) {
        echo "Ti è stata inviata un'email con le istruzioni per cancellare il tuo account.";
    } else {
        echo "Errore durante l'invio dell'email. Riprova.";
    }
    
    exit;
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Richiesta cancellazione account</title>
</head>
<body>
    <h1>Cancella il tuo account</h1>
    <form method="post" action="disable_account.php">
        <label for="email">Inserisci la tua email:</label><br>
        <input type="email" id="email" name="email" required><br><br>
        <button type="submit">Invia richiesta</button>
    </form>
</body>
</html>
