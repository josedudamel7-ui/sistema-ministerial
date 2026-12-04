<?php

/*
|--------------------------------------------------------------------------
| Configuración segura de sesión
|--------------------------------------------------------------------------
*/

function iniciarSesionSegura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Configuración de cookies de sesión
    |--------------------------------------------------------------------------
    */

    $esHTTPS = (
        isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $esHTTPS,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    /*
    |--------------------------------------------------------------------------
    | Iniciar sesión
    |--------------------------------------------------------------------------
    */

    session_start();
}