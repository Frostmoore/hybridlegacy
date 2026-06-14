<?php
require_once '../../res/db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $playerid = $_POST['playerid'] ?? null;
    $titolo = trim($_POST['titolo'] ?? '');
    $testo = trim($_POST['testo'] ?? '');
    $link = trim($_POST['link'] ?? '');
    $agenziaid = $_POST['agenziaid'] ?? '';
    $testolink = null;
    $publicImageUrl = null;

    if (!$playerid || !$titolo || !$testo) {
        echo json_encode(['success' => false, 'message' => 'Tutti i campi obbligatori devono essere compilati.']);
        exit();
    }

    if ($link && !filter_var($link, FILTER_VALIDATE_URL)) {
        echo json_encode(['success' => false, 'message' => 'URL non valido.']);
        exit();
    }

    if (!empty($link)) {
        $testolink = 'Visita Ora!';
    }

    // Gestione upload immagine
    if (!empty($_FILES['media']['name'])) {
        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        $fileType = $_FILES['media']['type'];
        $fileSize = $_FILES['media']['size'];

        if (!in_array($fileType, $allowedTypes)) {
            echo json_encode(['success' => false, 'message' => 'Formato immagine non valido.']);
            exit();
        }

        if ($fileSize > 10 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'Il file supera il limite di 10MB.']);
            exit();
        }

        $uploadDir = '../../includes/images/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $fileName = time() . '_' . basename($_FILES['media']['name']);
        $filePath = $uploadDir . $fileName;
        if (!move_uploaded_file($_FILES['media']['tmp_name'], $filePath)) {
            echo json_encode(['success' => false, 'message' => 'Errore nel salvataggio dell\'immagine.']);
            exit();
        }

        $publicImageUrl = 'https://agencies.hybridandgogsv.it/includes/images/' . $fileName;
    }

    try {
        // Recupero username destinatario
        $stmtUser = $pdo->prepare("SELECT username FROM clienti WHERE playerid = :valplayerid");
        $stmtUser->execute([':valplayerid' => $playerid]);
        $user = $stmtUser->fetch();

        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'Destinatario non trovato.']);
            exit();
        }

        $destinatario = $user['username'];

        // Salva su DB
        $sql = "INSERT INTO notifiche (destinatari, titolo, contenuto, immagine, link, testolink, dataora, agenziaid) 
                VALUES (:valdestinatari, :valtitolo, :valtesto, :valmedia, :vallink, :valtestolink, NOW(), :agenziaid)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':valdestinatari' => $destinatario,
            ':valtitolo' => $titolo,
            ':valtesto' => $testo,
            ':valmedia' => $publicImageUrl ?? '',
            ':vallink' => $link,
            ':valtestolink' => $testolink,
            ':agenziaid' => $agenziaid
        ]);

        // Sync verso il NUOVO server (transizione v1→v2), non bloccante
        require_once __DIR__ . '/../../res/sync_to_new.php';
        sync_to_new('notifica', [
            'id' => (int) $pdo->lastInsertId(), 'titolo' => $titolo, 'contenuto' => $testo,
            'immagine' => $publicImageUrl ?? '', 'destinatari' => $destinatario, 'link' => $link,
            'testolink' => $testolink, 'dataora' => date('Y-m-d H:i:s'), 'agenziaid' => $agenziaid,
        ]);

        // Invio a OneSignal
        $stmtOs = $pdo->prepare("SELECT os_app_id, os_api_key FROM agenzie_new WHERE id = :id");
        $stmtOs->execute([':id' => $agenziaid]);
        $osConfig = $stmtOs->fetch();

        if ($osConfig && $osConfig['os_app_id'] && $osConfig['os_api_key']) {
            $payload = [
                'app_id' => $osConfig['os_app_id'],
                'include_external_user_ids' => [$playerid],
                'headings' => ['en' => $titolo],
                'contents' => ['en' => $testo],
                'target_channel' => 'push'
            ];

            if ($publicImageUrl) {
                $payload['big_picture'] = $publicImageUrl;
                $payload['ios_attachments'] = ['id' => $publicImageUrl];
            }

            // if ($link) {
            //     $payload['url'] = $link;
            // }

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, "https://api.onesignal.com/notifications");
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Key ' . $osConfig['os_api_key']
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

            $result = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($status !== 200) {
                $errorMessage = 'Errore invio notifica OneSignal.';
                
                $responseDecoded = json_decode($result, true);
                if (json_last_error() === JSON_ERROR_NONE && isset($responseDecoded['errors'])) {
                    $errorMessage .= ' ' . implode(' | ', (array)$responseDecoded['errors']);
                } else {
                    $errorMessage .= ' Risposta grezza: ' . $result;
                }
            
                echo json_encode(['success' => false, 'message' => $errorMessage]);
                exit();
            }
            
        }

        echo json_encode(['success' => true, 'message' => 'Notifica salvata e inviata con successo!']);
        exit();
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Errore server: ' . $e->getMessage()]);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Richiesta non valida.']);
    exit();
}