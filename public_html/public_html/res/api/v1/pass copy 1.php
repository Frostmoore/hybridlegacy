<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require '../../PHPMailer/src/Exception.php';
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';

include "../../conn.php";
header("Content-Type:application/json");
$response = file_get_contents('php://input');
$_POST = json_decode($response);
// var_dump($response);
// var_dump($_POST->id);
file_put_contents("php-debug.log", "==== NUOVA REQUEST ====\n", FILE_APPEND);
file_put_contents("php-debug.log", "RAW POST: $response\n", FILE_APPEND);
file_put_contents("php-debug.log", "DECODED POST: ".print_r($_POST, true)."\n", FILE_APPEND);



if (isset($_POST->id) && $_POST->id != '') {
    file_put_contents("php-debug.log", "PASS: id OK (".$_POST->id.")\n", FILE_APPEND);
    if (isset($_POST->token) && $_POST->token != '') {
        file_put_contents("php-debug.log", "PASS: token OK (".$_POST->token.")\n", FILE_APPEND);
        if (isset($_POST->cf) && $_POST->cf != '') {
            file_put_contents("php-debug.log", "PASS: cf OK (".$_POST->cf.")\n", FILE_APPEND);
            $cfRegExp = '/^(?:[A-Z][AEIOU][AEIOUX]|[AEIOU]X{2}|[B-DF-HJ-NP-TV-Z]{2}[A-Z]){2}(?:[\dLMNP-V]{2}(?:[A-EHLMPR-T](?:[04LQ][1-9MNP-V]|[15MR][\dLMNP-V]|[26NS][0-8LMNP-U])|[DHPS][37PT][0L]|[ACELMRT][37PT][01LM]|[AC-EHLMPR-T][26NS][9V])|(?:[02468LNQSU][048LQU]|[13579MPRTV][26NS])B[26NS][9V])(?:[A-MZ][1-9MNP-V][\dLMNP-V]{2}|[A-M][0L](?:[1-9MNP-V][\dLMNP-V]|[0L][1-9MNP-V]))[A-Z]/i';
            $codiceFiscale = strtoupper($_POST->cf);
            $id_agenzia = $_POST->id;
            $token_agenzia = $_POST->token;

            if (!preg_match($cfRegExp, $_POST->cf)) {
                http_response_code(200);
                echo json_encode(['result' => 'invalid_cf', 'http_response_code' => '100']);
                die();
            } else {


                // Fetch Clienti
                $sql_utenti = "SELECT * FROM `clienti`";
                $result_utenti = $con->query($sql_utenti);
                $utenti = array();
                if ($result_utenti->num_rows > 0) {
                    while ($row = $result_utenti->fetch_assoc()) {
                        array_push($utenti, $row);
                    }
                }

                // Fetch Agenzie
                $sql_agenzie = "SELECT * FROM `agenzie_new`";
                $result_agenzie = $con->query($sql_agenzie);
                $agenzie = array();
                if ($result_agenzie->num_rows > 0) {
                    while ($row = $result_agenzie->fetch_assoc()) {
                        array_push($agenzie, $row);
                    }
                }
                foreach ($agenzie as $agenzia) {
                    if ($id_agenzia == $agenzia['id']) {
                        $email_agenzia = explode("|", $agenzia['info_email_sedi'])[0];
                        $nome_agenzia = $agenzia['nome_agenzia'];
                    }
                }

                // Verify Utente & Send e-mail
                foreach ($utenti as $utente) {
                    if ($utente['cf'] == $codiceFiscale) {
                        $currentid = $utente['id'];
                        $token_registrazione = $utente['activation_token'];
                        $email_utente = $utente['email'];

                        // Generate Mail 
                        $to = $email_utente;
                        $from = $email_agenzia;
                        $fromname = $nome_agenzia;
                        $subject = 'Richiesta di Modifica Password ricevuta su ' . $nome_agenzia . '.';
                        $body_contents = '<h2>Richiesta di Modifica Password ricevuta su ' . $fromname . '</h2>';
                        $body_contents .= '<p>Abbiamo ricevuto una richiesta di modifica password su ' . $fromname . ', se non sei stato tu a richiederla, puoi ignorare questa e-mail e la password non verrà modificata. <br>Se invece sei stato tu a richiedere la reimpostazione della tua password, puoi cliccare sul link di seguito per effettuare la reimpostazione:</p>';
                        $body_contents .= '<a href=https://www.hybridandgogsv.it/cambiapassword.php?a=' . $currentid . '&b=' . $token_registrazione . '&c=' . $id_agenzia . '>Reimposta la tua Password!</a>';
                        $altBody = 'Richiesta di Modifica Password ricevuta su ' . $fromname . "!\n";
                        $altBody .= "Abbiamo ricevuto una richiesta di modifica password su ' . $fromname . ', se non sei stato tu a richiederla, puoi ignorare questa e-mail e la password non verrà modificata. Se invece sei stato tu a richiedere la reimpostazione della tua password, puoi copiare l\'indirizzo di seguito e incollarlo sulla barra degli indirizzi del tuo browser per effettuare la reimpostazione:\n";
                        $altBody .= 'https://www.hybridandgogsv.it/cambiapassword.php?a=' . $currentid . '&b=' . $token_registrazione . '&c=' . $id_agenzia;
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
                            http_response_code(500);
                            header('Content-Type: application/json; charset=utf-8');
                            $response = ['result' => 'Impossibile Inviare e-mail', 'http_response_code' => '100'];
                            echo json_encode($response, JSON_PRETTY_PRINT);
                        } else {

                            // Response
                            http_response_code(200);
                            header('Content-Type: application/json; charset=utf-8');
                            $response = ['result' => 'E-mail inviata', 'http_response_code' => '6'];
                            echo json_encode($response, JSON_PRETTY_PRINT);
                        }
                    }
                }
            }
        } else {
            file_put_contents("php-debug.log", "FAIL: cf MISSING/EMPTY\n", FILE_APPEND);
        }
    } else {
        file_put_contents("php-debug.log", "FAIL: token MISSING/EMPTY\n", FILE_APPEND);
    }
} else {
    file_put_contents("php-debug.log", "FAIL: id MISSING/EMPTY\n", FILE_APPEND);
}

// Se il codice arriva qui, non è stato trovato l'utente oppure qualche if non è stato soddisfatto:
if (!headers_sent()) {
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'result' => 'Utente non trovato o richiesta non valida',
        'http_response_code' => '404'
    ]);
}