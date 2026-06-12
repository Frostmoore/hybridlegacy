<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('GET');

$agency_id = (int)($_GET['agency_id'] ?? 0);
if ($agency_id <= 0) {
    err('Il parametro agency_id è obbligatorio.', 'VALIDATION_ERROR', 422);
}

$con->set_charset('utf8mb4');
$oggi = date('Y-m-d');

$stmt = $con->prepare(
    "SELECT id, notifica_titolo, notifica_testo, notifica_link,
            notifica_immagine, notifica_scadenza, notifica_agid
     FROM notifiche_generali
     WHERE notifica_agid = ? AND notifica_scadenza >= ?
     ORDER BY id DESC
     LIMIT 50"
);
$stmt->bind_param('ss', $agency_id, $oggi);
$stmt->execute();
$rows = stmt_fetch_all($stmt);
$stmt->close();

$result = array_map(fn($r) => [
    'id'       => s($r['id']),
    'titolo'   => s($r['notifica_titolo']),
    'testo'    => s($r['notifica_testo']),
    'link'     => s($r['notifica_link']),
    'immagine' => s($r['notifica_immagine']),
    'scadenza' => s($r['notifica_scadenza']),
], $rows);

ok($result);
