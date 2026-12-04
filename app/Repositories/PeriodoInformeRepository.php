<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\PeriodoInforme;
use PDO;

final class PeriodoInformeRepository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    public function crear(PeriodoInforme $periodo): int
    {
        $sql = "
            INSERT INTO periodos_informes (
                mes,
                anio,
                fecha_inicio,
                fecha_fin,
                fecha_limite_sub,
                fecha_limite_estadal,
                fecha_limite_regional,
                fecha_limite_nacional,
                estado_periodo
            ) VALUES (
                :mes,
                :anio,
                :fecha_inicio,
                :fecha_fin,
                :fecha_limite_sub,
                :fecha_limite_estadal,
                :fecha_limite_regional,
                :fecha_limite_nacional,
                :estado_periodo
            )
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'mes' => $periodo->mes,
            'anio' => $periodo->anio,
            'fecha_inicio' => $periodo->fechaInicio,
            'fecha_fin' => $periodo->fechaFin,
            'fecha_limite_sub' => $periodo->fechaLimiteSub,
            'fecha_limite_estadal' => $periodo->fechaLimiteEstadal,
            'fecha_limite_regional' => $periodo->fechaLimiteRegional,
            'fecha_limite_nacional' => $periodo->fechaLimiteNacional,
            'estado_periodo' => $periodo->estadoPeriodo,
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    public function buscarPorId(int $idPeriodo): ?PeriodoInforme
    {
        $sql = "
            SELECT *
            FROM periodos_informes
            WHERE id_periodo = :id_periodo
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_periodo' => $idPeriodo]);

        $datos = $consulta->fetch(PDO::FETCH_ASSOC);

        return $datos !== false
            ? PeriodoInforme::desdeArray($datos)
            : null;
    }

    public function listarTodos(): array
    {
        $sql = "
            SELECT *
            FROM periodos_informes
            ORDER BY anio DESC, mes DESC
        ";

        $consulta = $this->conexion->query($sql);
        $periodos = [];

        while ($datos = $consulta->fetch(PDO::FETCH_ASSOC)) {
            $periodos[] = PeriodoInforme::desdeArray($datos);
        }

        return $periodos;
    }

    public function existeMesYAnio(int $mes, int $anio): bool
    {
        $sql = "
            SELECT 1
            FROM periodos_informes
            WHERE mes = :mes AND anio = :anio
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'mes' => $mes,
            'anio' => $anio,
        ]);

        return $consulta->fetchColumn() !== false;
    }


    public function cambiarEstado(
        int $idPeriodo,
        string $estadoActual,
        string $estadoNuevo
    ): bool {
        $sql = "
        UPDATE periodos_informes
        SET estado_periodo = :estado_nuevo
        WHERE id_periodo = :id_periodo
          AND estado_periodo = :estado_actual
    ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_periodo' => $idPeriodo,
            'estado_actual' => $estadoActual,
            'estado_nuevo' => $estadoNuevo,
        ]);

        return $consulta->rowCount() === 1;
    }


    /**
     * Lista los períodos abiertos, del más reciente al más antiguo.
     */
    public function listarAbiertos(): array
    {
        $sql = "
        SELECT
            id_periodo,
            mes,
            anio,
            fecha_inicio,
            fecha_fin,
            fecha_limite_sub,
            fecha_limite_estadal,
            fecha_limite_regional,
            fecha_limite_nacional,
            estado_periodo
        FROM periodos_informes
        WHERE estado_periodo = 'ABIERTO'
        ORDER BY anio DESC, mes DESC
    ";

        $consulta = $this->conexion->query($sql);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

}