<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include "../../conn.php";
header('Content-Type: application/json; charset=utf-8');
$con->set_charset("utf8mb4");

$agid = $_GET['agenziaid'] ?? null;
if (!$agid) {
    echo json_encode(['error' => 'Agenzia ID mancante']);
    exit();
}

$oggi = date('Y-m-d');

$sql = "SELECT id, notifica_titolo, notifica_testo, notifica_link, notifica_immagine, notifica_scadenza, notifica_agid
        FROM notifiche_generali
        WHERE notifica_agid = ? AND notifica_scadenza >= ?
        ORDER BY id DESC
        LIMIT 50";

$stmt = $con->prepare($sql);
if (!$stmt) {
    echo json_encode(['error' => 'Errore prepare: ' . $con->error]);
    exit();
}
$stmt->bind_param('ss', $agid, $oggi);
if (!$stmt->execute()) {
    echo json_encode(['error' => 'Errore execute: ' . $stmt->error]);
    exit();
}
$stmt->store_result();
$stmt->bind_result($id, $titolo, $testo, $link, $immagine, $scadenza, $agid_out);

$notifiche = [];
while ($stmt->fetch()) {
    $notifiche[] = [
        'id' => (string) $id,
        'notifica_titolo' => (string) $titolo,
        'notifica_testo' => (string) $testo,
        'notifica_link' => (string) $link,
        'notifica_immagine' => (string) $immagine,
        'notifica_scadenza' => (string) $scadenza,
        'notifica_agid' => (string) $agid_out,
        'colori' => '0xff0e70b7|0xffffffff'
    ];
}

echo json_encode($notifiche, JSON_UNESCAPED_UNICODE);
exit();