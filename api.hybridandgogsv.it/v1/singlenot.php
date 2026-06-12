<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include "../../conn.php";

$con->set_charset("utf8mb4");

$request = file_get_contents('php://input', true);
$json = json_decode($request);

// $username = $json->username;
$id = $_POST['id'];

$sql = "SELECT * FROM `notifiche`";
$result = $con->query($sql);
$notifiche = array();
$notifica_sel = array();
$response = array();
if ($result->num_rows > 0) {

    while ($row = $result->fetch_assoc()) {
        array_push($notifiche, $row);
    }

    foreach ($notifiche as $notifica) {
        if ($notifica['id'] == $id) {
            $notifica_sel = $notifica;
        }
    }

    $response['status'] = 'ok';
    $response['error'] = 'none';
    $response['error_code'] = '';
    $response['data'] = $notifica_sel;

    echo json_encode($response);

} else {

    $response['status'] = 'ko';
    $response['error'] = 'Error connecting to Database. Check internet Connection';
    $response['error_code'] = 1;
    $response['data'] = '';

    echo json_encode($response);

}