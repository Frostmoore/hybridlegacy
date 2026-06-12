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

$ag_stmt = $con->prepare("SELECT nome_agenzia, denuncia_mail, quick_email FROM agenzie_new WHERE id = ? LIMIT 1");
$ag_stmt->bind_param('i', $agency_id);
$ag_stmt->execute();
$agency = stmt_fetch_assoc($ag_stmt);
$ag_stmt->close();

if ($agency === null) {
    err('Agenzia non trovata.', 'NOT_FOUND', 404);
}

$agency_name   = s($agency['nome_agenzia']);
$dest_mail     = normalize_email(s($agency['denuncia_mail'] ?: $agency['quick_email']));
if ($agency_id === 17) {
    $dest_mail = 'g.deluca@catinoassicurazioni.it';
}

$nomecompleto = trim("$cognome $nome");
$zip_path     = zip_name('preventivi', $agency_id . '-' . $nomecompleto);
$zip          = new ZipArchive();

if ($zip->open($zip_path, ZipArchive::CREATE) === true) {
    add_file_to_zip($zip, $_FILES['documentazione'] ?? null, 'DOC-'  . $nomecompleto);
    add_file_to_zip($zip, $_FILES['fronteDoc']      ?? null, 'FDOC-' . $nomecompleto);
    add_file_to_zip($zip, $_FILES['retroDoc']       ?? null, 'RDOC-' . $nomecompleto);
    $zip->close();
}

// DB insert (preventivi ha AUTO_INCREMENT, non gestiamo l'id manualmente)
$stmt = $con->prepare(
    "INSERT INTO preventivi (id_agenzia, nome_denuncia, email_denuncia,
        documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia)
     VALUES (?, ?, ?, ?, ?, ?, ?)"
);
$oggi = date('Y-m-d H:i:s');
$stmt->bind_param('sssssss', $agency_id, $nomecompleto, $email, $zip_path, $oggi, $descrizione, $privacy);
$stmt->execute();
$stmt->close();

$a_body = '<h2>NUOVA RICHIESTA DI PREVENTIVO</h2>'
    . '<p><strong>Richiedente:</strong> ' . htmlspecialchars($nomecompleto) . '</p>'
    . '<p><strong>Email:</strong> ' . htmlspecialchars($email) . '</p>'
    . '<p><strong>Telefono:</strong> ' . htmlspecialchars($telefono) . '</p>'
    . '<p><strong>Indirizzo:</strong> ' . htmlspecialchars($indirizzo) . '</p>'
    . '<p><strong>Data:</strong> ' . $oggi . '</p>'
    . '<p><strong>Descrizione:</strong> ' . nl2br(htmlspecialchars($descrizione)) . '</p>';

try {
    $mail = make_mailer($agency_name);
    $mail->addAddress($dest_mail);
    $mail->Subject = 'Nuova richiesta preventivo da ' . $nomecompleto . ' — ' . date('Y-m-d H:i');
    $mail->Body    = $a_body;
    $mail->AltBody = strip_tags($a_body);
    if (file_exists($zip_path)) $mail->addAttachment($zip_path);
    $mail->send();
} catch (\Throwable $e) {
    // Non bloccante
}

ok(['message' => 'Richiesta preventivo inviata con successo.'], 201);
