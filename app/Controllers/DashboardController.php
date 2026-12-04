<?php

namespace App\Controllers;

class DashboardController
{
    public function index(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Verificar autenticación
        |--------------------------------------------------------------------------
        */
        require_once __DIR__ . '/../../auth/csrf.php';
        require_once __DIR__ . '/../../auth/auth.php';

        \requireLogin();

        /*
        |--------------------------------------------------------------------------
        | Evitar que el navegador almacene la página privada
        |--------------------------------------------------------------------------
        */

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        /*
        |--------------------------------------------------------------------------
        | Preparar información para la vista
        |--------------------------------------------------------------------------
        */

        $nombreCompleto = trim(
            ($_SESSION['nombre'] ?? '') . ' ' .
            ($_SESSION['apellido'] ?? '')
        );

        $usuarioLogin = $_SESSION['usuario_login'] ?? '';

        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);

        $rol = $_SESSION['nombre_rol'] ?? 'Sin rol asignado';

        $region = $_SESSION['nombre_region'] ?? 'No asignada';

        $estado = $_SESSION['nombre_estado'] ?? 'No asignado';

        /*
        |--------------------------------------------------------------------------
        | Mostrar la vista
        |--------------------------------------------------------------------------
        */

        require __DIR__ . '/../../views/dashboard/index.php';
    }
}