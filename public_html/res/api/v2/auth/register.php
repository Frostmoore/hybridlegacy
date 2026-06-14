<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

use PHPMailer\PHPMailer\Exception;

require_method('POST');

$b = json_body();

$agency_id  = s($b['agency_id']  ?? '');
$username   = trim(s($b['username']  ?? ''));
$password   = s($b['password']   ?? '');
$email      = normalize_email(s($b['email'] ?? ''));
$nome       = trim(s($b['nome']       ?? ''));
$cognome    = trim(s($b['cognome']    ?? ''));
$cf         = strtoupper(trim(s($b['cf'] ?? '')));
$telefono   = s($b['telefono']    ?? '');
$ddn        = s($b['datadinascita'] ?? '');
$playerid   = s($b['playerid']    ?? '');
$privacy1   = s($b['privacy1']    ?? '');
$privacy2   = s($b['privacy2']    ?? '');
$privacy3   = s($b['privacy3']    ?? '');
$privacy4   = s($b['privacy4']    ?? '');

if ($agency_id === '' || $username === '' || $password === '' || $email === '') {
    err('I campi agency_id, username, password ed email sono obbligatori.', 'VALIDATION_ERROR', 422);
}
$agency_id_int = (int)$agency_id;
if ($agency_id_int <= 0) {
    err('agency_id non valido.', 'VALIDATION_ERROR', 422);
}

// Appendi timestamp ai flag privacy
$now = date('Y-m-d H:i:s');
$privacy1 .= '|' . $now;
$privacy2 .= '|' . $now;
$privacy3 .= '|' . $now;
$privacy4 .= '|' . $now;

// Unicità: CF, username, email per questa agenzia
$chk = $con->prepare(
    "SELECT cf, username, email FROM clienti WHERE agenziaid = ?"
);
$chk->bind_param('i', $agency_id_int);
$chk->execute();
$existing = stmt_fetch_all($chk);
$chk->close();

foreach ($existing as $row) {
    if ($cf !== '' && strtoupper(s($row['cf'])) === $cf) {
        err('Codice fiscale già registrato.', 'DUPLICATE_CF', 409);
    }
    if (s($row['username']) === $username) {
        err('Username già in uso.', 'DUPLICATE_USERNAME', 409);
    }
    if (normalize_email(s($row['email'])) === $email) {
        err('Email già registrata.', 'DUPLICATE_EMAIL', 409);
    }
}

// Calcolo ID con lock
$con->begin_transaction();
$r   = $con->query("SELECT MAX(id) AS m FROM clienti FOR UPDATE");
$row = $r ? $r->fetch_assoc() : null;
$new_id = ($row && $row['m'] !== null) ? (int)$row['m'] + 1 : 1;

$pw_hash         = password_hash($password, PASSWORD_DEFAULT);
$activation_token = bin2hex(random_bytes(16));

$stmt = $con->prepare(
    "INSERT INTO clienti (id, username, password, email, telefono, nome, cognome, cf, datadinascita,
        agenziaid, playerid, privacyuno, privacydue, privacytre, privacyquattro, active, activation_token)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '0', ?)"
);
$stmt->bind_param(
    'isssssssssisssss',
    $new_id, $username, $pw_hash, $email, $telefono, $nome, $cognome, $cf, $ddn,
    $agency_id_int, $playerid, $privacy1, $privacy2, $privacy3, $privacy4,
    $activation_token
);
$stmt->execute();
$stmt->close();
$con->commit();

// Sync verso il NUOVO server (transizione v1→v2), non bloccante
require_once __DIR__ . '/../../../sync_to_new.php';
sync_to_new('cliente', [
    'id' => $new_id, 'username' => $username, 'password' => $pw_hash, 'email' => $email,
    'telefono' => $telefono, 'nome' => $nome, 'cognome' => $cognome, 'cf' => $cf,
    'datadinascita' => $ddn, 'agenziaid' => $agency_id_int, 'playerid' => $playerid,
    'privacyuno' => $privacy1, 'privacydue' => $privacy2, 'privacytre' => $privacy3,
    'privacyquattro' => $privacy4, 'active' => '0', 'activation_token' => $activation_token,
]);

// Recupera nome agenzia per l'email
$ag_stmt = $con->prepare("SELECT nome_agenzia, info_email_sedi FROM agenzie_new WHERE id = ? LIMIT 1");
$ag_stmt->bind_param('i', $agency_id_int);
$ag_stmt->execute();
$agency = stmt_fetch_assoc($ag_stmt);
$ag_stmt->close();

$agency_name  = $agency ? s($agency['nome_agenzia']) : 'la tua agenzia';
$agency_email = $agency ? normalize_email(s($agency['info_email_sedi'])) : '';

$activate_url = 'https://www.hybridandgogsv.it/attivacliente.php?a=' . urlencode((string)$new_id) . '&b=' . urlencode($activation_token);

try {
    $mail = make_mailer($agency_name);
    $mail->addAddress($email);
    $mail->Subject = 'Attiva il tuo account su ' . $agency_name . '.';
    $mail->Body    = '<h2>Attiva il tuo account su ' . htmlspecialchars($agency_name, ENT_QUOTES, 'UTF-8') . '</h2>'
        . '<p>Hai completato la registrazione. Clicca sul link per attivare il tuo account:</p>'
        . '<p><a href="' . $activate_url . '">Attiva il tuo account</a></p>';
    $mail->AltBody = "Attiva il tuo account: $activate_url";
    $mail->send();
} catch (\Throwable $e) {
    // L'email è non bloccante: l'utente è registrato, ma l'email non è partita
}

// Email all'agenzia (non bloccante)
if ($agency_email !== '') {
    try {
        $mail2 = make_mailer($agency_name);
        $mail2->addAddress($agency_email);
        $mail2->Subject = 'Nuova registrazione su ' . $agency_name;
        $mail2->Body    = '<h3>Nuova registrazione ricevuta</h3><ul>'
            . '<li>Username: ' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li>Email: ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li>Nome: ' . htmlspecialchars("$nome $cognome", ENT_QUOTES, 'UTF-8') . '</li>'
            . '</ul>';
        $mail2->AltBody = "Nuova registrazione: $username / $email";
        $mail2->send();
    } catch (\Throwable $e) {}
}

ok(['message' => 'Registrazione completata. Controlla la tua email per attivare l\'account.'], 201);
