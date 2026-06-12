<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('POST');
$claims      = require_auth();
$username    = strtolower(trim(s($claims['username'] ?? '')));

$b           = json_body();
$notif_id    = (int)s($b['id'] ?? '0');

if ($notif_id <= 0 || $username === '') {
    err('Il campo id è obbligatorio.', 'VALIDATION_ERROR', 422);
}

$con->set_charset('utf8mb4');

$stmt = $con->prepare(
    "SELECT id, letta_da FROM notifiche WHERE id = ? LIMIT 1"
);
$stmt->bind_param('i', $notif_id);
$stmt->execute();
$row = stmt_fetch_assoc($stmt);
$stmt->close();

if ($row === null) {
    err('Notifica non trovata.', 'NOT_FOUND', 404);
}

$letta_da_raw = s($row['letta_da']);
$readers      = array_values(array_filter(array_map('trim', explode(',', $letta_da_raw))));

if (!in_array($username, $readers, true)) {
    $readers[] = $username;
    $new_letta_da = implode(',', $readers) . ',';
    $upd = $con->prepare("UPDATE notifiche SET letta_da = ? WHERE id = ?");
    $upd->bind_param('si', $new_letta_da, $notif_id);
    $upd->execute();
    $upd->close();
}

ok(['id' => $notif_id, 'letta' => true]);
