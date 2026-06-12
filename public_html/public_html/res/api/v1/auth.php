<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require '../../PHPMailer/src/Exception.php';
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

include "../../conn.php";

header('Content-Type: application/json; charset=utf-8');

/**
 * Helpers anti-null per PHP 8.1+ (evita Deprecated su strtolower/trim ecc.)
 */
function s($v): string {
    if (is_string($v)) return $v;
    if ($v === null) return '';
    if (is_bool($v)) return $v ? '1' : '0';
    return (string)$v;
}
function lower($v): string { return strtolower(trim(s($v))); }

/* ===== READ JSON BODY (robusto) ===== */
$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) $payload = [];

$id_agenzia   = s($payload['id'] ?? '');
$token_agenzia= s($payload['token'] ?? '');
$username     = s($payload['username'] ?? '');
$password     = s($payload['password'] ?? '');

$utente_selezionato = new stdClass();

/* ===== Validazioni minime ===== */
if ($id_agenzia === '' || $token_agenzia === '') {
    http_response_code(200);
    echo json_encode(['result' => 'Accesso Negato!', 'http_response_code' => '99', 'playerid' => '']);
    die();
}

if ($username === '' || $password === '') {
    http_response_code(200);
    echo json_encode(['result' => 'Before Login', 'http_response_code' => '0', 'playerid' => '']);
    die();
}

$username_lc = lower($username);

/* ===== Fetch Agenzie ===== */
$email_agenzia = '';
$nome_agenzia  = '';

$sql_agenzie = "SELECT * FROM `agenzie_new`";
$result_agenzie = $con->query($sql_agenzie);

if ($result_agenzie && $result_agenzie->num_rows > 0) {
    while ($row_agenzia = $result_agenzie->fetch_assoc()) {
        if (s($row_agenzia['id'] ?? '') === $id_agenzia) {
            $info = s($row_agenzia['info_email_sedi'] ?? '');
            $email_agenzia = explode("|", $info)[0] ?? '';
            $nome_agenzia  = s($row_agenzia['nome_agenzia'] ?? '');
            break;
        }
    }
}

/* ===== Fetch Utenti ===== */
$sql_utenti = "SELECT * FROM `clienti`";
$result_utenti = $con->query($sql_utenti);

if (!$result_utenti) {
    http_response_code(200);
    echo json_encode(['result' => 'Errore DB', 'http_response_code' => '100', 'playerid' => '']);
    die();
}

while ($utente = $result_utenti->fetch_assoc()) {

    // confronti case-insensitive su username/email/cf, MA safe su NULL
    $u_username = lower($utente['username'] ?? '');
    $u_email    = lower($utente['email'] ?? '');
    $u_cf       = lower($utente['cf'] ?? '');

    $match = ($username_lc !== '' && (
        $username_lc === $u_username ||
        $username_lc === $u_email ||
        $username_lc === $u_cf
    ));

    if (!$match) {
        continue;
    }

    // password_verify vuole stringhe: safe anche qui
    $hash = s($utente['password'] ?? '');
    if ($hash === '' || !password_verify($password, $hash)) {
        http_response_code(98);
        echo json_encode(['result' => 'Username o Password errati!', 'http_response_code' => '98', 'playerid' => '']);
        die();
    }

    // Utente trovato + password ok
    if ((string)($utente['active'] ?? '0') !== '1') {
        http_response_code(200);
        echo json_encode(['result' => 'Utente non Attivo!', 'http_response_code' => '97', 'playerid' => '']);
        die();
    }

    // Popola oggetto risposta
    $utente_selezionato->id = s($utente['id'] ?? '');
    $utente_selezionato->username = s($utente['username'] ?? '');
    $utente_selezionato->password = $password; // (io lo eviterei, ma lo lascio come nel tuo)
    $utente_selezionato->email = s($utente['email'] ?? '');
    $utente_selezionato->nome = s($utente['nome'] ?? '');
    $utente_selezionato->cognome = s($utente['cognome'] ?? '');
    $utente_selezionato->cf = s($utente['cf'] ?? '');
    $utente_selezionato->dataDiNascita = s($utente['datadinascita'] ?? '');
    $utente_selezionato->agenziaId = s($utente['agenziaid'] ?? '');
    $utente_selezionato->playerId = s($utente['playerid'] ?? '');
    $utente_selezionato->privacy1 = s($utente['privacyuno'] ?? '');
    $utente_selezionato->privacy2 = s($utente['privacydue'] ?? '');
    $utente_selezionato->privacy3 = s($utente['privacytre'] ?? '');
    $utente_selezionato->privacy4 = s($utente['privacyquattro'] ?? '');
    $utente_selezionato->firstLogin = $utente['firstlogin'] ?? null; // può essere null
    $utente_selezionato->lastLogin = date('Y-m-d H:i:s');
    $utente_selezionato->codiceAgenzia = s($utente['codiceagenzia'] ?? '');
    $utente_selezionato->active = s($utente['active'] ?? '');
    $utente_selezionato->activation_token = s($utente['activation_token'] ?? '');

    // Update lastlogin / firstlogin
    if ($utente['firstlogin'] === NULL) {
        $sql_update_utente = "UPDATE `clienti` SET `lastlogin` = ?, `firstlogin` = ? WHERE `id` = ?";
        $stmt_update_utente = $con->prepare($sql_update_utente);
        $stmt_update_utente->bind_param('sss', $utente_selezionato->lastLogin, $utente_selezionato->lastLogin, $utente_selezionato->id);
    } else {
        $sql_update_utente = "UPDATE `clienti` SET `lastlogin` = ? WHERE `id` = ?";
        $stmt_update_utente = $con->prepare($sql_update_utente);
        $stmt_update_utente->bind_param('ss', $utente_selezionato->lastLogin, $utente_selezionato->id);
    }

    if ($stmt_update_utente && $stmt_update_utente->execute()) {
        $stmt_update_utente->close();
        http_response_code(200);
        echo json_encode(['result' => $utente_selezionato, 'http_response_code' => '1', 'playerid' => $utente_selezionato->playerId]);
        die();
    }

    if ($stmt_update_utente) $stmt_update_utente->close();
    http_response_code(200);
    echo json_encode(['result' => 'Errore di Connessione!', 'http_response_code' => '100', 'playerid' => '']);
    die();
}

// Se arrivi qui: nessun match trovato
http_response_code(98);
echo json_encode(['result' => 'Username o Password errati!', 'http_response_code' => '98', 'playerid' => '']);
die();