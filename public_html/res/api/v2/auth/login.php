<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('POST');

$b           = json_body();
$agency_id   = s($b['agency_id'] ?? '');
$username    = trim(s($b['username'] ?? ''));
$password    = s($b['password']   ?? '');

if ($agency_id === '' || $username === '' || $password === '') {
    err('I campi agency_id, username e password sono obbligatori.', 'VALIDATION_ERROR', 422);
}

$agency_id_int = (int)$agency_id;
if ($agency_id_int <= 0) {
    err('agency_id non valido.', 'VALIDATION_ERROR', 422);
}

$username_lc = strtolower($username);
$username_uc = strtoupper($username);

$stmt = $con->prepare(
    "SELECT id, username, password, email, nome, cognome, cf, datadinascita,
            agenziaid, playerid, privacyuno, privacydue, privacytre, privacyquattro,
            active, activation_token, firstlogin, lastlogin, codiceagenzia
     FROM clienti
     WHERE agenziaid = ?
       AND (LOWER(username) = ? OR LOWER(email) = ? OR UPPER(cf) = ?)
     LIMIT 1"
);
$stmt->bind_param('isss', $agency_id_int, $username_lc, $username_lc, $username_uc);
$stmt->execute();
$user = stmt_fetch_assoc($stmt);
$stmt->close();

if ($user === null) {
    err('Username o password errati.', 'INVALID_CREDENTIALS', 401);
}

if (!password_verify($password, s($user['password']))) {
    err('Username o password errati.', 'INVALID_CREDENTIALS', 401);
}

if (s($user['active']) !== '1') {
    err('Account non attivo. Controlla la tua email per il link di attivazione.', 'ACCOUNT_INACTIVE', 403);
}

$now = date('Y-m-d H:i:s');
if ($user['firstlogin'] === null) {
    $upd = $con->prepare("UPDATE clienti SET lastlogin = ?, firstlogin = ? WHERE id = ?");
    $upd->bind_param('ssi', $now, $now, $user['id']);
} else {
    $upd = $con->prepare("UPDATE clienti SET lastlogin = ? WHERE id = ?");
    $upd->bind_param('si', $now, $user['id']);
}
$upd->execute();
$upd->close();

global $JWT_SECRET, $JWT_EXPIRY;
$token = jwt_encode([
    'sub'       => (int)$user['id'],
    'username'  => s($user['username']),
    'agency_id' => $agency_id_int,
    'iat'       => time(),
    'exp'       => time() + $JWT_EXPIRY,
], $JWT_SECRET);

ok([
    'token'      => $token,
    'expires_in' => $JWT_EXPIRY,
    'user'       => [
        'id'              => s($user['id']),
        'username'        => s($user['username']),
        'email'           => s($user['email']),
        'nome'            => s($user['nome']),
        'cognome'         => s($user['cognome']),
        'cf'              => s($user['cf']),
        'datadinascita'   => s($user['datadinascita']),
        'agenziaid'       => s($user['agenziaid']),
        'playerid'        => s($user['playerid']),
        'privacy1'        => s($user['privacyuno']),
        'privacy2'        => s($user['privacydue']),
        'privacy3'        => s($user['privacytre']),
        'privacy4'        => s($user['privacyquattro']),
        'active'          => s($user['active']),
        'firstlogin'      => s($user['firstlogin']),
        'lastlogin'       => $now,
        'codiceagenzia'   => s($user['codiceagenzia']),
    ],
]);
