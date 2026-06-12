<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

require '../../PHPMailer/src/Exception.php';
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';

include "../../conn.php";

header('Content-Type: application/json; charset=utf-8');

/**
 * Normalizza una email presa da DB/payload:
 * - trim
 * - se contiene "|" prende solo ciò che c'è prima del primo "|" e trimma
 */
function normalizeEmail($value): string {
    $s = trim((string)$value);
    if ($s !== '' && strpos($s, '|') !== false) {
        $s = trim(explode('|', $s, 2)[0]);
    }
    return $s;
}

// $response = file_get_contents('php://input', true);
$_POST = json_decode($_POST['data'] ?? '{}'); // evita notice se manca 'data'

$dati = array();
$agenzie = array();
$sql = 'SELECT * FROM `agenzie_new`';
$result = $con->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        array_push($agenzie, $row);
    }
}

$agenzia = array();
foreach ($agenzie as $age) {
    if (($age['id'] ?? null) == ($_POST->id ?? null)) {
        $agenzia = $age;
        break;
    }
}

$sqlid = "SELECT MAX(id) FROM documenti";
$result = $con->query($sqlid);
$row = $result ? $result->fetch_array() : [0];
$latestid = $row[0] ?? 0;
$currentid = (int)$latestid + 1;

$idagenzia = $_POST->id ?? null;
$nome = $_POST->nome ?? '';
$cognome = $_POST->cognome ?? '';
$email = normalizeEmail($_POST->email ?? ''); // ✅ normalizza sempre
$telefono = $_POST->telefono ?? '';
$indirizzo = $_POST->indirizzo ?? '';

$fotoCai = $_FILES['documentazione'] ?? null; // ✅ evita warning se manca
$privacy = $_POST->privacy ?? null;
$descrizione = $_POST->descrizione ?? '';

$dati = [
    'idagenzia' => $idagenzia,
    'nome' => $nome,
    'cognome' => $cognome,
    'email' => $email, // ✅ normalizzata
    'telefono' => $telefono,
    'indirizzo' => $indirizzo,
    'documentazione' => $fotoCai,
    'descrizione' => $descrizione,
    'privacy' => $privacy
];

// CAI
$response = 'error generic';

// Create ZIP
$zip = new ZipArchive();
$zip_file_name = __DIR__ . '/uploads/documenti/' . date('Ymd') . '-' . $dati['idagenzia'] . '-' . $currentid . '-' . 'documentazione.zip';

if($zip->open($zip_file_name, ZipArchive::CREATE)){

    // fotoCAI (solo se esiste davvero)
    if ($fotoCai && isset($fotoCai['tmp_name']) && is_uploaded_file($fotoCai['tmp_name'])) {
        $xpFotoCAI = explode('.', $fotoCai['name'] ?? '');
        $extFotoCAI = end($xpFotoCAI);
        $zip->addFile(
            $fotoCai['tmp_name'],
            $currentid . 'DOC-' . $dati['cognome'] . $dati['nome'] . ($extFotoCAI ? '.' . $extFotoCAI : '')
        );
    }

    $nomecompleto = $dati['cognome'] . ' ' . $dati['nome'];
    $dataoggi = date('Y-m-d H:i:s');
    $a_oggetto = "Caricamento nuovo Documento da " . $nomecompleto . " - " . $dataoggi . ' CAI COMPILATO';
    $u_oggetto = "Conferma caricamento nuovo Documento - " . $dataoggi;

    // ✅ Normalizza TUTTE le email che usi
    $quick_email   = normalizeEmail($agenzia['quick_email'] ?? '');
    $denuncia_mail = normalizeEmail($agenzia['denuncia_mail'] ?? '');

    $a_destinatario = $quick_email;         // (come da tuo codice originale)
    $u_destinatario = $dati['email'];       // già normalizzata

    $a_messaggio = "";
    $u_messaggio = "<h2>Conferma caricamento nuovo Documento</h2><br /><p>Gentile " . $nomecompleto . ",</p><p>Abbiamo ricevuto il tuo documento, ti invieremo una mail di conferma appena possibile.</p><p>Il team di <b>" . ($agenzia['nome_agenzia'] ?? '') . "</b></p>";

    // DB Insert
    $stmt = $con->prepare("INSERT INTO documenti (id_agenzia, nome_denuncia, email_denuncia, documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("sssssss", $dati['idagenzia'], $nomecompleto, $dati['email'], $zip_file_name, $dataoggi, $dati['descrizione'], $dati['privacy']);
        $stmt->execute();
        $stmt->close();
    }

    $response = 'db_success';
}
$zip->close();

// Send e-mail
$attachment_file = $zip_file_name;

$nomecompleto = $nomecompleto ?? (($dati['cognome'] ?? '') . ' ' . ($dati['nome'] ?? ''));
$a_messaggio = '
<h2><strong>NUOVO DOCUMENTO CARICATO</strong></h2>
<p><strong>Inviante</strong>: ' . $nomecompleto . '</p>
<p><strong>e-mail Inviante</strong>: <a href="mailto:' . htmlspecialchars($dati['email']) . '">' . htmlspecialchars($dati['email']) . '</a></p>
<p><strong>Data Invio</strong>: ' . date('Y-m-d') . '</p>
<p><strong>Descrizione</strong>: ' . htmlspecialchars((string)$dati['descrizione']) . '</p>
<p><strong>In allegato, la documentazione presentata dall\'inviante.</strong></p>
';

// ✅ headers con email normalizzata
$quick_email = $quick_email ?? normalizeEmail($agenzia['quick_email'] ?? '');
$headers = 'From: ' . $quick_email . ' <' . $quick_email . '>';

// ADMIN PHPMailer setup and send
$mail_a = new PHPMailer;
//$mail_a->SMTPDebug = SMTP::DEBUG_SERVER;
$mail_a->isSMTP();
$mail_a->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
$mail_a->Host = "smtps.aruba.it";
$mail_a->Port = 587;
$mail_a->SMTPAuth = true;
$mail_a->Username = $mail_username;
$mail_a->Password = $mail_password;

// ✅ setFrom(email, name): qui l’email è no-reply, il name lo lasciamo come quick_email (normalizzato)
$mail_a->setFrom('no-reply@seemypage.it', $quick_email);

// ✅ reply-to email normalizzata (denuncia_mail può contenere "|")
$denuncia_mail = $denuncia_mail ?? normalizeEmail($agenzia['denuncia_mail'] ?? '');
$mail_a->AddReplyTo($denuncia_mail, $agenzia['nome_agenzia'] ?? '');

// ✅ destinatario normalizzato (quick_email può contenere "|")
$a_destinatario = $a_destinatario ?? normalizeEmail($agenzia['quick_email'] ?? '');
$mail_a->addAddress($a_destinatario);

$mail_a->Subject = $a_oggetto ?? 'Nuovo documento';
$mail_a->isHTML(true);
$mail_a->Body = $a_messaggio;
$mail_a->AltBody = 'Messaggi HTML non supportati';

// Allegato
if (file_exists($zip_file_name)) {
    $mail_a->addAttachment($zip_file_name);
}

$mail_a->SMTPOptions = array(
    'ssl' => array(
        'verify_peer' => false,
        'verify_peer_name' => false,
        'allow_self_signed' => true
    )
);

if (!$mail_a->send()) {
    $error = "Errore PHPMailer: " . $mail_a->ErrorInfo;
    http_response_code(500);
    echo json_encode([
        'error' => $error,
        'data' => $dati,
        'debug_emails' => [
            'quick_email' => $quick_email,
            'denuncia_mail' => $denuncia_mail,
            'a_destinatario' => $a_destinatario,
            'u_destinatario' => $dati['email'],
        ],
    ]);
    exit;
} else {
    $response = 'ok';
}

if($response == 'ok') {
    http_response_code(200);
    $response = [
        'success' => true,
        'message' => 'Notifica inviata con successo!',
        'data' => $dati
    ];
} else {
    http_response_code(400);
    $response = [
        'error' => 'Errore durante l\'invio della notifica.',
        'data' => $dati,
        'errore' => $error ?? null
    ];
}

$jsonResponse = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
echo($jsonResponse);