<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class FlujoInformeRepository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /**
     * Devuelve todos los pasos de un tipo de informe,
     * ordenados según su secuencia de trabajo.
     */
    public function obtenerPasosPorTipo(int $idTipoInforme): array
    {
        $sql = "
            SELECT
                id_flujo,
                id_tipo_informe,
                orden_paso,
                rol_origen,
                rol_destino,
                permite_edicion,
                es_consolidacion
            FROM flujo_tipos_informe
            WHERE id_tipo_informe = :id_tipo_informe
            ORDER BY orden_paso ASC
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_tipo_informe' => $idTipoInforme,
        ]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene el primer paso del flujo.
     * El rol de origen indica quién puede iniciar
     * el informe en su etapa inicial.
     */
    public function obtenerPrimerPaso(int $idTipoInforme): ?array
    {
        $sql = "
            SELECT
                id_flujo,
                id_tipo_informe,
                orden_paso,
                rol_origen,
                rol_destino,
                permite_edicion,
                es_consolidacion
            FROM flujo_tipos_informe
            WHERE id_tipo_informe = :id_tipo_informe
            ORDER BY orden_paso ASC
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_tipo_informe' => $idTipoInforme,
        ]);

        $paso = $consulta->fetch(PDO::FETCH_ASSOC);

        return $paso !== false ? $paso : null;
    }

    /**
     * Busca el paso que corresponde al rol de origen.
     */
    public function obtenerPasoPorOrigen(
        int $idTipoInforme,
        int $idRolOrigen
    ): ?array {
        $sql = "
            SELECT
                id_flujo,
                id_tipo_informe,
                orden_paso,
                rol_origen,
                rol_destino,
                permite_edicion,
                es_consolidacion
            FROM flujo_tipos_informe
            WHERE id_tipo_informe = :id_tipo_informe
              AND rol_origen = :rol_origen
            ORDER BY orden_paso ASC
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_tipo_informe' => $idTipoInforme,
            'rol_origen' => $idRolOrigen,
        ]);

        $paso = $consulta->fetch(PDO::FETCH_ASSOC);

        return $paso !== false ? $paso : null;
    }

    /**
     * Comprueba si un rol aparece como destinatario
     * de una etapa marcada como consolidación.
     */
    public function puedeConsolidar(
        int $idTipoInforme,
        int $idRolDestino
    ): bool {
        $sql = "
            SELECT 1
            FROM flujo_tipos_informe
            WHERE id_tipo_informe = :id_tipo_informe
                AND rol_destino = :rol_destino
                AND es_consolidacion = 1
                AND permite_edicion = 1
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_tipo_informe' => $idTipoInforme,
            'rol_destino' => $idRolDestino,
        ]);

        return $consulta->fetchColumn() !== false;
    }


    /**
     * Comprueba que el tipo de informe exista y esté activo.
     */
    public function tipoInformeActivo(int $idTipoInforme): bool
    {
        if ($idTipoInforme < 1) {
            return false;
        }

        $sql = "
        SELECT activo
        FROM tipos_informes
        WHERE id_tipo_informe = :id_tipo_informe
        LIMIT 1
    ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_tipo_informe' => $idTipoInforme,
        ]);

        $activo = $consulta->fetchColumn();

        return $activo !== false && (int) $activo === 1;
    }
}