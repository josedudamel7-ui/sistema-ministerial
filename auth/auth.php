<?php

/*
|--------------------------------------------------------------------------
| Iniciar sesión
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/session.php';

iniciarSesionSegura();

/*
|--------------------------------------------------------------------------
| Verificar que el usuario esté autenticado
|--------------------------------------------------------------------------
*/

function requireLogin(): void
{
    if (!isset($_SESSION['id_usuario'])) {
        header('Location: /login');
        exit;
    }
}


/*
|--------------------------------------------------------------------------
| Obtener ID del usuario actual
|--------------------------------------------------------------------------
*/

function usuarioActualId(): ?int
{
    return isset($_SESSION['id_usuario'])
        ? (int) $_SESSION['id_usuario']
        : null;
}


/*
|--------------------------------------------------------------------------
| Obtener rol actual
|--------------------------------------------------------------------------
*/

function usuarioActualRol(): ?int
{
    return isset($_SESSION['id_rol'])
        ? (int) $_SESSION['id_rol']
        : null;
}


/*
|--------------------------------------------------------------------------
| Obtener nombre del rol actual
|--------------------------------------------------------------------------
*/

function usuarioActualNombreRol(): ?string
{
    return $_SESSION['nombre_rol'] ?? null;
}


/*
|--------------------------------------------------------------------------
| Comprobar si tiene un rol específico
|--------------------------------------------------------------------------
*/

function tieneRol(int $idRol): bool
{
    return usuarioActualRol() === $idRol;
}


/*
|--------------------------------------------------------------------------
| Comprobar si pertenece a cualquiera de los roles indicados
|--------------------------------------------------------------------------
*/

function tieneAlgunoDeEstosRoles(array $roles): bool
{
    $rolActual = usuarioActualRol();

    if ($rolActual === null) {
        return false;
    }

    return in_array($rolActual, $roles, true);
}


/*
|--------------------------------------------------------------------------
| Exigir un rol específico
|--------------------------------------------------------------------------
*/

function requireRole(int $idRol): void
{
    requireLogin();

    if (!tieneRol($idRol)) {
        http_response_code(403);

        exit('Acceso no autorizado.');
    }
}


/*
|--------------------------------------------------------------------------
| Exigir cualquiera de varios roles
|--------------------------------------------------------------------------
*/

function requireAnyRole(array $roles): void
{
    requireLogin();

    if (!tieneAlgunoDeEstosRoles($roles)) {
        http_response_code(403);

        exit('Acceso no autorizado.');
    }
}