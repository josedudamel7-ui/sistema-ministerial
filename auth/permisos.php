<?php

/*
|--------------------------------------------------------------------------
| Cargar autenticación y conexión a la base de datos
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';


/*
|--------------------------------------------------------------------------
| IDs de roles
|--------------------------------------------------------------------------
*/

const ROL_ADMINISTRADOR = 1;
const ROL_NACIONAL = 2;
const ROL_REGIONAL = 3;
const ROL_ESTADAL = 4;
const ROL_SUBCOORDINADOR = 5;


/*
|--------------------------------------------------------------------------
| Obtener región actual del usuario
|--------------------------------------------------------------------------
*/

function usuarioActualRegionId(): ?int
{
    return isset($_SESSION['id_region'])
        ? (int) $_SESSION['id_region']
        : null;
}


/*
|--------------------------------------------------------------------------
| Obtener estado actual del usuario
|--------------------------------------------------------------------------
*/

function usuarioActualEstadoId(): ?int
{
    return isset($_SESSION['id_estado'])
        ? (int) $_SESSION['id_estado']
        : null;
}


/*
|--------------------------------------------------------------------------
| Verificar acceso a una región
|--------------------------------------------------------------------------
*/

function puedeVerRegion(int $idRegion): bool
{
    requireLogin();

    $rol = usuarioActualRol();

    /*
    |--------------------------------------------------------------------------
    | Administrador y Nacional
    |--------------------------------------------------------------------------
    */

    if (
        $rol === ROL_ADMINISTRADOR ||
        $rol === ROL_NACIONAL
    ) {
        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Coordinador Regional
    |--------------------------------------------------------------------------
    */

    if ($rol === ROL_REGIONAL) {
        return usuarioActualRegionId() === $idRegion;
    }

    /*
    |--------------------------------------------------------------------------
    | Coordinador Estadal y Subcoordinador
    |--------------------------------------------------------------------------
    |
    | Para estos usuarios la región puede obtenerse desde el Estado
    | que tienen asignado.
    |
    */

    if (
        $rol === ROL_ESTADAL ||
        $rol === ROL_SUBCOORDINADOR
    ) {
        return usuarioActualRegionId() === $idRegion;
    }

    return false;
}


/*
|--------------------------------------------------------------------------
| Verificar acceso a un Estado
|--------------------------------------------------------------------------
*/

function puedeVerEstado(int $idEstado): bool
{
    requireLogin();

    $rol = usuarioActualRol();

    /*
    |--------------------------------------------------------------------------
    | Administrador y Nacional
    |--------------------------------------------------------------------------
    */

    if (
        $rol === ROL_ADMINISTRADOR ||
        $rol === ROL_NACIONAL
    ) {
        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Coordinador Regional
    |--------------------------------------------------------------------------
    |
    | Puede acceder a cualquier Estado que pertenezca
    | a su Región.
    |
    */

    if ($rol === ROL_REGIONAL) {
        return usuarioTieneEstadoEnSuRegion($idEstado);
    }

    /*
    |--------------------------------------------------------------------------
    | Coordinador Estadal y Subcoordinador
    |--------------------------------------------------------------------------
    |
    | Solo pueden acceder a su propio Estado.
    |
    */

    if (
        $rol === ROL_ESTADAL ||
        $rol === ROL_SUBCOORDINADOR
    ) {
        return usuarioActualEstadoId() === $idEstado;
    }

    return false;
}


/*
|--------------------------------------------------------------------------
| Verificar si un Estado pertenece a la Región del usuario
|--------------------------------------------------------------------------
*/

function usuarioTieneEstadoEnSuRegion(int $idEstado): bool
{
    global $conexion;

    $idRegion = usuarioActualRegionId();

    if ($idRegion === null) {
        return false;
    }

    $sql = "
        SELECT id_estado
        FROM estados
        WHERE id_estado = :id_estado
          AND id_region = :id_region
          AND activo = 1
        LIMIT 1
    ";

    $stmt = $conexion->prepare($sql);

    $stmt->execute([
        ':id_estado' => $idEstado,
        ':id_region' => $idRegion
    ]);

    return (bool) $stmt->fetch();
}


/*
|--------------------------------------------------------------------------
| Exigir acceso a una región
|--------------------------------------------------------------------------
*/

function requireRegionAccess(int $idRegion): void
{
    requireLogin();

    if (!puedeVerRegion($idRegion)) {
        http_response_code(403);

        exit('No tiene permisos para acceder a esta región.');
    }
}


/*
|--------------------------------------------------------------------------
| Exigir acceso a un Estado
|--------------------------------------------------------------------------
*/

function requireEstadoAccess(int $idEstado): void
{
    requireLogin();

    if (!puedeVerEstado($idEstado)) {
        http_response_code(403);

        exit('No tiene permisos para acceder a este estado.');
    }
}