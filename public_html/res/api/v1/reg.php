<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

require '../../PHPMailer/src/Exception.php';
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';

include "../../conn.php";

/**
 * Helpers anti-Deprecated (PHP 8.1+):
 * - mai passare null a strtoupper/trim/strtolower/strpos/explode...
 */
function s($v): string {
    if (is_string($v)) return $v;
    if ($v === null) return '';
    if (is_bool($v)) return $v ? '1' : '0';
    return (string)$v;
}
function lower($v): string { return strtolower(trim(s($v))); }
function upper($v): string { return strtoupper(trim(s($v))); }

$responseRaw = file_get_contents('php://input');
$payload = json_decode($responseRaw, true);
if (!is_array($payload)) $payload = []; // evita warning se JSON vuoto o invalido

function privacyRow($label, $val) {
    $val = s($val);
    if ($val !== '' && strpos($val, '|') !== false) {
        [$flag, $date] = explode('|', $val, 2);
        $yesno = (string)$flag === '1'
            ? '<b style="color:green;">Si</b>'
            : '<b style="color:red;">✘ No</b>';

        $ts = strtotime($date);
        $data = $ts ? date('d/m/Y H:i', $ts) : 'data non valida';

        return "<li><strong>$label:</strong> $yesno <span style='color:#888;'>($data)</span></li>";
    }
    return "<li><strong>$label:</strong> <b style='color:red;'>—</b></li>";
}

function renderUserDataHtml($data) {
    $html = "<ul>";
    $html .= "<li><strong>Nome:</strong> " . htmlspecialchars(s($data['nome'] ?? ''), ENT_QUOTES, 'UTF-8') . "</li>";
    $html .= "<li><strong>Cognome:</strong> " . htmlspecialchars(s($data['cognome'] ?? ''), ENT_QUOTES, 'UTF-8') . "</li>";
    $html .= "<li><strong>Codice Fiscale:</strong> " . htmlspecialchars(s($data['cf'] ?? ''), ENT_QUOTES, 'UTF-8') . "</li>";
    $html .= "<li><strong>Data di Nascita:</strong> " . htmlspecialchars(s($data['datadinascita'] ?? ''), ENT_QUOTES, 'UTF-8') . "</li>";
    $html .= "<li><strong>Email:</strong> " . htmlspecialchars(s($data['email'] ?? ''), ENT_QUOTES, 'UTF-8') . "</li>";
    $html .= "<li><strong>Telefono:</strong> " . htmlspecialchars(s($data['telefono'] ?? ''), ENT_QUOTES, 'UTF-8') . "</li>";
    $html .= "<li><strong>Username:</strong> " . htmlspecialchars(s($data['username'] ?? ''), ENT_QUOTES, 'UTF-8') . "</li>";
    $html .= "<li><strong>Player ID:</strong> " . htmlspecialchars(s($data['playerid'] ?? ''), ENT_QUOTES, 'UTF-8') . "</li>";
    $html .= "</ul>";

    $html .= "<h3>Consensi Privacy</h3><ul style='margin-bottom:16px;'>";
    $html .= privacyRow("Liberatoria", $data['privacy1'] ?? '');
    $html .= privacyRow("Informazione", $data['privacy2'] ?? '');
    $html .= privacyRow("Comun. a Terzi", $data['privacy3'] ?? '');
    $html .= privacyRow("Profilazione", $data['privacy4'] ?? '');
    $html .= "</ul>";

    return $html;
}

function RandomString() {
    $length = 10;
    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[random_int(0, $charactersLength - 1)];
    }
    return $randomString;
}

// ---- VALIDAZIONI BASE (senza cambiare la tua logica) ----
$id_agenzia    = s($payload['id'] ?? '');
$token_utente  = s($payload['token'] ?? '');
$username_utente = s($payload['username'] ?? '');
$password_utente = s($payload['password'] ?? '');

if ($id_agenzia === '') die("Accesso Negato! No ID");
if ($token_utente === '') die("Accesso Negato! No Token");
if ($username_utente === '') die("Inserisci un Nome Utente.");
if ($password_utente === '') die("Inserisci una Password.");

// Parameters (normalizzati)
$nome_utente         = s($payload['nome'] ?? '');
$email_utente        = lower($payload['email'] ?? '');
$telefono_utente     = s($payload['telefono'] ?? '');
$cognome_utente      = s($payload['cognome'] ?? '');
$datadinascita_utente= s($payload['datadinascita'] ?? '');
$codicefiscale_utente= upper($payload['cf'] ?? '');
$playerId            = s($payload['playerid'] ?? '');

$privacy1_utente = s($payload['privacy1'] ?? '');
$privacy2_utente = s($payload['privacy2'] ?? '');
$privacy3_utente = s($payload['privacy3'] ?? '');
$privacy4_utente = s($payload['privacy4'] ?? '');

// Query Utente (UGUALE logica, ma ora filtra per agenziaid)
$utenti = [];

$stmt_utenti = $con->prepare("SELECT `cf`, `username`, `email` FROM `clienti` WHERE `agenziaid` = ?");
$stmt_utenti->bind_param('s', $id_agenzia);
$stmt_utenti->execute();

// evita dipendenza da mysqlnd (niente get_result)
$stmt_utenti->bind_result($cf_row, $username_row, $email_row);
while ($stmt_utenti->fetch()) {
    $utenti[] = [
        'cf'       => $cf_row,
        'username' => $username_row,
        'email'    => $email_row,
    ];
}
$stmt_utenti->close();


foreach ($utenti as $utente) {
    $cf_db = upper($utente['cf'] ?? '');
    if ($cf_db !== '' && $codicefiscale_utente !== '' && $cf_db === $codicefiscale_utente) {
        http_response_code(200);
        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3', 'data' => 'CF']);
        die();
    }

    if (s($utente['username'] ?? '') === $username_utente) {
        http_response_code(200);
        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3', 'data' => 'username']);
        die();
    }

    if (lower($utente['email'] ?? '') === $email_utente && $email_utente !== '') {
        http_response_code(200);
        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3', 'data' => 'email']);
        die();
    }
}

// calcolo currentid con lock per evitare race condition
$con->begin_transaction();
$currentid = 1;
$resUID = $con->query("SELECT MAX(id) AS maxid FROM `clienti` FOR UPDATE");
if ($resUID) {
    $rowUID = $resUID->fetch_assoc();
    if ($rowUID && $rowUID['maxid'] !== null) {
        $currentid = ((int)$rowUID['maxid']) + 1;
    }
}

// Query Agenzia
$email_agenzia = '';
$nome_agenzia  = '';
$sql_agenzia = "SELECT * FROM `agenzie_new`";
$result_agenzie = $con->query($sql_agenzia);
$agenzie = [];
if ($result_agenzie && $result_agenzie->num_rows > 0) {
    while ($row = $result_agenzie->fetch_assoc()) {
        $agenzie[] = $row;
    }
}
foreach ($agenzie as $agenzia) {
    if (s($agenzia['id'] ?? '') === $id_agenzia) {
        $infoEmail = s($agenzia['info_email_sedi'] ?? '');
        $email_agenzia = explode('|', $infoEmail)[0] ?? '';
        $nome_agenzia = s($agenzia['nome_agenzia'] ?? '');
        break;
    }
}

// Dati Registrazione
$password_utente_hashed = password_hash($password_utente, PASSWORD_DEFAULT);

$now = date("Y-m-d H:i:s");
$privacy1_utente = s($privacy1_utente) . "|" . $now;
$privacy2_utente = s($privacy2_utente) . "|" . $now;
$privacy3_utente = s($privacy3_utente) . "|" . $now;
$privacy4_utente = s($privacy4_utente) . "|" . $now;

$active = '0';
$token_registrazione = RandomString();

// Dati da passare alle email
$userData = [
    'nome'         => $nome_utente,
    'cognome'      => $cognome_utente,
    'cf'           => $codicefiscale_utente,
    'datadinascita'=> $datadinascita_utente,
    'email'        => $email_utente,
    'telefono'     => $telefono_utente,
    'username'     => $username_utente,
    'playerid'     => $playerId,
    'privacy1'     => $privacy1_utente,
    'privacy2'     => $privacy2_utente,
    'privacy3'     => $privacy3_utente,
    'privacy4'     => $privacy4_utente,
];

// --- EMAIL UTENTE ---
$fromname = $nome_agenzia !== '' ? $nome_agenzia : 'La tua agenzia';
$subject = 'Attiva il tuo account su ' . $fromname . '.';

$body_contents  = '<h2>Attiva il tuo account su ' . htmlspecialchars($fromname, ENT_QUOTES, 'UTF-8') . '</h2>';
$body_contents .= '<p>Hai effettuato con successo la registrazione all\'app di ' . htmlspecialchars($fromname, ENT_QUOTES, 'UTF-8') . ', clicca sul link di seguito per attivare il tuo account:</p>';
$body_contents .= '<a href="https://www.hybridandgogsv.it/attivacliente.php?a=' . urlencode((string)$currentid) . '&b=' . urlencode($token_registrazione) . '">Attiva il tuo Account!</a>';
$body_contents .= '<h3>Dati della tua registrazione:</h3>';
$body_contents .= renderUserDataHtml($userData);

$altBody  = "Attiva il tuo account su {$fromname}!\n";
$altBody .= "Hai effettuato con successo la registrazione all'app di {$fromname}, copia il link di seguito e incollalo sulla barra degli indirizzi del tuo browser per portare a termine la registrazione:\n";
$altBody .= "https://www.hybridandgogsv.it/attivacliente.php?a={$currentid}&b={$token_registrazione}\n\n";
$altBody .= "Dati di registrazione:\n";
foreach ($userData as $k => $v) { $altBody .= ucfirst($k) . ': ' . s($v) . "\n"; }

$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Host = "smtps.aruba.it";
    $mail->Port = 587;
    $mail->SMTPAuth = true;
    $mail->Username = $mail_username;
    $mail->Password = $mail_password;

    $mail->setFrom('no-reply@seemypage.it', $fromname);
    $mail->addAddress($email_utente);
    $mail->Subject = $subject;
    $mail->isHTML(true);
    $mail->Body = $body_contents;
    $mail->AltBody = $altBody;

    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ];

    if (!$mail->send()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['result' => 'Impossibile Inviare e-mail', 'http_response_code' => '100', 'mailError' => $mail->ErrorInfo], JSON_PRETTY_PRINT);
        die();
    }
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['result' => 'Impossibile Inviare e-mail', 'http_response_code' => '100', 'mailError' => $e->getMessage()], JSON_PRETTY_PRINT);
    die();
}

// --- EMAIL AGENZIA (non bloccante) ---
if ($email_agenzia !== '') {
    try {
        $mail2 = new PHPMailer(true);
        $mail2->isSMTP();
        $mail2->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail2->Host = "smtps.aruba.it";
        $mail2->Port = 587;
        $mail2->SMTPAuth = true;
        $mail2->Username = $mail_username;
        $mail2->Password = $mail_password;

        $mail2->setFrom('r.ronconi@smp-digital.it', $fromname);
        $mail2->addAddress($email_agenzia);
        $mail2->Subject = 'Nuova registrazione utente sulla tua agenzia';
        $mail2->isHTML(true);

        $body_admin  = "<h2>Nuova registrazione ricevuta</h2>";
        $body_admin .= "<h3>Dati della registrazione:</h3>";
        $body_admin .= renderUserDataHtml($userData);
        $body_admin .= "<p>Vai alla dashboard per ulteriori dettagli.</p>";

        $mail2->Body = $body_admin;
        $mail2->AltBody = strip_tags(str_replace(["<br>", "<li>", "</li>"], ["\n", "- ", "\n"], $body_admin));
        $mail2->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ];

        $mail2->send();
    } catch (\Throwable $e) {
        // volutamente ignorato (non bloccante)
    }
}

// INSERT UTENTE (come prima)
$sql_insert_utente = "INSERT INTO `clienti`
(`id`, `username`, `password`, `email`, `telefono`, `nome`, `cognome`, `cf`, `datadinascita`, `agenziaid`, `playerid`,
 `privacyuno`, `privacydue`, `privacytre`, `privacyquattro`, `active`, `activation_token`)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt_insert_utente = $con->prepare($sql_insert_utente);
$stmt_insert_utente->bind_param(
    'sssssssssssssssss',
    $currentid,
    $username_utente,
    $password_utente_hashed,
    $email_utente,
    $telefono_utente,
    $nome_utente,
    $cognome_utente,
    $codicefiscale_utente,
    $datadinascita_utente,
    $id_agenzia,
    $playerId,
    $privacy1_utente,
    $privacy2_utente,
    $privacy3_utente,
    $privacy4_utente,
    $active,
    $token_registrazione
);
$stmt_insert_utente->execute();
$stmt_insert_utente->close();

// Sync verso il NUOVO server (transizione v1→v2), non bloccante
require_once __DIR__ . '/../../sync_to_new.php';
sync_to_new('cliente', [
    'id' => $currentid, 'username' => $username_utente, 'password' => $password_utente_hashed,
    'email' => $email_utente, 'telefono' => $telefono_utente, 'nome' => $nome_utente,
    'cognome' => $cognome_utente, 'cf' => $codicefiscale_utente, 'datadinascita' => $datadinascita_utente,
    'agenziaid' => $id_agenzia, 'playerid' => $playerId, 'privacyuno' => $privacy1_utente,
    'privacydue' => $privacy2_utente, 'privacytre' => $privacy3_utente,
    'privacyquattro' => $privacy4_utente, 'active' => $active, 'activation_token' => $token_registrazione,
]);
$con->commit();

// Response
http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['result' => 'connesso', 'http_response_code' => '5'], JSON_PRETTY_PRINT);