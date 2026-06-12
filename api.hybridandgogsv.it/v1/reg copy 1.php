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
$response = file_get_contents('php://input', true);
$_POST = json_decode($response);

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
                // $codiceagenzia_utente = $_POST->codagenzia;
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
                
                    // Se il CF è uguale a quello dell'utente che sta provando a registrarsi
                    // ed è diverso da quello che vogliamo ignorare
                    if ($cf == strtoupper($codicefiscale_utente) && $cf != strtoupper($escape_str_uno)) {
                        http_response_code(200);
                        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3']);
                        die();
                    }
                
                    if ($utente['username'] == $username_utente) {
                        http_response_code(200);
                        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3']);
                        die();
                    }
                
                    if ($utente['email'] == $email_utente) {
                        http_response_code(200);
                        echo json_encode(['result' => 'not_registered', 'http_response_code' => '3']);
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
                        // if ($agenzia['codiceagenzia'] != $codiceagenzia_utente) {
                        //     http_response_code(200);
                        //     echo json_encode(['result' => 'not_registered', 'http_response_code' => '4']);
                        //     die();
                        // } else {
                        // Fetch email agenzia
                        $email_agenzia = explode('|', $agenzia['info_email_sedi'])[0];
                        $nome_agenzia = $agenzia['nome_agenzia'];
                        // }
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
                $length = 10;
                // $token_registrazione = substr(str_shuffle('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 1, $length);
                $token_registrazione = RandomString();

                // Query Registrazione
                $sql_insert_utente = "INSERT INTO `clienti` (`id`, `username`, `password`, `email`, `telefono`, `nome`, `cognome`, `cf`, `datadinascita`, `agenziaid`, `playerid`, `privacyuno`, `privacydue`, `privacytre`, `privacyquattro`, `active`, `activation_token`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_insert_utente = $con->prepare($sql_insert_utente);
                $stmt_insert_utente->bind_param('sssssssssssssssss', $currentid, $username_utente, $password_utente, $email_utente, $telefono_utente, $nome_utente, $cognome_utente, $codicefiscale_utente, $datadinascita_utente, $id_agenzia, $playerId, $privacy1_utente, $privacy2_utente, $privacy3_utente, $privacy4_utente, $active, $token_registrazione);
                $stmt_insert_utente->execute();
                $stmt_insert_utente->close();

                // Generate Mail 
                $to = $email_utente;
                $from = $email_agenzia;
                $fromname = $nome_agenzia;
                $subject = 'Attiva il tuo account su ' . $nome_agenzia . '.';
                $body_contents = '<h2>Attiva il tuo account su ' . $fromname . '</h2>';
                $body_contents .= '<p>Hai effettuato con successo la registrazione all\'app di ' . $fromname . ', clicca sul link di seguito per attivare il tuo account:</p>';
                $body_contents .= '<a href=https://www.hybridandgogsv.it/attivacliente.php?a=' . $currentid . '&b=' . $token_registrazione . '>Attiva il tuo Account!</a>';
                $altBody = 'Attiva il tuo account su ' . $fromname . '!\n';
                $altBody .= 'Hai effettuato con successo la registrazione all\'app di ' . $fromname . ', copia il link di seguito e incollalo sulla barra degli indirizzi del tuo browser per portare a termine la registrazione:\n';
                $altBody .= 'https://www.hybridandgogsv.it/attivacliente.php?a=' . $currentid . '&b=' . $token_registrazione;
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
                $mail->setFrom('r.ronconi@smp-digital.it', $fromname); // Cambiare FROM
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
                    http_response_code(500);
                    header('Content-Type: application/json; charset=utf-8');
                    $response = ['result' => 'Impossibile Inviare e-mail', 'http_response_code' => '100'];
                    echo json_encode($response, JSON_PRETTY_PRINT);
                } else {
                    
                    // Seconda mail: notifica agenzia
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
                    $body_admin .= "<ul>";
                    $body_admin .= "<li><strong>Nome:</strong> $nome_utente</li>";
                    $body_admin .= "<li><strong>Cognome:</strong> $cognome_utente</li>";
                    $body_admin .= "<li><strong>Codice Fiscale:</strong> $codicefiscale_utente</li>";
                    $body_admin .= "<li><strong>Data di Nascita:</strong> $datadinascita_utente</li>";
                    $body_admin .= "<li><strong>Email:</strong> $email_utente</li>";
                    $body_admin .= "<li><strong>Telefono:</strong> $telefono_utente</li>";
                    $body_admin .= "<li><strong>Username:</strong> $username_utente</li>";
                    $body_admin .= "<li><strong>Player ID:</strong> $playerId</li>";
                    $body_admin .= "<li><strong>Token di Attivazione:</strong> $token_registrazione</li>";
                    $body_admin .= "</ul>";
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
                    
                    $mail2->send(); // non serve controllare se fallisce, non è bloccante
                    // Response
                    http_response_code(200);
                    header('Content-Type: application/json; charset=utf-8');
                    $response = ['result' => 'connesso', 'http_response_code' => '5'];
                    echo json_encode($response, JSON_PRETTY_PRINT);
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