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

function logmsg($msg) {
    // logging disabilitato in produzione
}

$risposta = false;

if (isset($_POST->id) && $_POST->id != '') {
    logmsg("PASS: id OK ({$_POST->id})");
    if (isset($_POST->token) && $_POST->token != '') {
        logmsg("PASS: token OK ({$_POST->token})");
        if (isset($_POST->cf) && $_POST->cf != '') {
            logmsg("PASS: cf OK ({$_POST->cf})");
            $cfRegExp = '/^(?:[A-Z][AEIOU][AEIOUX]|[AEIOU]X{2}|[B-DF-HJ-NP-TV-Z]{2}[A-Z]){2}(?:[\dLMNP-V]{2}(?:[A-EHLMPR-T](?:[04LQ][1-9MNP-V]|[15MR][\dLMNP-V]|[26NS][0-8LMNP-U])|[DHPS][37PT][0L]|[ACELMRT][37PT][01LM]|[AC-EHLMPR-T][26NS][9V])|(?:[02468LNQSU][048LQU]|[13579MPRTV][26NS])B[26NS][9V])(?:[A-MZ][1-9MNP-V][\dLMNP-V]{2}|[A-M][0L](?:[1-9MNP-V][\dLMNP-V]|[0L][1-9MNP-V]))[A-Z]/i';
            $codiceFiscale = strtoupper($_POST->cf);
            $id_agenzia = $_POST->id;
            $token_agenzia = $_POST->token;

            if (!preg_match($cfRegExp, $_POST->cf)) {
                logmsg("CF NON VALIDO: {$_POST->cf}");
                http_response_code(200);
                echo json_encode(['result' => 'invalid_cf', 'http_response_code' => '100']);
                $risposta = true;
                die();
            } else {
                logmsg("CF VALIDO: {$_POST->cf}");

                // Fetch Clienti
                $sql_utenti = "SELECT * FROM `clienti`";
                $result_utenti = $con->query($sql_utenti);
                $utenti = array();
                if ($result_utenti->num_rows > 0) {
                    while ($row = $result_utenti->fetch_assoc()) {
                        array_push($utenti, $row);
                    }
                }
                logmsg("Num utenti: " . count($utenti));

                // Fetch Agenzie
                $sql_agenzie = "SELECT * FROM `agenzie_new`";
                $result_agenzie = $con->query($sql_agenzie);
                $agenzie = array();
                if ($result_agenzie->num_rows > 0) {
                    while ($row = $result_agenzie->fetch_assoc()) {
                        array_push($agenzie, $row);
                    }
                }
                logmsg("Num agenzie: " . count($agenzie));

                $email_agenzia = null;
                $nome_agenzia = null;
                foreach ($agenzie as $agenzia) {
                    if ($id_agenzia == $agenzia['id']) {
                        $arr_email = explode("|", $agenzia['info_email_sedi']);
                        $email_agenzia = $arr_email[0];
                        $nome_agenzia = $agenzia['nome_agenzia'];
                        logmsg("TROVATA AGENZIA: " . $nome_agenzia . " - $email_agenzia");
                    }
                }
                if (!$email_agenzia || !$nome_agenzia) {
                    logmsg("ERRORE: agenzia non trovata per id $id_agenzia");
                }

                // Verify Utente & Send e-mail
                $utente_trovato = false;
                foreach ($utenti as $utente) {
                    if ($utente['cf'] == $codiceFiscale) {
                        $utente_trovato = true;
                        logmsg("TROVATO UTENTE: ".print_r($utente, true));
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
                        $altBody .= "Abbiamo ricevuto una richiesta di modifica password su $fromname, se non sei stato tu a richiederla, puoi ignorare questa e-mail e la password non verrà modificata. Se invece sei stato tu a richiedere la reimpostazione della tua password, puoi copiare l'indirizzo di seguito e incollarlo sulla barra degli indirizzi del tuo browser per effettuare la reimpostazione:\n";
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
                        logmsg("Invio mail a $email_utente...");

                        if (!$mail->send()) {
                            logmsg("ERRORE INVIO MAIL: ".$mail->ErrorInfo);
                            http_response_code(500);
                            header('Content-Type: application/json; charset=utf-8');
                            $response = ['result' => 'Impossibile Inviare e-mail', 'http_response_code' => '100'];
                            echo json_encode($response, JSON_PRETTY_PRINT);
                            $risposta = true;
                            die();
                        } else {
                            logmsg("MAIL INVIATA OK");
                            // Response
                            http_response_code(200);
                            header('Content-Type: application/json; charset=utf-8');
                            $response = ['result' => 'E-mail inviata', 'http_response_code' => '6'];
                            echo json_encode($response, JSON_PRETTY_PRINT);
                            $risposta = true;
                            die();
                        }
                    }
                }
                if (!$utente_trovato) {
                    logmsg("Utente con CF $codiceFiscale non trovato!");
                }
            }
        } else {
            logmsg("FAIL: cf MISSING/EMPTY");
        }
    } else {
        logmsg("FAIL: token MISSING/EMPTY");
    }
} else {
    logmsg("FAIL: id MISSING/EMPTY");
}


if (!$risposta && !headers_sent()) {
    if ($utente_trovato === false) {
        logmsg("RISPOSTA: Utente non trovato!");
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'result' => 'Utente non trovato',
            'http_response_code' => '100'
        ]);
    } else {
        logmsg("SCRIPT FINITO, NESSUNA RISPOSTA MATCHATA");
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'result' => 'Richiesta non valida',
            'http_response_code' => '100'
        ]);
    }
}