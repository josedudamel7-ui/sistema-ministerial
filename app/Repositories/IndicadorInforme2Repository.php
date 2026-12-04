<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class IndicadorInforme2Repository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /** Devuelve el catálogo activo y ordenado del Informe 2. */
    public function listarActivos(): array
    {
        $sql = "
            SELECT
                id_indicador_2,
                seccion,
                nombre,
                orden,
                dimension_1,
                dimension_2,
                activo
            FROM indicadores_informe_2
            WHERE activo = 1
            ORDER BY orden ASC, id_indicador_2 ASC
        ";

        return $this->conexion->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Busca un indicador activo por su identificador. */
    public function buscarActivo(int $idIndicador): ?array
    {
        if ($idIndicador < 1) {
            throw new InvalidArgumentException(
                'El identificador del indicador del Informe 2 no es válido.'
            );
        }

        $sql = "
            SELECT
                id_indicador_2,
                seccion,
                nombre,
                orden,
                dimension_1,
                dimension_2,
                activo
            FROM indicadores_informe_2
            WHERE id_indicador_2 = :id_indicador
              AND activo = 1
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_indicador' => $idIndicador]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);

        return $fila !== false ? $fila : null;
    }
}
