<?php
// Imposta l'intestazione per accettare richieste da altri domini (CORS)
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');

// Controlla se la richiesta è un POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Metodo non consentito
    echo json_encode(['error' => 'Metodo non consentito. Utilizzare POST.']);
    exit;
}

// Carica i dati dal body della richiesta
$data = [];
if (strpos($_SERVER['CONTENT_TYPE'], 'multipart/form-data') !== false) {
    $data = $_POST;
} else {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
}

// Verifica che i campi obbligatori siano presenti
$requiredFields = ['userGroup', 'notificationTitle', 'notificationText'];
foreach ($requiredFields as $field) {
    if (empty($data[$field]) && (!isset($_POST[$field]) || trim($_POST[$field]) === '')) {
        http_response_code(400); // Bad Request
        echo json_encode(['error' => "Il campo '$field' è obbligatorio."]);
        exit;
    }
}

// Estrai i dati
$userGroup = htmlspecialchars($data['userGroup'] ?? $_POST['userGroup'] ?? '');
$notificationTitle = htmlspecialchars($data['notificationTitle'] ?? $_POST['notificationTitle'] ?? '');
$notificationText = htmlspecialchars($data['notificationText'] ?? $_POST['notificationText'] ?? '');
$notificationLink = !empty($data['notificationLink']) ? htmlspecialchars($data['notificationLink']) : null;

// Gestisci il caricamento dell'immagine (se presente)
$imagePath = null;
if (isset($_FILES['notificationImage']) && $_FILES['notificationImage']['error'] === UPLOAD_ERR_OK) {
    $targetDir = __DIR__ . '/uploads/';
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    $imageName = basename($_FILES['notificationImage']['name']);
    $targetFilePath = $targetDir . uniqid() . '_' . $imageName;

    if (move_uploaded_file($_FILES['notificationImage']['tmp_name'], $targetFilePath)) {
        $imagePath = $targetFilePath;
    } else {
        http_response_code(500); // Errore interno del server
        echo json_encode(['error' => 'Errore durante il caricamento dell\'immagine.']);
        exit;
    }
}

// Simula il salvataggio dei dati (esempio: salvataggio in un database)
$response = [
    'success' => true,
    'message' => 'Notifica inviata con successo!',
    'data' => [
        'userGroup' => $userGroup,
        'notificationTitle' => $notificationTitle,
        'notificationText' => $notificationText,
        'notificationLink' => $notificationLink,
        'notificationImagePath' => $imagePath
    ]
];

// Risposta con successo
http_response_code(200);
echo json_encode($response);
