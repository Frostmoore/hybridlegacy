<?php
// Configurazione database
include_once 'res/conn.php';
$dsn  = "mysql:host=$DATABASE_HOST;dbname=$DATABASE_NAME;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $DATABASE_USER, $DATABASE_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die("Errore di connessione: " . $e->getMessage());
}

// Se il form è stato inviato
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    if (!$email) {
        echo "Inserisci un indirizzo email valido.";
        exit;
    }
    
    // Controlla se l'email esiste nella tabella clienti (opzionale)
    $stmt = $pdo->prepare("SELECT * FROM clienti WHERE email = ?");
    $stmt->execute([$email]);
    $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$cliente) {
        echo "Nessun account associato a questa email.";
        exit;
    }
    
    // Genera un token casuale e la data di scadenza (60 minuti)
    $token = bin2hex(random_bytes(16));
    $expiration = date('Y-m-d H:i:s', time() + 3600);
    
    // Inserisci la richiesta di cancellazione in una tabella dedicata
    // Assicurati che la tabella `delete_requests` esista con le colonne: id, email, token, expiration
    $stmt = $pdo->prepare("INSERT INTO delete_requests (email, token, expiration) VALUES (?, ?, ?)");
    $stmt->execute([$email, $token, $expiration]);
    
    // Componi il link per il reset
    // Sostituisci "http://tuodominio.com" con il dominio corretto
    $link = "https://hybridandgogsv.it/remove_account.php?token=" . $token;
    
    // Componi l'email
    $subject = "Conferma richiesta cancellazione account";
    $message = "Clicca sul seguente link per confermare la cancellazione del tuo account (valido per 60 minuti):\n\n" . $link;
    $headers = "From: no-reply@gsvdigitalsolution.it\r\n";
    
    // Invia l'email
    if (mail($email, $subject, $message, $headers)) {
        $bodyContent = '
        <!DOCTYPE html>
            <html lang="it">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0" />
                <link href="res/style.css" rel="stylesheet" type="text/css">
                <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css" integrity="sha512-xh6O/CkQoPOWDdYTDqeRdPCVd1SpvCA9XXcUnZS2FmJNp1coAFzvtCN9BmamE+4aHK8yyUHUSCcJHgXloTyT2A==" crossorigin="anonymous" referrerpolicy="no-referrer">
                <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/css/bootstrap.min.css" integrity="sha384-ggOyR0iXCbMQv3Xipma34MD+dH/1fQ784/j6cY/iJTQUOhcWr7x9JvoRxT2MZw1T" crossorigin="anonymous">

                <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous"></script>
                <script src="https://cdn.jsdelivr.net/npm/popper.js@1.14.7/dist/umd/popper.min.js" integrity="sha384-UO2eT0CpHqdSJQ6hJty5KVphtPhzWj9WO1clHTMGa3JDZwrnQq4sF86dIHNDz0W1" crossorigin="anonymous"></script>
                <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/js/bootstrap.min.js" integrity="sha384-JjSmVgyd0p3pXB1rRibZUAYoIIy6OrQ6VrjIEaFf/nJGzIxFDsf4x0xIM+B07jRM" crossorigin="anonymous"></script>
                <title>Richiesta cancellazione account</title>
            </head>
            <body>
                <div class="delac-body">
                <div class="delac-container">
                    <div class="delac-head">
                        <h1>Elimina il tuo account</h1>
                    </div>
        ';
        $bodyContent .= "
        <div class='delac-intro'>
            <h2>Richiesta inviata con successo</h2>
            <p>Ti è stata inviata un'email con le istruzioni per rimuovere il tuo account. Il link che dovrai seguire sarà valido per 60 minuti, assicurati di controllare nella posta indesiderata</p>
        </div>
        ";
        $bodyContent .= '
        </div>
            </div>
            </body>
            </html>
        ';
        echo $bodyContent;
    } else {
        $bodyContent = '
        <!DOCTYPE html>
            <html lang="it">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0" />
                <link href="res/style.css" rel="stylesheet" type="text/css">
                <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css" integrity="sha512-xh6O/CkQoPOWDdYTDqeRdPCVd1SpvCA9XXcUnZS2FmJNp1coAFzvtCN9BmamE+4aHK8yyUHUSCcJHgXloTyT2A==" crossorigin="anonymous" referrerpolicy="no-referrer">
                <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/css/bootstrap.min.css" integrity="sha384-ggOyR0iXCbMQv3Xipma34MD+dH/1fQ784/j6cY/iJTQUOhcWr7x9JvoRxT2MZw1T" crossorigin="anonymous">

                <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous"></script>
                <script src="https://cdn.jsdelivr.net/npm/popper.js@1.14.7/dist/umd/popper.min.js" integrity="sha384-UO2eT0CpHqdSJQ6hJty5KVphtPhzWj9WO1clHTMGa3JDZwrnQq4sF86dIHNDz0W1" crossorigin="anonymous"></script>
                <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/js/bootstrap.min.js" integrity="sha384-JjSmVgyd0p3pXB1rRibZUAYoIIy6OrQ6VrjIEaFf/nJGzIxFDsf4x0xIM+B07jRM" crossorigin="anonymous"></script>
                <title>Richiesta cancellazione account</title>
            </head>
            <body>
                <div class="delac-body">
                <div class="delac-container">
                    <div class="delac-head">
                        <h1>Elimina il tuo account</h1>
                    </div>
        ';
        $bodyContent .= "
        <div class='delac-intro'>
            <h2>Errore nell'invio della richiesta!</h2>
            <p><strong>ATTENZIONE!</strong></p>
            <p>Si è verificato un errore nell'invio della richiesta di rimozione del tuo account. Contatta l'indirizzo <a href='mailto:system@gsvdigitalsolution.it'>system@gsvdigitalsolution.it</a> o riprova più tardi.</p>
        </div>
        ";
        $bodyContent .= '
        </div>
            </div>
            </body>
            </html>
        ';
        echo $bodyContent;
    }
    
    exit;
}
?>

<!DOCTYPE html>
<html lang="it">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <link href="res/style.css" rel="stylesheet" type="text/css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css" integrity="sha512-xh6O/CkQoPOWDdYTDqeRdPCVd1SpvCA9XXcUnZS2FmJNp1coAFzvtCN9BmamE+4aHK8yyUHUSCcJHgXloTyT2A==" crossorigin="anonymous" referrerpolicy="no-referrer">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/css/bootstrap.min.css" integrity="sha384-ggOyR0iXCbMQv3Xipma34MD+dH/1fQ784/j6cY/iJTQUOhcWr7x9JvoRxT2MZw1T" crossorigin="anonymous">

        <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous"></script>
        <script src="https://cdn.jsdelivr.net/npm/popper.js@1.14.7/dist/umd/popper.min.js" integrity="sha384-UO2eT0CpHqdSJQ6hJty5KVphtPhzWj9WO1clHTMGa3JDZwrnQq4sF86dIHNDz0W1" crossorigin="anonymous"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/js/bootstrap.min.js" integrity="sha384-JjSmVgyd0p3pXB1rRibZUAYoIIy6OrQ6VrjIEaFf/nJGzIxFDsf4x0xIM+B07jRM" crossorigin="anonymous"></script>
        <title>Richiesta cancellazione account</title>
    </head>
    <body>
        <div class="delac-body">
            <div class="delac-container">
                <div class="delac-head">
                    <h1>Elimina il tuo account</h1>
                </div>
                <div class="delac-intro">
                    <p>Se desideri eliminare il tuo account, inserisci l'indirizzo e-mail associato a quest'ultimo e ti invieremo un'e-mail con le istruzioni per procedere.</p>
                    <p><i>Assicurati di controllare anche nella cartella della posta indesiderata.</i></p>
                    <p><strong style="color:#a80000!important;">Attenzione:</strong> Questa operazione è irreversibile e non potrà essere annullata.</p>
                </div>
                <div class="delac-form-container">
                    <form method="post" action="delete_account.php">
                        <div class="delac-padding">
                            <label for="email">Inserisci il tuo indirizzo e-mail:</label><br>
                            <input type="email" class="form-control" id="email" name="email" required><br><br>
                        </div>
                        <button type="submit" class="form-control btn btn-primary delac-button">Invia richiesta</button>
                    </form>
                </div>
            </div>
        </div>
    </body>
</html>