<?php
declare(strict_types=1);

/*═════════════════════════════════════════════════════════════════════
  CONFIG + PROFILER
═════════════════════════════════════════════════════════════════════*/
ini_set('display_errors', '1');
error_reporting(E_ALL);

require '../../public_html/res/conn.php';                 // ← solo la connessione DB

$T0 = microtime(true);                    // timer globale
function t(string $label): void {
    global $T0;
    error_log(sprintf('[AUTH] %7.1f ms → %s', (microtime(true) - $T0) * 1000, $label));
}

/*═════════════════════════════════════════════════════════════════════
  INPUT & VALIDAZIONE
═════════════════════════════════════════════════════════════════════*/
$raw = file_get_contents('php://input');
$js  = json_decode($raw ?: '', false) ?: (object)[];

$idAgenzia = (int) ($js->id       ?? 0);
$username  = trim((string) ($js->username ?? ''));
$password  = (string) ($js->password ?? '');

t('input letto');

if ($idAgenzia === 0 || $username === '' || $password === '') {
    http_response_code(200);
    echo json_encode(['result'=>'Bad request','http_response_code'=>'0','playerid'=>'']);
    t('bad request – fine');
    exit;
}

/*═════════════════════════════════════════════════════════════════════
  AGENZIA  (eventuale, solo se serve in futuro)
═════════════════════════════════════════════════════════════════════*/
$nomeAgenzia  = '';
$emailAgenzia = '';

$stmtAg = $con->prepare(
    'SELECT nome_agenzia, info_email_sedi 
       FROM agenzie_new 
      WHERE id = ? LIMIT 1'
);
$stmtAg->bind_param('i', $idAgenzia);
$stmtAg->execute();
$stmtAg->bind_result($nomeAgenzia, $infoEmailSedi);
$stmtAg->fetch();
$stmtAg->close();
if ($infoEmailSedi) {
    $emailAgenzia = explode('|', $infoEmailSedi)[0] ?? '';
}
t('agenzia OK');

/*═════════════════════════════════════════════════════════════════════
  LOOKUP UTENTE
═════════════════════════════════════════════════════════════════════*/
$stmt = $con->prepare(
    'SELECT id, email, cf, password,
            nome, cognome, datadinascita,
            agenziaid, playerid,
            privacyuno, privacydue, privacytre, privacyquattro,
            firstlogin, lastlogin, codiceagenzia, active, activation_token
       FROM clienti
      WHERE username = ? OR email = ? OR cf = ?
      LIMIT 1'
);
$stmt->bind_param('sss', $username, $username, $username);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows === 0) {
    http_response_code(98);
    echo json_encode(['result'=>'Username o Password errati!','http_response_code'=>'98','playerid'=>'']);
    t('utente non trovato – fine');
    exit;
}

$stmt->bind_result(
    $id, $email, $cf, $pwdHash,
    $nome, $cognome, $dataNascita,
    $agenziaId, $playerId,
    $privacy1, $privacy2, $privacy3, $privacy4,
    $firstLogin, $lastLogin, $codiceAg, $active, $activationToken
);
$stmt->fetch();
$stmt->close();
t('utente selezionato');

/*──────────── verifica credenziali ───────────*/
if (!password_verify($password, $pwdHash)) {
    http_response_code(98);
    echo json_encode(['result'=>'Username o Password errati!','http_response_code'=>'98','playerid'=>'']);
    t('password KO – fine');
    exit;
}

if ((int) $active !== 1) {
    http_response_code(200);
    echo json_encode(['result'=>'Utente non Attivo!','http_response_code'=>'97','playerid'=>'']);
    t('utente non attivo – fine');
    exit;
}
t('password OK');

/*═════════════════════════════════════════════════════════════════════
  UPDATE lastlogin / firstlogin
═════════════════════════════════════════════════════════════════════*/
$now = date('Y-m-d H:i:s');
if ($firstLogin === null) {
    $upd = $con->prepare(
        'UPDATE clienti SET lastlogin = ?, firstlogin = ? WHERE id = ?'
    );
    $upd->bind_param('ssi', $now, $now, $id);
} else {
    $upd = $con->prepare(
        'UPDATE clienti SET lastlogin = ? WHERE id = ?'
    );
    $upd->bind_param('si', $now, $id);
}
$upd->execute();
$upd->close();
t('update login');

/*═════════════════════════════════════════════════════════════════════
  OUTPUT  (stesso formato di sempre)
═════════════════════════════════════════════════════════════════════*/
$out = [
    'id'            => $id,
    'username'      => $username,
    'password'      => $password,      // ⇐ lasciato per compatibilità
    'email'         => $email,
    'nome'          => $nome,
    'cognome'       => $cognome,
    'cf'            => $cf,
    'dataDiNascita' => $dataNascita,
    'agenziaId'     => $agenziaId,
    'playerId'      => $playerId,
    'privacy1'      => $privacy1,
    'privacy2'      => $privacy2,
    'privacy3'      => $privacy3,
    'privacy4'      => $privacy4,
    'firstLogin'    => $firstLogin ?? $now,
    'lastLogin'     => $now,
    'codiceAgenzia' => $codiceAg,
    'active'        => $active,
    'activation_token' => $activationToken,
];

http_response_code(200);
echo json_encode(['result'=>$out,'http_response_code'=>'1','playerid'=>$playerId]);
t('fine script');