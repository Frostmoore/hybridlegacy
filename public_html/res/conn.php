<?php
$_env_file = __DIR__ . '/../.env';
if (!file_exists($_env_file)) {
    exit('File di configurazione .env non trovato.');
}
$_env = parse_ini_file($_env_file, false, INI_SCANNER_RAW);

$DATABASE_HOST = $_env['DB_HOST'];
$DATABASE_USER = $_env['DB_USER'];
$DATABASE_PASS = $_env['DB_PASS'];
$DATABASE_NAME = $_env['DB_NAME'];

$con = mysqli_connect($DATABASE_HOST, $DATABASE_USER, $DATABASE_PASS, $DATABASE_NAME);
if (mysqli_connect_errno()) {
    exit('Failed to connect to MySQL: ' . mysqli_connect_error());
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$mail_server   = $_env['MAIL_HOST'];
$mail_username = $_env['MAIL_USER'];
$mail_password = $_env['MAIL_PASS'];
