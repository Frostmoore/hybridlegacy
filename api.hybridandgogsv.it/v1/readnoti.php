<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Assicurati che la connessione sia in utf8mb4
include "../../conn.php";
$con->set_charset("utf8mb4");

// Forza UTF-8 su tutte le risposte
header('Content-Type: application/json; charset=utf-8');

// Ricevi il body e decodifica in UTF-8 safe
$request = file_get_contents('php://input');
if ($request === false || strlen(trim($request)) == 0) {
    echo json_encode(['status' => 'ko', 'error' => 'Input vuoto o non valido', 'error_code' => 99, 'data' => '']);
    exit();
}

// Decodifica JSON safe
$json = json_decode($request);
if ($json === null) {
    echo json_encode(['status' => 'ko', 'error' => 'JSON non valido', 'error_code' => 98, 'data' => '']);
    exit();
}

$id = $json->id ?? null;
$user = $json->user ?? null;

if (!$id || !$user) {
    echo json_encode(['status' => 'ko', 'error' => 'ID o user mancanti', 'error_code' => 97, 'data' => '']);
    exit();
}

$sql = "SELECT * FROM `notifiche`";
$result = $con->query($sql);
$notifiche = [];
$notifica_sel = [];
$response = [];

if ($result && $result->num_rows > 0) {
    // Costruisci array con codifica corretta
    while ($row = $result->fetch_assoc()) {
        // Forza UTF-8 su tutti i campi testo
        foreach ($row as $k => $v) {
            if (is_string($v)) $row[$k] = mb_convert_encoding($v, 'UTF-8', 'auto');
        }
        $notifiche[] = $row;
    }

    foreach ($notifiche as $notifica) {
        if ($notifica['id'] == $id) {
            $notifica_sel = $notifica;
        }
    }

    if (empty($notifica_sel)) {
        $response = [
            'status' => 'ko',
            'error' => 'Notifica non trovata',
            'error_code' => 96,
            'data' => ''
        ];
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($notifica_sel['letta_da'] == null || $notifica_sel['letta_da'] === "") {
        $lettada = $user . ',';
        $sqlUpdate = "UPDATE `notifiche` SET `letta_da` = ? WHERE `id` = ?";
        $stmtUpdate = $con->prepare($sqlUpdate);
        $stmtUpdate->bind_param('ss', $lettada, $id);
        if ($stmtUpdate->execute()) {
            $notifica_sel['letta_da'] = $lettada;
            $response = [
                'status' => 'ok',
                'error' => 'none',
                'error_code' => '',
                'data' => $notifica_sel
            ];
            echo json_encode($response, JSON_UNESCAPED_UNICODE);
        } else {
            $response = [
                'status' => 'ko',
                'error' => 'Error updating entry. Contact Administration.',
                'error_code' => 2,
                'data' => ''
            ];
            echo json_encode($response, JSON_UNESCAPED_UNICODE);
        }
    } else {
        $newLettaDa = rtrim($notifica_sel['letta_da'], ',');
        $arrayLetta = explode(',', $newLettaDa);

        if (in_array($user, $arrayLetta)) {
            $response = [
                'status' => 'ok',
                'error' => 'none',
                'error_code' => '',
                'data' => $notifica_sel
            ];
            echo json_encode($response, JSON_UNESCAPED_UNICODE);
        } else {
            array_push($arrayLetta, $user);
            $lettada = implode(',', $arrayLetta) . ',';
            $sqlUpdate = "UPDATE `notifiche` SET `letta_da` = ? WHERE `id` = ?";
            $stmtUpdate = $con->prepare($sqlUpdate);
            $stmtUpdate->bind_param('ss', $lettada, $id);
            if ($stmtUpdate->execute()) {
                $notifica_sel['letta_da'] = $lettada;
                $response = [
                    'status' => 'ok',
                    'error' => 'none',
                    'error_code' => '',
                    'data' => $notifica_sel
                ];
                echo json_encode($response, JSON_UNESCAPED_UNICODE);
            } else {
                $response = [
                    'status' => 'ko',
                    'error' => 'Error updating entry. Contact Administration.',
                    'error_code' => 2,
                    'data' => ''
                ];
                echo json_encode($response, JSON_UNESCAPED_UNICODE);
            }
        }
    }
} else {
    $response = [
        'status' => 'ko',
        'error' => 'Error connecting to Database. Check internet Connection',
        'error_code' => 1,
        'data' => ''
    ];
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
}
?>