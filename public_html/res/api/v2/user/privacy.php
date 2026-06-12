<?php
declare(strict_types=1);
require_once __DIR__ . '/../_bootstrap.php';

require_method('PATCH');
$claims  = require_auth();
$user_id = (int)$claims['sub'];

$b             = json_body();
$privacy_id    = s($b['privacy_id']     ?? '');
$privacy_value = ($b['privacy_value'] ?? false) ? '1' : '0';

$column_map = [
    '1' => 'privacyuno',
    '2' => 'privacydue',
    '3' => 'privacytre',
    '4' => 'privacyquattro',
];

if (!array_key_exists($privacy_id, $column_map)) {
    err('privacy_id deve essere 1, 2, 3 o 4.', 'VALIDATION_ERROR', 422);
}

$column = $column_map[$privacy_id];
$value  = $privacy_value . '|' . date('Y-m-d H:i:s');

$stmt = $con->prepare("UPDATE clienti SET `$column` = ? WHERE id = ?");
$stmt->bind_param('si', $value, $user_id);
$stmt->execute();
$stmt->close();

ok(['message' => 'Privacy aggiornata.', 'privacy_id' => $privacy_id, 'value' => $value]);
