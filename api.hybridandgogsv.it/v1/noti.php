<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include "../../conn.php";
$con->set_charset("utf8mb4");

$username = $_POST['username'] ?? '';
if($username == '' || !$username) {
    die();
}
$normalized_username = strtolower(trim($username));

// Debug log
file_put_contents("debug_notifiche.txt", date("Y-m-d H:i:s") . " USERNAME RICEVUTO: '$username'\n", FILE_APPEND);

$sql = "SELECT * FROM `notifiche` ORDER BY dataora DESC";
$result = $con->query($sql);
$notifiche_sel = [];
$response = [];

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $destinatari = array_map(function($d) { return strtolower(trim($d)); }, explode(',', $row['destinatari']));
        file_put_contents("debug_notifiche.txt", "ROW DEST: " . print_r($destinatari, true) . "\n", FILE_APPEND);
        if (in_array($normalized_username, $destinatari)) {
            $notifiche_sel[] = $row;
        }
    }

    $response = [
        'status' => 'ok',
        'error' => 'none',
        'error_code' => '',
        'data' => $notifiche_sel
    ];
} else {
    $response = [
        'status' => 'ko',
        'error' => 'Error connecting to Database. Check internet Connection',
        'error_code' => 1,
        'data' => ''
    ];
}

echo json_encode($response);
?>