<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('POST');
$claims    = require_auth();
$agency_id = (int)$claims['agency_id'];

$raw     = $_POST['data'] ?? '{}';
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    err('Campo POST[data] mancante o JSON non valido.', 'VALIDATION_ERROR', 422);
}

$nome        = trim(s($payload['nome']        ?? ''));
$cognome     = trim(s($payload['cognome']     ?? ''));
$email       = normalize_email(s($payload['email']  ?? ''));
$telefono    = s($payload['telefono']   ?? '');
$indirizzo   = s($payload['indirizzo']  ?? '');
$descrizione = s($payload['descrizione'] ?? '');
$privacy     = s($payload['privacy']    ?? '');

if ($email === '') {
    err('Il campo email è obbligatorio.', 'VALIDATION_ERROR', 422);
}

$ag_stmt = $con->prepare("SELECT nome_agenzia, quick_email FROM agenzie_new WHERE id = ? LIMIT 1");
$ag_stmt->bind_param('i', $agency_id);
$ag_stmt->execute();
$agency = stmt_fetch_assoc($ag_stmt);
$ag_stmt->close();

if ($agency === null) {
    err('Agenzia non trovata.', 'NOT_FOUND', 404);
}

$agency_name = s($agency['nome_agenzia']);
$dest_mail   = normalize_email(s($agency['quick_email']));

$nomecompleto = trim("$cognome $nome");
$zip_path     = zip_name('documenti', $agency_id . '-' . $nomecompleto);
$zip          = new ZipArchive();

if ($zip->open($zip_path, ZipArchive::CREATE) === true) {
    add_file_to_zip($zip, $_FILES['documentazione'] ?? null, 'DOC-' . $nomecompleto);
    $zip->close();
}

$oggi = date('Y-m-d H:i:s');
$stmt = $con->prepare(
    "INSERT INTO documenti (id_agenzia, nome_denuncia, email_denuncia,
        documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia)
     VALUES (?, ?, ?, ?, ?, ?, ?)"
);
$stmt->bind_param('sssssss', $agency_id, $nomecompleto, $email, $zip_path, $oggi, $descrizione, $privacy);
$stmt->execute();
$stmt->close();

$a_body = '<h2>NUOVO DOCUMENTO CARICATO</h2>'
    . '<p><strong>Mittente:</strong> ' . htmlspecialchars($nomecompleto) . '</p>'
    . '<p><strong>Email:</strong> ' . htmlspecialchars($email) . '</p>'
    . '<p><strong>Data:</strong> ' . $oggi . '</p>'
    . '<p><strong>Descrizione:</strong> ' . nl2br(htmlspecialchars($descrizione)) . '</p>';

try {
    $mail = make_mailer($agency_name);
    $mail->addAddress($dest_mail);
    $mail->Subject = 'Nuovo documento da ' . $nomecompleto . ' — ' . date('Y-m-d H:i');
    $mail->Body    = $a_body;
    $mail->AltBody = strip_tags($a_body);
    if (file_exists($zip_path)) $mail->addAttachment($zip_path);
    $mail->send();
} catch (\Throwable $e) {
    // Non bloccante
}

ok(['message' => 'Documento inviato con successo.'], 201);
