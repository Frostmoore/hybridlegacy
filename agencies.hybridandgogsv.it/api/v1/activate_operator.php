<?php

require_once '../../res/db.php'; // Connessione al database

// Impostiamo l'header della risposta come JSON
header('Content-Type: application/json; charset=utf-8');

// Decodifichiamo il contenuto JSON inviato dal client
$input = json_decode(file_get_contents('php://input'), true);
$id = $input['id'] ?? null;       // ID dell'operatore
$active = $input['active'] ?? 0;  // Valore di 'active': 0 o 1

if (!$id) {
    echo json_encode([
        'success' => false,
        'message' => 'ID non fornito',
    ]);
    exit;
}

try {
    $pdo = new PDO($dsn, $username, $password);
    // Impostiamo la modalità di errore su Eccezione
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Eseguiamo l'UPDATE sulla tabella operatori
    $sql = "UPDATE operatori
            SET active = :active
            WHERE id = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':active' => $active,
        ':id' => $id
    ]);

    // Prepariamo la risposta JSON di successo
    echo json_encode([
        'success' => true,
        'message' => 'Operatore aggiornato con successo.'
    ]);

} catch (PDOException $e) {
    // In caso di errore con il DB
    echo json_encode([
        'success' => false,
        'message' => 'Errore DB: ' . $e->getMessage()
    ]);
}
