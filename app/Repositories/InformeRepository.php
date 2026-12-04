<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class InformeRepository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /**
     * Crea un informe nuevo en estado BORRADOR.
     *
     * La autorización y las reglas de negocio se validan
     * previamente desde el servicio correspondiente.
     */
    public function crear(
        int $idTipoInforme,
        int $idPeriodo,
        int $idAsignacionCreador,
        ?string $paisEquipo = null
    ): int {
        if (
            $idTipoInforme < 1
            || $idPeriodo < 1
            || $idAsignacionCreador < 1
        ) {
            throw new InvalidArgumentException(
                'El tipo de informe, el período y la asignación deben ser válidos.'
            );
        }

        if ($paisEquipo !== null) {
            $paisEquipo = trim($paisEquipo);

            if ($paisEquipo === '') {
                $paisEquipo = null;
            }

            if (
                $paisEquipo !== null
                && mb_strlen($paisEquipo, 'UTF-8') > 100
            ) {
                throw new InvalidArgumentException(
                    'El campo país/equipo no puede superar los 100 caracteres.'
                );
            }
        }

        $sql = "
            INSERT INTO informes (
                id_tipo_informe,
                id_periodo,
                id_asignacion_creador,
                estado_informe,
                pais_equipo
            ) VALUES (
                :id_tipo_informe,
                :id_periodo,
                :id_asignacion_creador,
                'BORRADOR',
                :pais_equipo
            )
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_tipo_informe' => $idTipoInforme,
            'id_periodo' => $idPeriodo,
            'id_asignacion_creador' => $idAsignacionCreador,
            'pais_equipo' => $paisEquipo,
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    /**
     * Busca un informe por su identificador.
     */
    public function buscarPorId(int $idInforme): ?array
    {
        if ($idInforme < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe no es válido.'
            );
        }

        $sql = "
            SELECT
                i.id_informe,
                i.id_tipo_informe,
                ti.nombre AS tipo_informe,
                ti.activo AS tipo_informe_activo,
                i.id_periodo,
                p.mes,
                p.anio,
                p.estado_periodo,
                i.id_asignacion_creador,
                a.id_usuario AS id_usuario_creador,
                a.id_rol AS rol_creador,
                a.id_estado AS estado_creador,
                COALESCE(
                    a.id_region,
                    e.id_region
                ) AS region_creador,
                i.estado_informe,
                i.fecha_creacion,
                i.fecha_envio,
                i.fecha_revision,
                i.fecha_cierre,
                i.observacion,
                i.pais_equipo
            FROM informes i
            INNER JOIN tipos_informes ti
                ON ti.id_tipo_informe = i.id_tipo_informe
            INNER JOIN periodos_informes p
                ON p.id_periodo = i.id_periodo
            INNER JOIN asignaciones_usuarios a
                ON a.id_asignacion = i.id_asignacion_creador
            LEFT JOIN estados e
                ON e.id_estado = a.id_estado
            WHERE i.id_informe = :id_informe
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_informe' => $idInforme,
        ]);

        $informe = $consulta->fetch(PDO::FETCH_ASSOC);

        return $informe !== false ? $informe : null;
    }


    /**
     * Marca un informe como enviado únicamente si sigue en BORRADOR.
     *
     * La operación condicional impide enviar nuevamente
     * un informe que ya cambió de estado.
     */
    public function marcarComoEnviado(int $idInforme): bool
    {
        if ($idInforme < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe no es válido.'
            );
        }

        $sql = "
            UPDATE informes
            SET
                estado_informe = 'ENVIADO',
                fecha_envio = CURRENT_TIMESTAMP
            WHERE id_informe = :id_informe
              AND estado_informe = 'BORRADOR'
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_informe' => $idInforme,
        ]);

        return $consulta->rowCount() === 1;
    }

    /**
     * Busca el informe correspondiente a una combinación
     * de tipo, período y asignación creadora.
     */
    public function buscarPorTipoPeriodoAsignacion(
        int $idTipoInforme,
        int $idPeriodo,
        int $idAsignacionCreador
    ): ?array {
        if (
            $idTipoInforme < 1
            || $idPeriodo < 1
            || $idAsignacionCreador < 1
        ) {
            throw new InvalidArgumentException(
                'Los identificadores proporcionados no son válidos.'
            );
        }

        $sql = "
            SELECT
                id_informe,
                id_tipo_informe,
                id_periodo,
                id_asignacion_creador,
                estado_informe,
                fecha_creacion
            FROM informes
            WHERE id_tipo_informe = :id_tipo_informe
              AND id_periodo = :id_periodo
              AND id_asignacion_creador = :id_asignacion_creador
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_tipo_informe' => $idTipoInforme,
            'id_periodo' => $idPeriodo,
            'id_asignacion_creador' => $idAsignacionCreador,
        ]);

        $informe = $consulta->fetch(PDO::FETCH_ASSOC);

        return $informe !== false ? $informe : null;
    }

    /**
     * Lista los informes creados por una asignación
     * para un período determinado.
     */
    public function listarPorAsignacionYPeriodo(
        int $idAsignacionCreador,
        int $idPeriodo
    ): array {
        if (
            $idAsignacionCreador < 1
            || $idPeriodo < 1
        ) {
            throw new InvalidArgumentException(
                'La asignación y el período deben ser válidos.'
            );
        }

        $sql = "
            SELECT
                i.id_informe,
                i.id_tipo_informe,
                ti.nombre AS tipo_informe,
                i.id_periodo,
                i.id_asignacion_creador,
                i.estado_informe,
                i.fecha_creacion,
                i.fecha_envio,
                i.fecha_revision,
                i.fecha_cierre
            FROM informes i
            INNER JOIN tipos_informes ti
                ON ti.id_tipo_informe = i.id_tipo_informe
            WHERE i.id_asignacion_creador = :id_asignacion_creador
              AND i.id_periodo = :id_periodo
            ORDER BY i.fecha_creacion DESC, i.id_informe DESC
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_asignacion_creador' => $idAsignacionCreador,
            'id_periodo' => $idPeriodo,
        ]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }
}