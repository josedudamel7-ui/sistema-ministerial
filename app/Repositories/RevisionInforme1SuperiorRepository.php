<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

/**
 * Consultas para las revisiones del Informe 1 realizadas por Regional y Nacional.
 * Reutiliza las tablas revisiones_informe y revisiones_detalle_informe_1 ya existentes.
 */
final class RevisionInforme1SuperiorRepository
{
    private const ID_TIPO_INFORME_1 = 1;

    public function __construct(private PDO $conexion)
    {
    }

    public function listarPeriodos(): array
    {
        return $this->conexion->query("
            SELECT id_periodo, mes, anio, estado_periodo
            FROM periodos_informes
            ORDER BY anio DESC, mes DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function regionActiva(int $idRegion): bool
    {
        $consulta = $this->conexion->prepare("
            SELECT 1 FROM regiones
            WHERE id_region = :id_region AND activo = 1
            LIMIT 1
        ");
        $consulta->execute(['id_region' => $idRegion]);
        return $consulta->fetchColumn() !== false;
    }

    /**
     * Lista las unidades que el nivel actual debe revisar en el período.
     * Rol revisor 3: todos los informes de coordinaciones estadales de su región.
     * Rol revisor 2: todos los informes de coordinaciones regionales activas.
     */
    public function listarFuentes(int $rolRevisor, ?int $idRegion, int $idPeriodo): array
    {
        if (!in_array($rolRevisor, [2, 3], true) || $idPeriodo < 1) {
            throw new InvalidArgumentException('El nivel de revisión o período no es válido.');
        }

        if ($rolRevisor === 3) {
            if ($idRegion === null || $idRegion < 1) {
                throw new InvalidArgumentException('La Coordinación Regional debe tener una región asignada.');
            }

            $sql = "
                SELECT
                    a.id_asignacion AS id_asignacion_origen,
                    a.id_usuario AS id_usuario_origen,
                    u.nombre AS nombre_usuario,
                    u.apellido AS apellido_usuario,
                    a.id_rol AS rol_origen,
                    e.id_estado AS id_estado_origen,
                    e.nombre AS nombre_estado,
                    r.id_region AS id_region_origen,
                    r.nombre AS nombre_region,
                    e.nombre AS unidad_geografica,
                    i.id_informe,
                    i.id_periodo,
                    i.estado_informe,
                    i.fecha_envio,
                    rv.id_revision,
                    rv.id_asignacion_revisor,
                    rv.estado_revision,
                    rv.fecha_revision,
                    (
                        SELECT COUNT(*)
                        FROM revisiones_detalle_informe_1 rd
                        WHERE rd.id_revision = rv.id_revision
                          AND (
                              rd.capellan_revisado <> rd.capellan_original
                              OR rd.voluntario_revisado <> rd.voluntario_original
                          )
                    ) AS total_modificados
                FROM asignaciones_usuarios a
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                INNER JOIN estados e ON e.id_estado = a.id_estado AND e.activo = 1
                INNER JOIN regiones r ON r.id_region = e.id_region AND r.activo = 1
                LEFT JOIN informes i
                    ON i.id_asignacion_creador = a.id_asignacion
                   AND i.id_tipo_informe = :id_tipo
                   AND i.id_periodo = :id_periodo
                LEFT JOIN revisiones_informe rv ON rv.id_informe_origen = i.id_informe
                WHERE a.id_rol = 4
                  AND a.activo = 1
                  AND e.id_region = :id_region_estado
                  AND (a.id_region IS NULL OR a.id_region = :id_region_asignacion)
                ORDER BY e.nombre ASC, u.apellido ASC, u.nombre ASC, a.id_asignacion ASC
            ";
            $consulta = $this->conexion->prepare($sql);
            $consulta->execute([
                'id_tipo' => self::ID_TIPO_INFORME_1,
                'id_periodo' => $idPeriodo,
                'id_region_estado' => $idRegion,
                'id_region_asignacion' => $idRegion,
            ]);
            return $consulta->fetchAll(PDO::FETCH_ASSOC);
        }

        $sql = "
            SELECT
                a.id_asignacion AS id_asignacion_origen,
                a.id_usuario AS id_usuario_origen,
                u.nombre AS nombre_usuario,
                u.apellido AS apellido_usuario,
                a.id_rol AS rol_origen,
                e.id_estado AS id_estado_origen,
                e.nombre AS nombre_estado,
                r.id_region AS id_region_origen,
                r.nombre AS nombre_region,
                r.nombre AS unidad_geografica,
                i.id_informe,
                i.id_periodo,
                i.estado_informe,
                i.fecha_envio,
                rv.id_revision,
                rv.id_asignacion_revisor,
                rv.estado_revision,
                rv.fecha_revision,
                (
                    SELECT COUNT(*)
                    FROM revisiones_detalle_informe_1 rd
                    WHERE rd.id_revision = rv.id_revision
                      AND (
                          rd.capellan_revisado <> rd.capellan_original
                          OR rd.voluntario_revisado <> rd.voluntario_original
                      )
                ) AS total_modificados
            FROM asignaciones_usuarios a
            INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
            LEFT JOIN estados e ON e.id_estado = a.id_estado AND e.activo = 1
            INNER JOIN regiones r
                ON r.id_region = COALESCE(a.id_region, e.id_region)
               AND r.activo = 1
            LEFT JOIN informes i
                ON i.id_asignacion_creador = a.id_asignacion
               AND i.id_tipo_informe = :id_tipo
               AND i.id_periodo = :id_periodo
            LEFT JOIN revisiones_informe rv ON rv.id_informe_origen = i.id_informe
            WHERE a.id_rol = 3
              AND a.activo = 1
            ORDER BY r.nombre ASC, u.apellido ASC, u.nombre ASC, a.id_asignacion ASC
        ";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_tipo' => self::ID_TIPO_INFORME_1,
            'id_periodo' => $idPeriodo,
        ]);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Busca un informe fuente únicamente si pertenece al ámbito del revisor. */
    public function buscarFuente(int $idInforme, int $rolRevisor, ?int $idRegion): ?array
    {
        if ($idInforme < 1 || !in_array($rolRevisor, [2, 3], true)) {
            throw new InvalidArgumentException('Los datos de búsqueda no son válidos.');
        }

        if ($rolRevisor === 3) {
            if ($idRegion === null || $idRegion < 1) {
                throw new InvalidArgumentException('La región de la asignación no es válida.');
            }
            $sql = "
                SELECT
                    i.id_informe, i.id_periodo, i.estado_informe, i.fecha_envio,
                    i.id_asignacion_creador,
                    a.id_asignacion AS id_asignacion_origen,
                    a.id_usuario AS id_usuario_origen,
                    a.id_rol AS rol_origen,
                    u.nombre AS nombre_usuario,
                    u.apellido AS apellido_usuario,
                    e.id_estado AS id_estado_origen,
                    e.nombre AS nombre_estado,
                    r.id_region AS id_region_origen,
                    r.nombre AS nombre_region,
                    e.nombre AS unidad_geografica
                FROM informes i
                INNER JOIN asignaciones_usuarios a ON a.id_asignacion = i.id_asignacion_creador
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                INNER JOIN estados e ON e.id_estado = a.id_estado AND e.activo = 1
                INNER JOIN regiones r ON r.id_region = e.id_region AND r.activo = 1
                WHERE i.id_informe = :id_informe
                  AND i.id_tipo_informe = :id_tipo
                  AND a.id_rol = 4
                  AND a.activo = 1
                  AND e.id_region = :id_region_estado
                  AND (a.id_region IS NULL OR a.id_region = :id_region_asignacion)
                LIMIT 1
            ";
            $consulta = $this->conexion->prepare($sql);
            $consulta->execute([
                'id_informe' => $idInforme,
                'id_tipo' => self::ID_TIPO_INFORME_1,
                'id_region_estado' => $idRegion,
                'id_region_asignacion' => $idRegion,
            ]);
        } else {
            $sql = "
                SELECT
                    i.id_informe, i.id_periodo, i.estado_informe, i.fecha_envio,
                    i.id_asignacion_creador,
                    a.id_asignacion AS id_asignacion_origen,
                    a.id_usuario AS id_usuario_origen,
                    a.id_rol AS rol_origen,
                    u.nombre AS nombre_usuario,
                    u.apellido AS apellido_usuario,
                    e.id_estado AS id_estado_origen,
                    e.nombre AS nombre_estado,
                    r.id_region AS id_region_origen,
                    r.nombre AS nombre_region,
                    r.nombre AS unidad_geografica
                FROM informes i
                INNER JOIN asignaciones_usuarios a ON a.id_asignacion = i.id_asignacion_creador
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                LEFT JOIN estados e ON e.id_estado = a.id_estado AND e.activo = 1
                INNER JOIN regiones r
                    ON r.id_region = COALESCE(a.id_region, e.id_region)
                   AND r.activo = 1
                WHERE i.id_informe = :id_informe
                  AND i.id_tipo_informe = :id_tipo
                  AND a.id_rol = 3
                  AND a.activo = 1
                LIMIT 1
            ";
            $consulta = $this->conexion->prepare($sql);
            $consulta->execute([
                'id_informe' => $idInforme,
                'id_tipo' => self::ID_TIPO_INFORME_1,
            ]);
        }

        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }

    /**
     * Obtiene el valor que la fuente entregó al nivel siguiente.
     * En los informes estadales se toma el valor final/calc.; en un informe
     * regional, los 19 heredados usan el final/calc. y los 3 regionales su captura propia.
     */
    public function listarValoresOrigen(int $idInforme, int $rolOrigen): array
    {
        if ($idInforme < 1 || !in_array($rolOrigen, [3, 4], true)) {
            throw new InvalidArgumentException('La fuente de revisión no es válida.');
        }

        $filtroNivel = $rolOrigen === 4
            ? "UPPER(TRIM(i.nivel_desde)) = 'SUBCOORDINADOR'"
            : "UPPER(TRIM(i.nivel_desde)) IN ('SUBCOORDINADOR', 'REGIONAL')";

        $sql = "
            SELECT
                d.id_indicador,
                i.nombre,
                i.orden,
                i.nivel_desde,
                CASE
                    WHEN UPPER(TRIM(i.nivel_desde)) = 'REGIONAL' THEN d.capellan
                    WHEN :rol_origen_capellan = 3 THEN COALESCE(d.capellan_calculado, d.capellan_final, d.capellan)
                    ELSE COALESCE(d.capellan_final, d.capellan_calculado, d.capellan)
                END AS capellan_efectivo,
                CASE
                    WHEN UPPER(TRIM(i.nivel_desde)) = 'REGIONAL' THEN d.voluntario
                    WHEN :rol_origen_voluntario = 3 THEN COALESCE(d.voluntario_calculado, d.voluntario_final, d.voluntario)
                    ELSE COALESCE(d.voluntario_final, d.voluntario_calculado, d.voluntario)
                END AS voluntario_efectivo
            FROM detalle_informe_1 d
            INNER JOIN indicadores_informe_1 i ON i.id_indicador = d.id_indicador
            WHERE d.id_informe = :id_informe
              AND i.activo = 1
              AND {$filtroNivel}
            ORDER BY i.orden ASC, i.id_indicador ASC
        ";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_informe' => $idInforme,
            'rol_origen_capellan' => $rolOrigen,
            'rol_origen_voluntario' => $rolOrigen,
        ]);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return int[] */
    public function listarIdsEsperados(int $rolOrigen): array
    {
        if (!in_array($rolOrigen, [3, 4], true)) {
            throw new InvalidArgumentException('El rol de origen no es válido.');
        }

        $filtroNivel = $rolOrigen === 4
            ? "UPPER(TRIM(nivel_desde)) = 'SUBCOORDINADOR'"
            : "UPPER(TRIM(nivel_desde)) IN ('SUBCOORDINADOR', 'REGIONAL')";

        $sql = "
            SELECT id_indicador
            FROM indicadores_informe_1
            WHERE activo = 1 AND {$filtroNivel}
            ORDER BY orden ASC, id_indicador ASC
        ";
        return array_map('intval', $this->conexion->query($sql)->fetchAll(PDO::FETCH_COLUMN));
    }

    public function insertarDetalleRevision(
        int $idRevision,
        int $idIndicador,
        string $capellan,
        string $voluntario,
        int $idUsuarioRevisor
    ): void {
        $sql = "
            INSERT INTO revisiones_detalle_informe_1 (
                id_revision, id_indicador,
                capellan_original, voluntario_original,
                capellan_revisado, voluntario_revisado,
                id_usuario_revisor
            ) VALUES (
                :id_revision, :id_indicador,
                :capellan_original, :voluntario_original,
                :capellan_revisado, :voluntario_revisado,
                :id_usuario_revisor
            )
        ";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_revision' => $idRevision,
            'id_indicador' => $idIndicador,
            'capellan_original' => $capellan,
            'voluntario_original' => $voluntario,
            'capellan_revisado' => $capellan,
            'voluntario_revisado' => $voluntario,
            'id_usuario_revisor' => $idUsuarioRevisor,
        ]);
    }

    public function buscarInformePropio(int $idPeriodo, int $idAsignacion): ?array
    {
        $consulta = $this->conexion->prepare("
            SELECT id_informe, estado_informe
            FROM informes
            WHERE id_tipo_informe = :id_tipo
              AND id_periodo = :id_periodo
              AND id_asignacion_creador = :id_asignacion
            LIMIT 1
        ");
        $consulta->execute([
            'id_tipo' => self::ID_TIPO_INFORME_1,
            'id_periodo' => $idPeriodo,
            'id_asignacion' => $idAsignacion,
        ]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }
}
