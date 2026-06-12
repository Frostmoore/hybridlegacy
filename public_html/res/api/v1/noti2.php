<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json');

include "../../conn.php";
$con->set_charset("utf8mb4");

$username = $_POST['username'] ?? '';
$normalized = strtolower(trim($username));

$response = [];

$sql = "SELECT id, titolo, contenuto, immagine, destinatari, letta_da, link, testolink, dataora, agenziaid
        FROM notifiche
        ORDER BY dataora DESC
        LIMIT 100";

$res = $con->query($sql);

if (!$res) {
    echo json_encode([
        'status' => 'ko',
        'error' => 'Errore query: ' . $con->error,
        'error_code' => 501,
    ]);
    exit;
}

$notifiche = [];

while ($row = $res->fetch_assoc()) {
    // filtro username con match esatto
    $destinatari = array_map('trim', explode(',', strtolower($row['destinatari'] ?? '')));
    if (in_array($normalized, $destinatari)) {
        $notifiche[] = $row;
    }
}

echo json_encode([
    'status' => 'ok',
    'data' => $notifiche,
]);