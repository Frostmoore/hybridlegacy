<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require '../../PHPMailer/src/Exception.php';
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';

include "../../conn.php";
// header("Content-Type:application/json");
// $response = file_get_contents('php://input', true);
$_POST = json_decode($_POST['data']);

$dati = array();
$agenzie = array();
$sql = 'SELECT * FROM `agenzie_new`';
$result = $con->query($sql);
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        array_push($agenzie, $row);
    }
}

$agenzia = array();
foreach ($agenzie as $age) {
    if ($age['id'] == $_POST->id) {
        $agenzia = $age;
    }
}

$sqlid = "SELECT MAX(id) FROM documenti";
$result = $con->query($sqlid);
$row = $result->fetch_array();
$latestid = $row[0];
$currentid = (int)$latestid + 1;

$idagenzia = $_POST->id;
$nome = $_POST->nome;
$cognome = $_POST->cognome;
$email = $_POST->email;
$telefono = $_POST->telefono;
$indirizzo = $_POST->indirizzo;
$fotoCai = $_FILES['documentazione'];
$privacy = $_POST->privacy;
$descrizione = $_POST->descrizione;
$dati = [
    'idagenzia' => $idagenzia,
    'nome' => $nome,
    'cognome' => $cognome,
    'email' => $email,
    'telefono' => $telefono,
    'indirizzo' => $indirizzo,
    'documentazione' => $fotoCai,
    'descrizione' => $descrizione,
    'privacy' => $privacy
];


// CAI 
$response = 'error generic';

// Create ZIP
$zip = new ZipArchive();
$zip_file_name = __DIR__ . '/uploads/documenti/' . date('Ymd') . '-' . $dati['idagenzia'] . '-' . $currentid . '-' . 'documentazione.zip';

if($zip->open($zip_file_name, ZipArchive::CREATE)){
    // fotoCAI
    $xpFotoCAI = explode('.', $dati['documentazione']['name']);
    $extFotoCAI = end($xpFotoCAI);
    $zip->addFile($dati['documentazione']['tmp_name'], $currentid . 'DOC-' . $dati['cognome'] . $dati['nome'] . '.' . $extFotoCAI);

    $nomecompleto = $dati['cognome'] . ' ' . $dati['nome'];
    $dataoggi = date('Y-m-d H:i:s');
    $a_oggetto = "Caricamento nuovo Documento da " . $nomecompleto . " - " . $dataoggi . 'CAI COMPILATO';
    $u_oggetto = "Conferma caricamento nuovo Documento - " . $dataoggi;
    $a_destinatario = $agenzia['quick_email'];
    $u_destinatario = $dati['email'];
    $a_messaggio = "";
    $u_messaggio = "<h2>Conferma caricamento nuovo Documento</h2><br /><p>Gentile " . $nomecompleto . ",</p><p>Abbiamo ricevuto il tuo documento, ti invieremo una mail di conferma appena possibile.</p><p>Il team di <b>" . $agenzia['nome_agenzia'] . "</b></p>";
    

    // DB Insert
    $stmt = $con->prepare("INSERT INTO documenti (id_agenzia, nome_denuncia, email_denuncia, documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssss", $dati['idagenzia'], $nomecompleto, $dati['email'], $zip_file_name, $dataoggi, $dati['descrizione'], $dati['privacy']);
    $stmt->execute();
    $stmt->close();

    $response = 'db_success';
}
$zip->close();

// Send e-mail
$attachment_file = $zip_file_name;
$a_messaggio = '
<h2><strong>NUOVO DOCUMENTO CARICATO</strong></h2>
<p><strong>Inviante</strong>: ' . $nomecompleto . '</p>
<p><strong>e-mail Inviante</strong>: <a href="mailto:' . $dati['email'] . '">' . $dati['email'] . '</a></p>
<p><strong>Data Invio</strong>: ' . date('Y-m-d') . '</p>
<p><strong>Descrizione</strong>: ' . $dati['descrizione'] . '</p>
<p><strong>In allegato, la documentazione presentata dall\'inviante.</strong></p>
';
$headers = 'From: ' . $agenzia['quick_email'] . '<' . $agenzia['quick_email'] . '>';

// ADMIN PHPMailer setup and send
$mail_a = new PHPMailer;
//$mail->SMTPDebug = SMTP::DEBUG_SERVER;
$mail_a->isSMTP();
$mail_a->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
$mail_a->Host = "smtps.aruba.it";
$mail_a->Port = 587;
$mail_a->SMTPAuth = true;
$mail_a->Username = $mail_username;
$mail_a->Password = $mail_password;
$mail_a->setFrom('r.ronconi@seemypage.it', $agenzia['quick_email']); // Cambiare FROM
$mail_a->AddReplyTo($agenzia['denuncia_mail'], $agenzia['nome_agenzia']);
$mail_a->addAddress($a_destinatario);
// $mail_a->addAddress('r.ronconi@smp-digital.it');
//$mail_a->addAddress('ronconi.ric@gmail.com');
$mail_a->Subject = $a_oggetto;
$mail_a->isHTML(true);
$mail_a->Body = $a_messaggio;
$mail_a->AltBody = 'Messaggi HTML non supportati';
$mail_a->addAttachment($zip_file_name);
$mail_a->SMTPOptions = array(
    'ssl' => array(
        'verify_peer' => false,
        'verify_peer_name' => false,
        'allow_self_signed' => true
    )
);


if (!$mail_a->send()) {
    $error = "Errore PHPMailer: " . $mail_a->ErrorInfo;
    http_response_code(500);
    echo json_encode([
        'error' => $error,
        'data' => $dati
    ]);
    exit;
} else {
    $response = 'ok';
}

// $gino = $_POST;
// $gino = json_encode($agenzia);
// $mario = json_encode($_FILES);
// echo $gino;

if($response == 'ok') {
    http_response_code(200);
    $response = [
        'success' => true,
        'message' => 'Notifica inviata con successo!',
        'data' => $dati
    ];
} else {
    http_response_code(400);
    $response = [
        'error' => 'Errore durante l\'invio della notifica.',
        'data' => $dati,
        'errore' => $error
    ];
}

$jsonResponse = json_encode($response);
echo($jsonResponse);