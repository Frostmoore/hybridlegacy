<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../conn.php';

$_env_v2   = parse_ini_file(__DIR__ . '/../../../.env');
$JWT_SECRET = $_env_v2['JWT_SECRET'] ?? 'changeme';
$JWT_EXPIRY = (int)($_env_v2['JWT_EXPIRY'] ?? 2592000);

// ─── JWT ──────────────────────────────────────────────────────────────────────

function b64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function b64url_decode(string $data): string {
    return base64_decode(strtr($data, '-_', '+/'));
}

function jwt_encode(array $payload, string $secret): string {
    $h = b64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $p = b64url_encode(json_encode($payload));
    $s = b64url_encode(hash_hmac('sha256', "$h.$p", $secret, true));
    return "$h.$p.$s";
}

function jwt_decode(string $token, string $secret): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$h, $p, $s] = $parts;
    $expected = b64url_encode(hash_hmac('sha256', "$h.$p", $secret, true));
    if (!hash_equals($expected, $s)) return null;
    $data = json_decode(b64url_decode($p), true);
    if (!is_array($data)) return null;
    if (isset($data['exp']) && $data['exp'] < time()) return null;
    return $data;
}

// ─── RESPONSE ─────────────────────────────────────────────────────────────────

function ok(mixed $data = null, int $http = 200): void {
    http_response_code($http);
    echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function err(string $message, string $code = 'ERROR', int $http = 400): void {
    http_response_code($http);
    echo json_encode(['success' => false, 'error' => $message, 'code' => $code], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ─── INPUT ────────────────────────────────────────────────────────────────────

function json_body(): array {
    static $parsed = null;
    if ($parsed === null) {
        $raw    = (string) file_get_contents('php://input');
        $decoded = json_decode($raw, true);
        $parsed  = is_array($decoded) ? $decoded : [];
    }
    return $parsed;
}

function require_method(string ...$methods): void {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', $methods, true)) {
        err('Metodo non consentito.', 'METHOD_NOT_ALLOWED', 405);
    }
}

// ─── AUTH ─────────────────────────────────────────────────────────────────────

function require_auth(): array {
    global $JWT_SECRET;
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($auth === '') {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $auth = $headers['Authorization'] ?? '';
    }
    if (str_starts_with($auth, 'Bearer ')) {
        $token  = substr($auth, 7);
        $claims = jwt_decode($token, $JWT_SECRET);
        if ($claims !== null) return $claims;
    }
    err('Token non valido o scaduto.', 'UNAUTHORIZED', 401);
}

// ─── PHPMAILER ────────────────────────────────────────────────────────────────

function require_phpmailer(): void {
    static $loaded = false;
    if ($loaded) return;
    require_once __DIR__ . '/../../PHPMailer/src/Exception.php';
    require_once __DIR__ . '/../../PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/../../PHPMailer/src/SMTP.php';
    $loaded = true;
}

function make_mailer(string $fromName = 'noreply'): \PHPMailer\PHPMailer\PHPMailer {
    global $mail_username, $mail_password;
    require_phpmailer();
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Host       = 'smtps.aruba.it';
    $mail->Port       = 587;
    $mail->SMTPAuth   = true;
    $mail->Username   = $mail_username;
    $mail->Password   = $mail_password;
    $mail->CharSet    = 'UTF-8';
    $mail->isHTML(true);
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ];
    $mail->setFrom('no-reply@seemypage.it', $fromName);
    return $mail;
}

// ─── HELPERS ──────────────────────────────────────────────────────────────────

function s(mixed $v): string {
    if ($v === null)   return '';
    if (is_bool($v))   return $v ? '1' : '0';
    return (string) $v;
}

function normalize_email(string $v): string {
    $v = trim($v);
    if ($v !== '' && str_contains($v, '|')) {
        $v = trim(explode('|', $v, 2)[0]);
    }
    return strtolower($v);
}

function add_file_to_zip(\ZipArchive $zip, ?array $file, string $entryName): void {
    if ($file && !empty($file['tmp_name']) && is_uploaded_file($file['tmp_name'])) {
        $ext = pathinfo($file['name'] ?? '', PATHINFO_EXTENSION);
        $zip->addFile($file['tmp_name'], $entryName . ($ext !== '' ? '.' . $ext : ''));
    }
}

function ensure_uploads_dir(string $subdir): string {
    $dir = __DIR__ . '/uploads/' . trim($subdir, '/') . '/';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir;
}

function zip_name(string $subdir, string $label): string {
    return ensure_uploads_dir($subdir) . date('Ymd') . '-' . $label . '-' . bin2hex(random_bytes(4)) . '.zip';
}

// get_result() non disponibile su mysqlnd assente — wrapper manuale
function stmt_fetch_assoc(\mysqli_stmt $stmt): ?array {
    $stmt->store_result();
    if ($stmt->num_rows === 0) return null;
    $meta = $stmt->result_metadata();
    $fields = [];
    $row    = [];
    while ($field = $meta->fetch_field()) {
        $fields[] = $field->name;
        $row[$field->name] = null;
    }
    $refs = [];
    foreach ($fields as $f) {
        $refs[] = &$row[$f];
    }
    call_user_func_array([$stmt, 'bind_result'], $refs);
    if (!$stmt->fetch()) return null;
    return array_map(fn($v) => $v, $row);
}

function stmt_fetch_all(\mysqli_stmt $stmt): array {
    $stmt->store_result();
    if ($stmt->num_rows === 0) return [];
    $meta = $stmt->result_metadata();
    $fields = [];
    $row    = [];
    while ($field = $meta->fetch_field()) {
        $fields[] = $field->name;
        $row[$field->name] = null;
    }
    $refs = [];
    foreach ($fields as $f) {
        $refs[] = &$row[$f];
    }
    call_user_func_array([$stmt, 'bind_result'], $refs);
    $rows = [];
    while ($stmt->fetch()) {
        $rows[] = array_map(fn($v) => $v, $row);
    }
    return $rows;
}

function next_sinistro_id(): int {
    global $con;
    $con->begin_transaction();
    $r   = $con->query("SELECT MAX(id) AS m FROM sinistri FOR UPDATE");
    $row = $r ? $r->fetch_assoc() : null;
    return ($row && $row['m'] !== null) ? (int)$row['m'] + 1 : 1;
}
