<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('GET');
$claims   = require_auth();
$username = strtolower(trim(s($claims['username'] ?? '')));

if ($username === '') {
    err('Token non contiene username.', 'UNAUTHORIZED', 401);
}

$con->set_charset('utf8mb4');

$stmt = $con->prepare(
    "SELECT id, notifica_titolo, notifica_testo, notifica_link, notifica_immagine,
            destinatari, letta_da, dataora
     FROM notifiche
     ORDER BY dataora DESC
     LIMIT 200"
);
$stmt->execute();
$rows = stmt_fetch_all($stmt);
$stmt->close();

$result = [];
foreach ($rows as $row) {
    $destinatari = array_map(
        fn($d) => strtolower(trim($d)),
        explode(',', s($row['destinatari']))
    );
    if (!in_array($username, $destinatari, true)) continue;

    $letta_da = array_filter(
        array_map('trim', explode(',', s($row['letta_da'])))
    );

    $result[] = [
        'id'               => s($row['id']),
        'titolo'           => s($row['notifica_titolo']),
        'testo'            => s($row['notifica_testo']),
        'link'             => s($row['notifica_link']),
        'immagine'         => s($row['notifica_immagine']),
        'dataora'          => s($row['dataora']),
        'letta'            => in_array($username, $letta_da, true),
    ];
}

ok($result);
