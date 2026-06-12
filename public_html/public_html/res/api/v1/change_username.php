<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

require '../../conn.php';            // mysqli $con

header('Content-Type: application/json');

/* ───────── INPUT JSON ───────── */
$raw = file_get_contents('php://input');
$js  = json_decode($raw) ?: (object)[];
$id  = (int) ($js->id ?? 0);
$newUser = trim((string) ($js->username ?? ''));
$newMail = trim((string) ($js->email    ?? ''));

/* ───────── VALIDAZIONE ───────── */
if ($id <= 0 || $newUser === '' || $newMail === '') {
    echo json_encode(['http_response_code'=>'0','result'=>'Parametri mancanti']);
    exit;
}

/* ───────── CONTROLLA UNICITÀ USERNAME ───────── */
$stmt = $con->prepare(
  "SELECT id FROM clienti WHERE username = ? AND id <> ? LIMIT 1");
$stmt->bind_param('si', $newUser, $id);
$stmt->execute();   $stmt->store_result();
if ($stmt->num_rows) {
    echo json_encode(['http_response_code'=>'90','result'=>'Username esistente']);
    exit;
}
$stmt->close();

/* ───────── CONTROLLA UNICITÀ EMAIL ───────── */
$stmt = $con->prepare(
  "SELECT id FROM clienti WHERE email = ? AND id <> ? LIMIT 1");
$stmt->bind_param('si', $newMail, $id);
$stmt->execute();   $stmt->store_result();
if ($stmt->num_rows) {
    echo json_encode(['http_response_code'=>'91','result'=>'Email esistente']);
    exit;
}
$stmt->close();

/* ───────── UPDATE  ───────── */
$stmt = $con->prepare(
  "UPDATE clienti SET username = ?, email = ? WHERE id = ? LIMIT 1");
$stmt->bind_param('ssi', $newUser, $newMail, $id);

if ($stmt->execute()) {
    echo json_encode(['http_response_code'=>'1','result'=>'ok']);
} else {
    echo json_encode(['http_response_code'=>'100','result'=>'Errore DB']);
}
$stmt->close();