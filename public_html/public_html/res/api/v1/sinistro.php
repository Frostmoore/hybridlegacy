<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

require '../../PHPMailer/src/Exception.php';
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';

include "../../conn.php";

// header("Content-Type:application/json");
// $response = file_get_contents('php://input', true);
$_POST = json_decode($_POST['data'] ?? '{}');

/**
 * Normalizza una email presa da DB/payload:
 * - trim
 * - se contiene "|" prende solo ciò che c'è prima del primo "|" e trimma
 */
function normalizeEmail($value): string {
    $s = trim((string)$value);
    if ($s !== '' && strpos($s, '|') !== false) {
        $s = trim(explode('|', $s, 2)[0]);
    }
    return $s;
}

$dati = array();
$agenzie = array();
$sql = 'SELECT * FROM `agenzie_new`';
$result = $con->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        array_push($agenzie, $row);
    }
}

$agenzia = array();
foreach ($agenzie as $age) {
    if (($age['id'] ?? null) == ($_POST->id ?? null)) {
        $agenzia = $age;
        break;
    }
}

// ✅ normalizza SEMPRE le email dell’agenzia che userai nel file
$agenzia_denuncia_mail = normalizeEmail($agenzia['denuncia_mail'] ?? '');
$agenzia_quick_email   = normalizeEmail($agenzia['quick_email'] ?? '');

$sqlid = "SELECT MAX(id) FROM sinistri";
$result = $con->query($sqlid);
$row = $result ? $result->fetch_array() : [0];
$latestid = $row[0] ?? 0;
$currentid = (int)$latestid + 1;

if(($_POST->option ?? null) == 1) {
    $idagenzia = $_POST->id ?? null;
    $nome = $_POST->nome ?? '';
    $cognome = $_POST->cognome ?? '';
    $email = normalizeEmail($_POST->email ?? ''); // ✅
    $telefono = $_POST->telefono ?? '';
    $indirizzo = $_POST->indirizzo ?? '';
    $fotoCai = $_FILES['fotoCAI'] ?? null;
    $fronteDoc = $_FILES['fronteDoc'] ?? null;
    $retroDoc = $_FILES['retroDoc'] ?? null;
    $privacy = $_POST->privacy ?? null;
    $descrizione = $_POST->descrizione ?? '';
    $dataSinistro = $_POST->dataSinistro ?? null;
    $dati = [
        'option' => 1,
        'idagenzia' => $idagenzia,
        'nome' => $nome,
        'cognome' => $cognome,
        'email' => $email, // ✅
        'telefono' => $telefono,
        'indirizzo' => $indirizzo,
        'fotoCai' => $fotoCai,
        'fronteDoc' => $fronteDoc,
        'retroDoc' => $retroDoc,
        'dataSinistro' => $dataSinistro,
        'descrizione' => $descrizione,
        'privacy' => $privacy
    ];
} elseif (($_POST->option ?? null) == 2) {
    $idagenzia = $_POST->id ?? null;
    $dataoraincidente = $_POST->dataOraIncidente ?? null;
    $luogoincidente = $_POST->luogoIncidente ?? null;
    $feriti = $_POST->feriti ?? null;
    $contraente = $_POST->contraente ?? null;
    $veicoloA = $_POST->veicoloA ?? null;
    $conducente = $_POST->conducente ?? null;
    $circostanze = $_POST->circostanze ?? null;
    $descrizione = $_POST->descrizione ?? '';
    $fronteDoc = $_FILES['fronteDoc'] ?? null;
    $retroDoc = $_FILES['retroDoc'] ?? null;
    $privacy = $_POST->privacy ?? null;
    $testimoni = (isset($_POST->testimoni) && $_POST->testimoni !== "") ? $_POST->testimoni : null;

    // ROBA NUOVA
    $veicoloB = $_POST->veicoloB ?? null;
    $testimoni = (isset($_POST->testimoni) && $_POST->testimoni !== "") ? $_POST->testimoni : null;
    $marcaModelloVeicoloB = (isset($veicoloB->marcaModello) && $veicoloB->marcaModello !== "") ? $veicoloB->marcaModello : null;

    // ✅ normalizza SEMPRE l’email del contraente, se esiste
    if (is_object($contraente) && isset($contraente->email)) {
        $contraente->email = normalizeEmail($contraente->email);
    }

    $dati = [
        'option' => 2,
        'idagenzia' => $idagenzia,
        'dataoraincidente' => $dataoraincidente,
        'luogoincidente' => $luogoincidente,
        'feriti' => $feriti,
        'contraente' => $contraente,
        'veicoloA' => $veicoloA,
        'conducente' => $conducente,
        'testimoni' => $testimoni,
        'veicoloB' => $veicoloB,
        'circostanze' => $circostanze,
        'fronteDoc' => $fronteDoc,
        'retroDoc' => $retroDoc,
        'privacy' => $privacy,
        'descrizione' => $descrizione
    ];
} else {
    $idagenzia = $_POST->id ?? null;
    $nome = $_POST->nome ?? '';
    $cognome = $_POST->cognome ?? '';
    $indirizzo = $_POST->indirizzo ?? '';
    $email = normalizeEmail($_POST->email ?? ''); // ✅
    $telefono = $_POST->telefono ?? '';
    $descrizione = $_POST->descrizione ?? '';
    $documentazione = $_FILES['documentazione'] ?? null;
    $fronteDoc = $_FILES['fronteDoc'] ?? null;
    $retroDoc = $_FILES['retroDoc'] ?? null;
    $dataSinistro = $_POST->dataSinistro ?? null;
    $privacy = $_POST->privacy ?? null;
    $dati = [
        'option' => 3,
        'idagenzia' => $idagenzia,
        'nome' => $nome,
        'cognome' => $cognome,
        'indirizzo' => $indirizzo,
        'email' => $email, // ✅
        'telefono' => $telefono,
        'descrizione' => $descrizione,
        'documentazione' => $documentazione,
        'fronteDoc' => $fronteDoc,
        'retroDoc' => $retroDoc,
        'dataSinistro' => $dataSinistro,
        'privacy' => $privacy
    ];
}

if(($_POST->option ?? null) == 1) {
    // CAI
    $response = 'error generic';

    // Create ZIP
    $zip = new ZipArchive();
    $zip_file_name = __DIR__ . '/uploads/sinistri/' . date('Ymd') . '-' . $dati['idagenzia'] . '-' . $currentid . '-' . 'documentazione.zip';

    if($zip->open($zip_file_name, ZipArchive::CREATE)){
        // fotoCAI
        $xpFotoCAI = explode('.', $dati['fotoCai']['name']);
        $extFotoCAI = end($xpFotoCAI);
        $zip->addFile($dati['fotoCai']['tmp_name'], $currentid . 'CAI-' . $dati['cognome'] . $dati['nome'] . '.' . $extFotoCAI);

        // fronteDoc
        $xpFronteDoc = explode('.', $dati['fronteDoc']['name']);
        $extFronteDoc = end($xpFronteDoc);
        $zip->addFile($dati['fronteDoc']['tmp_name'], $currentid . 'FDOC-' . $dati['cognome'] . $dati['nome'] . '.' . $extFronteDoc);

        // retroDoc
        $xpRetroDoc = explode('.', $dati['retroDoc']['name']);
        $extRetroDoc = end($xpRetroDoc);
        $zip->addFile($dati['retroDoc']['tmp_name'], $currentid . 'RDOC-' . $dati['cognome'] . $dati['nome'] . '.' . $extRetroDoc);

        $nomecompleto = $dati['cognome'] . ' ' . $dati['nome'];
        $tiposinistro = 'Auto (CAI Compilato)';
        $dataoggi = date('Y-m-d H:i:s');
        $a_oggetto = "Nuova Denuncia Sinistro AUTO da " . $nomecompleto . " - " . $dataoggi . 'CAI COMPILATO';
        $u_oggetto = "Conferma Denuncia Sinistro AUTO - " . $dataoggi;

        // ✅ destinatari normalizzati
        $a_destinatario = $agenzia_denuncia_mail;
        if($idagenzia == 17) {
            $a_destinatario = 'sinistri@catinoassicurazioni.it';
        }
        $a_destinatario = normalizeEmail($a_destinatario); // ✅ anche sull'override
        $u_destinatario = normalizeEmail($dati['email'] ?? ''); // ✅

        $a_messaggio = "";
        $u_messaggio = "<h2>Conferma Denuncia Sinistro AUTO</h2><br /><p>Gentile " . $nomecompleto . ",</p><p>Abbiamo ricevuto la tua denuncia di sinistro auto, ti invieremo una mail di conferma appena possibile.</p><p>Il team di <b>" . ($agenzia['nome_agenzia'] ?? '') . "</b></p>";

        // DB Insert
        $stmt = $con->prepare("INSERT INTO sinistri (id, id_agenzia, nome_denuncia, tipo_sinistro, email_denuncia, documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssss", $currentid, $dati['idagenzia'], $nomecompleto, $tiposinistro, $u_destinatario, $zip_file_name, $dati['dataSinistro'], $dati['descrizione'], $dati['privacy']);
        $stmt->execute();
        $stmt->close();

        $response = 'db_success';
    }
    $zip->close();

    // Send e-mail
    $attachment_file = $zip_file_name;
    $a_messaggio = '
    <h2><strong>NUOVA DENUNCIA DI SINISTRO AUTO (CAI COMPILATO)</strong></h2>
    <p><strong>Denunciante</strong>: ' . $nomecompleto . '</p>
    <p><strong>e-mail Denunciante</strong>: <a href="mailto:' . $u_destinatario . '">' . $u_destinatario . '</a></p>
    <p><strong>Tipo di Sinistro</strong>: ' . $tiposinistro . '</p>
    <p><strong>Data Denuncia</strong>: ' . $dati['dataSinistro'] . '</p>
    <p><strong>Descrizione</strong>: ' . $dati['descrizione'] . '</p>
    <p><strong>In allegato, la documentazione presentata dal denunciante.</strong></p>
    ';

    // ✅ headers normalizzati (anche se non usati)
    $headers = 'From: ' . $agenzia_denuncia_mail . ' <' . $agenzia_denuncia_mail . '>';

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

    // ✅ name/ReplyTo/To normalizzati
    $mail_a->setFrom('no-reply@seemypage.it', $agenzia_denuncia_mail);
    $mail_a->AddReplyTo($agenzia_denuncia_mail, $agenzia['nome_agenzia']);
    $mail_a->addAddress($a_destinatario);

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

} elseif (($_POST->option ?? null) == 2) {
    // No CAI
    $response = 'error generic';

    // Create ZIP
    $zip = new ZipArchive();
    $zip_file_name = __DIR__ . '/uploads/sinistri/' . date('Ymd') . '-' . $dati['idagenzia'] . '-' . $currentid . '-' . 'documentazione.zip';

    if($zip->open($zip_file_name, ZipArchive::CREATE)){
        // fronteDoc
        $xpFronteDoc = explode('.', $dati['fronteDoc']['name']);
        $extFronteDoc = end($xpFronteDoc);
        $zip->addFile($dati['fronteDoc']['tmp_name'], $currentid . 'FDOC-' . $dati['contraente']->cognome . $dati['contraente']->nome . '.' . $extFronteDoc);

        // retroDoc
        $xpRetroDoc = explode('.', $dati['retroDoc']['name']);
        $extRetroDoc = end($xpRetroDoc);
        $zip->addFile($dati['retroDoc']['tmp_name'], $currentid . 'RDOC-' . $dati['contraente']->cognome . $dati['contraente']->nome . '.' . $extRetroDoc);

        $nomecompleto = $dati['contraente']->cognome . ' ' . $dati['contraente']->nome;
        $tiposinistro = 'Auto (CAI non Compilato)';
        $dataoggi = date('Y-m-d H:i:s');
        $a_oggetto = "Nuova Denuncia Sinistro AUTO da " . $nomecompleto . " - " . $dataoggi . 'CAI NON COMPILATO';

        // ✅ destinatario admin normalizzato
        $a_destinatario = $agenzia_denuncia_mail;
        if($idagenzia == 17) {
            $a_destinatario = 'sinistri@catinoassicurazioni.it';
        }
        $a_destinatario = normalizeEmail($a_destinatario);

        $a_messaggio = "";

        // ✅ email contraente normalizzata (già normalizzata sopra, ma meglio essere espliciti qui)
        $contraente_email = normalizeEmail($dati['contraente']->email ?? '');
        $dati['contraente']->email = $contraente_email;

        // DB Insert
        $stmt = $con->prepare("INSERT INTO sinistri (id, id_agenzia, nome_denuncia, tipo_sinistro, email_denuncia, documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssss", $currentid, $dati['idagenzia'], $nomecompleto, $tiposinistro, $contraente_email, $zip_file_name, $dati['dataoraincidente'], $dati['descrizione'], $dati['privacy']);
        $stmt->execute();
        $stmt->close();

        $response = 'db_success';
    }
    $zip->close();

    // ✅ mailto con email normalizzata
    $contraente_email = normalizeEmail($dati['contraente']->email ?? '');

    // Send e-mail
    $attachment_file = $zip_file_name;
    $a_messaggio = '
    <h2><strong>NUOVA DENUNCIA DI SINISTRO AUTO (CAI NON COMPILATO)</strong></h2>
    <p><strong>Denunciante</strong>: ' . $nomecompleto . '</p>
    <p><strong>e-mail Denunciante</strong>: <a href="mailto:' . $contraente_email . '">' . $contraente_email . '</a></p>
    <p><strong>Tipo di Sinistro</strong>: ' . $tiposinistro . '</p>
    <p><strong>Data Denuncia</strong>: ' . $dati['dataoraincidente'] . '</p>
    <p><strong>Descrizione</strong>: ' . $dati['descrizione'] . '</p>
    <p><strong>Di seguito, i dettagli:</strong></p>
    <br />
    <h3><strong>Sezione Dettagli Sinistro</strong></h3>
    <p><strong>Data e Ora dell\'Incidente</strong>: ' . $dati['dataoraincidente'] . '</p>
    <p><strong>Luogo dell\'Incidente</strong>: ' . $dati['luogoincidente'] . '</p>
    <p><strong>Feriti</strong>: ' . $dati['feriti'] . '</p>
    <p><strong>Eventuali Testimoni</strong>: ' . ($dati['testimoni'] ?? 'Nessuno') . '</p>
    <br />
    <h3><strong>Sezione Contraente</strong></h3>
    <p><strong>Nome e Cognome</strong>: ' . $dati['contraente']->cognome . ' ' . $dati['contraente']->nome . '</p>
    <p><strong>Codice Fiscale</strong>: ' . $dati['contraente']->codiceFiscale . '</p>
    <p><strong>Indirizzo</strong>: ' . $dati['contraente']->indirizzo . '</p>
    <p><strong>CAP</strong>: ' . $dati['contraente']->cap . '</p>
    <p><strong>Stato</strong>: ' . $dati['contraente']->stato . '</p>
    <p><strong>Telefono</strong>: ' . $dati['contraente']->telefono . '</p>
    <p><strong>Email</strong>: <a href="mailto:' . $contraente_email . '">' . $contraente_email . '</a></p>
    <br />
    <h3><strong>Sezione Veicolo A</strong></h3>
    <p><strong>Marca e Modello</strong>: ' . $dati['veicoloA']->marca . '</p>
    <p><strong>Targa</strong>: ' . $dati['veicoloA']->targaTelaio . '</p>
    <p><strong>Stato Immatricolazione</strong>: ' . $dati['veicoloA']->statoImmatricolazione . '</p>
    <br />
    <h3><strong>Sezione Conducente</strong></h3>
    <p><strong>Nome e Cognome</strong>: ' . $dati['conducente']->cognome . ' ' . $dati['conducente']->nome . '</p>
    <p><strong>Codice Fiscale</strong>: ' . $dati['conducente']->codiceFiscale . '</p>
    <p><strong>Data di Nascita</strong>: ' . $dati['conducente']->dataNascita . '</p>
    <p><strong>Indirizzo</strong>: ' . $dati['conducente']->indirizzo . '</p>
    <p><strong>CAP</strong>: ' . $dati['conducente']->cap . '</p>
    <p><strong>Telefono</strong>: ' . $dati['conducente']->telefono . '</p>
    <p><strong>Numero Patente</strong>: ' . $dati['conducente']->numeroPatente . '</p>
    <p><strong>Categoria Patente</strong>: ' . $dati['conducente']->categoriaPatente . '</p>
    <p><strong>Validità Patente</strong>: ' . $dati['conducente']->validitaPatente . '</p>
    <br />
    <h3><strong>Sezione Veicolo B</strong></h3>
    <p><strong>Targa</strong>: ' . $dati['veicoloB']->targaTelaio . '</p>
    <p><strong>Marca e Modello</strong>: ' . (isset($dati['veicoloB']->marcaModello) && $dati['veicoloB']->marcaModello !== "" ? $dati['veicoloB']->marcaModello : 'Non specificato') . '</p>
    <br />
    <h3><strong>Sezione Circostanze dell\'Incidente</strong></h3>
    <p><strong>In Fermata / In Sosta</strong>: A=' . $dati['circostanze']->fermataA . ' B='.$dati['circostanze']->fermataB.'</p>
    <p><strong>Ripartiva dopo una sosta o apriva una portiera</strong>: A=' . $dati['circostanze']->ripartenzaA . ' B='.$dati['circostanze']->ripartenzaB.'</p>
    <p><strong>Stava parcheggiando</strong>: A=' . $dati['circostanze']->parcheggioA . ' B='.$dati['circostanze']->parcheggioB.'</p>
    <p><strong>Usciva da un parcheggio, da un luogo privato, da una strada vicinale</strong>: A=' . $dati['circostanze']->uscitaA . ' B='.$dati['circostanze']->uscitaB.'</p>
    <p><strong>Entrava in un parcheggio, in un luogo privato, in una strada vicinale</strong>: A=' . $dati['circostanze']->entrataA . ' B='.$dati['circostanze']->entrataB.'</p>
    <p><strong>Si immetteva in una piazza a senso rotatorio</strong>: A=' . $dati['circostanze']->immissioneRotatoriaA . ' B='.$dati['circostanze']->immissioneRotatoriaB.'</p>
    <p><strong>Circolava su una piazza a senso rotatorio</strong>: A=' . $dati['circostanze']->circolazioneRotatoriaA . ' B='.$dati['circostanze']->circolazioneRotatoriaB.'</p>
    <p><strong>Tamponava procedendo nello stesso senso di marcia e nella stessa fila</strong>: A=' . $dati['circostanze']->tamponamentoA . ' B='.$dati['circostanze']->tamponamentoB.'</p>
    <p><strong>Procedeva nello stesso senso di marcia, ma in una fila diversa</strong>: A=' . $dati['circostanze']->filaDiversaA . ' B='.$dati['circostanze']->filaDiversaB.'</p>
    <p><strong>Cambiava fila</strong>: A=' . $dati['circostanze']->cambioFilaA . ' B='.$dati['circostanze']->cambioFilaB.'</p>
    <p><strong>Sorpassava</strong>: A=' . $dati['circostanze']->sorpassoA . ' B='.$dati['circostanze']->sorpassoB.'</p>
    <p><strong>Girava a destra</strong>: A=' . $dati['circostanze']->destraA . ' B='.$dati['circostanze']->destraB.'</p>
    <p><strong>Girava a sinistra</strong>: A=' . $dati['circostanze']->sinistraA . ' B='.$dati['circostanze']->sinistraB.'</p>
    <p><strong>Retrocedeva</strong>: A=' . $dati['circostanze']->retromarciaA . ' B='.$dati['circostanze']->retromarciaB.'</p>
    <p><strong>Invadeva la sede stradale riservata alla circaolazione in senso inverso</strong>: A=' . $dati['circostanze']->contromanoA . ' B='.$dati['circostanze']->contromanoB.'</p>
    <p><strong>Proveniva da destra</strong>: A=' . $dati['circostanze']->provenienzaDestraA . ' B='.$dati['circostanze']->provenienzaDestraB.'</p>
    <p><strong>Non aveva osservato il segnale di precedenza o di semaforo rosso</strong>: A=' . $dati['circostanze']->precedenzaA . ' B='.$dati['circostanze']->precedenzaB.'</p>
    <br />
    <p><strong>In allegato, la documentazione presentata dal denunciante.</strong></p>
    ';

    $headers = 'From: ' . $agenzia_denuncia_mail . ' <' . $agenzia_denuncia_mail . '>';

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

    $mail_a->setFrom('r.ronconi@seemypage.it', $agenzia_denuncia_mail);
    $mail_a->AddReplyTo($agenzia_denuncia_mail, $agenzia['nome_agenzia']);
    $mail_a->addAddress($a_destinatario);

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

} else {
    // Non Auto
    $response = 'error generic';

    // Create ZIP
    $zip = new ZipArchive();
    $zip_file_name = __DIR__ . '/uploads/sinistri/' . date('Ymd') . '-' . $dati['idagenzia'] . '-' . $currentid . '-' . 'documentazione.zip';

    if($zip->open($zip_file_name, ZipArchive::CREATE)){
        // documentazione
        if (!empty($dati['documentazione']['tmp_name'])) {
            $xpDocumentazione = explode('.', $dati['documentazione']['name']);
            $extDocumentazione = end($xpDocumentazione);
            $zip->addFile($dati['documentazione']['tmp_name'], $currentid . 'DOC-' . $dati['cognome'] . $dati['nome'] . '.' . $extDocumentazione);
        }

        // fronteDoc
        if (!empty($dati['fronteDoc']['tmp_name'])) {
            $xpFronteDoc = explode('.', $dati['fronteDoc']['name']);
            $extFronteDoc = end($xpFronteDoc);
            $zip->addFile($dati['fronteDoc']['tmp_name'], $currentid . 'FDOC-' . $dati['cognome'] . $dati['nome'] . '.' . $extFronteDoc);
        }

        // retroDoc
        if (!empty($dati['retroDoc']['tmp_name'])) {
            $xpRetroDoc = explode('.', $dati['retroDoc']['name']);
            $extRetroDoc = end($xpRetroDoc);
            $zip->addFile($dati['retroDoc']['tmp_name'], $currentid . 'RDOC-' . $dati['cognome'] . $dati['nome'] . '.' . $extRetroDoc);
        }

        $nomecompleto = $dati['cognome'] . ' ' . $dati['nome'];
        $tiposinistro = 'NON Auto';
        $dataoggi = date('Y-m-d H:i:s');
        $a_oggetto = "Nuova Denuncia Sinistro NON AUTO da " . $nomecompleto . " - " . $dataoggi;

        $a_destinatario = $agenzia_denuncia_mail;
        if($idagenzia == 17) {
            $a_destinatario = 'sinistri@catinoassicurazioni.it';
        }
        $a_destinatario = normalizeEmail($a_destinatario);

        $a_messaggio = "";

        // DB Insert
        $stmt = $con->prepare("INSERT INTO sinistri (id, id_agenzia, nome_denuncia, tipo_sinistro, email_denuncia, documenti_denuncia, data_denuncia, descrizione_denuncia, privacy_denuncia) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssss", $currentid, $dati['idagenzia'], $nomecompleto, $tiposinistro, normalizeEmail($dati['email'] ?? ''), $zip_file_name, $dati['dataSinistro'], $dati['descrizione'], $dati['privacy']);
        $stmt->execute();
        $stmt->close();

        $response = 'db_success';
    }
    $zip->close();

    $u_destinatario = normalizeEmail($dati['email'] ?? '');

    // Send e-mail
    $attachment_file = $zip_file_name;
    $a_messaggio = '
    <h2><strong>NUOVA DENUNCIA DI SINISTRO NON AUTO</strong></h2>
    <p><strong>Denunciante</strong>: ' . $nomecompleto . '</p>
    <p><strong>e-mail Denunciante</strong>: <a href="mailto:' . $u_destinatario . '">' . $u_destinatario . '</a></p>
    <p><strong>Tipo di Sinistro</strong>: ' . $tiposinistro . '</p>
    <p><strong>Data Denuncia</strong>: ' . $dati['dataSinistro'] . '</p>
    <p><strong>Descrizione</strong>: ' . $dati['descrizione'] . '</p>
    <p><strong>In allegato, la documentazione presentata dal denunciante.</strong></p>
    ';
    $headers = 'From: ' . $agenzia_denuncia_mail . ' <' . $agenzia_denuncia_mail . '>';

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

    $mail_a->setFrom('r.ronconi@seemypage.it', $agenzia_denuncia_mail);
    $mail_a->AddReplyTo($agenzia_denuncia_mail, $agenzia['nome_agenzia']);
    $mail_a->addAddress($a_destinatario);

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
}

if($response == 'ok') {
    http_response_code(200);
    $response = [
        'success' => true,
        'message' => 'Notifica inviata con successo!',
        'data' => $dati
    ];
} else {
    http_response_code(500);
    $response = [
        'error' => 'Errore durante l\'invio della notifica.',
        'data' => $dati
    ];
}

$jsonResponse = json_encode($response);
echo($jsonResponse);