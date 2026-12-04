<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AsignacionUsuario;
use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\FlujoInformeRepository;
use DomainException;
use InvalidArgumentException;
use PDO;

final class DisponibilidadConsolidacionService
{
    private AsignacionUsuarioRepository $asignaciones;
    private FlujoInformeRepository $flujos;
    private ReglasPeriodoInformeService $reglasPeriodo;

    public function __construct(
        private PDO $conexion
    ) {
        $this->asignaciones = new AsignacionUsuarioRepository(
            $conexion
        );

        $this->flujos = new FlujoInformeRepository(
            $conexion
        );

        $this->reglasPeriodo = new ReglasPeriodoInformeService(
            $conexion
        );
    }

    /**
     * Determina si una coordinación puede crear su
     * informe consolidado para un tipo y período.
     *
     * Solo exige informes de origen correspondientes a
     * asignaciones activas dentro de unidades habilitadas.
     */
    public function evaluar(
        int $idTipoInforme,
        int $idPeriodo,
        int $idUsuario
    ): array {
        if (
            $idTipoInforme < 1
            || $idPeriodo < 1
            || $idUsuario < 1
        ) {
            throw new InvalidArgumentException(
                'Los identificadores del tipo, período o usuario no son válidos.'
            );
        }

        $asignacion = $this->asignaciones
            ->buscarActivaPorUsuario($idUsuario);

        if (
            $asignacion === null
            || !$asignacion->esActiva()
        ) {
            return $this->noDisponible(
                'No tienes una asignación activa.'
            );
        }

        if (!$this->flujos->tipoInformeActivo($idTipoInforme)) {
            return $this->noDisponible(
                'El tipo de informe no existe o está inactivo.'
            );
        }

        $paso = $this->buscarPasoDeConsolidacion(
            $idTipoInforme,
            $asignacion->idRol
        );

        if ($paso === null) {
            return $this->noDisponible(
                'Tu rol no tiene un paso de consolidación habilitado para este informe.'
            );
        }

        if (!$this->territorioDestinoHabilitado($asignacion)) {
            return $this->noDisponible(
                'La región o el estado de tu asignación no está habilitado para consolidar informes.'
            );
        }

        try {
            $this->reglasPeriodo->validarPeriodoParaInforme(
                $idPeriodo,
                $asignacion->idRol
            );
        } catch (DomainException $error) {
            return $this->noDisponible(
                $error->getMessage()
            );
        }

        $rolOrigen = (int) $paso['rol_origen'];

        $participantes = $this->obtenerParticipantesActivos(
            $rolOrigen,
            $asignacion,
            $idTipoInforme,
            $idPeriodo
        );

        if ($participantes === []) {
            return $this->noDisponible(
                'No hay unidades inferiores habilitadas con asignaciones activas para consolidar. No se puede crear un consolidado vacío.'
            );
        }

        $pendientes = [];
        $totalEnviados = 0;

        foreach ($participantes as $participante) {
            if ($participante['estado_informe'] === 'ENVIADO') {
                $totalEnviados++;
                continue;
            }

            $estado = $participante['estado_informe'];

            if ($estado === null) {
                $motivo = 'No ha creado su informe.';
            } else {
                $motivo = sprintf(
                    'Su informe todavía no ha sido enviado; estado actual: %s.',
                    $estado
                );
            }

            $pendientes[] = [
                'id_asignacion' => (int) $participante['id_asignacion'],
                'id_usuario' => (int) $participante['id_usuario'],
                'id_region' => $participante['id_region'] !== null
                    ? (int) $participante['id_region']
                    : null,
                'nombre_region' => $participante['nombre_region'],
                'id_estado' => $participante['id_estado'] !== null
                    ? (int) $participante['id_estado']
                    : null,
                'nombre_estado' => $participante['nombre_estado'],
                'id_informe' => $participante['id_informe'] !== null
                    ? (int) $participante['id_informe']
                    : null,
                'estado_informe' => $estado,
                'motivo' => $motivo,
            ];
        }

        $totalRequeridos = count($participantes);
        $disponible = $pendientes === [];

        // Informe 1 estadal (sección 21): cada informe de subcoordinador debe
        // haber sido revisado por la Coordinación Estadal antes de consolidar.
        $requiereRevision = $this->exigeRevisionPrevia(
            $idTipoInforme,
            $asignacion,
            $idPeriodo
        );
        $pendientesRevision = [];

        if ($disponible && $requiereRevision) {
            $pendientesRevision = $this->obtenerPendientesRevision(
                $participantes
            );

            if ($pendientesRevision !== []) {
                $disponible = false;
            }
        }

        if ($disponible) {
            $mensaje = $requiereRevision
                ? 'Todos los informes de las coordinaciones inferiores activas han sido enviados y revisados. Puedes crear la consolidación.'
                : 'Todos los informes de las coordinaciones inferiores activas han sido enviados. Puedes crear la consolidación.';
        } elseif ($pendientesRevision !== []) {
            $mensaje = sprintf(
                'No puedes consolidar todavía: faltan %d de %d informes por revisar. Revísalos uno por uno en «Revisar informes de subcoordinadores».',
                count($pendientesRevision),
                $totalRequeridos
            );
        } else {
            $mensaje = sprintf(
                'No puedes consolidar todavía: faltan %d de %d informes obligatorios por enviar.',
                count($pendientes),
                $totalRequeridos
            );
        }

        return [
            'disponible' => $disponible,
            'mensaje' => $mensaje,
            'id_tipo_informe' => $idTipoInforme,
            'id_periodo' => $idPeriodo,
            'rol_origen' => $rolOrigen,
            'rol_destino' => $asignacion->idRol,
            'total_requeridos' => $totalRequeridos,
            'total_enviados' => $totalEnviados,
            'total_pendientes' => count($pendientes),
            'pendientes' => $pendientes,
            'requiere_revision' => $requiereRevision,
            'pendientes_revision' => $pendientesRevision,
            'participantes' => $participantes,
        ];
    }

    /**
     * Solo el Informe 1 a nivel estadal exige revisión previa, y únicamente
     * mientras el consolidado no haya sido enviado (así los períodos ya
     * enviados siguen mostrándose como antes).
     */
    private function exigeRevisionPrevia(
        int $idTipoInforme,
        AsignacionUsuario $asignacion,
        int $idPeriodo
    ): bool {
        if ($idTipoInforme !== 1 || $asignacion->idRol !== 4) {
            return false;
        }

        $consulta = $this->conexion->prepare("
            SELECT estado_informe
            FROM informes
            WHERE id_tipo_informe = :id_tipo
              AND id_periodo = :id_periodo
              AND id_asignacion_creador = :id_asignacion
            LIMIT 1
        ");

        $consulta->execute([
            'id_tipo' => $idTipoInforme,
            'id_periodo' => $idPeriodo,
            'id_asignacion' => $asignacion->idAsignacion,
        ]);

        $estado = $consulta->fetchColumn();

        return $estado === false || $estado === 'BORRADOR';
    }

    /**
     * Subcoordinadores cuyo informe aún no fue marcado como REVISADO.
     *
     * @param list<array<string,mixed>> $participantes
     * @return list<array<string,mixed>>
     */
    private function obtenerPendientesRevision(array $participantes): array
    {
        $idsInforme = [];
        $idsAsignacion = [];

        foreach ($participantes as $participante) {
            $idInforme = (int) ($participante['id_informe'] ?? 0);

            if ($idInforme > 0) {
                $idsInforme[$idInforme] = true;
            }

            $idsAsignacion[(int) $participante['id_asignacion']] = true;
        }

        $estados = [];

        if ($idsInforme !== []) {
            $marcadores = implode(', ', array_fill(0, count($idsInforme), '?'));

            $consulta = $this->conexion->prepare("
                SELECT id_informe_origen, estado_revision
                FROM revisiones_informe
                WHERE id_informe_origen IN ({$marcadores})
            ");

            $consulta->execute(array_keys($idsInforme));

            foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                $estados[(int) $fila['id_informe_origen']] = (string) $fila['estado_revision'];
            }
        }

        $autores = [];

        if ($idsAsignacion !== []) {
            $marcadores = implode(', ', array_fill(0, count($idsAsignacion), '?'));

            $consulta = $this->conexion->prepare("
                SELECT a.id_asignacion, u.nombre, u.apellido
                FROM asignaciones_usuarios a
                INNER JOIN usuarios u
                    ON u.id_usuario = a.id_usuario
                WHERE a.id_asignacion IN ({$marcadores})
            ");

            $consulta->execute(array_keys($idsAsignacion));

            foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                $autores[(int) $fila['id_asignacion']] = trim(
                    (string) $fila['nombre'] . ' ' . (string) $fila['apellido']
                );
            }
        }

        $pendientes = [];

        foreach ($participantes as $participante) {
            $idInforme = (int) ($participante['id_informe'] ?? 0);
            $estado = $estados[$idInforme] ?? 'SIN_INICIAR';

            if ($estado === 'REVISADO') {
                continue;
            }

            $pendientes[] = [
                'id_asignacion' => (int) $participante['id_asignacion'],
                'id_usuario' => (int) $participante['id_usuario'],
                'autor' => $autores[(int) $participante['id_asignacion']] ?? '',
                'nombre_region' => $participante['nombre_region'],
                'nombre_estado' => $participante['nombre_estado'],
                'id_informe' => $idInforme > 0 ? $idInforme : null,
                'estado_informe' => $participante['estado_informe'],
                'estado_revision' => $estado,
                'motivo' => $estado === 'EN_REVISION'
                    ? 'Su revisión está en curso y todavía no fue marcada como revisada.'
                    : 'Todavía no iniciaste su revisión.',
            ];
        }

        return $pendientes;
    }

    private function buscarPasoDeConsolidacion(
        int $idTipoInforme,
        int $idRolDestino
    ): ?array {
        foreach (
            $this->flujos->obtenerPasosPorTipo($idTipoInforme)
            as $paso
        ) {
            if (
                (int) $paso['rol_destino'] === $idRolDestino
                && (int) $paso['es_consolidacion'] === 1
                && (int) $paso['permite_edicion'] === 1
            ) {
                return $paso;
            }
        }

        return null;
    }

    private function territorioDestinoHabilitado(
        AsignacionUsuario $asignacion
    ): bool {
        if ($asignacion->idRol === 2) {
            // La coordinación nacional no tiene una región
            // o estado específico asignado.
            return true;
        }

        if (
            $asignacion->idRol === 3
            && $asignacion->idRegion !== null
        ) {
            $consulta = $this->conexion->prepare("
                SELECT activo
                FROM regiones
                WHERE id_region = :id_region
                LIMIT 1
            ");

            $consulta->execute([
                'id_region' => $asignacion->idRegion,
            ]);

            return (int) $consulta->fetchColumn() === 1;
        }

        if (
            $asignacion->idRol === 4
            && $asignacion->idEstado !== null
            && $asignacion->idRegion !== null
        ) {
            $consulta = $this->conexion->prepare("
                SELECT e.activo AS estado_activo,
                       r.activo AS region_activa,
                       e.id_region
                FROM estados e
                INNER JOIN regiones r
                    ON r.id_region = e.id_region
                WHERE e.id_estado = :id_estado
                LIMIT 1
            ");

            $consulta->execute([
                'id_estado' => $asignacion->idEstado,
            ]);

            $fila = $consulta->fetch(PDO::FETCH_ASSOC);

            return $fila !== false
                && (int) $fila['estado_activo'] === 1
                && (int) $fila['region_activa'] === 1
                && (int) $fila['id_region'] === $asignacion->idRegion;
        }

        return false;
    }

    /**
     * Obtiene las asignaciones inferiores obligatorias
     * y el estado de su informe para el período solicitado.
     */
    private function obtenerParticipantesActivos(
        int $rolOrigen,
        AsignacionUsuario $destino,
        int $idTipoInforme,
        int $idPeriodo
    ): array {
        if (
            $destino->idRol === 4
            && $rolOrigen === 5
            && $destino->idEstado !== null
            && $destino->idRegion !== null
        ) {
            $sql = "
                SELECT
                    a.id_asignacion,
                    a.id_usuario,
                    e.id_region AS id_region,
                    r.nombre AS nombre_region,
                    e.id_estado AS id_estado,
                    e.nombre AS nombre_estado,
                    i.id_informe,
                    i.estado_informe
                FROM asignaciones_usuarios a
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

            $parametros = [
                'id_tipo' => $idTipoInforme,
                'id_periodo' => $idPeriodo,
                'id_estado' => $destino->idEstado,
                'id_region' => $destino->idRegion,
            ];
        } elseif (
            $destino->idRol === 3
            && $rolOrigen === 4
            && $destino->idRegion !== null
        ) {
            $sql = "
                SELECT
                    a.id_asignacion,
                    a.id_usuario,
                    e.id_region AS id_region,
                    r.nombre AS nombre_region,
                    e.id_estado AS id_estado,
                    e.nombre AS nombre_estado,
                    i.id_informe,
                    i.estado_informe
                FROM asignaciones_usuarios a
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
                WHERE a.id_rol = 4
                  AND a.activo = 1
                  AND e.id_region = :id_region
                  AND (
                      a.id_region IS NULL
                      OR a.id_region = e.id_region
                  )
                ORDER BY e.id_estado ASC, a.id_asignacion ASC
            ";

            $parametros = [
                'id_tipo' => $idTipoInforme,
                'id_periodo' => $idPeriodo,
                'id_region' => $destino->idRegion,
            ];
        } elseif (
            $destino->idRol === 2
            && $rolOrigen === 3
        ) {
            $sql = "
                SELECT
                    a.id_asignacion,
                    a.id_usuario,
                    COALESCE(
                        a.id_region,
                        e.id_region
                    ) AS id_region,
                    r.nombre AS nombre_region,
                    a.id_estado AS id_estado,
                    e.nombre AS nombre_estado,
                    i.id_informe,
                    i.estado_informe
                FROM asignaciones_usuarios a
                LEFT JOIN estados e
                    ON e.id_estado = a.id_estado
                INNER JOIN regiones r
                    ON r.id_region = COALESCE(
                        a.id_region,
                        e.id_region
                    )
                   AND r.activo = 1
                LEFT JOIN informes i
                    ON i.id_asignacion_creador = a.id_asignacion
                   AND i.id_tipo_informe = :id_tipo
                   AND i.id_periodo = :id_periodo
                WHERE a.id_rol = 3
                  AND a.activo = 1
                ORDER BY r.id_region ASC, a.id_asignacion ASC
            ";

            $parametros = [
                'id_tipo' => $idTipoInforme,
                'id_periodo' => $idPeriodo,
            ];
        } else {
            return [];
        }

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute($parametros);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    private function noDisponible(string $mensaje): array
    {
        return [
            'disponible' => false,
            'mensaje' => $mensaje,
            'total_requeridos' => 0,
            'total_enviados' => 0,
            'total_pendientes' => 0,
            'pendientes' => [],
            'participantes' => [],
        ];
    }
}