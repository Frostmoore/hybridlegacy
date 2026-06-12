<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

include "conn.php";
// header("Content-Type:application/json");
// $response = file_get_contents('php://input', true);
// $_POST = json_decode($response);

$undecoded_json = filter_input(INPUT_POST, 'json');
$json = json_decode($undecoded_json);
$id = $json->id;
$nuova_password = $json->nuova_password;
$id_agenzia = $json->id_agenzia;
$password = password_hash($nuova_password, PASSWORD_DEFAULT);

// Insert Statement
$sql = "UPDATE `clienti` SET `password` = ? WHERE `id` = ?";
$stmt = $con->prepare($sql);
$stmt->bind_param('ss', $password, $id);

// Select Utente Stattement
$utenti = array();
$sql_select = "SELECT * FROM `clienti`";
$result = $con->query($sql_select);
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        array_push($utenti, $row);
    }
} else {
    echo "No results found in db for 'clienti'";
    die();
}

$email_utente = '';
$username_utente = '';
foreach ($utenti as $utente) {
    if ($utente['id'] == $id) {
        $email_utente = $utente['email'];
        $username_utente = $utente['username'];
    }
}

// Select Agenzia Statement
$agenzie = array();
$sql_agenzia = "SELECT * FROM `agenzie_new`";
$result_agenzie = $con->query($sql_agenzia);
if ($result_agenzie->num_rows > 0) {
    while ($row_agenzie = $result_agenzie->fetch_assoc()) {
        array_push($agenzie, $row_agenzie);
    }
} else {
    echo 'No results found in db for \'agenzie\'';
    die();
}

$email_agenzia = '';
$nome_agenzia = '';
foreach ($agenzie as $agenzia) {
    if ($agenzia['id'] == $id_agenzia) {
        $email_agenzia = explode("|", $agenzia['info_email_sedi'])[0];
        $nome_agenzia = $agenzia['nome_agenzia'];
    }
}


if ($stmt->execute()) {
    // Generate Mail 
    $to = $email_utente;
    $from = $email_agenzia;
    $fromname = $nome_agenzia;
    $subject = 'Password modificata per l\'utente: ' . $username_utente . '.';
    $body_contents = '<h2>Password modificata su ' . $fromname . ' per l\'utente: ' . $username_utente . '</h2>';
    $body_contents .= '<p>Hai reimpostato con successo la tua password su ' . $fromname . ', accedi all\'app per continuare a navigare.</p>';
    $altBody = 'Password modificata su ' . $fromname . ' per l\'utente: ' . $username_utente . "!\n";
    $altBody .= 'Hai reimpostato con successo la tua password su  ' . $fromname . ", accedi all'app per continuare a navigare.";
    $headers = 'From: ' . $fromname . '<' . $email_agenzia . '>';

    // PHPMailer setup and send
    $mail = new PHPMailer;
    $mail->isSMTP();
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Host = "smtps.aruba.it";
    $mail->Port = 587;
    $mail->SMTPAuth = true;
    $mail->Username = $mail_username;
    $mail->Password = $mail_password;
    $mail->setFrom('no-reply@seemypage.it', $fromname); // Cambiare FROM
    $mail->addAddress($email_utente);
    $mail->Subject = $subject;
    $mail->isHTML(true);
    $mail->Body = $body_contents;
    $mail->AltBody = $altBody;
    $mail->SMTPOptions = array(
        'ssl' => array(
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        )
    );

    if (!$mail->send()) {
        echo 'error';
    } else {
        echo 'success';
    }
} else {
    echo 'error';
}
$stmt->close();
die();