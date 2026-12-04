<?php

require_once __DIR__ . '/permisos.php';


/*
|--------------------------------------------------------------------------
| Verificar si el usuario puede crear un determinado tipo de informe
|--------------------------------------------------------------------------
*/

function puedeCrearInforme(int $idTipoInforme): bool
{
    requireLogin();

    $rol = usuarioActualRol();

    switch ($idTipoInforme) {

        case 1:
        case 3:
            return $rol === ROL_SUBCOORDINADOR;
        case 2:
        case 4:
            return $rol === ROL_REGIONAL;
        default:
            return false;
    }
}


/*
|--------------------------------------------------------------------------
| Exigir permiso para crear un informe
|--------------------------------------------------------------------------
*/

function requireCrearInforme(int $idTipoInforme): void
{
    requireLogin();

    if (!puedeCrearInforme($idTipoInforme)) {

        http_response_code(403);

        exit('No tiene permisos para crear este tipo de informe.');
    }
}