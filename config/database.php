<?php

$host = 'cedar.cloud.layerbase.dev';
$puerto = '31081';
$usuario = 'root';
$password = 'xWQfzJ2SB1pA4lhKn4ei2GD0';
$baseDatos = 'dudamel2';

try {

    $conexion = new PDO(
        "mysql:host=$cedar.cloud.layerbase.dev;port=$31081;dbname=$dudamel2;charset=utf8mb4",
        $dudamel2,
        $xWQfzJ2SB1pA4lhKn4ei2GD0,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    error_log($e->getMessage());

    die('No se pudo establecer la conexión con la base de datos.');

}
