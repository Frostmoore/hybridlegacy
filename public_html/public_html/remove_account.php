<?php
// Configurazione database
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
include_once 'res/conn.php';
$dsn  = "mysql:host=$DATABASE_HOST;dbname=$DATABASE_NAME;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $DATABASE_USER, $DATABASE_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die("Errore di connessione: " . $e->getMessage());
}

// Verifica il token dalla query string
$token = isset($_GET['token']) ? $_GET['token'] : '';
if (!$token) {
    die("Token non valido.");
}

// Controlla se esiste una richiesta di cancellazione con questo token e che non sia scaduta
$stmt = $pdo->prepare("SELECT * FROM delete_requests WHERE token = ?");
$stmt->execute([$token]);
$request = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$request) {
    die("Richiesta non trovata o già utilizzata.");
}

if (strtotime($request['expiration']) < time()) {
    die("Il link è scaduto.");
}

$delacHead = '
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
';
$delacHead .= '
<div class="delac-body">
<div class="delac-container">
    <div class="delac-head">
        <h1>Eliminazione Definitiva Account</h1>
    </div>
';
$delacFoot = '
</div>
</div>
</body>
</html>
';

// Se il form di login è stato inviato
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    
    if (!$email || !$password) {
        $delacContent = '
            <div class="delac-intro">
                <p>Il modulo non è stato compilato correttamente.</p>
                <p><strong style="color:#a80000!important;">Attenzione:</strong> Torna indietro e inserisci e-mail e password.</p>
            </div>
        ';
        echo $delacHead . $delacContent . $delacFoot;
        exit;
    }
    
    // Verifica le credenziali contro la tabella clienti
    $stmt = $pdo->prepare("SELECT * FROM clienti WHERE email = ?");
    $stmt->execute([$email]);
    $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$cliente) {
        $delacContent = '
            <div class="delac-intro">
                <p><strong>Credenziali errate.</strong></p>
                <p><strong style="color:#a80000!important;">Attenzione:</strong> Le credenziali che hai inserito non sono corrette.</p>
            </div>
        ';
        echo $delacHead . $delacContent . $delacFoot;
        exit;
    }
    
    // Supponendo che le password siano salvate con password_hash()
    if (!password_verify($password, $cliente['password'])) {
        $delacContent = '
            <div class="delac-intro">
                <p><strong>Credenziali errate.</strong></p>
                <p><strong style="color:#a80000!important;">Attenzione:</strong> Le credenziali che hai inserito non sono corrette.</p>
            </div>
        ';
        echo $delacHead . $delacContent . $delacFoot;
        exit;
    }
    
    // Le credenziali sono corrette, procedi con la cancellazione dell'account
    $stmt = $pdo->prepare("DELETE FROM clienti WHERE email = ?");
    $stmt->execute([$email]);
    
    // Rimuovi la richiesta di cancellazione
    $stmt = $pdo->prepare("DELETE FROM delete_requests WHERE token = ?");
    $stmt->execute([$token]);

    $delacContent = '
        <div class="delac-intro">
            <p><strong>Account correttamente rimosso.</strong></p>
            <p><strong style="color:#a80000!important;">Attenzione:</strong> Il tuo account è stato rimosso e, con esso, tutte le informazioni che erano salvate sui nostri sistemi. Non esiste alcun modo per recuperarle.</p>
        </div>
    ';
    echo $delacHead . $delacContent . $delacFoot;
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
                    <h1>Eliminazione Definitiva Account</h1>
                </div>
                <div class="delac-intro">
                    <p>Accedi al tuo account per verificarne la proprietà.</p>
                    <p><i>Tutte le tue informazioni verranno immediatamente rimosse dai nostri sistemi.</i></p>
                    <p><strong style="color:#a80000!important;">Attenzione:</strong> Questa operazione è irreversibile e non potrà essere annullata.</p>
                </div>
                <div class="delac-form-container">
                    <form method="post" action="remove_account.php?token=<?php echo htmlspecialchars($token); ?>">
                        <div class="delac-padding">
                            <label for="email">Email:</label><br>
                            <input type="email" class="form-control" id="email" name="email" required><br>
                            
                            <label for="password">Password:</label><br>
                            <input type="password" class="form-control" id="password" name="password" required><br><br>
                        </div>
                        <button type="submit" class="form-control btn btn-primary delac-button">Conferma cancellazione</button>
                    </form>
                </div>
            </div>
        </div>
    </body>
</html>