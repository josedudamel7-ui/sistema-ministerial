<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

/**
 * Acceso a datos de la capa de revisión jerárquica del Informe 1.
 *
 * Tablas: revisiones_informe y revisiones_detalle_informe_1.
 *
 * No contiene reglas de negocio ni abre transacciones: eso lo hace
 * RevisionInforme1Service.
 *
 * Nota sobre PDO: la conexión usa ATTR_EMULATE_PREPARES = false, por lo
 * que cada marcador con nombre (:nombre) solo puede aparecer UNA vez
 * en cada consulta.
 */
final class RevisionInforme1Repository
{
    private const ID_TIPO_INFORME_1 = 1;

    public function __construct(
        private PDO $conexion
    ) {
    }

    /* ------------------------------------------------------------------
     * Períodos y territorio
     * ---------------------------------------------------------------- */

    public function listarPeriodos(): array
    {
        $sql = "
            SELECT id_periodo, mes, anio, estado_periodo
            FROM periodos_informes
            ORDER BY anio DESC, mes DESC
        ";

        return $this->conexion->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Comprueba que el estado y su región existan, sean consistentes y estén activos. */
    public function territorioHabilitado(int $idEstado, int $idRegion): bool
    {
        $sql = "
            SELECT 1
            FROM estados e
            INNER JOIN regiones r
                ON r.id_region = e.id_region
            WHERE e.id_estado = :id_estado
              AND e.id_region = :id_region
              AND e.activo = 1
              AND r.activo = 1
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_estado' => $idEstado,
            'id_region' => $idRegion,
        ]);

        return $consulta->fetchColumn() !== false;
    }

    /* ------------------------------------------------------------------
     * Informes de origen (subcoordinadores del estado)
     * ---------------------------------------------------------------- */

    /**
     * Lista a los subcoordinadores activos del estado y, si existe,
     * su informe del período con el estado de su revisión.
     *
     * Usa los mismos criterios que DisponibilidadConsolidacionService
     * para decidir quiénes son las unidades obligatorias.
     */
    public function listarFuentes(
        int $idEstado,
        int $idRegion,
        int $idPeriodo
    ): array {
        $sql = "
            SELECT
                a.id_asignacion,
                a.id_usuario,
                u.nombre AS nombre_usuario,
                u.apellido AS apellido_usuario,
                e.id_estado,
                e.nombre AS nombre_estado,
                i.id_informe,
                i.estado_informe,
                i.fecha_envio,
                rv.id_revision,
                rv.estado_revision,
                rv.fecha_revision,
                (
                    SELECT COUNT(*)
                    FROM revisiones_detalle_informe_1 d
                    WHERE d.id_revision = rv.id_revision
                      AND (
                          d.capellan_revisado <> d.capellan_original
                          OR d.voluntario_revisado <> d.voluntario_original
                      )
                ) AS total_modificados
            FROM asignaciones_usuarios a
            INNER JOIN usuarios u
                ON u.id_usuario = a.id_usuario
            INNER JOIN estados e
                ON e.id_estado = a.id_estado
               AND e.activo = 1
            INNER JOIN regiones r
                ON r.id_region = e.id_region
               AND r.activo = 1
            LEFT JOIN informes i
                ON i.id_asignacion_creador = a.id_asignacion
               AND i.id_tipo_informe = :id_tipo
               AND i.id_periodo = :id_periodo
            LEFT JOIN revisiones_informe rv
                ON rv.id_informe_origen = i.id_informe
            WHERE a.id_rol = 5
              AND a.activo = 1
              AND e.id_estado = :id_estado
              AND e.id_region = :id_region
              AND (
                  a.id_region IS NULL
                  OR a.id_region = e.id_region
              )
            ORDER BY a.id_asignacion ASC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_tipo' => self::ID_TIPO_INFORME_1,
            'id_periodo' => $idPeriodo,
            'id_estado' => $idEstado,
            'id_region' => $idRegion,
        ]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca un informe de subcoordinador SOLO si pertenece al estado y
     * a la región indicados. Devuelve null en cualquier otro caso, de
     * modo que un ID manipulado no revela si el informe existe.
     */
    public function buscarFuente(
        int $idInforme,
        int $idEstado,
        int $idRegion
    ): ?array {
        if ($idInforme < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe no es válido.'
            );
        }

        $sql = "
            SELECT
                i.id_informe,
                i.id_periodo,
                i.estado_informe,
                i.fecha_envio,
                a.id_asignacion,
                a.id_usuario,
                u.nombre AS nombre_usuario,
                u.apellido AS apellido_usuario,
                e.id_estado,
                e.nombre AS nombre_estado
            FROM informes i
            INNER JOIN asignaciones_usuarios a
                ON a.id_asignacion = i.id_asignacion_creador
            INNER JOIN usuarios u
                ON u.id_usuario = a.id_usuario
            INNER JOIN estados e
                ON e.id_estado = a.id_estado
               AND e.activo = 1
            INNER JOIN regiones r
                ON r.id_region = e.id_region
               AND r.activo = 1
            WHERE i.id_informe = :id_informe
              AND i.id_tipo_informe = :id_tipo
              AND a.id_rol = 5
              AND a.activo = 1
              AND e.id_estado = :id_estado
              AND e.id_region = :id_region
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_informe' => $idInforme,
            'id_tipo' => self::ID_TIPO_INFORME_1,
            'id_estado' => $idEstado,
            'id_region' => $idRegion,
        ]);

        $fila = $consulta->fetch(PDO::FETCH_ASSOC);

        return $fila === false ? null : $fila;
    }

    /** Valores originales enviados por el subcoordinador (indicadores 1-19). */
    public function listarOriginalesDeInforme(int $idInforme): array
    {
        $sql = "
            SELECT
                d.id_indicador,
                i.nombre,
                i.orden,
                d.capellan,
                d.voluntario
            FROM detalle_informe_1 d
            INNER JOIN indicadores_informe_1 i
                ON i.id_indicador = d.id_indicador
            WHERE d.id_informe = :id_informe
              AND i.activo = 1
              AND UPPER(TRIM(i.nivel_desde)) = 'SUBCOORDINADOR'
            ORDER BY i.orden ASC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe' => $idInforme]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return int[] */
    public function listarIdsIndicadoresSubcoordinador(): array
    {
        $sql = "
            SELECT id_indicador
            FROM indicadores_informe_1
            WHERE activo = 1
              AND UPPER(TRIM(nivel_desde)) = 'SUBCOORDINADOR'
            ORDER BY orden ASC
        ";

        $ids = $this->conexion->query($sql)->fetchAll(PDO::FETCH_COLUMN);

        return array_map('intval', $ids);
    }

    /* ------------------------------------------------------------------
     * Estado del consolidado propio y relaciones
     * ---------------------------------------------------------------- */

    /** Informe consolidado del propio estadal para el período, si ya existe. */
    public function buscarInformePropioEstadal(
        int $idPeriodo,
        int $idAsignacion
    ): ?array {
        $sql = "
            SELECT id_informe, estado_informe
            FROM informes
            WHERE id_tipo_informe = :id_tipo
              AND id_periodo = :id_periodo
              AND id_asignacion_creador = :id_asignacion
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_tipo' => self::ID_TIPO_INFORME_1,
            'id_periodo' => $idPeriodo,
            'id_asignacion' => $idAsignacion,
        ]);

        $fila = $consulta->fetch(PDO::FETCH_ASSOC);

        return $fila === false ? null : $fila;
    }

    /* ------------------------------------------------------------------
     * Revisiones
     * ---------------------------------------------------------------- */

    public function buscarRevisionPorOrigen(
        int $idInformeOrigen,
        bool $bloquear = false
    ): ?array {
        $sql = "
            SELECT
                id_revision,
                id_informe_origen,
                id_asignacion_revisor,
                estado_revision,
                fecha_creacion,
                fecha_revision
            FROM revisiones_informe
            WHERE id_informe_origen = :id_informe_origen
            LIMIT 1
        ";

        if ($bloquear) {
            $sql .= ' FOR UPDATE';
        }

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe_origen' => $idInformeOrigen]);

        $fila = $consulta->fetch(PDO::FETCH_ASSOC);

        return $fila === false ? null : $fila;
    }

    public function crearRevision(
        int $idInformeOrigen,
        int $idAsignacionRevisor
    ): int {
        $sql = "
            INSERT INTO revisiones_informe (
                id_informe_origen,
                id_asignacion_revisor,
                estado_revision
            ) VALUES (
                :id_informe_origen,
                :id_asignacion_revisor,
                'EN_REVISION'
            )
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_informe_origen' => $idInformeOrigen,
            'id_asignacion_revisor' => $idAsignacionRevisor,
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    /**
     * Crea una fila por indicador con el valor original y, como punto de
     * partida, el mismo valor como "revisado". Devuelve cuántas filas creó.
     */
    public function copiarOriginalesComoRevisados(
        int $idRevision,
        int $idInformeOrigen,
        int $idUsuario
    ): int {
        $sql = "
            INSERT INTO revisiones_detalle_informe_1 (
                id_revision,
                id_indicador,
                capellan_original,
                voluntario_original,
                capellan_revisado,
                voluntario_revisado,
                id_usuario_revisor
            )
            SELECT
                :id_revision,
                d.id_indicador,
                d.capellan,
                d.voluntario,
                d.capellan,
                d.voluntario,
                :id_usuario
            FROM detalle_informe_1 d
            INNER JOIN indicadores_informe_1 i
                ON i.id_indicador = d.id_indicador
            WHERE d.id_informe = :id_informe
              AND i.activo = 1
              AND UPPER(TRIM(i.nivel_desde)) = 'SUBCOORDINADOR'
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_revision' => $idRevision,
            'id_usuario' => $idUsuario,
            'id_informe' => $idInformeOrigen,
        ]);

        return $consulta->rowCount();
    }

    public function listarDetalles(int $idRevision): array
    {
        $sql = "
            SELECT
                r.id_revision_detalle,
                r.id_indicador,
                i.nombre,
                i.orden,
                r.capellan_original,
                r.voluntario_original,
                r.capellan_revisado,
                r.voluntario_revisado,
                r.motivo,
                r.fecha_actualizacion
            FROM revisiones_detalle_informe_1 r
            INNER JOIN indicadores_informe_1 i
                ON i.id_indicador = r.id_indicador
            WHERE r.id_revision = :id_revision
            ORDER BY i.orden ASC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_revision' => $idRevision]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    public function actualizarDetalle(
        int $idRevision,
        int $idIndicador,
        string $capellanRevisado,
        string $voluntarioRevisado,
        ?string $motivo,
        int $idUsuario
    ): void {
        $sql = "
            UPDATE revisiones_detalle_informe_1
            SET capellan_revisado = :capellan,
                voluntario_revisado = :voluntario,
                motivo = :motivo,
                id_usuario_revisor = :id_usuario
            WHERE id_revision = :id_revision
              AND id_indicador = :id_indicador
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'capellan' => $capellanRevisado,
            'voluntario' => $voluntarioRevisado,
            'motivo' => $motivo,
            'id_usuario' => $idUsuario,
            'id_revision' => $idRevision,
            'id_indicador' => $idIndicador,
        ]);
    }

    /**
     * Cambia el estado de la revisión. Solo recibe valores fijos del
     * servicio, nunca texto del usuario.
     */
    public function actualizarEstado(
        int $idRevision,
        string $estado,
        bool $registrarFecha
    ): void {
        if (!in_array($estado, ['EN_REVISION', 'REVISADO'], true)) {
            throw new InvalidArgumentException(
                'El estado de revisión no es válido.'
            );
        }

        $fecha = $registrarFecha ? 'CURRENT_TIMESTAMP' : 'NULL';

        $sql = "
            UPDATE revisiones_informe
            SET estado_revision = :estado,
                fecha_revision = {$fecha}
            WHERE id_revision = :id_revision
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'estado' => $estado,
            'id_revision' => $idRevision,
        ]);
    }

    /**
     * Estado del informe consolidado que ya incluye a este informe de origen
     * (o null si todavía no forma parte de ninguna consolidación).
     */
    public function estadoInformeDestinoConsolidacion(
        int $idInformeOrigen
    ): ?string {
        $sql = "
            SELECT d.estado_informe
            FROM relaciones_informes rel
            INNER JOIN informes d
                ON d.id_informe = rel.id_informe_destino
            WHERE rel.id_informe_origen = :id_informe_origen
              AND rel.tipo_relacion = 'CONSOLIDACION'
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe_origen' => $idInformeOrigen]);

        $estado = $consulta->fetchColumn();

        return $estado === false ? null : (string) $estado;
    }

    /** Datos mínimos de un informe, sin aplicar restricciones de territorio. */
    public function buscarInformePorId(int $idInforme): ?array
    {
        $sql = "
            SELECT
                id_informe,
                id_tipo_informe,
                id_periodo,
                id_asignacion_creador,
                estado_informe
            FROM informes
            WHERE id_informe = :id_informe
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe' => $idInforme]);

        $fila = $consulta->fetch(PDO::FETCH_ASSOC);

        return $fila === false ? null : $fila;
    }

    /**
     * Informes de subcoordinadores que ya fueron incluidos en un consolidado
     * estadal (según relaciones_informes), con el nombre de su autor.
     */
    public function listarFuentesDeConsolidado(int $idInformeDestino): array
    {
        $sql = "
            SELECT
                i.id_informe,
                i.pais_equipo,
                a.id_rol AS rol_origen,
                a.id_region AS id_region_asignacion,
                u.nombre AS nombre_usuario,
                u.apellido AS apellido_usuario,
                e.nombre AS nombre_estado,
                r.nombre AS nombre_region
            FROM relaciones_informes rel
            INNER JOIN informes i
                ON i.id_informe = rel.id_informe_origen
            INNER JOIN asignaciones_usuarios a
                ON a.id_asignacion = i.id_asignacion_creador
            INNER JOIN usuarios u
                ON u.id_usuario = a.id_usuario
            LEFT JOIN estados e
                ON e.id_estado = a.id_estado
            LEFT JOIN regiones r
                ON r.id_region = COALESCE(a.id_region, e.id_region)
            WHERE rel.id_informe_destino = :id_informe_destino
              AND rel.tipo_relacion = 'CONSOLIDACION'
            ORDER BY u.apellido ASC, u.nombre ASC, i.id_informe ASC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe_destino' => $idInformeDestino]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }
}
