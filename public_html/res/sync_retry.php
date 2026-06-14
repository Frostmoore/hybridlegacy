<?php
/**
 * sync_retry.php — ri-invia al nuovo server le sync fallite accodate in
 * sync_failed.ndjson (una riga JSON per record). Da eseguire via cron sul
 * VECCHIO server, es. ogni 5 minuti:
 *   *\/5 * * * * php /percorso/res/sync_retry.php >/dev/null 2>&1
 *
 * Le righe inviate con successo vengono rimosse; quelle ancora fallite restano
 * per il tentativo successivo.
 */

require_once __DIR__ . '/sync_to_new.php';

if (!is_file(SYNC_FAILED_LOG)) {
    exit(0);
}

$fp = fopen(SYNC_FAILED_LOG, 'c+');
if (!$fp || !flock($fp, LOCK_EX)) {
    exit(1);
}

$remaining = [];
$sent = 0;
rewind($fp);
while (($line = fgets($fp)) !== false) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }
    if (sync_post($line)) {
        $sent++;
    } else {
        $remaining[] = $line;
    }
}

// Riscrivi solo i rimasti
ftruncate($fp, 0);
rewind($fp);
if ($remaining) {
    fwrite($fp, implode("\n", $remaining) . "\n");
}
flock($fp, LOCK_UN);
fclose($fp);

error_log("[sync_retry] reinviate=$sent rimaste=" . count($remaining));
