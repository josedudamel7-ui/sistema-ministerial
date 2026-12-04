<?php

namespace App\Repositories;

use App\Models\AsignacionUsuario;
use PDO;

class AsignacionUsuarioRepository
{
    private PDO $conexion;

    public function __construct(PDO $conexion)
    {
        $this->conexion = $conexion;
    }

    /**
     * Busca la asignación activa más reciente de un usuario.
     *
     * Devuelve una asignación o null si el usuario
     * no tiene ninguna asignación activa.
     */
    public function buscarActivaPorUsuario(
        int $idUsuario
    ): ?AsignacionUsuario {

        $sql = "
            SELECT
                a.id_asignacion,
                a.id_usuario,

                a.id_rol,
                r.nombre AS nombre_rol,

                COALESCE(
                    a.id_region,
                    est.id_region
                ) AS id_region,

                reg.nombre AS nombre_region,

                a.id_estado,
                est.nombre AS nombre_estado,

                a.fecha_inicio,
                a.fecha_fin,
                a.activo

            FROM asignaciones_usuarios a

            INNER JOIN roles r
                ON r.id_rol = a.id_rol

            LEFT JOIN estados est
                ON est.id_estado = a.id_estado

            LEFT JOIN regiones reg
                ON reg.id_region = COALESCE(
                    a.id_region,
                    est.id_region
                )

            WHERE a.id_usuario = :id_usuario
              AND a.activo = 1

            ORDER BY
                a.fecha_inicio DESC,
                a.id_asignacion DESC

            LIMIT 1
        ";

        $stmt = $this->conexion->prepare($sql);

        $stmt->execute([
            ':id_usuario' => $idUsuario
        ]);

        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$fila) {
            return null;
        }

        return new AsignacionUsuario(
            (int) $fila['id_asignacion'],
            (int) $fila['id_usuario'],
            (int) $fila['id_rol'],
            $fila['nombre_rol'],

            $fila['id_region'] !== null
                ? (int) $fila['id_region']
                : null,

            $fila['nombre_region'],

            $fila['id_estado'] !== null
                ? (int) $fila['id_estado']
                : null,

            $fila['nombre_estado'],

            $fila['fecha_inicio'],
            $fila['fecha_fin'],

            (bool) $fila['activo']
        );
    }
}