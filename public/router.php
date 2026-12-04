<?php

$path = parse_url(
    $_SERVER['REQUEST_URI'] ?? '/',
    PHP_URL_PATH
) ?: '/';

$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

$extensionesEstaticas = [
    'css', 'js',
    'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico',
    'woff', 'woff2', 'ttf'
];

$archivo = realpath(__DIR__ . $path);
$directorioPublico = realpath(__DIR__);

if (
    $archivo !== false &&
    $directorioPublico !== false &&
    is_file($archivo) &&
    str_starts_with(
        $archivo,
        $directorioPublico . DIRECTORY_SEPARATOR
    ) &&
    in_array($extension, $extensionesEstaticas, true)
) {
    return false;
}

require __DIR__ . '/index.php';