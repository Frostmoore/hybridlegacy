<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('GET');
$claims   = require_auth();
$username = strtolower(trim(s($claims['username'] ?? '')));

$notif_id = (int)($_GET['id'] ?? 0);
if ($notif_id <= 0) {
    err('Il parametro id è obbligatorio.', 'VALIDATION_ERROR', 422);
}

$con->set_charset('utf8mb4');

$stmt = $con->prepare(
    "SELECT id, notifica_titolo, notifica_testo, notifica_link,
            notifica_immagine, destinatari, letta_da, dataora
     FROM notifiche WHERE id = ? LIMIT 1"
);
$stmt->bind_param('i', $notif_id);
$stmt->execute();
$row = stmt_fetch_assoc($stmt);
$stmt->close();

if ($row === null) {
    err('Notifica non trovata.', 'NOT_FOUND', 404);
}

$readers = array_values(array_filter(array_map('trim', explode(',', s($row['letta_da'])))));
$letta   = in_array($username, $readers, true);

ok([
    'id'       => s($row['id']),
    'titolo'   => s($row['notifica_titolo']),
    'testo'    => s($row['notifica_testo']),
    'link'     => s($row['notifica_link']),
    'immagine' => s($row['notifica_immagine']),
    'dataora'  => s($row['dataora']),
    'letta'    => $letta,
]);
