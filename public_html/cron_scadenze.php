<?php
/**
 * cron_scadenze.php
 *
 * 1) Backup completo DB (retention 7 gg)
 * 2) Estrazione DATA_EFFETTO_TITOLO da AssiEasy
 * 3) Scrive scadenze/scadenze_YYYY-MM-DD.json con:
 *      cliente_id, id_polizza, data_effetto_titolo,
 *      os_app_id, os_api_key, playerid
 * 4) Log dettagliato in scadenze/cron_scadenze.log:
 *      - risposta completa se lookup/login falliscono
 *      - nome prodotto (DESC_PRODOTTO) se manca la data
 */

date_default_timezone_set('Europe/Rome');
define('CHIAVE_HI', 'ASSIHI');

/*─────────────────────────────*
 *  LOG FACILE
 *────────────────────────────*/
$scadenzeDir = __DIR__ . '/scadenze';
if (!is_dir($scadenzeDir) && !mkdir($scadenzeDir, 0775, true)) {
    die("[BOOT]  ❌  mkdir $scadenzeDir fallita\n");
}
$logFile = $scadenzeDir . '/cron_scadenze.log';
function log_line(string $m){global $logFile;$t=date('[Y-m-d H:i:s] ');@file_put_contents($logFile,$t.$m.PHP_EOL,FILE_APPEND);echo $t.$m.PHP_EOL;}

/* error / exception catcher */
set_error_handler(fn($e,$s,$f,$l)=>log_line("PHP-ERROR [$e] $s in $f:$l"));
set_exception_handler(fn($ex)=>log_line('PHP-EXCEPTION: '.$ex->getMessage().' @'.$ex->getFile().':'.$ex->getLine()));

/*─────────────────────────────*
 *  DB
 *────────────────────────────*/
require_once __DIR__ . '/res/conn.php';
$db=(isset($mysqli)&&$mysqli instanceof mysqli)?$mysqli:((isset($con)&&$con instanceof mysqli)?$con:null);
if(!$db){log_line('❌  Connessione mysqli assente');exit;}
$db->set_charset('utf8mb4');

/*─────────────────────────────*
 *  BACKUP
 *────────────────────────────*/
$backupDir = __DIR__ . '/backup';
if(!is_dir($backupDir)&&!mkdir($backupDir,0775,true)){log_line('❌  mkdir backup fallita');exit;}
$today=date('Y-m-d');$backupFile="$backupDir/backup_$today.json";
try{
    $dump=[];$t=$db->query('SHOW TABLES');
    while($row=$t->fetch_row()){
        $table=$row[0];$rows=[];$rs=$db->query("SELECT * FROM `$table`");
        while($r=$rs->fetch_assoc())$rows[]=$r;
        $dump[$table]=$rows;$rs->free();
    }$t->free();
    file_put_contents($backupFile,json_encode($dump,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))
        or throw new Exception('scrittura backup');
    $files=glob("$backupDir/backup_*.json");usort($files,fn($a,$b)=>filemtime($b)<=>filemtime($a));
    foreach(array_slice($files,7) as $old)@unlink($old);
    log_line("✅  Backup OK → $backupFile");
}catch(Exception $e){log_line('❌  Backup fallito: '.$e->getMessage());}

/*─────────────────────────────*
 *  CURL helper (SSL OFF)
 *────────────────────────────*/
function http_post(string $url,array $h,array $b):array{
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,
        CURLOPT_HTTPHEADER=>$h,CURLOPT_POSTFIELDS=>http_build_query($b),
        CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_SSL_VERIFYHOST=>false]);
    $raw=curl_exec($ch);
    if($raw===false)throw new Exception('cURL: '.curl_error($ch));
    curl_close($ch);
    $j=json_decode($raw,true);
    if(!is_array($j))throw new Exception("No JSON: $raw");
    return $j;
}

/*─────────────────────────────*
 *  FETCH POLIZZE + LOG ESTESO
 *────────────────────────────*/
/**
 * Stampa un blocco di log con formattazione uniforme
 *
 * @param string $title   Titolo del blocco
 * @param array  $details Array associativo chiave=>valore da indentare
 */
function pretty_log(string $title, array $details = []): void {
    // intestazione con timestamp
    log_line("[" . date('Y-m-d H:i:s') . "] $title");

    // corpo indentato
    foreach ($details as $k => $v) {
        // converte array e oggetti in JSON leggibile
        if (is_array($v) || is_object($v)) {
            $v = json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }
        // ogni riga è indentata di 4 spazi
        foreach (explode("\n", (string)$v) as $line) {
            log_line("    • $k: $line");
        }
    }

    // riga vuota per separare i blocchi
    log_line("");
}

function fetchPolizzeConDataTitolo($assiurl, $assisecret, $username, $cf): array {
    // header comuni
    $hb = [
        'chiave-hi: ' . CHIAVE_HI,
        "Host: $assiurl",
        "assi_secret: $assisecret"
    ];

    pretty_log("1️⃣ LOOKUP CREDENZIALI", [
        'URL'       => "https://$assiurl/assieasy/clienti/autenticazione/get_credenziali_utente",
        'Request'   => ['username' => $username, 'codicefiscale' => $cf],
    ]);
    $lookupResp = http_post(
        "https://$assiurl/assieasy/clienti/autenticazione/get_credenziali_utente",
        $hb, ['username' => $username, 'codicefiscale' => $cf]
    );
    pretty_log("↳ Response LOOKUP", ['lookupResp' => $lookupResp]);

    $pwd = $lookupResp['data']['PASSWORD'] ?? null;
    if (!$pwd) {
        pretty_log("❗ ERRORE LOOKUP – password mancante", ['lookupResp' => $lookupResp]);
        throw new Exception('PWD mancante');
    }

    pretty_log("2️⃣ LOGIN", [
        'URL'       => "https://$assiurl/assieasy/clienti/autenticazione/login",
        'Request'   => ['username' => $username, 'password' => $pwd],
    ]);
    $loginResp = http_post(
        "https://$assiurl/assieasy/clienti/autenticazione/login",
        $hb, ['username' => $username, 'password' => $pwd]
    );
    pretty_log("↳ Response LOGIN", ['loginResp' => $loginResp]);

    $tok = $loginResp['data']['TOKEN'] ?? null;
    if (!$tok) {
        pretty_log("❗ ERRORE LOGIN – token mancante", ['loginResp' => $loginResp]);
        throw new Exception('Token mancante');
    }

    $ha = array_merge($hb, ['Accept: */*', "token: $tok"]);

    // fetch polizze
    pretty_log("3️⃣ FETCH POLIZZE", [
        'URL'       => "https://$assiurl/assieasy/clienti/polizze/get",
        'Request'   => [
            'ID_POLIZZA'       => '0',
            'SOLO_VIVE'        => '1',
            'sorts[1][column]' => 'NUMERO_POLIZZA',
            'sorts[1][order]'  => 'DESC'
        ],
    ]);
    $polResp = http_post(
        "https://$assiurl/assieasy/clienti/polizze/get",
        $ha, ['ID_POLIZZA'=>'0','SOLO_VIVE'=>'1','sorts[1][column]'=>'NUMERO_POLIZZA','sorts[1][order]'=>'DESC']
    );
    $pol = $polResp['data'] ?? [];
    pretty_log("↳ Polizze ricevute", ['count(pol)' => count($pol)]);

    // fetch titoli
    pretty_log("4️⃣ FETCH TITOLI", [
        'URL'     => "https://$assiurl/assieasy/clienti/titoli/get",
        'Request' => ['STATO_TITOLO' => '1'],
    ]);
    $titResp = http_post(
        "https://$assiurl/assieasy/clienti/titoli/get",
        $ha, ['STATO_TITOLO'=>'1']
    );
    $titoli = $titResp['data'] ?? [];
    pretty_log("↳ Titoli ricevuti", ['count(titoli)' => count($titoli)]);

    // indicizzazione titoli
    $titBy = [];
    pretty_log("5️⃣ INDICIZZAZIONE TITOLI", ['step' => 'inizio']);
    foreach ($titoli as $i => $t) {
        $id   = $t['ID_POLIZZA']    ?? 'N/D';
        $data = $t['DATA_EFFETTO']  ?? 'N/D';
        pretty_log("   → titolo #$i", [
            'ID_POLIZZA'    => $id,
            'DATA_EFFETTO'  => $data,
        ]);
        if ($id !== 'N/D') {
            $titBy[$id] = $data;
        }
    }

    // matching finale
    $out = [];
    pretty_log("6️⃣ MATCH POLIZZE ↔ TITOLI", ['step' => 'inizio']);
    foreach ($pol as $j => $p) {
        $id   = $p['ID_POLIZZA']   ?? 'N/D';
        $desc = $p['DESC_PRODOTTO'] ?? 'N/D';
        $data = $titBy[$id]        ?? null;

        // log riga base
        pretty_log("   → polizza #$j", [
            'ID_POLIZZA' => $id,
            'DESC_PRODOTTO' => $desc,
            'DATA_EFFETTO_TITOLO' => $data ?? 'assente'
        ]);

        if ($data) {
            $out[] = ['id_polizza'=>$id,'data_effetto_titolo'=>$data];
        }
    }

    pretty_log("✅ FINE fetchPolizzeConDataTitolo", [
        'matches trovati' => count($out)
    ]);

    return $out;
}

/*─────────────────────────────*
 *  QUERY UTENTI / AGENZIE
 *────────────────────────────*/
$sql="
SELECT c.id           AS cliente_id,
       c.username,
       c.cf,
       c.playerid,
       a.assiurl,
       a.assisecret,
       a.os_app_id,
       a.os_api_key
FROM clienti     c
JOIN agenzie_new a ON a.id = c.agenziaid
WHERE c.username<>'' AND c.cf<>'' AND a.assiurl<>'' AND a.assisecret<>''
";
$res=$db->query($sql);
if(!$res){log_line('❌  Query utenti: '.$db->error);exit;}
log_line("ℹ️  Utenti da processare: ".$res->num_rows);
if($res->num_rows===0){log_line('⚠️  Nessun utente – fine.');exit;}

/*─────────────────────────────*
 *  LOOP
 *────────────────────────────*/
$scadenze=[];
while($u=$res->fetch_assoc()){
    $cid=(int)$u['cliente_id'];
    try{
        $polizze=fetchPolizzeConDataTitolo($u['assiurl'],$u['assisecret'],$u['username'],$u['cf']);
        foreach($polizze as $p){
            $scadenze[]=[
                'cliente_id'=>$cid,
                'id_polizza'=>$p['id_polizza'],
                'data_effetto_titolo'=>$p['data_effetto_titolo'],
                'os_app_id'=>$u['os_app_id'],
                'os_api_key'=>$u['os_api_key'],
                'playerid'=>$u['playerid'],
            ];
        }
        log_line("✔️  Cliente $cid → ".count($polizze).' polizze utili');
    }catch(Exception $e){
        log_line("⚠️  Cliente $cid errore: ".$e->getMessage());
    }
}
$res->free();$db->close();

/*─────────────────────────────*
 *  SCRITTURA JSON
 *────────────────────────────*/
$scadenzeFile="$scadenzeDir/scadenze_$today.json";
if(file_put_contents($scadenzeFile,json_encode($scadenze,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))===false){
    log_line('❌  Scrittura scadenze fallita');
}else{
    log_line("✅  Scadenze salvate → $scadenzeFile (".count($scadenze)." record)");
}
log_line('🏁  cron_scadenze terminato');