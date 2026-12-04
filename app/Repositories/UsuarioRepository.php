<?php

namespace App\Repositories;

use App\Models\Usuario;
use PDO;

class UsuarioRepository
{
    private PDO $conexion;

    public function __construct(PDO $conexion)
    {
        $this->conexion = $conexion;
    }

    /*
    |--------------------------------------------------------------------------
    | Buscar usuario por nombre de login
    |--------------------------------------------------------------------------
    */

    public function buscarPorLogin(string $usuarioLogin): ?Usuario
    {
        $sql = "
            SELECT
                id_usuario,
                cedula,
                nombre,
                apellido,
                correo,
                usuario_login,
                password_hash,
                estado_usuario,
                ultimo_acceso
            FROM usuarios
            WHERE usuario_login = :usuario_login
            LIMIT 1
        ";

        $stmt = $this->conexion->prepare($sql);

        $stmt->execute([
            ':usuario_login' => $usuarioLogin
        ]);

        $fila = $stmt->fetch();

        if (!$fila) {
            return null;
        }

        return new Usuario(
            (int) $fila['id_usuario'],
            $fila['cedula'],
            $fila['nombre'],
            $fila['apellido'],
            $fila['correo'],
            $fila['usuario_login'],
            $fila['password_hash'],
            $fila['estado_usuario'],
            $fila['ultimo_acceso']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar último acceso
    |--------------------------------------------------------------------------
    */

    public function actualizarUltimoAcceso(int $idUsuario): void
    {
        $sql = "
            UPDATE usuarios
            SET ultimo_acceso = NOW()
            WHERE id_usuario = :id_usuario
        ";

        $stmt = $this->conexion->prepare($sql);

        $stmt->execute([
            ':id_usuario' => $idUsuario
        ]);
    }
}