<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('GET', 'PATCH');

$claims  = require_auth();
$user_id = (int)$claims['sub'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $con->prepare(
        "SELECT id, username, email, nome, cognome, cf, datadinascita, agenziaid,
                playerid, privacyuno, privacydue, privacytre, privacyquattro,
                active, firstlogin, lastlogin, codiceagenzia
         FROM clienti WHERE id = ? LIMIT 1"
    );
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $user = stmt_fetch_assoc($stmt);
    $stmt->close();

    if ($user === null) {
        err('Utente non trovato.', 'NOT_FOUND', 404);
    }

    ok([
        'id'            => s($user['id']),
        'username'      => s($user['username']),
        'email'         => s($user['email']),
        'nome'          => s($user['nome']),
        'cognome'       => s($user['cognome']),
        'cf'            => s($user['cf']),
        'datadinascita' => s($user['datadinascita']),
        'agenziaid'     => s($user['agenziaid']),
        'playerid'      => s($user['playerid']),
        'privacy1'      => s($user['privacyuno']),
        'privacy2'      => s($user['privacydue']),
        'privacy3'      => s($user['privacytre']),
        'privacy4'      => s($user['privacyquattro']),
        'active'        => s($user['active']),
        'firstlogin'    => s($user['firstlogin']),
        'lastlogin'     => s($user['lastlogin']),
        'codiceagenzia' => s($user['codiceagenzia']),
    ]);
}

// PATCH — aggiorna username, email, playerid
$b        = json_body();
$agency_id = (int)$claims['agency_id'];

$fields  = [];
$types   = '';
$params  = [];

if (isset($b['username'])) {
    $new_username = trim(s($b['username']));
    if ($new_username === '') err('Il campo username non può essere vuoto.', 'VALIDATION_ERROR', 422);
    $chk = $con->prepare("SELECT id FROM clienti WHERE username = ? AND id <> ? LIMIT 1");
    $chk->bind_param('si', $new_username, $user_id);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows > 0) err('Username già in uso.', 'DUPLICATE_USERNAME', 409);
    $chk->close();
    $fields[] = 'username = ?';
    $types   .= 's';
    $params[] = $new_username;
}

if (isset($b['email'])) {
    $new_email = normalize_email(s($b['email']));
    if ($new_email === '') err('Il campo email non può essere vuoto.', 'VALIDATION_ERROR', 422);
    $chk = $con->prepare("SELECT id FROM clienti WHERE email = ? AND id <> ? LIMIT 1");
    $chk->bind_param('si', $new_email, $user_id);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows > 0) err('Email già in uso.', 'DUPLICATE_EMAIL', 409);
    $chk->close();
    $fields[] = 'email = ?';
    $types   .= 's';
    $params[] = $new_email;
}

if (isset($b['playerid'])) {
    $new_playerid = s($b['playerid']);
    $fields[] = 'playerid = ?';
    $types   .= 's';
    $params[] = $new_playerid;
}

if (empty($fields)) {
    err('Nessun campo modificabile fornito (username, email, playerid).', 'VALIDATION_ERROR', 422);
}

$types   .= 'i';
$params[] = $user_id;

$sql = 'UPDATE clienti SET ' . implode(', ', $fields) . ' WHERE id = ?';
$upd = $con->prepare($sql);
$upd->bind_param($types, ...$params);
$upd->execute();
$upd->close();

ok(['message' => 'Profilo aggiornato.']);
