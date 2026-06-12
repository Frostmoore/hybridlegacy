<?php
require_once '../../res/db.php'; // o il path giusto
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json');


// Forza header JSON
header('Content-Type: application/json');

// Decodifica input
$data = json_decode(file_get_contents("php://input"), true);

// Validazione basilare
if (!isset($data['id']) || !is_numeric($data['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID mancante o non valido']);
    exit;
}

// Qui permettiamo anche agid vuoto per azzerare il campo
$agid = isset($data['agid']) && is_numeric($data['agid']) ? $data['agid'] : null;

try {
    $stmt = $pdo->prepare("UPDATE operatori SET agid = :agid WHERE id = :id");
    $stmt->bindValue(':agid', $agid, is_null($agid) ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->bindValue(':id', $data['id'], PDO::PARAM_INT);
    $stmt->execute();

    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}