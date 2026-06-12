<?php
/***********************
 * Notifiche scadenze
 ***********************/
$ONLY_AGENZIA_ID = null; // es. 37 per filtrare solo una agenzia

date_default_timezone_set('Europe/Rome');
define('CHIAVE_HI',   'ASSIHI');
define('DAYS_BEFORE', 15); // default globale

// Override per agenzia: agenziaid => giorni di preavviso
$AGENZIA_DAYS = [
    37 => 5,
    // 12 => 10,
];

/* ---------- logging ---------- */
function slog($msg) {
    $t = date('[Y-m-d H:i:s] ');
    error_log($t . $msg . PHP_EOL);
    echo $t . $msg . PHP_EOL;
}
set_error_handler(function($e,$s,$f,$l){
    slog("PHP-ERR [$e] $s in $f:$l");
    debug_print_backtrace();
});
set_exception_handler(function($ex){
    slog('PHP-EXC: '.$ex->getMessage().' @'.$ex->getFile().':'.$ex->getLine());
    slog($ex->getTraceAsString());
});

slog('--- SCRIPT AVVIATO ---');

/* ---------- DB ---------- */
require_once __DIR__ . '/res/conn.php';
$db=(isset($mysqli)&&$mysqli instanceof mysqli)?$mysqli:((isset($con)&&$con instanceof mysqli)?$con:null);
if(!$db){slog('❌  No mysqli');exit;}
$db->set_charset('utf8mb4');
slog('Connesso a MySQL');

/* ---------- file scadenze ---------- */
$scadenzeDir = __DIR__ . '/scadenze';
$todayStr = date('Y-m-d');
$file = "$scadenzeDir/scadenze_$todayStr.json";
slog("Cerco file scadenze: $file");
if(!file_exists($file)){slog("⚠️  Nessun file $file – fine.");exit;}
$scadenze = json_decode(file_get_contents($file),true);
if(!is_array($scadenze)){slog('❌  JSON corrotto');exit;}
slog('File scadenze caricato, totale record: '.count($scadenze));

/* ---------- util ---------- */
$TZ   = new DateTimeZone('Europe/Rome');
$OGGI = (new DateTimeImmutable('today', $TZ)); // oggi a mezzanotte

function daysUntil(string $dateStr, DateTimeImmutable $oggi, DateTimeZone $tz): int {
    // accetta "YYYY-MM-DD" o "YYYY-MM-DD HH:MM:SS"
    $d = new DateTimeImmutable($dateStr, $tz);
    $d = $d->setTime(0, 0);
    // giorni interi con segno (negativo se passato)
    return (int)$oggi->diff($d)->format('%r%a');
}

function resolveDaysBefore(?int $agenziaId, array $map): int {
    if ($agenziaId !== null && array_key_exists($agenziaId, $map)) {
        return (int)$map[$agenziaId];
    }
    return (int)DAYS_BEFORE;
}

function curl_post_json($url,$headers,$payload){
    slog('→ [OneSignal] POST '.$url.' | Headers='.json_encode($headers).' | Payload='.json_encode($payload, JSON_UNESCAPED_UNICODE));
    $ch=curl_init($url);
    curl_setopt_array($ch,[
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_POST=>true,
        CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_POSTFIELDS=>json_encode($payload),
        CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>false,
        CURLOPT_SSL_VERIFYHOST=>false
    ]);
    $raw=curl_exec($ch);
    $code=curl_getinfo($ch,CURLINFO_HTTP_CODE);
    if($raw===false) slog('❌  [OneSignal] Errore cURL: '.curl_error($ch));
    curl_close($ch);
    slog('← [OneSignal] HTTP '.$code.' Body='.substr((string)$raw,0,1000));
    return [$code,$raw];
}

function http_post($url,$h,$b){
    slog("→ [HTTP] POST $url | Headers=".json_encode($h)." | Payload=".json_encode($b, JSON_UNESCAPED_UNICODE));
    $ch=curl_init($url);
    curl_setopt_array($ch,[
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_POST=>true,
        CURLOPT_HTTPHEADER=>$h,
        CURLOPT_POSTFIELDS=>http_build_query($b),
        CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>false,
        CURLOPT_SSL_VERIFYHOST=>false
    ]);
    $raw=curl_exec($ch);
    if($raw===false){
        $err = curl_error($ch);
        slog('❌  [HTTP] Errore cURL: '.$err);
        curl_close($ch);
        throw new Exception('cURL: '.$err);
    }
    curl_close($ch);
    slog('← [HTTP] Body='.substr($raw,0,1000));
    $j=json_decode($raw,true);
    if(!is_array($j)){
        slog('❌  [HTTP] No JSON: '.$raw);
        throw new Exception('No JSON: '.$raw);
    }
    return $j;
}

function getPolizzaDettagli(mysqli $db,$cid,$idPol){
    slog("◆ [getPolizzaDettagli] cliente_id=$cid, polizza=$idPol");
    $u=$db->query("SELECT username,cf,agenziaid FROM clienti WHERE id={$cid}")->fetch_assoc();
    if(!$u){slog('❌  Cliente assente');throw new Exception('Cliente assente');}
    $ag=$db->query("SELECT assiurl,assisecret FROM agenzie_new WHERE id=".$u['agenziaid'])->fetch_assoc();
    if(!$ag){slog('❌  Agenzia assente');throw new Exception('Agenzia assente');}

    $hb=['chiave-hi: '.CHIAVE_HI,"Host: ".$ag['assiurl'],"assi_secret: ".$ag['assisecret']];

    $resp1=http_post("https://".$ag['assiurl']."/assieasy/clienti/autenticazione/get_credenziali_utente",
                     $hb,['username'=>$u['username'],'codicefiscale'=>$u['cf']]);
    $pwd=$resp1['data']['PASSWORD']??null;
    if(!$pwd){throw new Exception('PWD mancante');}

    $resp2=http_post("https://".$ag['assiurl']."/assieasy/clienti/autenticazione/login",
                     $hb,['username'=>$u['username'],'password'=>$pwd]);
    $tok=$resp2['data']['TOKEN']??null;
    if(!$tok){throw new Exception('TOKEN mancante');}

    $ha=$hb; $ha[]='Accept: */*'; $ha[]="token: $tok";
    $resp3=http_post("https://".$ag['assiurl']."/assieasy/clienti/polizze/get",
                     $ha,['ID_POLIZZA'=>$idPol]);
    $pol=$resp3['data'][0]??null;
    if(!$pol){throw new Exception('Polizza non trovata');}

    $ramo=$pol['DESC_RAMO']??'';
    $targa=$pol['TARGA']??'';
    slog("✓ [getPolizzaDettagli] RAMO=$ramo, TARGA=$targa");
    return ['ramo'=>$ramo,'targa'=>$targa];
}

/* ---------- loop ---------- */
slog('=== INIZIO CRON NOTIFICHE ===');
$push=0;$skip=0;

foreach($scadenze as $r){
    // sanity
    $pid = $r['id_polizza'] ?? '?';
    $cid = (int)($r['cliente_id'] ?? 0);
    $aid = isset($r['agenziaid']) ? (int)$r['agenziaid'] : null;
    $dataEff = $r['data_effetto_titolo'] ?? null;

    if(!$dataEff){
        slog("– Skip polizza $pid [CLI:$cid AG:".($aid??'-')."] motivo=DATA_EFFETTO_TITOLO mancante");
        $skip++; continue;
    }

    // filtro per agenzia se richiesto
    if($ONLY_AGENZIA_ID!==null && $aid!==$ONLY_AGENZIA_ID){
        slog("– Skip polizza $pid [CLI:$cid AG:$aid] motivo=filtro ONLY_AGENZIA_ID=$ONLY_AGENZIA_ID");
        $skip++; continue;
    }

    // giorni target (override per agenzia)
    $daysBefore = resolveDaysBefore($aid, $AGENZIA_DAYS);

    // giorni rimanenti (interi, a mezzanotte)
    $days = daysUntil($dataEff, $OGGI, $TZ);

    slog("• Check polizza $pid [CLI:$cid AG:".($aid??'-')."] data=$dataEff | today=".$OGGI->format('Y-m-d')." | days=$days | target=$daysBefore");

    if ($days !== $daysBefore) {
        $why = ($days < 0) ? 'scaduta' : 'non è il giorno di preavviso';
        slog("– Skip polizza $pid [CLI:$cid AG:".($aid??'-')."] motivo=$why");
        $skip++; continue;
    }

    // recupera cliente
    $c=$db->query("SELECT nome,cognome,username,agenziaid FROM clienti WHERE id=$cid")->fetch_assoc();
    if(!$c){
        slog("⚠️  Cliente $cid non trovato per polizza $pid");
        $skip++; continue;
    }

    try{
        /* dettagli polizza (ramo/targa) */
        $det = getPolizzaDettagli($db,$cid,$pid);

        /* controlli OneSignal */
        if (empty($r['os_app_id']) || empty($r['os_api_key']) || empty($r['playerid'])) {
            slog("– Skip polizza $pid [CLI:$cid AG:".$c['agenziaid']."] motivo=OneSignal parametri mancanti (app_id/api_key/playerid)");
            $skip++; continue;
        }

        /* PUSH */
        $tit = 'Scadenza polizza imminente';
        $txt = "Gentile ".$c['cognome']." ".$c['nome'].", la tua polizza ".
               $det['ramo'].($det['targa']?' - '.$det['targa']:'').
               " scadrà tra ".$daysBefore." giorni. Contatta il tuo agente per il rinnovo.";

        $payload = [
            'app_id' => $r['os_app_id'],
            'include_external_user_ids' => [$r['playerid']],
            'headings' => ['en' => $tit],
            'contents' => ['en' => $txt],
            'target_channel' => 'push'
        ];

        slog('→ [PUSH] polizza '.$pid.' cliente '.$cid.' agenzia '.$c['agenziaid'].' | msg="'.mb_substr($txt,0,140).'…"');
        [$code,$raw] = curl_post_json(
            'https://api.onesignal.com/notifications',
            ['Content-Type: application/json','Authorization: Key '.$r['os_api_key']],
            $payload
        );

        if ($code === 200) {
            slog('✅  Push OK polizza '.$pid.' cliente '.$cid);
            $push++;

            // Persisto la notifica solo se Push OK
            $titoloNotifica    = "Scadenza Polizza ".$det['ramo'].($det['targa']?" - ".$det['targa']:'');
            $contenutoNotifica = "Gentile Cliente, la sua polizza ".$det['ramo'].($det['targa']?" - ".$det['targa']:'').
                                 " è in scadenza il giorno ".date('d/m/Y', strtotime($dataEff));
            $destinatari       = $c['username'];
            $agenziaId         = (int)$c['agenziaid'];

            $stmt = $db->prepare(
                "INSERT INTO notifiche (titolo, contenuto, destinatari, agenziaid, dataora)
                 VALUES (?,?,?,?, NOW())"
            );
            if ($stmt) {
                $stmt->bind_param('sssi', $titoloNotifica, $contenutoNotifica, $destinatari, $agenziaId);
                if ($stmt->execute()) {
                    slog('💾  Notifica salvata polizza '.$pid.' cliente '.$cid);
                } else {
                    slog('❌  INSERT notifiche: '.$stmt->error);
                }
                $stmt->close();
            } else {
                slog('❌  Prepare INSERT notifiche: '.$db->error);
            }
        } else {
            slog('❌  Push FAIL polizza '.$pid.' HTTP '.$code);
        }
    } catch (Exception $e) {
        slog('⚠️  Skip polizza '.$pid.' cliente '.$cid.' errore='.$e->getMessage());
    }
}

slog('🏁  Done – push inviate: '.$push.' | saltate/filtrate: '.$skip);