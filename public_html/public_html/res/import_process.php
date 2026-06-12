<?php
/**
 * import_process.php
 *
 * AJAX handler per l'importazione di polizze da CSV/XML.
 * Riceve JSON: { mapping: {campo_db: colonna_file, ...}, datefmt: {...} }
 * Legge il file dalla sessione, crea la tabella se non esiste, importa.
 *
 * Risponde con JSON:
 * { inseriti, aggiornati, saltati, errori, log[] }
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

set_time_limit(0);          // file giganti
ini_set('memory_limit', '512M');

/* ─── Auth ────────────────────────────────────────────── */
if (!isset($_SESSION['loggedin'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Non autenticato.']);
    exit;
}

/* ─── Input JSON ─────────────────────────────────────── */
$raw     = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['error' => 'Payload JSON non valido.']);
    exit;
}

$mapping = $payload['mapping'] ?? [];   // [campo_db => colonna_file]
$datefmt = $payload['datefmt'] ?? [];   // [campo_db => formato_data]

/* ─── Sessione ───────────────────────────────────────── */
$tmpPath    = $_SESSION['imp_file']      ?? '';
$fileType   = $_SESSION['imp_type']      ?? '';
$agenziaId  = (int)($_SESSION['imp_agenzia']   ?? 0);
$delimiter  = $_SESSION['imp_delimiter'] ?? ';';
$origName   = $_SESSION['imp_origname']  ?? '';
$onDup      = $_SESSION['imp_ondup']     ?? 'skip';
$xmlTag     = $_SESSION['imp_xml_tag']   ?? '';

if (!$tmpPath || !file_exists($tmpPath) || !$agenziaId) {
    echo json_encode(['error' => 'Sessione scaduta o file non trovato. Ricomincia l\'importazione.']);
    exit;
}

/* ─── DB ─────────────────────────────────────────────── */
require_once __DIR__ . '/conn.php';
/** @var mysqli $con */
$con->set_charset('utf8mb4');

/* ─── Crea tabella se non esiste ─────────────────────── */
$createSQL = "
CREATE TABLE IF NOT EXISTS `polizze_importate` (
  `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `id_agenzia`          INT UNSIGNED NOT NULL,
  `cliente_id`          INT UNSIGNED NULL DEFAULT NULL COMMENT 'FK clienti, compilato per matching CF',
  `cf`                  VARCHAR(20)  NOT NULL DEFAULT '',
  `numero_polizza`      VARCHAR(100) NOT NULL DEFAULT '',
  `desc_ramo`           VARCHAR(255) NOT NULL DEFAULT '',
  `desc_prodotto`       VARCHAR(255) NOT NULL DEFAULT '',
  `compagnia`           VARCHAR(255) NOT NULL DEFAULT '',
  `targa`               VARCHAR(20)  NOT NULL DEFAULT '',
  `data_effetto`        DATE         NULL DEFAULT NULL,
  `data_scadenza`       DATE         NULL DEFAULT NULL,
  `data_effetto_titolo` DATE         NULL DEFAULT NULL COMMENT 'Usata dal cron notifiche',
  `stato`               VARCHAR(50)  NOT NULL DEFAULT '',
  `premio`              DECIMAL(10,2) NULL DEFAULT NULL,
  `raw_data`            JSON         NULL DEFAULT NULL COMMENT 'Tutti i campi originali',
  `fonte`               VARCHAR(50)  NOT NULL DEFAULT 'import',
  `nome_file`           VARCHAR(255) NOT NULL DEFAULT '',
  `importato_il`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_cf`        (`cf`),
  INDEX `idx_agenzia`   (`id_agenzia`),
  INDEX `idx_cliente`   (`cliente_id`),
  INDEX `idx_scadenza`  (`data_effetto_titolo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";
if (!$con->query($createSQL)) {
    echo json_encode(['error' => 'Errore creazione tabella: ' . $con->error]);
    exit;
}

/* ─── Campi standard (solo questi vengono mappati su colonne DB) ── */
$standardFields = [
    'cf', 'numero_polizza', 'desc_ramo', 'desc_prodotto',
    'compagnia', 'targa', 'data_effetto', 'data_scadenza',
    'data_effetto_titolo', 'stato', 'premio',
];
$dateFields = ['data_effetto', 'data_scadenza', 'data_effetto_titolo'];

/* ─── Stato contatori ────────────────────────────────── */
$cntInseriti   = 0;
$cntAggiornati = 0;
$cntSaltati    = 0;
$cntErrori     = 0;
$log           = [];

function logMsg(string $msg): void {
    global $log;
    $log[] = '[' . date('H:i:s') . '] ' . $msg;
}

/* ─── Helper: converte data in formato MySQL ─────────── */
function parseDate(?string $value, string $fmt = 'auto'): ?string
{
    if ($value === null || trim($value) === '') return null;
    $value = trim($value);

    if ($fmt === 'auto') {
        // Prova i formati più comuni
        $fmts = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'Ymd', 'd/m/y', 'Y/m/d', 'm/d/Y', 'd.m.Y'];
        foreach ($fmts as $f) {
            $dt = DateTime::createFromFormat($f, $value);
            if ($dt && $dt->format($f) === $value) {
                return $dt->format('Y-m-d');
            }
        }
        // Fallback: strtotime
        $ts = @strtotime($value);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    $dt = DateTime::createFromFormat($fmt, $value);
    return ($dt) ? $dt->format('Y-m-d') : null;
}

/* ─── Helper: cerca cliente_id per CF + agenzia ─────── */
function findClienteId(mysqli $con, string $cf, int $agenziaId): ?int
{
    if ($cf === '') return null;
    $stmt = $con->prepare(
        'SELECT id FROM clienti WHERE cf = ? AND agenziaid = ? LIMIT 1'
    );
    if (!$stmt) return null;
    $stmt->bind_param('si', $cf, $agenziaId);
    $stmt->execute();
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $stmt->close();
    return $found ? (int)$id : null;
}

/* ─── Helper: elabora singola riga ──────────────────── */
function processRow(
    mysqli $con,
    array  $rowData,    // [colonna => valore]
    array  $mapping,
    array  $datefmt,
    array  $standardFields,
    array  $dateFields,
    int    $agenziaId,
    string $origName,
    string $onDup
): string                // 'inserito' | 'aggiornato' | 'saltato' | 'errore'
{
    // Estrae i campi standard secondo il mapping
    $record = [];
    foreach ($standardFields as $field) {
        $srcCol = $mapping[$field] ?? '';
        $val    = ($srcCol !== '' && array_key_exists($srcCol, $rowData))
                  ? trim((string)$rowData[$srcCol])
                  : '';

        if (in_array($field, $dateFields, true)) {
            $fmt          = $datefmt[$field] ?? 'auto';
            $record[$field] = parseDate($val !== '' ? $val : null, $fmt);
        } elseif ($field === 'premio') {
            // Normalizza numero: rimuove migliaia, converte virgola
            $val = preg_replace('/[^\d,.\-]/', '', $val);
            $val = str_replace(',', '.', $val);
            $record[$field] = $val !== '' ? (float)$val : null;
        } else {
            $record[$field] = $val;
        }
    }

    // Se data_effetto_titolo non mappata, fallback su data_scadenza
    if (($record['data_effetto_titolo'] ?? null) === null && ($record['data_scadenza'] ?? null) !== null) {
        $record['data_effetto_titolo'] = $record['data_scadenza'];
    }

    // raw_data = tutto il contenuto originale della riga
    $rawData = json_encode($rowData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // Match cliente
    $cfNorm    = strtoupper(trim($record['cf'] ?? ''));
    $clienteId = findClienteId($con, $cfNorm, $agenziaId);

    $numPol = $record['numero_polizza'] ?? '';

    /* Gestione duplicati */
    if ($onDup !== 'always' && $numPol !== '') {
        $stmtChk = $con->prepare(
            'SELECT id FROM polizze_importate WHERE id_agenzia = ? AND numero_polizza = ? LIMIT 1'
        );
        if ($stmtChk) {
            $stmtChk->bind_param('is', $agenziaId, $numPol);
            $stmtChk->execute();
            $stmtChk->bind_result($existingId);
            $exists = $stmtChk->fetch();
            $stmtChk->close();

            if ($exists) {
                if ($onDup === 'skip') {
                    return 'saltato';
                }
                // update
                $sql = "
                    UPDATE polizze_importate SET
                        cliente_id          = ?,
                        cf                  = ?,
                        desc_ramo           = ?,
                        desc_prodotto       = ?,
                        compagnia           = ?,
                        targa               = ?,
                        data_effetto        = ?,
                        data_scadenza       = ?,
                        data_effetto_titolo = ?,
                        stato               = ?,
                        premio              = ?,
                        raw_data            = ?,
                        nome_file           = ?
                    WHERE id = ?
                ";
                $stmtU = $con->prepare($sql);
                if (!$stmtU) return 'errore';
                $stmtU->bind_param(
                    'issssssssssdsi',
                    $clienteId,
                    $cfNorm,
                    $record['desc_ramo'],
                    $record['desc_prodotto'],
                    $record['compagnia'],
                    $record['targa'],
                    $record['data_effetto'],
                    $record['data_scadenza'],
                    $record['data_effetto_titolo'],
                    $record['stato'],
                    $record['premio'],
                    $rawData,
                    $origName,
                    $existingId
                );
                $ok = $stmtU->execute();
                $stmtU->close();
                return $ok ? 'aggiornato' : 'errore';
            }
        }
    }

    /* INSERT */
    $sql = "
        INSERT INTO polizze_importate
            (id_agenzia, cliente_id, cf, numero_polizza,
             desc_ramo, desc_prodotto, compagnia, targa,
             data_effetto, data_scadenza, data_effetto_titolo,
             stato, premio, raw_data, fonte, nome_file)
        VALUES
            (?, ?, ?, ?,
             ?, ?, ?, ?,
             ?, ?, ?,
             ?, ?, ?, 'import', ?)
    ";
    $stmtI = $con->prepare($sql);
    if (!$stmtI) return 'errore';

    $stmtI->bind_param(
        'iissssssssssdsds',
        $agenziaId,
        $clienteId,
        $cfNorm,
        $numPol,
        $record['desc_ramo'],
        $record['desc_prodotto'],
        $record['compagnia'],
        $record['targa'],
        $record['data_effetto'],
        $record['data_scadenza'],
        $record['data_effetto_titolo'],
        $record['stato'],
        $record['premio'],
        $rawData,
        $origName
    );
    // bind_param non supporta d e null insieme bene; usiamo stringa estesa manualmente
    // Riscriviamo con un approccio più sicuro
    $stmtI->close();

    // Approccio più robusto: non usare 'd' per decimali nullable con prepared statements
    $safeInsert = $con->prepare("
        INSERT INTO polizze_importate
            (id_agenzia, cliente_id, cf, numero_polizza,
             desc_ramo, desc_prodotto, compagnia, targa,
             data_effetto, data_scadenza, data_effetto_titolo,
             stato, premio, raw_data, fonte, nome_file)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'import', ?)
    ");
    if (!$safeInsert) return 'errore';

    // Tutti come stringa (MySQL converte automaticamente)
    $premioStr = $record['premio'] !== null ? (string)$record['premio'] : null;

    $safeInsert->bind_param(
        'iissssssssssss' . 's',   // 15 parametri, tutti s tranne i 2 int iniziali
        $agenziaId,
        $clienteId,
        $cfNorm,
        $numPol,
        $record['desc_ramo'],
        $record['desc_prodotto'],
        $record['compagnia'],
        $record['targa'],
        $record['data_effetto'],
        $record['data_scadenza'],
        $record['data_effetto_titolo'],
        $record['stato'],
        $premioStr,
        $rawData,
        $origName
    );

    $ok = $safeInsert->execute();
    $safeInsert->close();
    return $ok ? 'inserito' : 'errore';
}

/* ──────────────────────────────────────────────────────────────
   ELABORAZIONE FILE
────────────────────────────────────────────────────────────── */
logMsg("Avvio importazione: $origName → agenzia $agenziaId | duplicati: $onDup");

if ($fileType === 'csv') {
    /* ── CSV ── */
    $fh = @fopen($tmpPath, 'r');
    if (!$fh) {
        echo json_encode(['error' => 'Impossibile aprire il file CSV.']);
        exit;
    }

    // Salta BOM
    $bom = fread($fh, 3);
    if ($bom !== "\xEF\xBB\xBF") rewind($fh);

    // Prima riga = intestazioni
    $headers = fgetcsv($fh, 0, $delimiter);
    if (!$headers) {
        echo json_encode(['error' => 'File CSV vuoto o intestazioni non leggibili.']);
        fclose($fh);
        exit;
    }
    $headers = array_map('trim', $headers);

    $rowNum = 1;
    while (($rawRow = fgetcsv($fh, 0, $delimiter)) !== false) {
        $rowNum++;
        if (count($rawRow) === 1 && trim($rawRow[0]) === '') continue; // riga vuota

        // Pad/trim per allineare con headers
        $rawRow  = array_pad($rawRow, count($headers), '');
        $rowData = array_combine($headers, array_map('trim', $rawRow));

        $result = processRow($con, $rowData, $mapping, $datefmt, $standardFields, $dateFields, $agenziaId, $origName, $onDup);

        switch ($result) {
            case 'inserito':   $cntInseriti++;   break;
            case 'aggiornato': $cntAggiornati++; break;
            case 'saltato':    $cntSaltati++;    break;
            case 'errore':
                $cntErrori++;
                logMsg("Errore riga $rowNum: " . $con->error);
                break;
        }

        // Log ogni 500 righe
        if ($rowNum % 500 === 0) {
            logMsg("Processate $rowNum righe...");
        }
    }
    fclose($fh);
    logMsg("CSV completato. Righe elaborate: " . ($rowNum - 1));

} else {
    /* ── XML (XMLReader per file di grandi dimensioni) ── */
    $reader = new XMLReader();
    if (!@$reader->open($tmpPath)) {
        echo json_encode(['error' => 'Impossibile aprire il file XML.']);
        exit;
    }

    // Se non abbiamo il tag in sessione, proviamo a rilevarlo
    if (!$xmlTag) {
        // Scorri i nodi fino al primo ELEMENT di tipo non root
        $depth0 = null;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth > 0) {
                $xmlTag = $reader->localName;
                if ($reader->depth > 1) {
                    // Nodo di profondità 2: il record è qui
                    break;
                }
                // Profondità 1: potrebbe essere il wrapper, continua
                $tmpNode = new SimpleXMLElement($reader->readOuterXML());
                if ($tmpNode->children()->count() > 0) {
                    // Ha figli → è un wrapper, il record è il figlio
                    foreach ($tmpNode->children() as $child) {
                        $xmlTag = $child->getName();
                        break;
                    }
                }
                break;
            }
        }
        $reader->close();
        $reader = new XMLReader();
        $reader->open($tmpPath);
    }

    logMsg("Tag record XML: <$xmlTag>");

    $rowNum = 0;
    while ($reader->read()) {
        if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== $xmlTag) continue;

        $node = new SimpleXMLElement($reader->readOuterXML());
        $rowNum++;

        // Costruisci rowData piatto
        $rowData = [];
        foreach ($node->children() as $key => $val) {
            // Figli diretti
            $sub = $val->children();
            if ($sub->count() === 0) {
                $rowData[(string)$key] = (string)$val;
            } else {
                // Figli anidati (un livello): usa notazione padre.figlio
                foreach ($sub as $sk => $sv) {
                    $rowData[$key . '.' . $sk] = (string)$sv;
                }
                // Anche il testo diretto se presente
                $txt = trim((string)$val);
                if ($txt !== '') $rowData[(string)$key] = $txt;
            }
        }
        foreach ($node->attributes() as $ak => $av) {
            $rowData['@' . $ak] = (string)$av;
        }

        $result = processRow($con, $rowData, $mapping, $datefmt, $standardFields, $dateFields, $agenziaId, $origName, $onDup);

        switch ($result) {
            case 'inserito':   $cntInseriti++;   break;
            case 'aggiornato': $cntAggiornati++; break;
            case 'saltato':    $cntSaltati++;    break;
            case 'errore':
                $cntErrori++;
                logMsg("Errore riga/nodo $rowNum: " . $con->error);
                break;
        }

        if ($rowNum % 500 === 0) {
            logMsg("Processati $rowNum nodi...");
        }
    }
    $reader->close();
    logMsg("XML completato. Nodi elaborati: $rowNum");
}

/* ─── Pulizia file temp ──────────────────────────────── */
@unlink($tmpPath);
unset($_SESSION['imp_file'], $_SESSION['imp_type'], $_SESSION['imp_agenzia'],
      $_SESSION['imp_delimiter'], $_SESSION['imp_origname'], $_SESSION['imp_ondup'],
      $_SESSION['imp_xml_tag']);

/* ─── Summary log ────────────────────────────────────── */
logMsg("FINE — Inseriti: $cntInseriti | Aggiornati: $cntAggiornati | Saltati: $cntSaltati | Errori: $cntErrori");

echo json_encode([
    'inseriti'   => $cntInseriti,
    'aggiornati' => $cntAggiornati,
    'saltati'    => $cntSaltati,
    'errori'     => $cntErrori,
    'log'        => $log,
], JSON_UNESCAPED_UNICODE);
