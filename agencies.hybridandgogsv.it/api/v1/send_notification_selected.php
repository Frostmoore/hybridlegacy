<?php
require_once '../../res/db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $playerids = $_POST['playerid'] ?? [];
    $titolo = trim($_POST['titolo'] ?? '');
    $testo = trim($_POST['testo'] ?? '');
    $link = trim($_POST['link'] ?? '');
    $agenziaid = $_POST['agenziaid'] ?? '';
    $testolink = !empty($link) ? 'Visita Ora!' : null;
    $publicImageUrl = null;

    if (empty($playerids) || !$titolo || !$testo) {
        echo json_encode(['success' => false, 'message' => 'Campi obbligatori mancanti o nessun destinatario.']);
        exit();
    }

    if ($link && !filter_var($link, FILTER_VALIDATE_URL)) {
        echo json_encode(['success' => false, 'message' => 'URL non valido.']);
        exit();
    }

    // Upload immagine (solo una per tutti)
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
        // Prendo gli username per ogni playerid
        $placeholders = implode(',', array_fill(0, count($playerids), '?'));
        $stmtUser = $pdo->prepare("SELECT username, playerid FROM clienti WHERE playerid IN ($placeholders)");
        $stmtUser->execute($playerids);
        $users = $stmtUser->fetchAll(PDO::FETCH_ASSOC);

        if (!$users) {
            echo json_encode(['success' => false, 'message' => 'Nessun destinatario trovato.']);
            exit();
        }

        $destinatari = array_column($users, 'username');
        $playerIdList = array_column($users, 'playerid');

        // Salvo su DB
        $sql = "INSERT INTO notifiche (destinatari, titolo, contenuto, immagine, link, testolink, dataora, agenziaid) 
                VALUES (:destinatari, :titolo, :testo, :immagine, :link, :testolink, NOW(), :agenziaid)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':destinatari' => implode(',', $destinatari),
            ':titolo' => $titolo,
            ':testo' => $testo,
            ':immagine' => $publicImageUrl ?? '',
            ':link' => $link,
            ':testolink' => $testolink,
            ':agenziaid' => $agenziaid
        ]);

        // Sync verso il NUOVO server (transizione v1→v2), non bloccante
        require_once __DIR__ . '/../../res/sync_to_new.php';
        sync_to_new('notifica', [
            'id' => (int) $pdo->lastInsertId(), 'titolo' => $titolo, 'contenuto' => $testo,
            'immagine' => $publicImageUrl ?? '', 'destinatari' => implode(',', $destinatari),
            'link' => $link, 'testolink' => $testolink, 'dataora' => date('Y-m-d H:i:s'),
            'agenziaid' => $agenziaid,
        ]);

        // Recupera OneSignal config
        $stmtOs = $pdo->prepare("SELECT os_app_id, os_api_key FROM agenzie_new WHERE id = :id");
        $stmtOs->execute([':id' => $agenziaid]);
        $osConfig = $stmtOs->fetch();

        if ($osConfig && $osConfig['os_app_id'] && $osConfig['os_api_key']) {
            $payload = [
                'app_id' => $osConfig['os_app_id'],
                'include_external_user_ids' => $playerIdList,
                'headings' => ['en' => $titolo],
                'contents' => ['en' => $testo],
                'target_channel' => 'push'
            ];

            if ($publicImageUrl) {
                $payload['big_picture'] = $publicImageUrl;
                $payload['ios_attachments'] = ['id' => $publicImageUrl];
            }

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
                $msg = 'Errore invio notifica OneSignal.';
                $json = json_decode($result, true);
                if (json_last_error() === JSON_ERROR_NONE && isset($json['errors'])) {
                    $msg .= ' ' . implode(' | ', (array)$json['errors']);
                } else {
                    $msg .= ' Risposta grezza: ' . $result;
                }
                echo json_encode(['success' => false, 'message' => $msg]);
                exit();
            }
        }

        echo json_encode(['success' => true, 'message' => 'Notifiche inviate con successo.']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Errore server: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Richiesta non valida.']);
}