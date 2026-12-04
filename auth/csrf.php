<?php

/*
|--------------------------------------------------------------------------
| Generar o recuperar token CSRF
|--------------------------------------------------------------------------
*/

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}


/*
|--------------------------------------------------------------------------
| Generar campo hidden para formularios
|--------------------------------------------------------------------------
*/

function csrfField(): string
{
    $token = htmlspecialchars(
        csrfToken(),
        ENT_QUOTES,
        'UTF-8'
    );

    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}


/*
|--------------------------------------------------------------------------
| Verificar token CSRF
|--------------------------------------------------------------------------
*/

function verifyCsrfToken(?string $token): bool
{
    if (
        $token === null ||
        empty($_SESSION['csrf_token'])
    ) {
        return false;
    }

    return hash_equals(
        $_SESSION['csrf_token'],
        $token
    );
}