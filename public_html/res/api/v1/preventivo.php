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

// Rispondiamo SEMPRE JSON (in particolare sugli errori AJAX)
header('Content-Type: application/json; charset=utf-8');

// Debug verboso SOLO quando richiesto (es: /script.php?debug=1)
// $DEBUG_VERBOSE = isset($_GET['debug']) && $_GET['debug'] == '1';
$DEBUG_VERBOSE = false;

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

/**
 * Sanitizza i file upload per renderli serializzabili e leggibili.
 */
function simplifyFiles(array $files): array {
    $out = [];
    foreach ($files as $k => $v) {
        if (!is_array($v)) {
            $out[$k] = $v;
            continue;
        }
        $out[$k] = [
            'name'  => $v['name']  ?? null,
            'type'  => $v['type']  ?? null,
            'size'  => $v['size']  ?? null,
            'error' => $v['error'] ?? null,
            'tmp_name_present' => isset($v['tmp_name']) && $v['tmp_name'] !== '',
            'is_uploaded_file' => isset($v['tmp_name']) ? @is_uploaded_file($v['tmp_name']) : false,
        ];
    }
    return $out;
}

/**
 * Fail JSON super dettagliato.
 */
function fail(string $step, string $action, string $message, array $context = [], int $httpCode = 500): void {
    $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
    $caller = $bt[1] ?? $bt[0] ?? [];

    http_response_code($httpCode);

    echo json_encode([
        'success' => false,
        'step'    => $step,
        'action'  => $action,
        'message' => $message,
        'at'      => [
            'file' => $caller['file'] ?? __FILE__,
            'line' => $caller['line'] ?? null,
        ],
        'context' => $context,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}

/* ---------------- INPUT PARSING ---------------- */

$rawData = $_POST['data'] ?? null;
if ($rawData === null || $rawData === '') {
    fail('input', 'Decodifica payload', 'Campo POST[data] mancante o vuoto.', [
        'post_keys' => array_keys($_POST),
    ], 400);
}

$payload = json_decode($rawData, true);
if (!is_array($payload)) {
    fail('input', 'Decodifica JSON', 'JSON non valido in POST[data].', [
        'raw' => $rawData,
        'json_last_error' => json_last_error_msg(),
    ], 400);
}

// Helper: accesso sicuro
$idagenzia   = $payload['id'] ?? null;
$nome        = $payload['nome'] ?? null;
$cognome     = $payload['cognome'] ?? null;
$email_raw   = $payload['email'] ?? null;
$email       = normalizeEmail($email_raw); // ✅ normalizzata sempre
$telefono    = $payload['telefono'] ?? null;
$indirizzo   = $payload['indirizzo'] ?? null;
$privacy     = $payload['privacy'] ?? null;
$descrizione = $payload['descrizione'] ?? null;

if ($idagenzia === null) {
    fail('input', 'Validazione payload', 'id agenzia mancante.', [
        'payload' => $payload,
    ], 400);
}

/* ---------------- LOAD AGENZIE ---------------- */

$dati = [];
$agenzie = [];

$sql = 'SELECT * FROM `agenzie_new`';
$result = $con->query($sql);
if (!$result) {
    fail('db', 'Query agenzie', 'Errore query agenzie_new.', [
        'sql' => $sql,
        'mysql_error' => $con->error,
        'payload' => $DEBUG_VERBOSE ? $payload : null,
    ]);
}

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $agenzie[] = $row;
    }
}

$agenzia = [];
foreach ($agenzie as $age) {
    if ((string)$age['id'] === (string)$idagenzia) {
        $agenzia = $age;
        break;
    }
}

if (empty($agenzia)) {
    fail('logic', 'Selezione agenzia', 'Agenzia non trovata per id ricevuto.', [
        'idagenzia' => $idagenzia,
        'agenzie_count' => count($agenzie),
        'payload' => $DEBUG_VERBOSE ? $payload : null,
    ], 404);
}

/* ---------------- GET NEXT ID ---------------- */

$sqlid = "SELECT MAX(id) FROM sinistri";
$result = $con->query($sqlid);
if (!$result) {
    fail('db', 'Query MAX(id) sinistri', 'Errore query sinistri.', [
        'sql' => $sqlid,
        'mysql_error' => $con->error,
    ]);
}
$row = $result->fetch_array();
$latestid  = $row[0] ?? 0;
$currentid = ((int)$latestid) + 1;

/* ---------------- FILES ---------------- */

$fotoCai   = $_FILES['documentazione'] ?? null;
$fronteDoc = $_FILES['fronteDoc'] ?? null;
$retroDoc  = $_FILES['retroDoc'] ?? null;

$dati = [
    'idagenzia'      => $idagenzia,
    'nome'           => $nome,
    'cognome'        => $cognome,
    'email'          => $email, // ✅ normalizzata sempre
    'telefono'       => $telefono,
    'indirizzo'      => $indirizzo,
    'documentazione' => $fotoCai,
    'fronteDoc'      => $fronteDoc,
    'retroDoc'       => $retroDoc,
    'descrizione'    => $descrizione,
    'privacy'        => $privacy
];

/* ---------------- ZIP CREATE ---------------- */

$response = 'error generic';

$uploadsDir = __DIR__ . '/uploads/preventivi/';
if (!is_dir($uploadsDir)) {
    if (!@mkdir($uploadsDir, 0775, true) && !is_dir($uploadsDir)) {
        fail('zip', 'Creazione cartella uploads', 'Impossibile creare la cartella uploads/preventivi.', [
            'dir' => $uploadsDir,
            'writable_parent' => is_writable(__DIR__),
        ]);
    }
}
if (!is_writable($uploadsDir)) {
    fail('zip', 'Permessi cartella uploads', 'La cartella uploads/preventivi non è scrivibile.', [
        'dir' => $uploadsDir,
    ]);
}

$zip = new ZipArchive();
$zip_file_name = $uploadsDir . date('Ymd') . '-' . $dati['idagenzia'] . '-' . $currentid . '-documentazione.zip';

$zipOpen = $zip->open($zip_file_name, ZipArchive::CREATE);
if ($zipOpen !== true) {
    fail('zip', 'Apertura ZIP', 'Impossibile creare/aprire lo ZIP.', [
        'zip_file_name' => $zip_file_name,
        'zip_open_code' => $zipOpen,
        'dir' => $uploadsDir,
    ]);
}

// Aggiunta file (se presenti davvero)
try {
    if ($fotoCai && isset($fotoCai['tmp_name']) && is_uploaded_file($fotoCai['tmp_name'])) {
        $ext = pathinfo($fotoCai['name'] ?? '', PATHINFO_EXTENSION);
        $zip->addFile($fotoCai['tmp_name'], $currentid . 'DOC-' . ($dati['cognome'] ?? '') . ($dati['nome'] ?? '') . ($ext ? '.' . $ext : ''));
    }
    if ($fronteDoc && isset($fronteDoc['tmp_name']) && is_uploaded_file($fronteDoc['tmp_name'])) {
        $ext = pathinfo($fronteDoc['name'] ?? '', PATHINFO_EXTENSION);
        $zip->addFile($fronteDoc['tmp_name'], $currentid . 'FDOC-' . ($dati['cognome'] ?? '') . ($dati['nome'] ?? '') . ($ext ? '.' . $ext : ''));
    }
    if ($retroDoc && isset($retroDoc['tmp_name']) && is_uploaded_file($retroDoc['tmp_name'])) {
        $ext = pathinfo($retroDoc['name'] ?? '', PATHINFO_EXTENSION);
        $zip->addFile($retroDoc['tmp_name'], $currentid . 'RDOC-' . ($dati['cognome'] ?? '') . ($dati['nome'] ?? '') . ($ext ? '.' . $ext : ''));
    }
} catch (\Throwable $e) {
    $zip->close();
    fail('zip', 'Aggiunta file allo ZIP', $e->getMessage(), [
        'zip_file_name' => $zip_file_name,
        'files' => simplifyFiles($_FILES),
    ]);
}

$zip->close();

if (!file_exists($zip_file_name)) {
    fail('zip', 'Verifica ZIP', 'ZIP non trovato dopo la creazione (wtf).', [
        'zip_file_name' => $zip_file_name,
    ]);
}

/* ---------------- BUILD MAIL DATA ---------------- */

$nomecompleto = trim(($dati['cognome'] ?? '') . ' ' . ($dati['nome'] ?? ''));
$dataoggi = date('Y-m-d H:i:s');

$a_oggetto = "Nuova RICHIESTA PREVENTIVO da " . $nomecompleto . " - " . $dataoggi . ' CAI COMPILATO';
$u_oggetto = "Conferma Denuncia Sinistro AUTO - " . $dataoggi;

// ✅ Admin recipient: normalizza SEMPRE
$a_destinatario_raw = $agenzia['denuncia_mail'] ?? '';
if ((string)$idagenzia === '17') {
    $a_destinatario_raw = 'g.deluca@catinoassicurazioni.it';
}
$a_destinatario = normalizeEmail($a_destinatario_raw);

// ✅ User recipient: normalizza SEMPRE (già normalizzata in $dati, ma ribadisco per chiarezza)
$u_destinatario = normalizeEmail($dati['email'] ?? '');

$a_messaggio = '
<h2><strong>NUOVA RICHIESTA DI PREVENTIVO</strong></h2>
<p><strong>Richiedente</strong>: ' . htmlspecialchars($nomecompleto) . '</p>
<p><strong>e-mail Richiedente</strong>: <a href="mailto:' . htmlspecialchars($u_destinatario) . '">' . htmlspecialchars($u_destinatario) . '</a></p>
<p><strong>Data Richiesta</strong>: ' . date('Y-m-d') . '</p>
<p><strong>Descrizione</strong>: ' . nl2br(htmlspecialchars((string)$dati['descrizione'])) . '</p>
';
$a_messaggio .= ($fotoCai || $fronteDoc || $retroDoc)
    ? '<p><strong>In allegato, la documentazione presentata dal richiedente.</strong></p>'
    : '<p><em>Nessun documento allegato dal richiedente.</em></p>';

/* ---------------- DB INSERT ---------------- */

$stmt = $con->prepare("INSERT INTO preventivi (id_agenzia, nome_denuncia, email_denuncia, documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia) VALUES (?, ?, ?, ?, ?, ?, ?)");
if (!$stmt) {
    fail('db', 'Prepare INSERT preventivi', 'Prepare fallita.', [
        'mysql_error' => $con->error,
        'idagenzia' => $idagenzia,
        'nomecompleto' => $nomecompleto,
        'email' => $dati['email'] ?? null,
        'zip' => $zip_file_name,
    ]);
}

$stmt->bind_param(
    "sssssss",
    $dati['idagenzia'],
    $nomecompleto,
    $dati['email'],
    $zip_file_name,
    $dataoggi,
    $dati['descrizione'],
    $dati['privacy']
);

$okExec = $stmt->execute();
if (!$okExec) {
    $err = $stmt->error;
    $stmt->close();
    fail('db', 'Execute INSERT preventivi', 'Execute fallita.', [
        'stmt_error' => $err,
        'bound' => [
            'idagenzia' => $dati['idagenzia'],
            'nomecompleto' => $nomecompleto,
            'email' => $dati['email'],
            'zip' => $zip_file_name,
            'dataoggi' => $dataoggi,
            'descrizione' => $dati['descrizione'],
            'privacy' => $dati['privacy'],
        ],
    ]);
}

$stmt->close();

/* ---------------- MAIL SEND (ADMIN) ---------------- */

// Validazione destinatario admin PRIMA di arrivare a PHPMailer
if (!filter_var($a_destinatario, FILTER_VALIDATE_EMAIL)) {
    fail('mail', 'Validazione destinatario admin', 'Email destinatario admin vuota o non valida.', [
        'a_destinatario_raw' => $a_destinatario_raw,
        'a_destinatario' => $a_destinatario,
        'agenzia_id' => $idagenzia,
        'agenzia_denuncia_mail' => $agenzia['denuncia_mail'] ?? null,
        'agenzia_nome' => $agenzia['nome_agenzia'] ?? null,
        'payload' => $DEBUG_VERBOSE ? $payload : null,
    ]);
}

// ✅ FROM: normalizza SEMPRE (quick_email può contenere "|")
if ((string)$idagenzia === '17') {
    $fromemail_raw = 'info@catinoassicurazioni.it';
} else {
    $fromemail_raw = $agenzia['quick_email'] ?? '';
}
$fromemail = normalizeEmail($fromemail_raw);

if (!filter_var($fromemail, FILTER_VALIDATE_EMAIL)) {
    fail('mail', 'Validazione mittente', 'Email mittente (quick_email) vuota o non valida.', [
        'fromemail_raw' => $fromemail_raw,
        'fromemail' => $fromemail,
        'agenzia_quick_email' => $agenzia['quick_email'] ?? null,
        'agenzia_id' => $idagenzia,
    ]);
}

$mail_a = new PHPMailer(true);

try {
    // $mail_a->SMTPDebug = SMTP::DEBUG_SERVER; // se vuoi log SMTP
    $mail_a->isSMTP();
    $mail_a->Host = "smtps.aruba.it";
    $mail_a->Port = 587;
    $mail_a->SMTPAuth = true;
    $mail_a->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

    $mail_a->Username = $mail_username;
    $mail_a->Password = $mail_password;

    // ATTENZIONE: setFrom(email, name)
    $mail_a->setFrom('no-reply@seemypage.it', $fromemail);
    $mail_a->addReplyTo($fromemail, $agenzia['nome_agenzia'] ?? 'Agenzia');

    $mail_a->addAddress($a_destinatario);

    $mail_a->Subject = $a_oggetto;
    $mail_a->isHTML(true);
    $mail_a->Body = $a_messaggio;
    $mail_a->AltBody = 'Messaggi HTML non supportati';

    if (file_exists($zip_file_name)) {
        $mail_a->addAttachment($zip_file_name);
    } else {
        fail('mail', 'Allegato ZIP', 'Allegato ZIP non trovato prima dell’invio.', [
            'zip_file_name' => $zip_file_name,
        ]);
    }

    $mail_a->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ];

    // Sanity: se PHPMailer per qualunque motivo non ha destinatari
    $toList = $mail_a->getToAddresses();
    if (count($toList) < 1) {
        fail('mail', 'Verifica destinatari', 'PHPMailer non ha destinatari prima del send().', [
            'a_destinatario' => $a_destinatario,
            'to' => $toList,
        ]);
    }

    $mail_a->send();
    $response = 'ok';

} catch (\Throwable $e) {
    fail('mail', 'Invio mail admin', 'Errore PHPMailer durante send().', [
        'phpmailer_exception' => $e->getMessage(),
        'phpmailer_errorInfo' => $mail_a->ErrorInfo ?? null,
        'computed' => [
            'a_destinatario_raw' => $a_destinatario_raw,
            'a_destinatario' => $a_destinatario,
            'u_destinatario_raw' => $email_raw,
            'u_destinatario' => $u_destinatario,
            'fromemail_raw' => $fromemail_raw,
            'fromemail' => $fromemail,
            'subject' => $a_oggetto,
            'attachment' => $zip_file_name,
        ],
        'mail_snapshot' => $DEBUG_VERBOSE ? [
            'to'  => $mail_a->getToAddresses(),
            'cc'  => $mail_a->getCcAddresses(),
            'bcc' => $mail_a->getBccAddresses(),
            'reply_to' => $mail_a->getReplyToAddresses(),
            'host' => $mail_a->Host,
            'port' => $mail_a->Port,
            'secure' => $mail_a->SMTPSecure,
            'username' => $mail_username,
        ] : null,
        'data' => $DEBUG_VERBOSE ? [
            'dati' => array_merge($dati, [
                'documentazione' => $fotoCai ? simplifyFiles(['documentazione' => $fotoCai])['documentazione'] : null,
                'fronteDoc'      => $fronteDoc ? simplifyFiles(['fronteDoc' => $fronteDoc])['fronteDoc'] : null,
                'retroDoc'       => $retroDoc ? simplifyFiles(['retroDoc' => $retroDoc])['retroDoc'] : null,
            ]),
            'files' => simplifyFiles($_FILES),
            'agenzia' => [
                'id' => $agenzia['id'] ?? null,
                'nome_agenzia' => $agenzia['nome_agenzia'] ?? null,
                'denuncia_mail' => $agenzia['denuncia_mail'] ?? null,
                'quick_email' => $agenzia['quick_email'] ?? null,
            ],
        ] : null,
    ], 500);
}

/* ---------------- RESPONSE ---------------- */

if ($response === 'ok') {
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Notifica inviata con successo!',
        'debug'   => $DEBUG_VERBOSE ? [
            'a_destinatario' => $a_destinatario,
            'zip_file_name'  => $zip_file_name,
        ] : null
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

fail('final', 'Risposta', 'Errore durante l\'invio della notifica.', [
    'response' => $response,
    'dati' => $DEBUG_VERBOSE ? $dati : null,
], 500);