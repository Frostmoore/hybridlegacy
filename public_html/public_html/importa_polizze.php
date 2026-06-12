<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: index.html');
    exit;
}

require_once "res/conn.php";
include_once "res/fetchagenzie.php";

/* ─────────────────────────────────────────────────────────────────
   Cartella temp
───────────────────────────────────────────────────────────────── */
$tempDir = __DIR__ . '/res/import_tmp/';
if (!is_dir($tempDir)) @mkdir($tempDir, 0775, true);

/* ─────────────────────────────────────────────────────────────────
   Campi standard disponibili per il mapping
───────────────────────────────────────────────────────────────── */
$targetFields = [
    'cf'                  => 'Codice Fiscale',
    'numero_polizza'      => 'Numero Polizza',
    'desc_ramo'           => 'Ramo / Tipo',
    'desc_prodotto'       => 'Prodotto',
    'compagnia'           => 'Compagnia',
    'targa'               => 'Targa',
    'data_effetto'        => 'Data Decorrenza',
    'data_scadenza'       => 'Data Scadenza',
    'data_effetto_titolo' => 'Data Effetto Titolo (cron)',
    'stato'               => 'Stato',
    'premio'              => 'Premio (€)',
];

/* ─────────────────────────────────────────────────────────────────
   Stato pagina
───────────────────────────────────────────────────────────────── */
$step     = 1;
$error    = '';
$columns  = [];
$preview  = [];
$autoGuess = [];

/* ─────────────────────────────────────────────────────────────────
   STEP 1 → 2: gestione upload
───────────────────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['step'] ?? '') === '1') {

    $agenziaId = (int)($_POST['id_agenzia'] ?? 0);
    $rawDelim  = $_POST['delimiter'] ?? ';';
    $delimiter = (strlen($rawDelim) === 1) ? $rawDelim : ';';
    $encoding  = $_POST['encoding'] ?? 'UTF-8';
    $onDup     = in_array($_POST['on_duplicate'] ?? 'skip', ['skip', 'update', 'always'], true)
                 ? $_POST['on_duplicate']
                 : 'skip';

    if (!$agenziaId) {
        $error = 'Seleziona un\'agenzia.';
    } elseif (!isset($_FILES['polizze_file']) || $_FILES['polizze_file']['error'] !== UPLOAD_ERR_OK) {
        $codes = [1 => 'file troppo grande (php.ini)', 2 => 'file troppo grande (form)',
                  3 => 'caricamento parziale', 4 => 'nessun file selezionato'];
        $ec    = $_FILES['polizze_file']['error'] ?? 4;
        $error = 'Errore upload: ' . ($codes[$ec] ?? "codice $ec") . '.';
    } else {
        $origName = basename($_FILES['polizze_file']['name']);
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['csv', 'xml'], true)) {
            $error = 'Formato non supportato. Carica un file CSV o XML.';
        } else {
            $tmpName = uniqid('imp_', true) . '.' . $ext;
            $tmpPath = $tempDir . $tmpName;

            if (!move_uploaded_file($_FILES['polizze_file']['tmp_name'], $tmpPath)) {
                $error = 'Impossibile salvare il file temporaneo. Controlla i permessi di: ' . $tempDir;
            } else {
                // Conversione encoding
                if (strtoupper($encoding) !== 'UTF-8') {
                    $raw  = file_get_contents($tmpPath);
                    $conv = @mb_convert_encoding($raw, 'UTF-8', $encoding);
                    if ($conv !== false) file_put_contents($tmpPath, $conv);
                }

                // Salvo in sessione
                $_SESSION['imp_file']      = $tmpPath;
                $_SESSION['imp_type']      = $ext;
                $_SESSION['imp_agenzia']   = $agenziaId;
                $_SESSION['imp_delimiter'] = $delimiter;
                $_SESSION['imp_origname']  = $origName;
                $_SESSION['imp_ondup']     = $onDup;

                // Preview
                if ($ext === 'csv') {
                    [$columns, $preview] = parseCsvPreview($tmpPath, $delimiter);
                } else {
                    [$columns, $preview, $xmlRecordTag] = parseXmlPreview($tmpPath);
                    if ($xmlRecordTag) $_SESSION['imp_xml_tag'] = $xmlRecordTag;
                }

                if (empty($columns)) {
                    $error = 'Impossibile rilevare le colonne. Verifica il file e il delimitatore scelto.';
                    @unlink($tmpPath);
                    unset($_SESSION['imp_file']);
                } else {
                    $step      = 2;
                    $autoGuess = autoGuessMapping($columns);
                }
            }
        }
    }
}

/* ─────────────────────────────────────────────────────────────────
   Helpers parsing
───────────────────────────────────────────────────────────────── */
function parseCsvPreview(string $path, string $delim): array
{
    $fh = @fopen($path, 'r');
    if (!$fh) return [[], []];

    // Strip UTF-8 BOM
    $bom = fread($fh, 3);
    if ($bom !== "\xEF\xBB\xBF") rewind($fh);

    $cols = fgetcsv($fh, 0, $delim) ?: [];
    $cols = array_map('trim', $cols);

    $prev = [];
    for ($i = 0; $i < 5; $i++) {
        $row = fgetcsv($fh, 0, $delim);
        if ($row === false) break;
        $prev[] = array_map('trim', $row);
    }
    fclose($fh);
    return [$cols, $prev];
}

/**
 * Ritorna [columns[], preview[][], recordTagName|null]
 * Supporta strutture XML piatte e a due livelli.
 */
function parseXmlPreview(string $path): array
{
    libxml_use_internal_errors(true);
    $xml = @simplexml_load_file($path);
    if (!$xml) return [[], [], null];

    // Trova il nodo "record": cerca il primo elemento ripetuto
    $rootChildren = $xml->children();
    $firstChild   = null;
    foreach ($rootChildren as $c) { $firstChild = $c; break; }
    if (!$firstChild) return [[], [], null];

    // Struttura a due livelli?
    $grandChildren = $firstChild->children();
    $grandFirst    = null;
    foreach ($grandChildren as $gc) { $grandFirst = $gc; break; }

    if ($grandFirst !== null && $grandFirst->children()->count() > 0) {
        // Root → wrapper → records
        $recordNodes   = $grandChildren;
        $recordTagName = $grandFirst->getName();
        $firstRec      = $grandFirst;
    } else {
        // Root → records
        $recordNodes   = $rootChildren;
        $recordTagName = $firstChild->getName();
        $firstRec      = $firstChild;
    }

    // Colonne dal primo record
    $cols = [];
    foreach ($firstRec->children() as $key => $val) {
        $cols[] = (string)$key;
        foreach ($val->children() as $sk => $sv) {
            $cols[] = $key . '.' . $sk;
        }
    }
    foreach ($firstRec->attributes() as $ak => $av) {
        $cols[] = '@' . $ak;
    }
    $cols = array_values(array_unique($cols));

    // Preview (prime 5 righe)
    $prev = [];
    $cnt  = 0;
    foreach ($recordNodes as $rec) {
        if ($cnt >= 5) break;
        $rowArr = [];
        foreach ($cols as $col) {
            if (str_starts_with($col, '@')) {
                $rowArr[] = (string)($rec->attributes()[substr($col, 1)] ?? '');
            } elseif (str_contains($col, '.')) {
                [$p, $c] = explode('.', $col, 2);
                $rowArr[] = (string)($rec->$p->$c ?? '');
            } else {
                $rowArr[] = (string)($rec->$col ?? '');
            }
        }
        $prev[] = $rowArr;
        $cnt++;
    }

    return [$cols, $prev, $recordTagName];
}

/**
 * Tenta di indovinare automaticamente il mapping colonna → campo standard.
 */
function autoGuessMapping(array $columns): array
{
    $rules = [
        'cf'                  => ['cf', 'codicefiscale', 'codice_fiscale', 'fiscal', 'fiscalcode', 'codfisc'],
        'numero_polizza'      => ['numero_polizza', 'numpolizza', 'num_polizza', 'numeropolizza', 'polizza', 'num', 'policy', 'policy_number', 'nrpolizza'],
        'desc_ramo'           => ['ramo', 'desc_ramo', 'tipo', 'branch', 'type', 'categoria', 'tipo_polizza'],
        'desc_prodotto'       => ['prodotto', 'desc_prodotto', 'product', 'descrizione_prodotto', 'prodotto_assicurativo'],
        'compagnia'           => ['compagnia', 'company', 'assicurazione', 'compagnia_assicurativa', 'assicuratrice'],
        'targa'               => ['targa', 'plate', 'veicolo_targa'],
        'data_effetto'        => ['decorrenza', 'data_decorrenza', 'data_effetto', 'datadecorrenza', 'effetto', 'inizio', 'data_inizio', 'datainizio'],
        'data_scadenza'       => ['scadenza', 'data_scadenza', 'datascadenza', 'expiry', 'fine', 'data_fine', 'datafine', 'scad'],
        'data_effetto_titolo' => ['effettotitolo', 'data_effetto_titolo', 'titolo', 'rinnovo', 'data_rinnovo', 'datarinnovo'],
        'stato'               => ['stato', 'status', 'state', 'attiva', 'vigente'],
        'premio'              => ['premio', 'importo', 'prezzo', 'price', 'amount', 'rata', 'premio_annuo'],
    ];

    $guesses  = [];
    $usedCols = [];

    foreach ($rules as $target => $keywords) {
        foreach ($columns as $col) {
            if (in_array($col, $usedCols, true)) continue;
            $colNorm = strtolower(preg_replace('/[^a-z0-9]/i', '', $col));
            foreach ($keywords as $kw) {
                if ($colNorm === $kw || str_contains($colNorm, $kw)) {
                    $guesses[$target] = $col;
                    $usedCols[]       = $col;
                    break 2;
                }
            }
        }
    }

    return $guesses;
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <title>Importa Polizze</title>
    <link href="res/style.css" rel="stylesheet" type="text/css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css"
          integrity="sha512-xh6O/CkQoPOWDdYTDqeRdPCVd1SpvCA9XXcUnZS2FmJNp1coAFzvtCN9BmamE+4aHK8yyUHUSCcJHgXloTyT2A=="
          crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css"
          integrity="sha384-EVSTQN3/azprG1Anm3QDgpJLIm9Nao0Yz1ztcQTwFspd3yD65VohhpuuCOmLASjC" crossorigin="anonymous">
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"
            integrity="sha384-MrcW6ZMFYlzcLA8Nl+NtUVF0sA7MsXsP1UyJoMp4YLEuNSfAP+JcXn/tWtIaxVXM" crossorigin="anonymous"></script>
    <style>
        h2 { margin-top: 40px; }
        .mapping-table th { background: #2f3947; color: #fff; }
        .mapping-table td, .mapping-table th { vertical-align: middle; padding: 8px 12px; }
        .preview-table { font-size: .82em; overflow-x: auto; }
        .preview-table th { background: #435165; color: #fff; white-space: nowrap; }
        .badge-auto { font-size: .72em; }
        #risultato { display: none; }
        .prog-bar-wrap { height: 22px; }
        .step-indicator span { display: inline-block; padding: 6px 18px; border-radius: 20px;
            font-weight: 600; margin-right: 6px; background: #dee2e6; color: #495057; }
        .step-indicator span.active { background: #2f3947; color: #fff; }
        .alert-import { font-size: .9em; }
    </style>
</head>
<body class="loggedin">

<nav class="navtop">
    <div>
        <h1>GSV - Agenzie</h1>
        <a href="home.php"><i class="fas fa-home"></i> Home</a>
        <a href="#"><?= htmlspecialchars($_SESSION['name'] ?? '') ?></a>
        <a href="logout.php"><i class="fas fa-sign-out-alt"></i>Logout</a>
    </div>
</nav>

<div class="page">
    <h1>Importa Polizze</h1>
    <p class="text-muted">Importa polizze da file CSV o XML per agenzie non connesse ad AssiEasy o Sintesi.</p>
</div>

<div class="container-age">
<div class="container pb-5">

    <!-- Step indicator -->
    <div class="step-indicator mb-4">
        <span class="<?= $step === 1 ? 'active' : '' ?>">1. Carica file</span>
        <span class="<?= $step === 2 ? 'active' : '' ?>">2. Mappa colonne</span>
        <span>3. Importa</span>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- ══════════════════════════════════════════
         STEP 1: Upload form
    ══════════════════════════════════════════ -->
    <?php if ($step === 1): ?>
    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white"><strong>Passo 1 — Carica il file</strong></div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="step" value="1">

                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Agenzia <span class="text-danger">*</span></label>
                        <select name="id_agenzia" class="form-select" required>
                            <option value="">— Seleziona agenzia —</option>
                            <?php foreach ($agenzie as $ag):
                                if ((int)$ag['id'] === 0) continue; ?>
                                <option value="<?= (int)$ag['id'] ?>"><?= htmlspecialchars($ag['nome_agenzia']) ?> (ID <?= (int)$ag['id'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">File CSV / XML <span class="text-danger">*</span></label>
                        <input type="file" name="polizze_file" class="form-control" accept=".csv,.xml" required>
                        <small class="text-muted">Anche file di grandi dimensioni. Max upload: <?= ini_get('upload_max_filesize') ?></small>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Delimitatore CSV</label>
                        <select name="delimiter" class="form-select">
                            <option value=";">Punto e virgola ( ; )</option>
                            <option value=",">Virgola ( , )</option>
                            <option value="&#9;">Tab</option>
                            <option value="|">Pipe ( | )</option>
                        </select>
                        <small class="text-muted">Ignorato per i file XML.</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Encoding file</label>
                        <select name="encoding" class="form-select">
                            <option value="UTF-8">UTF-8 (default)</option>
                            <option value="ISO-8859-1">ISO-8859-1 / Latin-1</option>
                            <option value="Windows-1252">Windows-1252</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Duplicati (stesso numero polizza)</label>
                        <select name="on_duplicate" class="form-select">
                            <option value="skip">Salta (non reimportare)</option>
                            <option value="update">Aggiorna</option>
                            <option value="always">Inserisci sempre</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-dark px-4">
                    <i class="fas fa-upload me-1"></i> Carica e analizza
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- ══════════════════════════════════════════
         STEP 2: Mapping colonne
    ══════════════════════════════════════════ -->
    <?php if ($step === 2): ?>
    <?php
        $agenziaId  = (int)$_SESSION['imp_agenzia'];
        $origName   = htmlspecialchars($_SESSION['imp_origname'] ?? '');
        $fileType   = strtoupper($_SESSION['imp_type'] ?? 'CSV');
    ?>

    <!-- Preview file -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
            <strong>File caricato: <?= $origName ?> (<?= $fileType ?>)</strong>
            <a href="importa_polizze.php" class="btn btn-sm btn-outline-light">
                <i class="fas fa-redo"></i> Ricomincia
            </a>
        </div>
        <div class="card-body p-0">
            <div class="preview-table">
                <table class="table table-bordered table-sm mb-0">
                    <thead>
                        <tr>
                            <?php foreach ($columns as $col): ?>
                                <th><?= htmlspecialchars($col) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($preview as $row): ?>
                            <tr>
                                <?php
                                // Pad row to columns count
                                $padded = array_pad($row, count($columns), '');
                                foreach ($padded as $cell): ?>
                                    <td><?= htmlspecialchars((string)$cell) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer text-muted small">
            Anteprima prime 5 righe. Colonne rilevate: <?= count($columns) ?>.
        </div>
    </div>

    <!-- Mapping form -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-dark text-white"><strong>Passo 2 — Mappa le colonne</strong></div>
        <div class="card-body">
            <p class="text-muted small">
                Per ogni campo standard del database seleziona la colonna corrispondente nel file.
                I campi non mappati vengono lasciati vuoti. Le colonne non mappate vengono salvate nel campo <code>raw_data</code>.
            </p>

            <table class="table table-bordered mapping-table">
                <thead>
                    <tr>
                        <th style="width:35%">Campo DB</th>
                        <th>Colonna nel file</th>
                        <th style="width:30%">Anteprima valore</th>
                    </tr>
                </thead>
                <tbody id="mappingRows">
                    <?php foreach ($targetFields as $fieldKey => $fieldLabel):
                        $guessed  = $autoGuess[$fieldKey] ?? '';
                        $colIndex = $guessed !== '' ? array_search($guessed, $columns) : false;
                        $previewVal = ($colIndex !== false && isset($preview[0][$colIndex]))
                                     ? $preview[0][$colIndex] : '';
                        $isDate = in_array($fieldKey, ['data_effetto', 'data_scadenza', 'data_effetto_titolo'], true);
                    ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($fieldLabel) ?></strong>
                            <code class="d-block text-muted small"><?= $fieldKey ?></code>
                        </td>
                        <td>
                            <select name="map[<?= $fieldKey ?>]" class="form-select form-select-sm col-select"
                                    data-target="<?= $fieldKey ?>">
                                <option value="">— non mappare —</option>
                                <?php foreach ($columns as $col):
                                    $sel = ($col === $guessed) ? 'selected' : ''; ?>
                                    <option value="<?= htmlspecialchars($col) ?>" <?= $sel ?>>
                                        <?= htmlspecialchars($col) ?>
                                        <?php if ($col === $guessed): ?> ✓<?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($guessed): ?>
                                <span class="badge bg-success badge-auto mt-1">auto-rilevato</span>
                            <?php endif; ?>
                            <?php if ($isDate): ?>
                                <div class="mt-1">
                                    <small class="text-muted">Formato data:</small>
                                    <select name="datefmt[<?= $fieldKey ?>]" class="form-select form-select-sm mt-1">
                                        <option value="auto">Auto-rileva</option>
                                        <option value="Y-m-d">YYYY-MM-DD</option>
                                        <option value="d/m/Y">DD/MM/YYYY</option>
                                        <option value="d-m-Y">DD-MM-YYYY</option>
                                        <option value="Ymd">YYYYMMDD</option>
                                        <option value="d/m/y">DD/MM/YY</option>
                                    </select>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="preview-cell text-muted small" id="prev_<?= $fieldKey ?>">
                            <?= htmlspecialchars($previewVal) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <hr>
            <div class="d-flex gap-3 align-items-center flex-wrap">
                <button id="btnImporta" class="btn btn-success px-4">
                    <i class="fas fa-file-import me-1"></i> Avvia Importazione
                </button>
                <a href="importa_polizze.php" class="btn btn-outline-secondary">Annulla</a>
                <span class="text-muted small">
                    Agenzia ID: <strong><?= $agenziaId ?></strong> &nbsp;|&nbsp;
                    Duplicati: <strong><?= htmlspecialchars($_SESSION['imp_ondup'] ?? 'skip') ?></strong>
                </span>
            </div>
        </div>
    </div>

    <!-- Risultato importazione -->
    <div id="risultato" class="card shadow-sm mb-5">
        <div class="card-header bg-dark text-white"><strong>Risultato Importazione</strong></div>
        <div class="card-body">
            <!-- Progress bar -->
            <div class="prog-bar-wrap mb-3" id="progressWrap">
                <div class="progress" style="height:22px">
                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                         role="progressbar" style="width:100%">Elaborazione in corso...</div>
                </div>
            </div>

            <!-- Stats -->
            <div id="statsBox" style="display:none">
                <div class="row text-center g-3 mb-3">
                    <div class="col-sm-3">
                        <div class="card border-success">
                            <div class="card-body py-2">
                                <h3 class="text-success mb-0" id="statInseriti">0</h3>
                                <small>Inseriti</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-3">
                        <div class="card border-warning">
                            <div class="card-body py-2">
                                <h3 class="text-warning mb-0" id="statAggiornati">0</h3>
                                <small>Aggiornati</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-3">
                        <div class="card border-secondary">
                            <div class="card-body py-2">
                                <h3 class="text-secondary mb-0" id="statSaltati">0</h3>
                                <small>Saltati</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-3">
                        <div class="card border-danger">
                            <div class="card-body py-2">
                                <h3 class="text-danger mb-0" id="statErrori">0</h3>
                                <small>Errori</small>
                            </div>
                        </div>
                    </div>
                </div>
                <div id="logBox" class="bg-light border rounded p-3" style="font-family:monospace;font-size:.8em;max-height:300px;overflow-y:auto"></div>
                <div class="mt-3">
                    <a href="importa_polizze.php" class="btn btn-outline-dark me-2">Nuova importazione</a>
                    <a href="home.php" class="btn btn-dark">Home</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Dati sessione passati via JS -->
    <script>
    const PREVIEW_DATA = <?= json_encode(array_slice($preview, 0, 1), JSON_UNESCAPED_UNICODE) ?>;
    const COLUMNS = <?= json_encode($columns, JSON_UNESCAPED_UNICODE) ?>;

    // Aggiorna anteprima in tempo reale quando l'utente cambia dropdown
    document.querySelectorAll('.col-select').forEach(function(sel) {
        sel.addEventListener('change', function() {
            var target   = this.dataset.target;
            var colName  = this.value;
            var colIndex = COLUMNS.indexOf(colName);
            var cell     = document.getElementById('prev_' + target);
            if (cell) {
                cell.textContent = (colIndex >= 0 && PREVIEW_DATA[0]) ? (PREVIEW_DATA[0][colIndex] || '') : '';
            }
        });
    });

    // Import via AJAX
    document.getElementById('btnImporta').addEventListener('click', function() {
        var btn = this;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Importazione in corso...';

        // Raccoglie mapping + datefmt dai select
        var mapping  = {};
        var datefmt  = {};
        document.querySelectorAll('[name^="map["]').forEach(function(s) {
            var k = s.name.match(/map\[(.+)\]/)[1];
            mapping[k] = s.value;
        });
        document.querySelectorAll('[name^="datefmt["]').forEach(function(s) {
            var k = s.name.match(/datefmt\[(.+)\]/)[1];
            datefmt[k] = s.value;
        });

        var payload = {
            mapping:  mapping,
            datefmt:  datefmt
        };

        document.getElementById('risultato').style.display = 'block';
        document.getElementById('progressWrap').style.display = 'block';
        document.getElementById('statsBox').style.display    = 'none';
        document.getElementById('risultato').scrollIntoView({behavior:'smooth'});

        fetch('res/import_process.php', {
            method:  'POST',
            headers: {'Content-Type': 'application/json'},
            body:    JSON.stringify(payload)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            document.getElementById('progressWrap').style.display = 'none';
            document.getElementById('statsBox').style.display     = 'block';

            document.getElementById('statInseriti').textContent   = data.inseriti   ?? 0;
            document.getElementById('statAggiornati').textContent = data.aggiornati  ?? 0;
            document.getElementById('statSaltati').textContent    = data.saltati     ?? 0;
            document.getElementById('statErrori').textContent     = data.errori      ?? 0;

            var log = data.log || [];
            var logBox = document.getElementById('logBox');
            logBox.innerHTML = log.map(function(l) {
                return '<div>' + l.replace(/</g, '&lt;') + '</div>';
            }).join('');
            logBox.scrollTop = logBox.scrollHeight;
        })
        .catch(function(err) {
            document.getElementById('progressWrap').style.display = 'none';
            document.getElementById('statsBox').style.display     = 'block';
            document.getElementById('logBox').innerHTML =
                '<div class="text-danger">Errore di comunicazione con il server: ' + err + '</div>';
        });
    });
    </script>
    <?php endif; ?>

</div>
</div>

</body>
</html>
