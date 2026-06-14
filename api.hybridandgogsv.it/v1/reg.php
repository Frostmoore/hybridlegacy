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

$response = file_get_contents('php://input', true);
$_POST = json_decode($response);

function privacyRow($label, $val) {
    if (strpos($val, '|') !== false) {
        list($flag, $date) = explode('|', $val, 2);
        $yesno = $flag == '1' ? '<b style="color:green;">Si</b>' : '<b style="color:red;">✘ No</b>';
        $data = date('d/m/Y H:i', strtotime($date));
        return "<li><strong>$label:</strong> $yesno <span style='color:#888;'>($data)</span></li>";
    }
    return "<li><strong>$label:</strong> <b style='color:red;'>—</b></li>";
}
function renderUserDataHtml($data) {
    $html = "<ul>";
    $html .= "<li><strong>Nome:</strong> {$data['nome']}</li>";
    $html .= "<li><strong>Cognome:</strong> {$data['cognome']}</li>";
    $html .= "<li><strong>Codice Fiscale:</strong> {$data['cf']}</li>";
    $html .= "<li><strong>Data di Nascita:</strong> {$data['datadinascita']}</li>";
    $html .= "<li><strong>Email:</strong> {$data['email']}</li>";
    $html .= "<li><strong>Telefono:</strong> {$data['telefono']}</li>";
    $html .= "<li><strong>Username:</strong> {$data['username']}</li>";
    $html .= "<li><strong>Player ID:</strong> {$data['playerid']}</li>";
    $html .= "</ul>";

    // Consensi privacy
    $html .= "<h3>Consensi Privacy</h3><ul style='margin-bottom:16px;'>";
    $html .= privacyRow("Liberatoria", $data['privacy1']);
    $html .= privacyRow("Informazione", $data['privacy2']);
    $html .= privacyRow("Comun. a Terzi", $data['privacy3']);
    $html .= privacyRow("Profilazione", $data['privacy4']);
    $html .= "</ul>";
    return $html;
}
function RandomString()
{
    $length = 10;
    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[random_int(0, $charactersLength - 1)];
    }
    return $randomString;
}

if (isset($_POST->id) && $_POST->id != "") {
    if (isset($_POST->token) && $_POST->token != "") {
        if (isset($_POST->username)) {
            if (isset($_POST->password)) {

                // Parameters
                $id_agenzia = $_POST->id;
                $token_utente = $_POST->token;
                $username_utente = $_POST->username;
                $password_utente = $_POST->password;
                $nome_utente = $_POST->nome;
                $email_utente = $_POST->email;
                $telefono_utente = $_POST->telefono;
                $cognome_utente = $_POST->cognome;
                $datadinascita_utente = $_POST->datadinascita;
                $codicefiscale_utente = $_POST->cf;
                $playerId = $_POST->playerid;
                $privacy1_utente = $_POST->privacy1;
                $privacy2_utente = $_POST->privacy2;
                $privacy3_utente = $_POST->privacy3;
                $privacy4_utente = $_POST->privacy4;
                $escape_str_uno = 'PPLSRA89L57H501S';

                // Query Utente
                $sql_utente = "SELECT * FROM `clienti`";
                $result_utenti = $con->query($sql_utente);
                $utenti = array();
                if ($result_utenti->num_rows > 0) {
                    while ($row = $result_utenti->fetch_assoc()) {
                        array_push($utenti, $row);
                    }
                }
                foreach ($utenti as $utente) {
                    $cf = strtoupper($utente['cf']);
                    if ($cf == strtoupper($codicefiscale_utente)) {
                        http_response_code(200);
                        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3', 'data' => 'CF']);
                        die();
                    }
                    if ($utente['username'] == $username_utente) {
                        http_response_code(200);
                        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3', 'data' => 'username']);
                        die();
                    }
                    if ($utente['email'] == $email_utente) {
                        http_response_code(200);
                        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3', 'data' => 'email']);
                        die();
                    }
                }

                $currentid = '';
                $resUID = mysqli_query($con, "SELECT * FROM `clienti` ORDER BY `id` DESC LIMIT 1");
                $rowUID = mysqli_fetch_array($resUID);
                $currentid = $rowUID['id'] + 1;

                // Query Agenzia
                $sql_agenzia = "SELECT * FROM `agenzie_new`";
                $result_agenzie = $con->query($sql_agenzia);
                $agenzie = array();
                if ($result_agenzie->num_rows > 0) {
                    while ($row = $result_agenzie->fetch_assoc()) {
                        array_push($agenzie, $row);
                    }
                }
                foreach ($agenzie as $agenzia) {
                    if ($agenzia['id'] == $id_agenzia) {
                        $email_agenzia = explode('|', $agenzia['info_email_sedi'])[0];
                        $nome_agenzia = $agenzia['nome_agenzia'];
                    }
                }

                // Dati Registrazione
                $password_utente = password_hash($password_utente, PASSWORD_DEFAULT);
                $privacy1_utente .= "|" . date("Y-m-d H:i:s");
                $privacy2_utente .= "|" . date("Y-m-d H:i:s");
                $privacy3_utente .= "|" . date("Y-m-d H:i:s");
                $privacy4_utente .= "|" . date("Y-m-d H:i:s");
                $codicefiscale_utente = strtoupper($codicefiscale_utente);
                $active = '0';
                $token_registrazione = RandomString();

                // Dati da passare alle email
                $userData = [
                    'nome'      => $nome_utente,
                    'cognome'   => $cognome_utente,
                    'cf'        => $codicefiscale_utente,
                    'datadinascita' => $datadinascita_utente,
                    'email'     => $email_utente,
                    'telefono'  => $telefono_utente,
                    'username'  => $username_utente,
                    'playerid'  => $playerId,
                    'privacy1'  => $privacy1_utente,
                    'privacy2'  => $privacy2_utente,
                    'privacy3'  => $privacy3_utente,
                    'privacy4'  => $privacy4_utente,
                ];

                // --- EMAIL UTENTE ---
                $to = $email_utente;
                $from = $email_agenzia;
                $fromname = $nome_agenzia;
                $subject = 'Attiva il tuo account su ' . $nome_agenzia . '.';
                $body_contents = '<h2>Attiva il tuo account su ' . $fromname . '</h2>';
                $body_contents .= '<p>Hai effettuato con successo la registrazione all\'app di ' . $fromname . ', clicca sul link di seguito per attivare il tuo account:</p>';
                $body_contents .= '<a href=https://www.hybridandgogsv.it/attivacliente.php?a=' . $currentid . '&b=' . $token_registrazione . '>Attiva il tuo Account!</a>';
                $body_contents .= '<h3>Dati della tua registrazione:</h3>';
                $body_contents .= renderUserDataHtml($userData);

                $altBody = 'Attiva il tuo account su ' . $fromname . "!\n";
                $altBody .= 'Hai effettuato con successo la registrazione all\'app di ' . $fromname . ", copia il link di seguito e incollalo sulla barra degli indirizzi del tuo browser per portare a termine la registrazione:\n";
                $altBody .= 'https://www.hybridandgogsv.it/attivacliente.php?a=' . $currentid . '&b=' . $token_registrazione . "\n";
                $altBody .= "Dati di registrazione:\n";
                foreach ($userData as $k => $v) { $altBody .= ucfirst($k) . ': ' . $v . "\n"; }

                $mail = new PHPMailer;
                $mail->isSMTP();
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Host = "smtps.aruba.it";
                $mail->Port = 587;
                $mail->SMTPAuth = true;
                $mail->Username = $mail_username;
                $mail->Password = $mail_password;
                // $mail->setFrom('r.ronconi@smp-digital.it', $fromname);
                $mail->setFrom('no-reply@seemypage.it', $fromname);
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
                    // http_response_code(500);
                    // header('Content-Type: application/json; charset=utf-8');
                    // $response = ['result' => 'Impossibile Inviare e-mail', 'http_response_code' => '100'];
                    // echo json_encode($response, JSON_PRETTY_PRINT);
                    http_response_code(500);
                    header('Content-Type: application/json; charset=utf-8');
                    $response = ['result' => 'Impossibile Inviare e-mail', 'http_response_code' => '100', 'mailError' => $mail->ErrorInfo];
                    echo json_encode($response, JSON_PRETTY_PRINT);
                    die(); // FERMA TUTTO QUI
                } else {

                    // --- EMAIL AGENZIA ---
                    $mail2 = new PHPMailer;
                    $mail2->isSMTP();
                    $mail2->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail2->Host = "smtps.aruba.it";
                    $mail2->Port = 587;
                    $mail2->SMTPAuth = true;
                    $mail2->Username = $mail_username;
                    $mail2->Password = $mail_password;
                    $mail2->setFrom('r.ronconi@smp-digital.it', $fromname);
                    $mail2->addAddress($email_agenzia);
                    $mail2->Subject = 'Nuova registrazione utente sulla tua agenzia';
                    $mail2->isHTML(true);

                    $body_admin = "<h2>Nuova registrazione ricevuta</h2>";
                    $body_admin .= "<h3>Dati della registrazione:</h3>";
                    $body_admin .= renderUserDataHtml($userData);
                    $body_admin .= "<p>Vai alla dashboard per ulteriori dettagli.</p>";

                    $mail2->Body = $body_admin;
                    $mail2->AltBody = strip_tags(str_replace(["<br>", "<li>", "</li>"], ["\n", "- ", "\n"], $body_admin));
                    $mail2->SMTPOptions = array(
                        'ssl' => array(
                            'verify_peer' => false,
                            'verify_peer_name' => false,
                            'allow_self_signed' => true
                        )
                    );

                    $mail2->send(); // Non bloccante
                    // Response
                    http_response_code(200);
                    header('Content-Type: application/json; charset=utf-8');
                    $response = ['result' => 'connesso', 'http_response_code' => '5'];
                    echo json_encode($response, JSON_PRETTY_PRINT);
                    
                    
                    $sql_insert_utente = "INSERT INTO `clienti` (`id`, `username`, `password`, `email`, `telefono`, `nome`, `cognome`, `cf`, `datadinascita`, `agenziaid`, `playerid`, `privacyuno`, `privacydue`, `privacytre`, `privacyquattro`, `active`, `activation_token`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt_insert_utente = $con->prepare($sql_insert_utente);
                    $stmt_insert_utente->bind_param('sssssssssssssssss', $currentid, $username_utente, $password_utente, $email_utente, $telefono_utente, $nome_utente, $cognome_utente, $codicefiscale_utente, $datadinascita_utente, $id_agenzia, $playerId, $privacy1_utente, $privacy2_utente, $privacy3_utente, $privacy4_utente, $active, $token_registrazione);
                    $stmt_insert_utente->execute();
                    $stmt_insert_utente->close();

                    // Sync verso il NUOVO server (transizione v1→v2), non bloccante
                    require_once __DIR__ . '/../sync_to_new.php';
                    sync_to_new('cliente', [
                        'id' => $currentid, 'username' => $username_utente, 'password' => $password_utente,
                        'email' => $email_utente, 'telefono' => $telefono_utente, 'nome' => $nome_utente,
                        'cognome' => $cognome_utente, 'cf' => $codicefiscale_utente, 'datadinascita' => $datadinascita_utente,
                        'agenziaid' => $id_agenzia, 'playerid' => $playerId, 'privacyuno' => $privacy1_utente,
                        'privacydue' => $privacy2_utente, 'privacytre' => $privacy3_utente,
                        'privacyquattro' => $privacy4_utente, 'active' => $active, 'activation_token' => $token_registrazione,
                    ]);
                }
            } else {
                die("Inserisci una Password.");
            }
        } else {
            die("Inserisci un Nome Utente.");
        }
    } else {
        die("Accesso Negato! No Token");
    }
} else {
    die("Accesso Negato! No ID");
}
?>