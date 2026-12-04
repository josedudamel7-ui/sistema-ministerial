<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class IndicadorInforme1Repository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /**
     * Obtiene los indicadores activos permitidos para un rol.
     *
     * Roles:
     * 2 = Coordinación Nacional
     * 3 = Coordinación Regional
     * 4 = Coordinación Estadal
     * 5 = Subcoordinador
     *
     * Los indicadores regionales también se muestran al
     * nivel nacional, porque este no añade indicadores nuevos.
     */
    public function listarDisponiblesParaRol(int $idRol): array
    {
        $nivelAdicional = $this->obtenerNivelAdicional($idRol);

        $sql = "
            SELECT
                id_indicador,
                nombre,
                orden,
                nivel_desde,
                activo
            FROM indicadores_informe_1
            WHERE activo = 1
              AND nivel_desde IN (
                  'SUBCOORDINADOR',
                  :nivel_adicional
              )
            ORDER BY orden ASC, id_indicador ASC
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'nivel_adicional' => $nivelAdicional,
        ]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Comprueba si un indicador está activo y permitido
     * para el rol que intenta registrarlo.
     */
    public function buscarDisponibleParaRol(
        int $idIndicador,
        int $idRol
    ): ?array {
        if ($idIndicador < 1) {
            throw new InvalidArgumentException(
                'El identificador del indicador no es válido.'
            );
        }

        $nivelAdicional = $this->obtenerNivelAdicional($idRol);

        $sql = "
            SELECT
                id_indicador,
                nombre,
                orden,
                nivel_desde
            FROM indicadores_informe_1
            WHERE id_indicador = :id_indicador
              AND activo = 1
              AND nivel_desde IN (
                  'SUBCOORDINADOR',
                  :nivel_adicional
              )
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_indicador' => $idIndicador,
            'nivel_adicional' => $nivelAdicional,
        ]);

        $indicador = $consulta->fetch(PDO::FETCH_ASSOC);

        return $indicador !== false ? $indicador : null;
    }

    private function obtenerNivelAdicional(int $idRol): string
    {
        if (!in_array($idRol, [2, 3, 4, 5], true)) {
            throw new InvalidArgumentException(
                'El rol no está autorizado para trabajar con el Informe 1.'
            );
        }

        return in_array($idRol, [2, 3], true)
            ? 'REGIONAL'
            : 'SUBCOORDINADOR';
    }
}
