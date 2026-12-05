<?php
$host = getenv('DB_HOST') ?: 'dudamel2-fair-hold.cedar.cloud.layerbase.dev';
$puerto = getenv('DB_PORT') ?: '31081';
$baseDatos = getenv('DB_DATABASE') ?: 'dudamel2';
$usuario = getenv('DB_USERNAME') ?: 'root';
$password = getenv('DB_PASSWORD') ?: 'xWQfJ2SB1pA41hKn4ei2GD0';

$dsn = "mysql:host={$host};port={$puerto};dbname={$baseDatos};charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

$sslCaConstant = defined('Pdo\Mysql::ATTR_SSL_CA')
    ? constant('Pdo\Mysql::ATTR_SSL_CA')
    : (defined('PDO::MYSQL_ATTR_SSL_CA') ? PDO::MYSQL_ATTR_SSL_CA : null);

$sslVerifyConstant = defined('Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
    ? constant('Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
    : (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT') ? PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT : null);

if ($sslCaConstant !== null && file_exists('/etc/ssl/certs/ca-certificates.crt')) {
    $options[$sslCaConstant] = '/etc/ssl/certs/ca-certificates.crt';
}
if ($sslVerifyConstant !== null) {
    $options[$sslVerifyConstant] = false;
}

try {
    $conexion = new PDO($dsn, $usuario, $password, $options);
} catch (PDOException $e) {
    error_log($e->getMessage());
    die("No se pudo establecer la conexión con la base de datos.");
}
