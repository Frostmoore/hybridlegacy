<?php
$ONLY_AGENZIA_ID = null;

date_default_timezone_set('Europe/Rome');
define('CHIAVE_HI', 'ASSIHI');
define('DAYS_BEFORE', 15);

function slog($msg) {
    $t = date('[Y-m-d H:i:s] ');
    error_log($t . $msg . PHP_EOL);   // in error_log
    echo $t . $msg . PHP_EOL;         // in console/cron output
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

require_once __DIR__ . '/res/conn.php';
$db=(isset($mysqli)&&$mysqli instanceof mysqli)?$mysqli:((isset($con)&&$con instanceof mysqli)?$con:null);
if(!$db){slog('❌  No mysqli');exit;}
$db->set_charset('utf8mb4');
slog('Connesso a MySQL');

$scadenzeDir = __DIR__ . '/scadenze';
$today = date('Y-m-d');
$file = "$scadenzeDir/scadenze_$today.json";
slog("Cerco file scadenze: $file");
if(!file_exists($file)){slog("⚠️  Nessun file $file – fine.");exit;}
$scadenze = json_decode(file_get_contents($file),true);
if(!is_array($scadenze)){slog('❌  JSON corrotto');exit;}
slog('File scadenze caricato, totale record: '.count($scadenze));

/* ---------- funzioni helper ---------- */

function curl_post_json($url,$headers,$payload){
    slog('→ [OneSignal] Invio payload: '.json_encode($payload));
    $ch=curl_init($url);
    curl_setopt_array($ch,array(
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_POST=>true,
        CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_POSTFIELDS=>json_encode($payload),
        CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>false,
        CURLOPT_SSL_VERIFYHOST=>false
    ));
    $raw=curl_exec($ch);
    $code=curl_getinfo($ch,CURLINFO_HTTP_CODE);
    if($raw===false) slog('❌  [OneSignal] Errore cURL: '.curl_error($ch));
    curl_close($ch);
    slog('← [OneSignal] Risposta HTTP '.$code.': '.substr($raw,0,1000));
    return array($code,$raw);
}

function http_post($url,$h,$b){
    slog("→ [HTTP] POST $url\nHeaders: ".json_encode($h)."\nPayload: ".json_encode($b));
    $ch=curl_init($url);
    curl_setopt_array($ch,array(
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_POST=>true,
        CURLOPT_HTTPHEADER=>$h,
        CURLOPT_POSTFIELDS=>http_build_query($b),
        CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>false,
        CURLOPT_SSL_VERIFYHOST=>false
    ));
    $raw=curl_exec($ch);
    if($raw===false){
        slog('❌  [HTTP] Errore cURL: '.curl_error($ch));
        throw new Exception('cURL: '.curl_error($ch));
    }
    curl_close($ch);
    slog('← [HTTP] Risposta: '.substr($raw,0,1000));
    $j=json_decode($raw,true);
    if(!is_array($j)){
        slog('❌  [HTTP] No JSON: '.$raw);
        throw new Exception('No JSON: '.$raw);
    }
    return $j;
}

function getPolizzaDettagli(mysqli $db,$cid,$idPol){
    slog("◆ [getPolizzaDettagli] cliente_id=$cid, polizza=$idPol");
    $u=$db->query("SELECT username,cf,agenziaid FROM clienti WHERE id=$cid")->fetch_assoc();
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

/* ---------- loop scadenze ---------- */

slog('=== INIZIO CRON NOTIFICHE ===');
$push=0;$skip=0;

foreach($scadenze as $r){
    
    $daysBefore = 7;
    if (isset($r['agenziaid']) && (int)$r['agenziaid'] === 37) {
        $daysBefore = 5;
    }
    
    $days=(strtotime($r['data_effetto_titolo'])-strtotime($today))/86400;
    if($days!= $daysBefore){slog('– Skip polizza '.$r['id_polizza'].' (giorni='.$days.')');$skip++;continue;}

    $cid=(int)$r['cliente_id'];
    $c=$db->query("SELECT nome,cognome,username,agenziaid FROM clienti WHERE id=$cid")->fetch_assoc();
    if(!$c){slog('⚠️  Cliente '.$cid.' non trovato');continue;}
    if($ONLY_AGENZIA_ID!==null && (int)$c['agenziaid']!==$ONLY_AGENZIA_ID){
        slog('– Skip polizza '.$r['id_polizza'].' (agenzia filtro)');$skip++;continue;
    }

    try{
        /* dettagli polizza */
        $det=getPolizzaDettagli($db,$cid,$r['id_polizza']);

        /* push */
        $tit='Scadenza polizza imminente';
        $txt="Gentile ".$c['cognome']." ".$c['nome'].", la tua polizza ".
             $det['ramo'].($det['targa']?' - '.$det['targa']:'').
             " scadrà tra ".$daysBefore." giorni. Contatta il tuo agente per il rinnovo.";
        $payload=[
            'app_id'=>$r['os_app_id'],
            'include_external_user_ids'=>[$r['playerid']],
            'headings'=>['en'=>$tit],
            'contents'=>['en'=>$txt],
            'target_channel'=>'push'
        ];
        slog('→ [PUSH] polizza '.$r['id_polizza'].' cliente '.$cid);
        [$code,$raw]=curl_post_json('https://api.onesignal.com/notifications',
                                   ['Content-Type: application/json','Authorization: Key '.$r['os_api_key']],
                                   $payload);

        if($code===200){
            slog('✅  Push OK polizza '.$r['id_polizza'].' cliente '.$cid);
            $push++;

            /* salva notifica solo se push OK */
            $titoloNotifica="Scadenza Polizza ".$det['ramo'].($det['targa']?" - ".$det['targa']:'');
            $contenutoNotifica="Gentile Cliente, la sua polizza ".
                               $det['ramo'].($det['targa']?" - ".$det['targa']:'').
                               " è in scadenza il giorno ".
                               date('d/m/Y',strtotime($r['data_effetto_titolo']));

            $stmt=$db->prepare(
                "INSERT INTO notifiche (titolo, contenuto, destinatari, agenziaid, dataora)
                 VALUES (?,?,?,?, NOW())"
            );
            if($stmt){
                $stmt->bind_param('sssi',$titoloNotifica,$contenutoNotifica,
                                  $c['username'],(int)$c['agenziaid']);
                if($stmt->execute()){
                    slog('💾  Notifica salvata polizza '.$r['id_polizza'].' cliente '.$cid);
                }else{
                    slog('❌  INSERT notifiche: '.$stmt->error);
                }
                $stmt->close();
            }else{
                slog('❌  Prepare INSERT notifiche: '.$db->error);
            }

        }else{
            slog('❌  Push FAIL polizza '.$r['id_polizza'].' HTTP '.$code);
        }

    }catch(Exception $e){
        slog('⚠️  Skip polizza '.$r['id_polizza'].' cliente '.$cid.': '.$e->getMessage());
    }
}

slog('🏁  Done – push inviate: '.$push.' | saltate/filtrate: '.$skip);