<?php

namespace App\Controllers;

class LogoutController
{
    public function cerrarSesion(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Aceptar únicamente POST
        |--------------------------------------------------------------------------
        */

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            http_response_code(405);

            exit('Método no permitido.');
        }

        /*
        |--------------------------------------------------------------------------
        | Validar CSRF
        |--------------------------------------------------------------------------
        */

        if (!\verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);

            exit(
                'La solicitud no es válida. ' .
                'Regresa al panel e intenta cerrar sesión nuevamente.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Vaciar datos de la sesión
        |--------------------------------------------------------------------------
        */

        $_SESSION = [];

        /*
        |--------------------------------------------------------------------------
        | Eliminar cookie de sesión
        |--------------------------------------------------------------------------
        */

        if (ini_get('session.use_cookies')) {
            $parametros = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $parametros['path'],
                    'domain' => $parametros['domain'],
                    'secure' => $parametros['secure'],
                    'httponly' => $parametros['httponly'],
                    'samesite' => $parametros['samesite'] ?? 'Lax'
                ]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Destruir sesión
        |--------------------------------------------------------------------------
        */

        session_destroy();

        /*
        |--------------------------------------------------------------------------
        | Redirigir al login
        |--------------------------------------------------------------------------
        */

        header('Location: /login');
        exit;
    }
}