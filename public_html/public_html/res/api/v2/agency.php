<?php
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';

require_method('GET');

$agency_id    = (int)($_GET['id']    ?? 0);
$agency_token = s($_GET['token'] ?? '');

if ($agency_id <= 0 || $agency_token === '') {
    err('I parametri id e token sono obbligatori.', 'VALIDATION_ERROR', 422);
}

// Verifica token
$stmt = $con->prepare("SELECT token FROM agenzie_new WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $agency_id);
$stmt->execute();
$row = stmt_fetch_assoc($stmt);
$stmt->close();

if ($row === null || !hash_equals(s($row['token']), $agency_token)) {
    err('Token agenzia non valido.', 'UNAUTHORIZED', 401);
}

// Fetch completo
$stmt = $con->prepare(
    "SELECT nome_app, nome_agenzia, logo_agenzia, header_agenzia, colori,
            facebook_agenzia, instagram_agenzia, linkedin_agenzia, google_agenzia, sito_agenzia,
            info_titolo, info_immagine, info_nomi_sedi, info_indirizzi_sedi, info_testo_orari,
            info_orari_sedi, info_recensioni_sedi, info_telefono_sedi, info_email_sedi,
            info_mappa_sedi, info_sito_sedi, notifica_titolo, notifica_testo, notifica_link,
            notifica_immagine, contatti_immagine, contatti_titolo, numeri_utili_labels,
            numeri_utili_colori, numeri_utili_salute, numeri_utili_assistenza, numeri_utili_noleggio,
            denuncia_immagine, denuncia_titolo, denuncia_testo_grassetto, preventivo_immagine,
            preventivo_testo_grassetto, preventivo_titolo, documento_immagine,
            documento_testo_grassetto, documento_titolo, quick_telefono, quick_whatsapp,
            quick_email, attiva, denuncia_mail, codiceagenzia, privacy_agenzia,
            assisecret, assiurl, sintesi_token, sintesi_lic, sintesi_azi, sintesi_age,
            os_app_id, os_api_key
     FROM agenzie_new WHERE id = ? LIMIT 1"
);
$stmt->bind_param('i', $agency_id);
$stmt->execute();
$agency = stmt_fetch_assoc($stmt);
$stmt->close();

if ($agency === null) {
    err('Agenzia non trovata.', 'NOT_FOUND', 404);
}

$clean = [];
foreach ($agency as $k => $v) {
    $clean[$k] = mb_convert_encoding(s($v), 'UTF-8', 'UTF-8');
}

ok($clean);
