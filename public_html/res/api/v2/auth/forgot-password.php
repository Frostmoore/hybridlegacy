<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('POST');

$b         = json_body();
$agency_id = (int)s($b['agency_id'] ?? '0');
$cf        = strtoupper(trim(s($b['cf'] ?? '')));

if ($agency_id <= 0 || $cf === '') {
    err('I campi agency_id e cf sono obbligatori.', 'VALIDATION_ERROR', 422);
}

// Cerca utente per CF + agenzia
$stmt = $con->prepare(
    "SELECT id, email, activation_token FROM clienti
     WHERE agenziaid = ? AND UPPER(cf) = ?
     LIMIT 1"
);
$stmt->bind_param('is', $agency_id, $cf);
$stmt->execute();
$user = stmt_fetch_assoc($stmt);
$stmt->close();

// Risposta generica per non rivelare se il CF esiste
if ($user === null) {
    ok(['message' => 'Se il codice fiscale è registrato, riceverai una email con le istruzioni.']);
}

// Recupera nome agenzia
$ag_stmt = $con->prepare("SELECT nome_agenzia FROM agenzie_new WHERE id = ? LIMIT 1");
$ag_stmt->bind_param('i', $agency_id);
$ag_stmt->execute();
$agency = stmt_fetch_assoc($ag_stmt);
$ag_stmt->close();

$agency_name  = $agency ? s($agency['nome_agenzia']) : 'la tua agenzia';
$user_id      = (int)$user['id'];
$token        = s($user['activation_token']);
$reset_url    = 'https://www.hybridandgogsv.it/cambiapassword.php'
    . '?a=' . urlencode((string)$user_id)
    . '&b=' . urlencode($token)
    . '&c=' . urlencode((string)$agency_id);

try {
    $mail = make_mailer($agency_name);
    $mail->addAddress(s($user['email']));
    $mail->Subject = 'Reimposta la tua password su ' . $agency_name;
    $mail->Body    = '<h2>Richiesta di reimpostazione password</h2>'
        . '<p>Abbiamo ricevuto una richiesta di reimpostazione password. '
        . 'Se non sei stato tu, ignora questa email.</p>'
        . '<p><a href="' . $reset_url . '">Reimposta la tua password</a></p>';
    $mail->AltBody = "Reimposta la tua password: $reset_url";
    $mail->send();
} catch (\Throwable $e) {
    err('Impossibile inviare l\'email. Riprova più tardi.', 'MAIL_ERROR', 500);
}

ok(['message' => 'Se il codice fiscale è registrato, riceverai una email con le istruzioni.']);
