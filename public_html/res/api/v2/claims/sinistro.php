<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('POST');
$claims    = require_auth();
$agency_id = (int)$claims['agency_id'];

// Payload JSON è in $_POST['data'] (multipart/form-data con allegati)
$raw     = $_POST['data'] ?? '{}';
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    err('Campo POST[data] mancante o JSON non valido.', 'VALIDATION_ERROR', 422);
}

$option = (int)($payload['option'] ?? 0);
if (!in_array($option, [1, 2, 3], true)) {
    err('Il campo option deve essere 1 (auto CAI compilato), 2 (auto CAI non compilato) o 3 (non auto).', 'VALIDATION_ERROR', 422);
}

// Recupera agenzia
$ag_stmt = $con->prepare("SELECT nome_agenzia, denuncia_mail FROM agenzie_new WHERE id = ? LIMIT 1");
$ag_stmt->bind_param('i', $agency_id);
$ag_stmt->execute();
$agency = stmt_fetch_assoc($ag_stmt);
$ag_stmt->close();

if ($agency === null) {
    err('Agenzia non trovata.', 'NOT_FOUND', 404);
}

$agency_name  = s($agency['nome_agenzia']);
$denuncia_mail = normalize_email(s($agency['denuncia_mail']));
if ($agency_id === 17) {
    $denuncia_mail = 'sinistri@catinoassicurazioni.it';
}

// ID sinistro con lock
$sinistro_id = next_sinistro_id();

// Crea ZIP
$zip_path = zip_name('sinistri', $agency_id . '-' . $sinistro_id);
$zip = new ZipArchive();
if ($zip->open($zip_path, ZipArchive::CREATE) !== true) {
    $con->rollback();
    err('Impossibile creare l\'archivio ZIP.', 'ZIP_ERROR', 500);
}

$nomecompleto = '';
$email_utente = '';
$tipo_sinistro = '';
$data_sinistro = '';
$descrizione   = '';
$privacy       = s($payload['privacy'] ?? '');
$a_body        = '';

if ($option === 1) {
    // Auto con CAI compilato
    $nomecompleto  = trim(s($payload['cognome'] ?? '') . ' ' . s($payload['nome'] ?? ''));
    $email_utente  = normalize_email(s($payload['email'] ?? ''));
    $tipo_sinistro = 'Auto (CAI Compilato)';
    $data_sinistro = s($payload['dataSinistro'] ?? date('Y-m-d'));
    $descrizione   = s($payload['descrizione'] ?? '');

    add_file_to_zip($zip, $_FILES['fotoCAI']   ?? null, $sinistro_id . 'CAI-'  . $nomecompleto);
    add_file_to_zip($zip, $_FILES['fronteDoc'] ?? null, $sinistro_id . 'FDOC-' . $nomecompleto);
    add_file_to_zip($zip, $_FILES['retroDoc']  ?? null, $sinistro_id . 'RDOC-' . $nomecompleto);

    $a_body = '<h2>NUOVA DENUNCIA SINISTRO AUTO — CAI COMPILATO</h2>'
        . '<p><strong>Denunciante:</strong> ' . htmlspecialchars($nomecompleto) . '</p>'
        . '<p><strong>Email:</strong> ' . htmlspecialchars($email_utente) . '</p>'
        . '<p><strong>Data sinistro:</strong> ' . htmlspecialchars($data_sinistro) . '</p>'
        . '<p><strong>Descrizione:</strong> ' . nl2br(htmlspecialchars($descrizione)) . '</p>';

} elseif ($option === 2) {
    // Auto senza CAI
    $contraente    = $payload['contraente']  ?? [];
    $veicoloA      = $payload['veicoloA']    ?? [];
    $veicoloB      = $payload['veicoloB']    ?? [];
    $conducente    = $payload['conducente']  ?? [];
    $circostanze   = $payload['circostanze'] ?? [];

    $nomecompleto  = trim(s($contraente['cognome'] ?? '') . ' ' . s($contraente['nome'] ?? ''));
    $email_utente  = normalize_email(s($contraente['email'] ?? ''));
    $tipo_sinistro = 'Auto (CAI non Compilato)';
    $data_sinistro = s($payload['dataOraIncidente'] ?? date('Y-m-d H:i'));
    $descrizione   = s($payload['descrizione'] ?? '');

    add_file_to_zip($zip, $_FILES['fronteDoc'] ?? null, $sinistro_id . 'FDOC-' . $nomecompleto);
    add_file_to_zip($zip, $_FILES['retroDoc']  ?? null, $sinistro_id . 'RDOC-' . $nomecompleto);

    $a_body = '<h2>NUOVA DENUNCIA SINISTRO AUTO — CAI NON COMPILATO</h2>'
        . '<p><strong>Denunciante:</strong> ' . htmlspecialchars($nomecompleto) . '</p>'
        . '<p><strong>Email:</strong> ' . htmlspecialchars($email_utente) . '</p>'
        . '<p><strong>Data/Ora incidente:</strong> ' . htmlspecialchars($data_sinistro) . '</p>'
        . '<p><strong>Luogo:</strong> ' . htmlspecialchars(s($payload['luogoIncidente'] ?? '')) . '</p>'
        . '<p><strong>Feriti:</strong> ' . htmlspecialchars(s($payload['feriti'] ?? '')) . '</p>'
        . '<p><strong>Descrizione:</strong> ' . nl2br(htmlspecialchars($descrizione)) . '</p>'
        . '<h3>Veicolo A</h3>'
        . '<p>Targa: ' . htmlspecialchars(s($veicoloA['targaTelaio'] ?? '')) . ' — Marca: ' . htmlspecialchars(s($veicoloA['marca'] ?? '')) . '</p>'
        . '<h3>Veicolo B</h3>'
        . '<p>Targa: ' . htmlspecialchars(s($veicoloB['targaTelaio'] ?? '')) . '</p>';

} else {
    // Non auto (option 3)
    $nomecompleto  = trim(s($payload['cognome'] ?? '') . ' ' . s($payload['nome'] ?? ''));
    $email_utente  = normalize_email(s($payload['email'] ?? ''));
    $tipo_sinistro = 'Non Auto';
    $data_sinistro = s($payload['dataSinistro'] ?? date('Y-m-d'));
    $descrizione   = s($payload['descrizione'] ?? '');

    add_file_to_zip($zip, $_FILES['documentazione'] ?? null, $sinistro_id . 'DOC-'  . $nomecompleto);
    add_file_to_zip($zip, $_FILES['fronteDoc']      ?? null, $sinistro_id . 'FDOC-' . $nomecompleto);
    add_file_to_zip($zip, $_FILES['retroDoc']       ?? null, $sinistro_id . 'RDOC-' . $nomecompleto);

    $a_body = '<h2>NUOVA DENUNCIA SINISTRO NON AUTO</h2>'
        . '<p><strong>Denunciante:</strong> ' . htmlspecialchars($nomecompleto) . '</p>'
        . '<p><strong>Email:</strong> ' . htmlspecialchars($email_utente) . '</p>'
        . '<p><strong>Data sinistro:</strong> ' . htmlspecialchars($data_sinistro) . '</p>'
        . '<p><strong>Descrizione:</strong> ' . nl2br(htmlspecialchars($descrizione)) . '</p>';
}

$zip->close();

// DB insert
$stmt = $con->prepare(
    "INSERT INTO sinistri (id, id_agenzia, nome_denuncia, tipo_sinistro, email_denuncia,
        documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
);
$stmt->bind_param('sssssssss',
    $sinistro_id, $agency_id, $nomecompleto, $tipo_sinistro,
    $email_utente, $zip_path, $data_sinistro, $descrizione, $privacy
);
$stmt->execute();
$stmt->close();
$con->commit();

// Email all'agenzia
try {
    $mail = make_mailer($agency_name);
    $mail->addAddress($denuncia_mail);
    $mail->Subject = 'Nuova denuncia sinistro da ' . $nomecompleto . ' — ' . date('Y-m-d H:i');
    $mail->Body    = $a_body . '<p><em>Documentazione in allegato.</em></p>';
    $mail->AltBody = strip_tags($a_body);
    if (file_exists($zip_path)) $mail->addAttachment($zip_path);
    $mail->send();
} catch (\Throwable $e) {
    // Non bloccante
}

ok(['message' => 'Denuncia inviata con successo.', 'id' => $sinistro_id], 201);
