<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('PATCH');
$claims  = require_auth();
$user_id = (int)$claims['sub'];

$b            = json_body();
$old_password = s($b['old_password'] ?? '');
$new_password = s($b['new_password'] ?? '');

if ($old_password === '' || $new_password === '') {
    err('I campi old_password e new_password sono obbligatori.', 'VALIDATION_ERROR', 422);
}

if (strlen($new_password) < 8) {
    err('La nuova password deve essere di almeno 8 caratteri.', 'VALIDATION_ERROR', 422);
}

$stmt = $con->prepare("SELECT password FROM clienti WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$row = stmt_fetch_assoc($stmt);
$stmt->close();

if ($row === null || !password_verify($old_password, s($row['password']))) {
    err('Password attuale non corretta.', 'INVALID_CREDENTIALS', 401);
}

$new_hash = password_hash($new_password, PASSWORD_DEFAULT);
$upd = $con->prepare("UPDATE clienti SET password = ? WHERE id = ?");
$upd->bind_param('si', $new_hash, $user_id);
$upd->execute();
$upd->close();

ok(['message' => 'Password aggiornata con successo.']);
