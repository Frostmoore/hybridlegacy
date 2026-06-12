<?php

/**
 * export_db.php — Exporter una tantum per la migrazione a hybridandgogsv2.
 *
 * DA DEPLOYARE nella root web del server legacy (accanto a .env).
 * Produce un file NDJSON in streaming con schema e dati di tutte le tabelle,
 * da dare in pasto a `php artisan hybrid:import-legacy` sul nuovo server.
 *
 * Uso:
 *   HTTP : https://www.hybridandgogsv.it/export_db.php?pw=LA_PASSWORD
 *          → download export_hybrid_YYYYmmdd_His.ndjson
 *   HTTP : .../export_db.php?pw=LA_PASSWORD&files=1
 *          → JSON con l'elenco dei file (immagini agenzie, upload) per
 *            verificare il trasferimento via rsync/FTP
 *   CLI  : php export_db.php LA_PASSWORD [files] > export.ndjson
 *
 * La password è EXPORT_PASSWORD dal .env (fallback: IMPORT_PASSWORD).
 * ⚠️ Rimuovere il file dal server a migrazione completata.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(0);
set_time_limit(0);

// ─── AUTH ─────────────────────────────────────────────────────────────────
$_env = parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW);
if ($_env === false) {
    http_response_code(500);
    exit('Configurazione mancante.');
}
$EXPORT_PASSWORD = $_env['EXPORT_PASSWORD'] ?? $_env['IMPORT_PASSWORD'] ?? '';

$isCli = PHP_SAPI === 'cli';
$given = $isCli ? ($argv[1] ?? '') : (string)($_REQUEST['pw'] ?? '');

if ($EXPORT_PASSWORD === '' || !hash_equals($EXPORT_PASSWORD, $given)) {
    http_response_code(403);
    exit('Accesso negato.');
}

// ─── MODE: elenco file (non richiede il DB) ───────────────────────────────
$filesMode = $isCli ? (($argv[2] ?? '') === 'files') : isset($_GET['files']);

if ($filesMode) {
    if (!$isCli) {
        header('Content-Type: application/json; charset=utf-8');
    }

    $roots = [
        'res_img'          => __DIR__ . '/res',                 // res/img*/...
        'agencies_uploads' => dirname(__DIR__) . '/agencies.hybridandgogsv.it/uploads',
        'agencies_images'  => dirname(__DIR__) . '/agencies.hybridandgogsv.it/includes/images',
    ];

    $out = [];
    foreach ($roots as $label => $root) {
        $out[$label] = ['root' => $root, 'files' => [], 'total_bytes' => 0];
        if (!is_dir($root)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            /** @var SplFileInfo $f */
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
            // Per res/ interessano solo le cartelle immagini img*/
            if ($label === 'res_img' && !preg_match('#^img[^/]*/#', $rel)) {
                continue;
            }
            $out[$label]['files'][] = ['path' => $rel, 'size' => $f->getSize()];
            $out[$label]['total_bytes'] += $f->getSize();
        }
    }

    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// ─── DB (solo per il dump) ─────────────────────────────────────────────────
$con = mysqli_connect(
    $_env['DB_HOST'] ?? 'localhost',
    $_env['DB_USER'] ?? '',
    $_env['DB_PASS'] ?? '',
    $_env['DB_NAME'] ?? ''
);
if (mysqli_connect_errno()) {
    http_response_code(500);
    exit('Connessione DB fallita.');
}
$con->set_charset('utf8mb4');

// ─── MODE: dump NDJSON in streaming ────────────────────────────────────────
if (!$isCli) {
    header('Content-Type: application/x-ndjson; charset=utf-8');
    header('Content-Disposition: attachment; filename="export_hybrid_' . date('Ymd_His') . '.ndjson"');
    // Niente buffering: streaming
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
}

function emit(array $obj): void
{
    echo json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    if (PHP_SAPI !== 'cli') {
        flush();
    }
}

emit(['_meta' => [
    'exported_at' => date('Y-m-d H:i:s'),
    'db'          => $_env['DB_NAME'] ?? '',
    'generator'   => 'export_db.php v1',
]]);

$tables = [];
$res = $con->query('SHOW TABLES');
while ($row = $res->fetch_row()) {
    $tables[] = $row[0];
}
$res->free();

foreach ($tables as $table) {
    // Conteggio + DDL
    $count = 0;
    if ($r = $con->query("SELECT COUNT(*) FROM `$table`")) {
        $count = (int)$r->fetch_row()[0];
        $r->free();
    }
    $create = '';
    if ($r = $con->query("SHOW CREATE TABLE `$table`")) {
        $create = (string)($r->fetch_row()[1] ?? '');
        $r->free();
    }

    emit(['_table' => ['name' => $table, 'count' => $count, 'create' => $create]]);

    // Righe in streaming (unbuffered per non saturare la memoria)
    $rows = $con->query("SELECT * FROM `$table`", MYSQLI_USE_RESULT);
    if ($rows === false) {
        continue;
    }
    while ($row = $rows->fetch_assoc()) {
        emit(['t' => $table, 'r' => $row]);
    }
    $rows->free();
}

emit(['_end' => true]);
$con->close();
