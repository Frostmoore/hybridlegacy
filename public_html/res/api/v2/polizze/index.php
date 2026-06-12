<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('GET');

$claims    = require_auth();
$user_id   = (int)$claims['sub'];
$agency_id = (int)$claims['agency_id'];

// Recupera CF dell'utente dal DB
$stmt = $con->prepare("SELECT cf FROM clienti WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$stmt->bind_result($user_cf);
$found = $stmt->fetch();
$stmt->close();

if (!$found || empty($user_cf)) {
    err('Codice fiscale non trovato per questo utente.', 'NOT_FOUND', 404);
}

$cf = strtoupper(trim((string)$user_cf));

// Verifica che l'agenzia abbia un token_interno configurato (validazione server-side)
$chk = $con->prepare("SELECT token_interno FROM agenzie_new WHERE id = ? LIMIT 1");
$chk->bind_param('i', $agency_id);
$chk->execute();
$chk->bind_result($token_interno);
$chk->fetch();
$chk->close();

if (empty($token_interno)) {
    err('Agenzia non configurata per il servizio polizze.', 'NOT_CONFIGURED', 403);
}

// Fetch polizze
$stmt = $con->prepare(
    "SELECT n_polizza, contraente, compagnia, ramo, prodotto, targa, frazionamento,
            data_decorrenza, data_scadenza_titolo, data_scadenza_contratto, stato_polizza
     FROM polizze
     WHERE cf = ? AND id_agenzia = ?
     ORDER BY data_scadenza_titolo ASC"
);
$stmt->bind_param('si', $cf, $agency_id);
$stmt->execute();
$stmt->bind_result(
    $n_polizza, $contraente, $compagnia, $ramo, $prodotto, $targa, $frazionamento,
    $data_decorrenza, $data_scadenza_titolo, $data_scadenza_contratto, $stato_polizza
);

$polizze = [];
while ($stmt->fetch()) {
    $polizze[] = [
        'n_polizza'               => (string)$n_polizza,
        'contraente'              => (string)$contraente,
        'compagnia'               => (string)$compagnia,
        'ramo'                    => (string)$ramo,
        'prodotto'                => (string)$prodotto,
        'targa'                   => (string)$targa,
        'frazionamento'           => (string)$frazionamento,
        'data_decorrenza'         => (string)$data_decorrenza,
        'data_scadenza_titolo'    => (string)$data_scadenza_titolo,
        'data_scadenza_contratto' => (string)$data_scadenza_contratto,
        'stato_polizza'           => (string)$stato_polizza,
    ];
}
$stmt->close();

ok([
    'cf'        => $cf,
    'polizze'   => $polizze,
    'count'     => count($polizze),
]);
