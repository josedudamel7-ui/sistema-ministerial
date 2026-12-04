<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class TipoInformeRepository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /**
     * Lista los tipos de informes activos.
     */
    public function listarActivos(): array
    {
        $sql = "
            SELECT
                id_tipo_informe,
                nombre,
                descripcion,
                activo
            FROM tipos_informes
            WHERE activo = 1
            ORDER BY id_tipo_informe ASC
        ";

        $consulta = $this->conexion->query($sql);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca un tipo de informe únicamente si está activo.
     */
    public function buscarActivoPorId(
        int $idTipoInforme
    ): ?array {
        if ($idTipoInforme < 1) {
            throw new InvalidArgumentException(
                'El identificador del tipo de informe no es válido.'
            );
        }

        $sql = "
            SELECT
                id_tipo_informe,
                nombre,
                descripcion,
                activo
            FROM tipos_informes
            WHERE id_tipo_informe = :id_tipo_informe
              AND activo = 1
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_tipo_informe' => $idTipoInforme,
        ]);

        $tipo = $consulta->fetch(PDO::FETCH_ASSOC);

        return $tipo !== false ? $tipo : null;
    }
}