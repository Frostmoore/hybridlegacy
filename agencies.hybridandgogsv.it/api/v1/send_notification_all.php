<?php
require_once '../../res/db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    file_put_contents('debug_post.log', print_r($_POST, true));
    file_put_contents('debug_files.log', print_r($_FILES, true));

    if (!isset($_POST['agenziaid']) && isset($_REQUEST['agenziaid'])) {
        $_POST = $_REQUEST;
    }

    $titolo = trim($_POST['titolo'] ?? '');
    $testo = trim($_POST['testo'] ?? '');
    $media = trim($_POST['media'] ?? '');
    $link = trim($_POST['link'] ?? '');
    $agid = $_POST['agenziaid'] ?? null;
    $scadenza = $_POST['notifica_scadenza'] ?? null;
    $testolink = null;

    if (!$titolo || !$testo || !$scadenza) {
        echo json_encode(['success' => false, 'message' => 'Tutti i campi obbligatori devono essere compilati.']);
        exit();
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $scadenza)) {
        echo json_encode(['success' => false, 'message' => 'Data di scadenza non valida.']);
        exit();
    }


    // Upload immagine
    $uploadDir = realpath(__DIR__ . '/../../uploads') ?: __DIR__ . '/../../uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $allowedMime = ['image/jpeg', 'image/png', 'image/webp'];

    if (!empty($_FILES['notifica_immagine']['name'])) {
        $file = $_FILES['notifica_immagine'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'message' => 'Errore durante l’upload dell’immagine.']);
            exit();
        }

        if (!in_array(mime_content_type($file['tmp_name']), $allowedMime) || $file['size'] > 20 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'Formato immagine non consentito o file troppo grande (max 20MB).']);
            exit();
        }

        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid('notif_', true) . '.' . $ext;
        $destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            echo json_encode(['success' => false, 'message' => 'Impossibile salvare l’immagine sul server.']);
            exit();
        }

        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $media = $protocol . $_SERVER['HTTP_HOST'] . '/uploads/' . $filename;
    }

    if ($media && empty($_FILES['notifica_immagine']['name'])) {
        if (!filter_var($media, FILTER_VALIDATE_URL)) {
            echo json_encode(['success' => false, 'message' => 'L\'URL dell\'immagine non è valido.']);
            exit();
        }

        if (!preg_match('/\.(jpg|jpeg|png|webp)$/i', $media)) {
            echo json_encode(['success' => false, 'message' => 'L\'immagine deve essere un file JPG, PNG o WEBP.']);
            exit();
        }
    }

    if ($link && !filter_var($link, FILTER_VALIDATE_URL)) {
        echo json_encode(['success' => false, 'message' => 'URL non valido.']);
        exit();
    }

    if (!empty($link)) {
        $testolink = 'Visita Ora!';
    }

    try {
        $stmtUsers = $pdo->prepare("SELECT username FROM clienti WHERE agenziaid = :agid");
        $stmtUsers->execute([':agid' => $agid]);
        $usernames = $stmtUsers->fetchAll(PDO::FETCH_COLUMN);
        $destinatari = implode(',', $usernames);

        $stmtOs = $pdo->prepare("SELECT os_app_id, os_api_key FROM agenzie_new WHERE id = :agid");
        $stmtOs->execute([':agid' => $agid]);
        $osConfig = $stmtOs->fetch(PDO::FETCH_ASSOC);

        if (!$osConfig || !$osConfig['os_app_id'] || !$osConfig['os_api_key']) {
            echo json_encode(['success' => false, 'message' => 'Configurazione OneSignal mancante per questa agenzia.']);
            exit();
        }

        $onesignalAppId = $osConfig['os_app_id'];
        $onesignalApiKey = $osConfig['os_api_key'];

        // Se vuoi ancora la compatibilità vecchia, salva su notifiche (altrimenti toglila proprio)
        $sql = "INSERT INTO notifiche (titolo, contenuto, immagine, destinatari, link, testolink, dataora, agenziaid) 
                VALUES (:valtitolo, :valtesto, :valmedia, :valdestinatari, :vallink, :valtestolink, NOW(), :valagid)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':valtitolo' => $titolo,
            ':valtesto' => $testo,
            ':valmedia' => $media,
            ':valdestinatari' => $destinatari,
            ':vallink' => $link,
            ':valtestolink' => $testolink,
            ':valagid' => $agid
        ]);

        // Sync verso il NUOVO server (transizione v1→v2), non bloccante
        require_once __DIR__ . '/../../res/sync_to_new.php';
        sync_to_new('notifica', [
            'id' => (int) $pdo->lastInsertId(), 'titolo' => $titolo, 'contenuto' => $testo,
            'immagine' => $media, 'destinatari' => $destinatari, 'link' => $link,
            'testolink' => $testolink, 'dataora' => date('Y-m-d H:i:s'), 'agenziaid' => $agid,
        ]);

        // --- NUOVA LOGICA: Salva SOLO su notifiche_generali ---
        $sqlGenerali = "INSERT INTO notifiche_generali 
            (notifica_titolo, notifica_testo, notifica_link, notifica_immagine, notifica_scadenza, notifica_agid) 
            VALUES (:titolo, :testo, :link, :immagine, :scadenza, :agid)";
        $stmtGenerali = $pdo->prepare($sqlGenerali);
        $stmtGenerali->execute([
            ':titolo' => $titolo,
            ':testo' => $testo,
            ':link' => $link,
            ':immagine' => $media,
            ':scadenza' => $scadenza,
            ':agid' => $agid
        ]);

        // INVIO PUSH - Da Ripristinare
        $payload = [
            'app_id' => $onesignalAppId,
            'included_segments' => ['Total Subscriptions'],
            'headings' => ['en' => $titolo],
            'contents' => ['en' => $testo],
            'target_channel' => 'push'
        ];

        if ($media) {
            $payload['big_picture'] = $media;
            $payload['ios_attachments'] = ['id' => $media];
        }

        // if ($link) {
        //     $payload['url'] = $link;
        // }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://api.onesignal.com/notifications");
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Key ' . $onesignalApiKey
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            echo json_encode([
                'success' => false,
                'message' => 'Errore nell\'invio della notifica al gestore notifiche: ' . $response
            ]);
            exit();
        }

        echo json_encode(['success' => true, 'message' => 'Notifica inviata con successo a tutti gli utenti dell\'agenzia!']);
        exit();
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Errore del server: ' . $e->getMessage()]);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Richiesta non valida.']);
    exit();
}