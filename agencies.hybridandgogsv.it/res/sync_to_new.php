<?php
/**
 * sync_to_new.php — inoltra al NUOVO server (hybridandgogsv2.it) le aggiunte/
 * modifiche di cliente/agenzia/notifica/operatore durante la transizione v1→v2.
 *
 * Direzione UNICA: vecchio → nuovo. Da deployare sul VECCHIO server.
 * Va incluso (require_once) dai punti di scrittura, che poi chiamano
 * sync_to_new('cliente'|'agenzia'|'notifica'|'operatore', [ ...riga completa... ]).
 *
 * ⚠️ CONFIGURA SYNC_SECRET con lo STESSO valore di SYNC_SECRET nel .env del
 *    nuovo server, altrimenti la sync è disattivata (no-op).
 */

if (!defined('SYNC_NEW_URL')) {
    define('SYNC_NEW_URL', 'https://hybridandgogsv2.it/res/api/v2/sync.php');
}
if (!defined('SYNC_SECRET')) {
    define('SYNC_SECRET', 'IMPOSTA_QUI_LO_STESSO_SECRET_DEL_NUOVO_SERVER');
}
// File dove vengono accodate le sync fallite (riprocessate da sync_retry.php)
if (!defined('SYNC_FAILED_LOG')) {
    define('SYNC_FAILED_LOG', __DIR__ . '/sync_failed.ndjson');
}

if (!function_exists('sync_to_new')) {
    /**
     * @param string $entity  cliente|agenzia|notifica|operatore
     * @param array  $data    riga completa (DEVE includere 'id')
     */
    function sync_to_new(string $entity, array $data): void
    {
        if (SYNC_SECRET === '' || SYNC_SECRET === 'IMPOSTA_QUI_LO_STESSO_SECRET_DEL_NUOVO_SERVER') {
            return; // non configurato → no-op
        }
        // Non rispecchiare le agenzie già migrate a v2: lì il nuovo server è
        // autorevole. Best-effort: se non si determina la versione si invia
        // comunque, e il nuovo server fa da guardia finale (scarta i v2).
        if (sync_agency_is_v2($entity, $data)) {
            return;
        }
        $payload = json_encode(['entity' => $entity, 'data' => $data], JSON_UNESCAPED_UNICODE);
        $ok = sync_post($payload);
        if (!$ok) {
            // Non perdere il record: accoda per il retry (una riga JSON per fallimento)
            @file_put_contents(SYNC_FAILED_LOG, $payload . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    /** POST grezzo al nuovo server. true se HTTP 200. */
    function sync_post(string $payload): bool
    {
        $ch = curl_init(SYNC_NEW_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-Sync-Secret: ' . SYNC_SECRET],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($code !== 200) {
            error_log("[sync_to_new] HTTP $code err=$err resp=" . substr((string) $resp, 0, 300));
            return false;
        }
        return true;
    }

    /**
     * True se l'agenzia di destinazione è già su v2 (→ niente sync vecchio→nuovo).
     * `operatore` e entità ignote non portano contesto agenzia → mai filtrati.
     * Usa qualunque connessione disponibile ($pdo o $con) sul DB legacy condiviso.
     */
    function sync_agency_is_v2(string $entity, array $data): bool
    {
        $keys = ['cliente' => 'agenziaid', 'agenzia' => 'id', 'notifica' => 'agenziaid'];
        if (!isset($keys[$entity])) {
            return false;
        }
        $agId = isset($data[$keys[$entity]]) ? (int) $data[$keys[$entity]] : 0;
        if ($agId <= 0) {
            return false;
        }
        try {
            global $pdo, $con;
            if (isset($pdo) && $pdo instanceof \PDO) {
                $st = $pdo->prepare('SELECT versione_app FROM agenzie_new WHERE id = ? LIMIT 1');
                $st->execute([$agId]);
                $v = $st->fetchColumn();
                return $v !== false && strtolower((string) $v) === 'v2';
            }
            if (isset($con) && $con instanceof \mysqli) {
                $st = $con->prepare('SELECT versione_app FROM agenzie_new WHERE id = ? LIMIT 1');
                $st->bind_param('i', $agId);
                $st->execute();
                $st->bind_result($v);
                $found = $st->fetch();
                $st->close();
                return $found && strtolower((string) $v) === 'v2';
            }
        } catch (\Throwable $e) {
            // In dubbio si sincronizza (comportamento storico): il nuovo scarta i v2.
        }
        return false;
    }
}
