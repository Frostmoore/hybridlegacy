<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

include '../../conn.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['result' => 'error', 'http_response_code' => '405', 'data' => []]);
    exit;
}

$raw     = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['result' => 'error', 'http_response_code' => '400', 'data' => []]);
    exit;
}

$cf             = strtoupper(trim((string)($payload['cf']            ?? '')));
$id_agenzia     = (int)($payload['id_agenzia']   ?? 0);
$token_interno  = trim((string)($payload['token_interno'] ?? ''));

if ($cf === '' || $id_agenzia <= 0 || $token_interno === '') {
    http_response_code(400);
    echo json_encode(['result' => 'error', 'http_response_code' => '400', 'message' => 'Parametri cf, id_agenzia e token_interno obbligatori.', 'data' => []]);
    exit;
}

// Verifica token_interno
$chk = $con->prepare("SELECT token_interno FROM agenzie_new WHERE id = ? LIMIT 1");
$chk->bind_param('i', $id_agenzia);
$chk->execute();
$chk->bind_result($stored_token);
$chk->fetch();
$chk->close();

if ($stored_token === null || !hash_equals((string)$stored_token, $token_interno)) {
    http_response_code(401);
    echo json_encode(['result' => 'error', 'http_response_code' => '401', 'message' => 'Token non valido.', 'data' => []]);
    exit;
}

// Fetch polizze
$stmt = $con->prepare(
    "SELECT n_polizza, contraente, compagnia, ramo, prodotto, targa, frazionamento,
            data_decorrenza, data_scadenza_titolo, data_scadenza_contratto, stato_polizza
     FROM polizze
     WHERE cf = ? AND id_agenzia = ?
     ORDER BY data_scadenza_titolo ASC"
);
$stmt->bind_param('si', $cf, $id_agenzia);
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

http_response_code(200);
echo json_encode([
    'result'             => 'ok',
    'http_response_code' => '1',
    'cf'                 => $cf,
    'id_agenzia'         => $id_agenzia,
    'data'               => $polizze,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
