<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class RelacionInformeRepository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /**
     * Obtiene los datos básicos de un informe
     * para validar una relación de consolidación.
     */

    public function buscarInforme(int $idInforme): ?array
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
                i.id_periodo,
                i.id_asignacion_creador,
                i.estado_informe,
                au.id_usuario AS id_usuario_creador,
                au.id_rol AS rol_creador,
                au.id_estado AS estado_creador,
                COALESCE(
                    au.id_region,
                    e.id_region
                ) AS region_creador
            FROM informes i
            INNER JOIN asignaciones_usuarios au
                ON au.id_asignacion = i.id_asignacion_creador
            LEFT JOIN estados e
                ON e.id_estado = au.id_estado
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
     * Comprueba si una relación ya está registrada.
     */
    public function existeRelacion(
        int $idInformeOrigen,
        int $idInformeDestino,
        string $tipoRelacion = 'CONSOLIDACION'
    ): bool {
        $this->validarDatosRelacion(
            $idInformeOrigen,
            $idInformeDestino,
            $tipoRelacion
        );

        $sql = "
            SELECT 1
            FROM relaciones_informes
            WHERE id_informe_origen = :id_origen
              AND id_informe_destino = :id_destino
              AND tipo_relacion = :tipo_relacion
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_origen' => $idInformeOrigen,
            'id_destino' => $idInformeDestino,
            'tipo_relacion' => $tipoRelacion,
        ]);

        return $consulta->fetchColumn() !== false;
    }

    /**
     * Registra una relación entre dos informes.
     *
     * Las validaciones de negocio y las autorizaciones
     * deberán realizarse antes, desde el servicio.
     */
    public function crearRelacion(
        int $idInformeOrigen,
        int $idInformeDestino,
        string $tipoRelacion = 'CONSOLIDACION'
    ): int {
        $this->validarDatosRelacion(
            $idInformeOrigen,
            $idInformeDestino,
            $tipoRelacion
        );

        if (
            $this->existeRelacion(
                $idInformeOrigen,
                $idInformeDestino,
                $tipoRelacion
            )
        ) {
            throw new InvalidArgumentException(
                'Esta relación entre informes ya está registrada.'
            );
        }

        $sql = "
            INSERT INTO relaciones_informes (
                id_informe_origen,
                id_informe_destino,
                tipo_relacion
            ) VALUES (
                :id_origen,
                :id_destino,
                :tipo_relacion
            )
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_origen' => $idInformeOrigen,
            'id_destino' => $idInformeDestino,
            'tipo_relacion' => $tipoRelacion,
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    /**
     * Lista los informes que forman parte
     * de una consolidación determinada.
     */
    public function listarOrigenesPorDestino(
        int $idInformeDestino
    ): array {
        if ($idInformeDestino < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe consolidado no es válido.'
            );
        }

        $sql = "
            SELECT
                ri.id_relacion,
                ri.id_informe_origen,
                ri.id_informe_destino,
                ri.tipo_relacion,
                ri.fecha_relacion,
                i.id_tipo_informe,
                i.id_periodo,
                i.estado_informe
            FROM relaciones_informes ri
            INNER JOIN informes i
                ON i.id_informe = ri.id_informe_origen
            WHERE ri.id_informe_destino = :id_destino
            ORDER BY ri.fecha_relacion ASC, ri.id_relacion ASC
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_destino' => $idInformeDestino,
        ]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Comprueba si el informe de origen ya fue utilizado
     * en una relación del tipo indicado, sin importar el destino.
     */
    public function existeRelacionDeOrigen(
        int $idInformeOrigen,
        string $tipoRelacion = 'CONSOLIDACION'
    ): bool {
        if ($idInformeOrigen < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe de origen no es válido.'
            );
        }

        $tipoRelacion = strtoupper(trim($tipoRelacion));

        if (
            $tipoRelacion === ''
            || mb_strlen($tipoRelacion, 'UTF-8') > 30
        ) {
            throw new InvalidArgumentException(
                'El tipo de relación no es válido.'
            );
        }

        $sql = "
            SELECT 1
            FROM relaciones_informes
            WHERE id_informe_origen = :id_origen
              AND tipo_relacion = :tipo_relacion
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_origen' => $idInformeOrigen,
            'tipo_relacion' => $tipoRelacion,
        ]);

        return $consulta->fetchColumn() !== false;
    }

    private function validarDatosRelacion(
        int $idInformeOrigen,
        int $idInformeDestino,
        string $tipoRelacion
    ): void {
        if ($idInformeOrigen < 1 || $idInformeDestino < 1) {
            throw new InvalidArgumentException(
                'Los identificadores de los informes deben ser válidos.'
            );
        }

        if ($idInformeOrigen === $idInformeDestino) {
            throw new InvalidArgumentException(
                'Un informe no puede relacionarse consigo mismo.'
            );
        }

        $tipoRelacion = trim($tipoRelacion);

        if (
            $tipoRelacion === ''
            || strlen($tipoRelacion) > 30
        ) {
            throw new InvalidArgumentException(
                'El tipo de relación no es válido.'
            );
        }
    }
}