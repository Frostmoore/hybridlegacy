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
$response = file_get_contents('php://input', true);
$json = json_decode($response);

$id_agenzia = $json->id;
$token_agenzia = $json->token;
$username = $json->username;
$password = $json->password;
$utente_selezionato = new stdClass();

// Statement Fetch Agenzie
$agenzie = array();
$sql_agenzie = "SELECT * FROM `agenzie_new`";
$result_agenzie = $con->query($sql_agenzie);
if ($result_agenzie->num_rows > 0) {
    while ($row_agenzia = $result_agenzie->fetch_assoc()) {
        array_push($agenzie, $row_agenzia);
    }
}

// Set Variabili Agenzia
foreach ($agenzie as $agenzia) {
    if ($agenzia['id'] == $id_agenzia) {
        $email_agenzia = explode("|", $agenzia['info_email_sedi'][0]);
        $nome_agenzia = $agenzia['nome_agenzia'];
    }
}

// Statement Fetch Utenti
$utenti = array();
$sql_utenti = "SELECT * FROM `clienti`";
$result_utenti = $con->query($sql_utenti);
if ($result_utenti->num_rows > 0) {
    while ($row_utente = $result_utenti->fetch_assoc()) {
        array_push($utenti, $row_utente);
    }
}

// var_dump($utenti);

// Set Variabili Utente
foreach ($utenti as $key => $utente) {
    if (isset($username) && $username != '') {
        // if ($username == $utente['username'] || $username == $utente['email'] || $username == $utente['cf']) {
        if (
                strtolower($username) == strtolower($utente['username']) ||
                strtolower($username) == strtolower($utente['email']) ||
                strtolower($username) == strtolower($utente['cf'])
            ) {
            if (password_verify($password, $utente['password'])) {
                if ($utente['active'] == 1) {
                    $utente_selezionato->id = $utente['id'];
                    $utente_selezionato->username = $utente['username'];
                    $utente_selezionato->password = $password;
                    $utente_selezionato->email = $utente['email'];
                    $utente_selezionato->nome = $utente['nome'];
                    $utente_selezionato->cognome = $utente['cognome'];
                    $utente_selezionato->cf = $utente['cf'];
                    $utente_selezionato->dataDiNascita = $utente['datadinascita'];
                    $utente_selezionato->agenziaId = $utente['agenziaid'];
                    $utente_selezionato->playerId = $utente['playerid'];
                    $utente_selezionato->privacy1 = $utente['privacyuno'];
                    $utente_selezionato->privacy2 = $utente['privacydue'];
                    $utente_selezionato->privacy3 = $utente['privacytre'];
                    $utente_selezionato->privacy4 = $utente['privacyquattro'];
                    $utente_selezionato->firstLogin = $utente['firstlogin'];
                    $utente_selezionato->lastLogin = date('Y-m-d H:i:s');
                    $utente_selezionato->codiceAgenzia = $utente['codiceagenzia'];
                    $utente_selezionato->active = $utente['active'];
                    $utente_selezionato->activation_token = $utente['activation_token'];

                    // Statement Update Utente
                    if ($utente['firstlogin'] === NULL) {
                        $sql_update_utente = "UPDATE `clienti` SET `lastlogin` = ?, `firstlogin` = ? WHERE `id` = ?";
                        $stmt_update_utente = $con->prepare($sql_update_utente);
                        $stmt_update_utente->bind_param('sss', $utente_selezionato->lastLogin, $utente_selezionato->lastLogin, $utente_selezionato->id);
                    } else {
                        $sql_update_utente = "UPDATE `clienti` SET `lastlogin` = ? WHERE `id` = ?";
                        $stmt_update_utente = $con->prepare($sql_update_utente);
                        $stmt_update_utente->bind_param('ss', $utente_selezionato->lastLogin, $utente_selezionato->id);
                    }
                    if ($stmt_update_utente->execute()) {
                        http_response_code(200);
                        echo json_encode(['result' => $utente_selezionato, 'http_response_code' => '1', 'playerid' => $utente_selezionato->playerId]);
                        $stmt_update_utente->close();
                        die();
                    } else {
                        http_response_code(200);
                        echo json_encode(['result' => 'Errore di Connessione!', 'http_response_code' => '100', 'playerid' => '']);
                        $stmt_update_utente->close();
                        die();
                    }
                } else {
                    http_response_code(200);
                    echo json_encode(['result' => 'Utente non Attivo!', 'http_response_code' => '97', 'playerid' => '']);
                    die();
                }
            } else {
                http_response_code(98);
                echo json_encode(['result' => 'Username o Password errati!', 'http_response_code' => '98', 'playerid' => '']);
                die();
            }
        } else {
            if ($key === array_key_last($utenti)) {
                http_response_code(98);
                echo json_encode(['result' => 'Username o Password errati!', 'http_response_code' => '98', 'playerid' => '']);
                continue;
            }
        }
    } else {
        http_response_code(200);
        echo json_encode(['result' => 'Before Login', 'http_response_code' => '0', 'playerid' => '']);
    }
}