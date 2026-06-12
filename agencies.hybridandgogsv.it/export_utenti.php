<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['active'] != 1) {
    header("Location: login");
    exit();
}

require_once 'res/db.php';

$agenzia_id = $_SESSION['agid'];

// header di risposta
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="utenti_agenzia_' . $agenzia_id . '.csv"');

// BOM UTF-8 per Excel
echo "\xEF\xBB\xBF";

$output = fopen("php://output", "w");

// ─────────────────────────────────────────────
//  Intestazioni colonna
// ─────────────────────────────────────────────
fputcsv($output, [
    'ID', 'Username', 'Email', 'Telefono',
    'Nome', 'Cognome', 'CF', 'Data di Nascita',
    'Primo Accesso', 'Ultimo Accesso', 'Stato',
    'Liberatoria',       // privacyuno
    'Informazione',      // privacydue
    'Comun. a Terzi',    // privacytre
    'Profilazione'       // privacyquattro
], ';');

// ─────────────────────────────────────────────
//  Query utenti ( + campi privacy )
// ─────────────────────────────────────────────
$sql = "SELECT id, username, email, telefono, nome, cognome, cf,
               datadinascita, firstlogin, lastlogin, active,
               privacyuno, privacydue, privacytre, privacyquattro
        FROM clienti
        WHERE agenziaid = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$agenzia_id]);

// funzione di formattazione privacy
function formatPrivacy(?string $val): string
{
    if (!$val || strpos($val, '|') === false) {
        return '';                                  // campo vuoto
    }

    [$flag, $datetime] = explode('|', $val, 2);
    $esito = ($flag === '1') ? 'Accettato' : 'Rifiutato';

    // se c’è anche la data, la mostro
    return $datetime
        ? "$esito - $datetime"
        : $esito;
}

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

    fputcsv($output, [
        $row['id'],
        $row['username'],
        $row['email'],
        $row['telefono'],
        $row['nome'],
        $row['cognome'],
        $row['cf'],
        $row['datadinascita'],
        $row['firstlogin'],
        $row['lastlogin'],
        $row['active'] == 1 ? 'Attivo' : 'Disattivato',

        // colonne privacy formattate
        formatPrivacy($row['privacyuno']),
        formatPrivacy($row['privacydue']),
        formatPrivacy($row['privacytre']),
        formatPrivacy($row['privacyquattro']),
    ], ';');
}

fclose($output);
exit;