<?php
declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

session_start();

// ─── AUTH ─────────────────────────────────────────────────────────────────────
$_env            = parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW);
$IMPORT_PASSWORD = $_env['IMPORT_PASSWORD'] ?? '';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

$login_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pw'])) {
    if ($IMPORT_PASSWORD !== '' && hash_equals($IMPORT_PASSWORD, $_POST['pw'])) {
        $_SESSION['polizze_auth'] = true;
        $_SESSION['polizze_auth_time'] = time();
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    }
    $login_error = 'Password non corretta.';
}

// Scadenza sessione 4 ore
if (isset($_SESSION['polizze_auth_time']) && (time() - $_SESSION['polizze_auth_time']) > 14400) {
    session_destroy();
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

$authenticated = !empty($_SESSION['polizze_auth']);

// ─── DB ───────────────────────────────────────────────────────────────────────
if ($authenticated) {
    require_once __DIR__ . '/res/conn.php';
}

// ─── XLSX PARSER ──────────────────────────────────────────────────────────────
function parse_xlsx_to_rows(string $path): array|string {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) return 'Impossibile aprire il file XLSX.';

    // Shared strings
    $shared = [];
    $ssRaw  = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssRaw) {
        $ss = simplexml_load_string($ssRaw);
        foreach ($ss->si as $si) {
            if (isset($si->t)) {
                $shared[] = (string)$si->t;
            } else {
                $text = '';
                foreach ($si->r as $r) { $text .= (string)$r->t; }
                $shared[] = $text;
            }
        }
    }

    $wsRaw = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if (!$wsRaw) return 'Foglio sheet1.xml non trovato nel file XLSX.';

    $ws   = simplexml_load_string($wsRaw);
    $rows = [];
    foreach ($ws->sheetData->row as $xmlRow) {
        $rowIdx  = (int)$xmlRow['r'] - 1;
        $rowData = [];
        foreach ($xmlRow->c as $cell) {
            $ref    = (string)$cell['r'];
            $colStr = preg_replace('/[0-9]/', '', $ref);
            $colIdx = xlsx_col_index($colStr);
            $type   = (string)($cell['t'] ?? '');
            $val    = (string)($cell->v ?? '');
            if ($type === 's') {
                $val = $shared[(int)$val] ?? '';
            } elseif ($type === '' && $val !== '' && is_numeric($val)) {
                // Possible Excel date serial — detect by column name later
                $val = (string)$val;
            }
            while (count($rowData) <= $colIdx) $rowData[] = '';
            $rowData[$colIdx] = $val;
        }
        $rows[$rowIdx] = $rowData;
    }
    ksort($rows);
    return array_values($rows);
}

function xlsx_col_index(string $col): int {
    $col = strtoupper($col);
    $idx = 0;
    for ($i = 0, $len = strlen($col); $i < $len; $i++) {
        $idx = $idx * 26 + (ord($col[$i]) - 64);
    }
    return $idx - 1;
}

// ─── COLUMN MAPPING ───────────────────────────────────────────────────────────
$col_aliases = [
    'cf'                      => ['cf', 'codicefiscale', 'codfiscale', 'codfisc', 'fiscale'],
    'contraente'              => ['contraente', 'nominativo', 'nomecognome', 'intestatario'],
    'n_polizza'               => ['npolizza', 'numeropolizza', 'polizza', 'numpolizza', 'nrpolizza'],
    'compagnia'               => ['compagnia', 'impresa', 'assicurazione'],
    'ramo'                    => ['ramo'],
    'prodotto'                => ['prodotto', 'tipoprodotto'],
    'targa'                   => ['targa', 'teo', 'telaio'],
    'frazionamento'           => ['frazionamento', 'fraz'],
    'data_decorrenza'         => ['datadecorrenza', 'decorrenza', 'dataeffetto', 'dataizio', 'inizio'],
    'data_scadenza_titolo'    => ['datascadenzatitolo', 'scadenzatitolo', 'scadtitolo'],
    'data_scadenza_contratto' => ['datascadenzacontratto', 'scadenzacontratto', 'scadcontratto', 'scadenza'],
    'stato_polizza'           => ['statopolizza', 'stato'],
];

function normalize_header(string $h): string {
    return preg_replace('/[^a-z0-9]/', '', strtolower(trim($h)));
}

function map_headers(array $headers, array $aliases): array {
    $map = [];
    foreach ($headers as $idx => $h) {
        $norm = normalize_header($h);
        foreach ($aliases as $field => $alts) {
            if (in_array($norm, $alts, true)) {
                $map[$field] = $idx;
                break;
            }
        }
    }
    return $map;
}

// Date serial Excel → stringa dd/mm/yyyy
function maybe_date(string $field, string $val): string {
    if (str_contains($field, 'data') && is_numeric($val)) {
        $n = (float)$val;
        if ($n > 40000 && $n < 80000) {
            return date('d/m/Y', (int)(($n - 25569) * 86400));
        }
    }
    return $val;
}

// ─── IMPORT LOGIC ─────────────────────────────────────────────────────────────
$import_result = null;

if ($authenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['import_file'])) {
    $agency_id  = (int)($_POST['agency_id'] ?? 0);
    $mode       = $_POST['mode'] ?? 'upsert'; // 'upsert' | 'replace'
    $file       = $_FILES['import_file'];

    if ($agency_id <= 0) {
        $import_result = ['error' => 'Seleziona un\'agenzia.'];
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $import_result = ['error' => 'Errore upload file (codice ' . $file['error'] . ').'];
    } else {
        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $rows = [];

        if ($ext === 'csv') {
            $handle = fopen($file['tmp_name'], 'r');
            if ($handle === false) {
                $import_result = ['error' => 'Impossibile leggere il file CSV.'];
            } else {
                // Auto-detect separator
                $firstLine = fgets($handle);
                rewind($handle);
                $sep = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
                while (($row = fgetcsv($handle, 0, $sep)) !== false) {
                    $rows[] = $row;
                }
                fclose($handle);
            }
        } elseif ($ext === 'xlsx') {
            $result = parse_xlsx_to_rows($file['tmp_name']);
            if (is_string($result)) {
                $import_result = ['error' => $result];
            } else {
                $rows = $result;
            }
        } else {
            $import_result = ['error' => 'Formato non supportato. Usa CSV o XLSX.'];
        }

        if ($import_result === null && !empty($rows)) {
            // Map headers
            $headers = array_shift($rows);
            $map     = map_headers($headers, $col_aliases);

            if (!isset($map['cf'])) {
                $import_result = ['error' => 'Colonna CF non trovata. Aggiungi una colonna "CF" al file.'];
            } elseif (!isset($map['n_polizza'])) {
                $import_result = ['error' => 'Colonna N.POLIZZA non trovata.'];
            } else {
                set_time_limit(0);
                $con->autocommit(false);

                if ($mode === 'replace') {
                    $del = $con->prepare("DELETE FROM polizze WHERE id_agenzia = ?");
                    $del->bind_param('i', $agency_id);
                    $del->execute();
                    $del->close();
                }

                $sql = "INSERT INTO polizze
                    (id_agenzia, cf, contraente, n_polizza, compagnia, ramo, prodotto, targa,
                     frazionamento, data_decorrenza, data_scadenza_titolo, data_scadenza_contratto, stato_polizza)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        cf                      = VALUES(cf),
                        contraente              = VALUES(contraente),
                        compagnia               = VALUES(compagnia),
                        ramo                    = VALUES(ramo),
                        prodotto                = VALUES(prodotto),
                        targa                   = VALUES(targa),
                        frazionamento           = VALUES(frazionamento),
                        data_decorrenza         = VALUES(data_decorrenza),
                        data_scadenza_titolo    = VALUES(data_scadenza_titolo),
                        data_scadenza_contratto = VALUES(data_scadenza_contratto),
                        stato_polizza           = VALUES(stato_polizza),
                        updated_at              = CURRENT_TIMESTAMP";

                $stmt = $con->prepare($sql);

                $inserted = 0; $skipped = 0; $errors = 0;
                $batch_n  = 0;

                $g = fn(string $f, array $row) => isset($map[$f]) && isset($row[$map[$f]])
                    ? trim((string)$row[$map[$f]])
                    : '';

                foreach ($rows as $row) {
                    $cf       = strtoupper($g('cf', $row));
                    $n_polizza = $g('n_polizza', $row);

                    if ($cf === '' || $n_polizza === '') { $skipped++; continue; }

                    $contraente  = $g('contraente',              $row);
                    $compagnia   = $g('compagnia',               $row);
                    $ramo        = $g('ramo',                    $row);
                    $prodotto    = $g('prodotto',                $row);
                    $targa       = $g('targa',                   $row);
                    $fraz        = $g('frazionamento',           $row);
                    $d_dec       = maybe_date('data_decorrenza',         $g('data_decorrenza',         $row));
                    $d_sca_t     = maybe_date('data_scadenza_titolo',    $g('data_scadenza_titolo',    $row));
                    $d_sca_c     = maybe_date('data_scadenza_contratto', $g('data_scadenza_contratto', $row));
                    $stato       = $g('stato_polizza',           $row);

                    $stmt->bind_param('sssssssssssss',
                        $agency_id, $cf, $contraente, $n_polizza, $compagnia, $ramo,
                        $prodotto, $targa, $fraz, $d_dec, $d_sca_t, $d_sca_c, $stato
                    );

                    if ($stmt->execute()) {
                        $inserted++;
                    } else {
                        $errors++;
                    }

                    $batch_n++;
                    if ($batch_n % 500 === 0) {
                        $con->commit();
                    }
                }

                $con->commit();
                $con->autocommit(true);
                $stmt->close();

                $import_result = [
                    'success'      => true,
                    'inserted'     => $inserted,
                    'skipped'      => $skipped,
                    'errors'       => $errors,
                    'total_rows'   => count($rows),
                    'mapped_cols'  => array_keys($map),
                    'mode'         => $mode,
                ];
            }
        }
    }
}

// ─── AGENCY LIST (per dropdown) ───────────────────────────────────────────────
$agencies = [];
if ($authenticated) {
    $res = $con->query("SELECT id, nome_agenzia, token_interno FROM agenzie_new ORDER BY nome_agenzia ASC");
    while ($row = $res->fetch_assoc()) {
        $agencies[] = $row;
    }
}

// ─── CSRF TOKEN ───────────────────────────────────────────────────────────────
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Import Polizze</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
    body { background: #f0f2f5; }
    .card { border: none; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
    .badge-col { font-size: .75rem; }
    pre { background:#f8f9fa; border-radius:6px; padding:12px; font-size:.8rem; }
</style>
</head>
<body>
<div class="container py-5" style="max-width:760px">

<?php if (!$authenticated): ?>
<!-- ── LOGIN FORM ─────────────────────────────────────────────── -->
<div class="card p-5 mt-5 mx-auto" style="max-width:380px">
    <h4 class="mb-4 text-center fw-bold">🔒 Import Polizze</h4>
    <?php if ($login_error): ?>
        <div class="alert alert-danger py-2"><?= htmlspecialchars($login_error) ?></div>
    <?php endif; ?>
    <form method="post">
        <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="pw" class="form-control" autofocus required>
        </div>
        <button class="btn btn-primary w-100">Accedi</button>
    </form>
</div>

<?php else: ?>
<!-- ── HEADER ─────────────────────────────────────────────────── -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">📥 Import Polizze</h4>
    <a href="?logout" class="btn btn-sm btn-outline-secondary">Esci</a>
</div>

<!-- ── TOKEN INTERNO (tabella agenzie) ────────────────────────── -->
<div class="card mb-4">
    <div class="card-header fw-semibold">Token Interni Agenzie</div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <thead><tr><th>ID</th><th>Agenzia</th><th>token_interno</th></tr></thead>
            <tbody>
            <?php foreach ($agencies as $ag): ?>
            <tr>
                <td><?= (int)$ag['id'] ?></td>
                <td><?= htmlspecialchars($ag['nome_agenzia']) ?></td>
                <td><code><?= htmlspecialchars((string)$ag['token_interno']) ?></code></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ── UPLOAD FORM ────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header fw-semibold">Carica file</div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">

            <div class="mb-3">
                <label class="form-label">Agenzia <span class="text-danger">*</span></label>
                <select name="agency_id" class="form-select" required>
                    <option value="">— seleziona —</option>
                    <?php foreach ($agencies as $ag): ?>
                    <option value="<?= (int)$ag['id'] ?>"><?= htmlspecialchars($ag['nome_agenzia']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label">File CSV o XLSX <span class="text-danger">*</span></label>
                <input type="file" name="import_file" class="form-control" accept=".csv,.xlsx" required>
                <div class="form-text">
                    Colonne attese: <strong>CF</strong>, CONTRAENTE, N.POLIZZA, COMPAGNIA, RAMO, PRODOTTO,
                    TARGA, FRAZIONAMENTO, DATA DECORRENZA, DATA SCADENZA TITOLO, DATA SCADENZA CONTRATTO,
                    STATO POLIZZA.<br>
                    La prima riga deve contenere i titoli. La colonna <strong>CF</strong> è obbligatoria.
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label">Modalità importazione</label>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="mode" value="upsert" id="m_upsert" checked>
                    <label class="form-check-label" for="m_upsert">
                        <strong>Upsert</strong> — aggiorna le polizze esistenti, inserisce le nuove
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="mode" value="replace" id="m_replace">
                    <label class="form-check-label" for="m_replace">
                        <strong>Sostituisci</strong> — elimina tutte le polizze dell'agenzia e reimporta
                    </label>
                </div>
            </div>

            <button type="submit" class="btn btn-primary px-4">Importa</button>
        </form>
    </div>
</div>

<!-- ── RISULTATO IMPORT ───────────────────────────────────────── -->
<?php if ($import_result !== null): ?>
<div class="card mb-4">
    <div class="card-header fw-semibold">Risultato importazione</div>
    <div class="card-body">
    <?php if (isset($import_result['error'])): ?>
        <div class="alert alert-danger mb-0">❌ <?= htmlspecialchars($import_result['error']) ?></div>
    <?php else: ?>
        <div class="alert alert-success mb-3">✅ Importazione completata</div>
        <table class="table table-sm table-bordered mb-3">
            <tr><th>Modalità</th><td><?= htmlspecialchars($import_result['mode']) ?></td></tr>
            <tr><th>Righe nel file</th><td><?= (int)$import_result['total_rows'] ?></td></tr>
            <tr><th>Inserite / aggiornate</th><td class="text-success fw-bold"><?= (int)$import_result['inserted'] ?></td></tr>
            <tr><th>Saltate (CF o N.Polizza vuoti)</th><td class="text-warning"><?= (int)$import_result['skipped'] ?></td></tr>
            <tr><th>Errori</th><td class="text-danger"><?= (int)$import_result['errors'] ?></td></tr>
        </table>
        <small class="text-muted">Colonne mappate: <?= implode(', ', array_map('htmlspecialchars', $import_result['mapped_cols'])) ?></small>
    <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ── NOTE ──────────────────────────────────────────────────── -->
<div class="card">
    <div class="card-header fw-semibold">Note</div>
    <div class="card-body small text-muted">
        <ul class="mb-0">
            <li>Il file CSV può usare separatore <code>,</code> o <code>;</code> — rilevato automaticamente.</li>
            <li>Il file XLSX viene letto direttamente (senza librerie esterne).</li>
            <li>Le date in formato seriale Excel (es. <code>45658</code>) nelle colonne "DATA" vengono convertite automaticamente in <code>dd/mm/yyyy</code>.</li>
            <li>L'upsert usa la combinazione <strong>N.POLIZZA + Agenzia</strong> come chiave univoca.</li>
            <li>Righe senza CF o senza N.POLIZZA vengono saltate.</li>
        </ul>
    </div>
</div>

<?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
