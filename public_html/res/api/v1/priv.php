<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require '../../PHPMailer/src/Exception.php';
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include "../../conn.php";
// header("Content-Type:application/json");
$request = file_get_contents('php://input', true);
$json = json_decode($request);

$id_cliente = $json->id;
$privacyId = $json->privacyId;
// $json->privacyStatus == false ? "0" : '1';
// $privacyStatus = $json->privacyStatus . '|' . date('Y-m-d H:i:s');
$privacyStatus = ($json->privacyStatus == false ? "0" : '1') . '|' . date('Y-m-d H:i:s');


// Statement Update Utenti
switch ($privacyId) {
    case '2':
        $sql_utenti_due = "UPDATE `clienti` SET `privacydue` = ? WHERE `id` = ?";
        $stmt_utenti_due = $con->prepare($sql_utenti_due);
        $stmt_utenti_due->bind_param('ss', $privacyStatus, $id_cliente);
        if ($stmt_utenti_due->execute()) {
            http_response_code(200);
            echo json_encode(['result' => 'ok']);
        }
        die();
    case '3':
        $sql_utenti_tre = "UPDATE `clienti` SET `privacytre` = ? WHERE `id` = ?";
        $stmt_utenti_tre = $con->prepare($sql_utenti_tre);
        $stmt_utenti_tre->bind_param('ss', $privacyStatus, $id_cliente);
        if ($stmt_utenti_tre->execute()) {
            http_response_code(200);
            echo json_encode(['result' => 'ok']);
        }
        die();
    case '4':
        $sql_utenti_quattro = "UPDATE `clienti` SET `privacyquattro` = ? WHERE `id` = ?";
        $stmt_utenti_quattro = $con->prepare($sql_utenti_quattro);
        $stmt_utenti_quattro->bind_param('ss', $privacyStatus, $id_cliente);
        if ($stmt_utenti_quattro->execute()) {
            http_response_code(200);
            echo json_encode(['result' => 'ok']);
        }
        die();
    default:
        die('Errore: Dati non riconosciuti');
}