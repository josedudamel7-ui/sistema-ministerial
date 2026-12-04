<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditoriaRepository;
use App\Repositories\MovimientoInformeRepository;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/**
 * Flujo transaccional del Informe 3 (Finanzas).
 *
 * Las filas de un informe enviado nunca se editan. Cada nivel trabaja con copias
 * de aportes/gastos y la columna *_origen conserva la trazabilidad entre niveles.
 */
final class Informe3FinanzasService
{
    private const TIPO_INFORME = 3;
    private const FUENTES_ESPERADAS = [1, 2, 3, 4];
    private const NOMBRES_FUENTE = [
        1 => 'EMPRESAS',
        2 => 'IGLESIAS',
        3 => 'PERSONAS NATURALES',
        4 => 'PASTORAL EVANGÉLICA PENITENCIARIA',
    ];
    private const ZONA_HORARIA = 'America/Caracas';

    private AuditoriaRepository $auditoria;
    private MovimientoInformeRepository $movimientos;
    private ReglasPeriodoInformeService $reglasPeriodo;
    private DisponibilidadConsolidacionService $disponibilidad;

    public function __construct(private PDO $conexion)
    {
        $this->auditoria = new AuditoriaRepository($conexion);
        $this->movimientos = new MovimientoInformeRepository($conexion);
        $this->reglasPeriodo = new ReglasPeriodoInformeService($conexion);
        $this->disponibilidad = new DisponibilidadConsolidacionService($conexion);
    }

    /** Contexto de la asignación activa del usuario, con territorio y rol. */
    public function contextoUsuario(int $idUsuario): array
    {
        $sql = "
            SELECT a.id_asignacion, a.id_usuario, a.id_rol, a.id_region, a.id_estado,
                   a.fecha_inicio, a.fecha_fin, a.activo,
                   r.nombre AS nombre_rol,
                   e.nombre AS nombre_estado, e.id_region AS region_del_estado,
                   rg.nombre AS nombre_region,
                   u.nombre AS nombre_usuario, u.apellido AS apellido_usuario
            FROM asignaciones_usuarios a
            INNER JOIN roles r ON r.id_rol = a.id_rol
            INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
            LEFT JOIN estados e ON e.id_estado = a.id_estado
            LEFT JOIN regiones rg ON rg.id_region = COALESCE(a.id_region, e.id_region)
            WHERE a.id_usuario = :id_usuario
              AND a.activo = 1
              AND (a.fecha_fin IS NULL OR a.fecha_fin >= CURDATE())
              AND a.fecha_inicio <= CURDATE()
            ORDER BY a.fecha_inicio DESC, a.id_asignacion DESC
            LIMIT 1
        ";
        $q = $this->conexion->prepare($sql);
        $q->execute(['id_usuario' => $idUsuario]);
        $fila = $q->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new DomainException('Tu usuario no tiene una asignación activa para gestionar el Informe 3.');
        }
        $fila['region_efectiva'] = (int)($fila['id_region'] ?? $fila['region_del_estado'] ?? 0);
        $fila['id_asignacion'] = (int)$fila['id_asignacion'];
        $fila['id_rol'] = (int)$fila['id_rol'];
        $fila['id_usuario'] = (int)$fila['id_usuario'];
        $fila['id_estado'] = $fila['id_estado'] === null ? null : (int)$fila['id_estado'];
        return $fila;
    }

    /** Datos para la pantalla de listado. */
    public function datosListado(int $idUsuario, int $idPeriodo): array
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $periodos = $this->listarPeriodos();
        if ($idPeriodo < 1 && $periodos !== []) {
            $idPeriodo = (int)$periodos[0]['id_periodo'];
        }
        $periodoSeleccionado = null;
        foreach ($periodos as $p) {
            if ((int)$p['id_periodo'] === $idPeriodo) {
                $periodoSeleccionado = $p;
                break;
            }
        }

        $informes = [];
        if ($periodoSeleccionado !== null) {
            $q = $this->conexion->prepare("
                SELECT i.id_informe, i.id_tipo_informe, i.id_periodo, i.estado_informe,
                       i.fecha_creacion, i.fecha_envio, i.pais_equipo, i.nombre_centro,
                       p.mes, p.anio, p.estado_periodo
                FROM informes i
                INNER JOIN periodos_informes p ON p.id_periodo = i.id_periodo
                WHERE i.id_tipo_informe = 3
                  AND i.id_periodo = :id_periodo
                  AND i.id_asignacion_creador = :id_asignacion
                ORDER BY i.id_informe DESC
            ");
            $q->execute(['id_periodo' => $idPeriodo, 'id_asignacion' => $ctx['id_asignacion']]);
            $informes = $q->fetchAll(PDO::FETCH_ASSOC);
        }

        $disponibilidad = null;
        if ($periodoSeleccionado !== null && in_array($ctx['id_rol'], [2, 3, 4], true)) {
            try {
                $disponibilidad = $this->disponibilidad->evaluar(3, $idPeriodo, $idUsuario);
            } catch (Throwable $e) {
                $disponibilidad = [
                    'disponible' => false,
                    'mensaje' => 'No fue posible determinar si ya están completos los informes de origen.',
                    'total_requeridos' => 0,
                    'total_enviados' => 0,
                    'total_pendientes' => 0,
                    'pendientes' => [],
                ];
            }
        }

        // Para Coordinación Estadal, el listado también debe mostrar a cada
        // subcoordinador activo del estado, aunque todavía no haya creado su Informe 3.
        $seguimientoSubcoordinadores = [];
        $idInformeConsolidacion = 0;
        $estadoInformeConsolidacion = null;
        $mensajeSeguimientoSubcoordinadores = null;
        if ($periodoSeleccionado !== null && (int)$ctx['id_rol'] === 4) {
            if (empty($ctx['id_estado'])) {
                $mensajeSeguimientoSubcoordinadores = 'La asignación estadal no tiene un estado configurado.';
            } else {
                $qSub = $this->conexion->prepare("
                    SELECT a.id_asignacion, a.id_usuario,
                           CONCAT_WS(' ', NULLIF(TRIM(u.nombre), ''), NULLIF(TRIM(u.apellido), '')) AS nombre_subcoordinador,
                           i.id_informe, i.estado_informe, i.fecha_creacion, i.fecha_envio,
                           i.pais_equipo, i.nombre_centro
                    FROM asignaciones_usuarios a
                    INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                    LEFT JOIN informes i
                      ON i.id_asignacion_creador = a.id_asignacion
                     AND i.id_tipo_informe = 3
                     AND i.id_periodo = :id_periodo
                    WHERE a.id_rol = 5
                      AND a.id_estado = :id_estado
                      AND a.activo = 1
                      AND a.fecha_inicio <= CURDATE()
                      AND (a.fecha_fin IS NULL OR a.fecha_fin >= CURDATE())
                      AND u.estado_usuario = 'ACTIVO'
                    ORDER BY u.nombre, u.apellido, a.id_asignacion
                ");
                $qSub->execute([
                    'id_periodo' => $idPeriodo,
                    'id_estado' => (int)$ctx['id_estado'],
                ]);
                $seguimientoSubcoordinadores = $qSub->fetchAll(PDO::FETCH_ASSOC);

                // El destino es la consolidación de este coordinador estadal para el período.
                if ($informes !== []) {
                    $idInformeConsolidacion = (int)($informes[0]['id_informe'] ?? 0);
                    $estadoInformeConsolidacion = (string)($informes[0]['estado_informe'] ?? '');
                }
                if ($idInformeConsolidacion > 0) {
                    $qRevisiones = $this->conexion->prepare("
                        SELECT r.id_informe_origen,
                               r.estado_revision,
                               COUNT(rd.id_revision_detalle_3) AS total_modificados
                        FROM revisiones_informe_3 r
                        LEFT JOIN revisiones_detalle_informe_3 rd
                          ON rd.id_revision_3 = r.id_revision_3
                        WHERE r.id_informe_destino = :id_destino
                          AND r.id_asignacion_revisor = :id_asignacion
                        GROUP BY r.id_revision_3, r.id_informe_origen, r.estado_revision
                    ");
                    $qRevisiones->execute([
                        'id_destino' => $idInformeConsolidacion,
                        'id_asignacion' => (int)$ctx['id_asignacion'],
                    ]);
                    $estadosRevision = [];
                    foreach ($qRevisiones->fetchAll(PDO::FETCH_ASSOC) as $revision) {
                        $estadosRevision[(int)$revision['id_informe_origen']] = [
                            'estado_revision' => (string)$revision['estado_revision'],
                            'total_modificados' => (int)($revision['total_modificados'] ?? 0),
                        ];
                    }
                    foreach ($seguimientoSubcoordinadores as &$subcoordinador) {
                        $idOrigen = (int)($subcoordinador['id_informe'] ?? 0);
                        $revisionOrigen = $idOrigen > 0 ? ($estadosRevision[$idOrigen] ?? null) : null;
                        $subcoordinador['estado_revision'] = $revisionOrigen['estado_revision'] ?? null;
                        $subcoordinador['total_modificados'] = $revisionOrigen['total_modificados'] ?? null;
                    }
                    unset($subcoordinador);
                } else {
                    foreach ($seguimientoSubcoordinadores as &$subcoordinador) {
                        $subcoordinador['estado_revision'] = null;
                        $subcoordinador['total_modificados'] = null;
                    }
                    unset($subcoordinador);
                }
            }
        }

        $existente = $informes[0] ?? null;
        $puedeCrearInicial = $ctx['id_rol'] === 5
            && $periodoSeleccionado !== null
            && $existente === null
            && ($periodoSeleccionado['estado_periodo'] ?? '') === 'ABIERTO';
        $puedeCrearConsolidacion = in_array($ctx['id_rol'], [2, 3, 4], true)
            && $periodoSeleccionado !== null
            && ($periodoSeleccionado['estado_periodo'] ?? '') === 'ABIERTO'
            && $existente === null
            && (bool)($disponibilidad['disponible'] ?? false);

        return [
            'contexto' => $ctx,
            'periodos' => $periodos,
            'id_periodo_seleccionado' => $idPeriodo,
            'periodo_seleccionado' => $periodoSeleccionado,
            'informes' => $informes,
            'disponibilidad' => $disponibilidad,
            'seguimiento_subcoordinadores' => $seguimientoSubcoordinadores,
            'id_informe_consolidacion' => $idInformeConsolidacion,
            'estado_informe_consolidacion' => $estadoInformeConsolidacion,
            'mensaje_seguimiento_subcoordinadores' => $mensajeSeguimientoSubcoordinadores,
            'puede_crear_inicial' => $puedeCrearInicial,
            'puede_crear_consolidacion' => $puedeCrearConsolidacion,
        ];
    }

    public function listarPeriodos(): array
    {
        $q = $this->conexion->query("
            SELECT id_periodo, mes, anio, fecha_inicio, fecha_fin,
                   fecha_limite_sub, fecha_limite_estadal, fecha_limite_regional,
                   fecha_limite_nacional, estado_periodo
            FROM periodos_informes
            ORDER BY anio DESC, mes DESC
        ");
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Crear el informe inicial de Subcoordinación. */
    public function crearInicial(int $idUsuario, int $idPeriodo, string $nombreCentro, ?string $paisEquipo): int
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 5) {
            throw new DomainException('Solo la Subcoordinación puede crear el Informe 3 inicial.');
        }
        $nombreCentro = trim($nombreCentro);
        if ($nombreCentro === '' || $this->longitud($nombreCentro) > 150) {
            throw new InvalidArgumentException('Escribe el nombre del centro (máximo 150 caracteres).');
        }
        $paisEquipo = $this->normalizarPaisEquipo($paisEquipo);
        $this->reglasPeriodo->validarPeriodoParaInforme($idPeriodo, 5);
        $this->validarConfiguracionFlujo(5, false);
        $this->validarFuentesCatalogo();

        try {
            $this->conexion->beginTransaction();
            $this->bloquearAsignacion((int)$ctx['id_asignacion']);
            $existente = $this->buscarInformePorAsignacion($idPeriodo, $ctx['id_asignacion']);
            if ($existente !== null) {
                throw new DomainException('Ya existe un Informe 3 para tu asignación y ese período. Abre el borrador existente en lugar de crear otro.');
            }

            $idInforme = $this->insertarCabecera($idPeriodo, $ctx['id_asignacion'], $nombreCentro, $paisEquipo);
            $this->crearDetallesFuentes($idInforme);
            $this->registrarMovimiento($idInforme, $idUsuario, 'CREAR_I3_INICIAL', null, 'BORRADOR', 'Creación del Informe 3 inicial.');
            $this->auditoria->registrar(
                $idUsuario, 'CREAR_INFORME_3', 'informes', $idInforme, null,
                ['id_tipo_informe' => 3, 'id_periodo' => $idPeriodo, 'nombre_centro' => $nombreCentro, 'pais_equipo' => $paisEquipo],
                'La Subcoordinación creó un borrador del Informe mensual de finanzas.'
            );
            $this->conexion->commit();
            return $idInforme;
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Ya existe un Informe 3 para tu asignación y ese período.', 0, $e);
            }
            throw $e;
        }
    }

    /** Crea el borrador de consolidación, importa filas con procedencia y abre sus revisiones. */
    public function crearConsolidacion(int $idUsuario, int $idPeriodo, ?string $paisEquipo): int
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $rol = (int)$ctx['id_rol'];
        if (!in_array($rol, [2, 3, 4], true)) {
            throw new DomainException('Tu nivel de coordinación no puede crear una consolidación del Informe 3.');
        }
        $this->reglasPeriodo->validarPeriodoParaInforme($idPeriodo, $rol);
        $this->validarConfiguracionFlujo($rol, true);
        $paisEquipo = $this->normalizarPaisEquipo($paisEquipo);
        $disponibilidad = $this->disponibilidad->evaluar(3, $idPeriodo, $idUsuario);
        if (!(bool)($disponibilidad['disponible'] ?? false)) {
            throw new DomainException((string)($disponibilidad['mensaje'] ?? 'Aún no están disponibles todos los informes requeridos para consolidar.'));
        }
        $origenes = $this->obtenerInformesOrigenEsperados($idPeriodo, $ctx);
        if ($origenes === []) {
            throw new DomainException('No se encontraron informes enviados del nivel inferior para este período y territorio.');
        }
        foreach ($origenes as $o) {
            if (empty($o['id_informe'])) {
                throw new DomainException('Falta al menos un informe del nivel inferior. No se creó la consolidación.');
            }
        }
        $this->validarFuentesCatalogo();

        try {
            $this->conexion->beginTransaction();
            $this->bloquearAsignacion((int)$ctx['id_asignacion']);
            if ($this->buscarInformePorAsignacion($idPeriodo, $ctx['id_asignacion']) !== null) {
                throw new DomainException('Ya existe un Informe 3 para tu asignación y ese período. Abre el borrador existente.');
            }

            $nombreCentro = $this->nombreConsolidado($ctx);
            if ($this->longitud($nombreCentro) > 150) $nombreCentro = 'CONSOLIDADO ' . $ctx['nombre_rol'];
            $idDestino = $this->insertarCabecera($idPeriodo, $ctx['id_asignacion'], $nombreCentro, $paisEquipo);
            $detallesDestino = $this->crearDetallesFuentes($idDestino);
            $importados = 0;

            foreach ($origenes as $origen) {
                $idOrigen = (int)$origen['id_informe'];
                $this->validarInformeOrigenCompleto($idOrigen);
                $this->crearRelacionSiNoExiste($idOrigen, $idDestino);
                $qRev = $this->conexion->prepare("
                    INSERT INTO revisiones_informe_3
                        (id_informe_origen, id_informe_destino, id_asignacion_revisor, estado_revision)
                    VALUES (:origen, :destino, :asignacion, 'PENDIENTE')
                ");
                $qRev->execute([
                    'origen' => $idOrigen,
                    'destino' => $idDestino,
                    'asignacion' => $ctx['id_asignacion'],
                ]);

                $qDetalles = $this->conexion->prepare("
                    SELECT id_detalle, id_fuente_3
                    FROM detalle_informe_3 WHERE id_informe = :id_informe
                    ORDER BY id_fuente_3
                ");
                $qDetalles->execute(['id_informe' => $idOrigen]);
                foreach ($qDetalles->fetchAll(PDO::FETCH_ASSOC) as $detalleOrigen) {
                    $idDetalleOrigen = (int)$detalleOrigen['id_detalle'];
                    $idFuente = (int)$detalleOrigen['id_fuente_3'];
                    $idDetalleDestino = $detallesDestino[$idFuente];
                    $qAportes = $this->conexion->prepare("
                        SELECT id_aporte, fecha_recepcion, nombre_aportante, monto
                        FROM aportes_informe_3 WHERE id_detalle = :id_detalle
                        ORDER BY fecha_recepcion, id_aporte
                    ");
                    $qAportes->execute(['id_detalle' => $idDetalleOrigen]);
                    $insAporte = $this->conexion->prepare("
                        INSERT INTO aportes_informe_3
                            (id_detalle, id_aporte_origen, fecha_recepcion, nombre_aportante, monto)
                        VALUES (:id_detalle, :id_origen, :fecha, :nombre, :monto)
                    ");
                    foreach ($qAportes->fetchAll(PDO::FETCH_ASSOC) as $a) {
                        $insAporte->execute([
                            'id_detalle' => $idDetalleDestino,
                            'id_origen' => (int)$a['id_aporte'],
                            'fecha' => $a['fecha_recepcion'],
                            'nombre' => $a['nombre_aportante'],
                            'monto' => $a['monto'],
                        ]);
                        $importados++;
                    }

                    $qGastos = $this->conexion->prepare("
                        SELECT id_gasto, descripcion, monto
                        FROM gastos_informe_3 WHERE id_detalle = :id_detalle
                        ORDER BY id_gasto
                    ");
                    $qGastos->execute(['id_detalle' => $idDetalleOrigen]);
                    $insGasto = $this->conexion->prepare("
                        INSERT INTO gastos_informe_3
                            (id_detalle, id_gasto_origen, descripcion, monto)
                        VALUES (:id_detalle, :id_origen, :descripcion, :monto)
                    ");
                    foreach ($qGastos->fetchAll(PDO::FETCH_ASSOC) as $g) {
                        // SIN FONDOS es un marcador del informe de origen, no un gasto.
                        // No se copia al consolidado, incluso cuando el informe de origen
                        // es una consolidación antigua que contiene el marcador junto a
                        // aportes reales de otros centros.
                        if ($this->esDescripcionSinFondos((string)$g['descripcion'])) {
                            if ($this->aCentavos((string)$g['monto']) !== 0) {
                                throw new DomainException('El marcador SIN FONDOS debe tener monto 0,00 en el informe de origen #' . $idOrigen . '.');
                            }
                            continue;
                        }
                        $insGasto->execute([
                            'id_detalle' => $idDetalleDestino,
                            'id_origen' => (int)$g['id_gasto'],
                            'descripcion' => $g['descripcion'],
                            'monto' => $g['monto'],
                        ]);
                    }
                }
            }

            $this->actualizarResumenInforme($idDestino);
            $this->registrarMovimiento($idDestino, $idUsuario, 'IMPORTAR_ORIGENES_I3', 'BORRADOR', 'BORRADOR',
                sprintf('Se importaron %d informe(s) inferior(es) y %d aporte(s), con trazabilidad de origen.', count($origenes), $importados));
            $this->auditoria->registrar(
                $idUsuario, 'CREAR_CONSOLIDADO_I3', 'informes', $idDestino, null,
                ['id_periodo' => $idPeriodo, 'rol' => $rol, 'origenes' => array_map(static fn(array $x): int => (int)$x['id_informe'], $origenes)],
                'Se creó el borrador de consolidación del Informe 3 y se copiaron los detalles para revisión individual.'
            );
            $this->conexion->commit();
            return $idDestino;
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Ya existe una consolidación de Informe 3 para tu asignación y ese período. Abre el borrador existente.', 0, $e);
            }
            throw $e;
        }
    }

    /** Informe y sus datos únicamente si pertenecen a la asignación activa del usuario. */
    public function detalleAutorizado(int $idInforme, int $idUsuario): array
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $informe = $this->buscarInforme($idInforme);
        if (!$informe || (int)$informe['id_tipo_informe'] !== self::TIPO_INFORME) {
            throw new DomainException('El Informe 3 solicitado no existe.');
        }
        if ((int)$informe['id_asignacion_creador'] !== (int)$ctx['id_asignacion']) {
            throw new DomainException('No tienes autorización para consultar este informe.');
        }

        $q = $this->conexion->prepare("
            SELECT d.id_detalle, d.id_fuente_3, f.nombre AS nombre_fuente,
                   d.monto_recibido, d.monto_calculado, d.monto_final, d.uso_fondos
            FROM detalle_informe_3 d
            INNER JOIN fuentes_informe_3 f ON f.id_fuente_3 = d.id_fuente_3
            WHERE d.id_informe = :id_informe
            ORDER BY d.id_fuente_3
        ");
        $q->execute(['id_informe' => $idInforme]);
        $detalles = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($detalles) !== 4) {
            throw new DomainException('El Informe 3 no contiene las cuatro secciones de finanzas. Verifica la migración de la base de datos.');
        }

        $secciones = [];
        $todosAportes = [];
        $todosGastos = [];
        foreach ($detalles as $d) {
            $idDetalle = (int)$d['id_detalle'];
            $qa = $this->conexion->prepare("SELECT id_aporte, id_aporte_origen, fecha_recepcion, nombre_aportante, monto FROM aportes_informe_3 WHERE id_detalle = :id ORDER BY fecha_recepcion, id_aporte");
            $qa->execute(['id' => $idDetalle]);
            $aportes = $qa->fetchAll(PDO::FETCH_ASSOC);
            foreach ($aportes as &$a) {
                $a['id_aporte'] = (int)$a['id_aporte'];
                $a['id_aporte_origen'] = $a['id_aporte_origen'] === null ? null : (int)$a['id_aporte_origen'];
                $a['source_report_id'] = null;
                $a['origen_label'] = self::NOMBRES_FUENTE[(int)$d['id_fuente_3']];
                $a['ruta_origen'] = '';
                $todosAportes[] = $a;
            }
            unset($a);

            $qg = $this->conexion->prepare("SELECT id_gasto, id_gasto_origen, descripcion, monto FROM gastos_informe_3 WHERE id_detalle = :id ORDER BY id_gasto");
            $qg->execute(['id' => $idDetalle]);
            $gastos = $qg->fetchAll(PDO::FETCH_ASSOC);
            // Compatibilidad con consolidados ya creados antes de esta corrección:
            // no mostrar filas SIN FONDOS en el formulario ni en el PDF del consolidado.
            if ((int)($informe['rol_creador'] ?? 0) !== 5) {
                $gastos = array_values(array_filter($gastos, fn(array $g): bool => !$this->esDescripcionSinFondos((string)$g['descripcion'])));
            }
            foreach ($gastos as &$g) {
                $g['id_gasto'] = (int)$g['id_gasto'];
                $g['id_gasto_origen'] = $g['id_gasto_origen'] === null ? null : (int)$g['id_gasto_origen'];
                $g['source_report_id'] = null;
                $g['origen_label'] = self::NOMBRES_FUENTE[(int)$d['id_fuente_3']];
                $g['ruta_origen'] = '';
                $todosGastos[] = $g;
            }
            unset($g);

            $secciones[(int)$d['id_fuente_3']] = [
                'id_fuente_3' => (int)$d['id_fuente_3'],
                'id_detalle' => $idDetalle,
                'nombre' => (string)$d['nombre_fuente'],
                'monto_recibido' => (string)$d['monto_recibido'],
                'monto_calculado' => (string)($d['monto_calculado'] ?? '0.00'),
                'monto_final' => (string)($d['monto_final'] ?? '0.00'),
                'uso_fondos' => (string)($d['uso_fondos'] ?? ''),
                'aportes' => $aportes,
                'gastos' => $gastos,
            ];
        }

        $mapaAportes = $this->cargarTrazabilidad('aporte', $todosAportes);
        $mapaGastos = $this->cargarTrazabilidad('gasto', $todosGastos);
        foreach ($secciones as &$sec) {
            foreach ($sec['aportes'] as &$a) {
                $meta = $mapaAportes[$a['id_aporte']] ?? [];
                $a['source_report_id'] = $meta['source_report_id'] ?? null;
                $a['origen_label'] = $meta['origen_label'] ?? 'Registro propio';
                $a['ruta_origen'] = $meta['ruta_origen'] ?? '';
            }
            unset($a);
            foreach ($sec['gastos'] as &$g) {
                $meta = $mapaGastos[$g['id_gasto']] ?? [];
                $g['source_report_id'] = $meta['source_report_id'] ?? null;
                $g['origen_label'] = $meta['origen_label'] ?? 'Registro propio';
                $g['ruta_origen'] = $meta['ruta_origen'] ?? '';
            }
            unset($g);
            $sec['total_aportes_centavos'] = $this->sumarMontos($sec['aportes']);
            $sec['total_gastos_centavos'] = $this->sumarMontos($sec['gastos']);
            $sec['total_aportes'] = $this->desdeCentavos($sec['total_aportes_centavos']);
            $sec['total_gastos'] = $this->desdeCentavos($sec['total_gastos_centavos']);
            $sec['diferencia'] = $this->desdeCentavos($sec['total_aportes_centavos'] - $sec['total_gastos_centavos']);
        }
        unset($sec);

        $qRev = $this->conexion->prepare("
            SELECT r.id_revision_3, r.id_informe_origen, r.id_informe_destino,
                   r.id_asignacion_revisor, r.estado_revision, r.fecha_creacion, r.fecha_revision,
                   o.nombre_centro AS centro_origen, o.pais_equipo AS pais_equipo_origen,
                   a.id_rol AS rol_origen, a.id_estado AS estado_origen, e.nombre AS nombre_estado_origen,
                   COALESCE(a.id_region, e.id_region) AS region_origen, rg.nombre AS nombre_region_origen,
                   CONCAT(u.nombre, ' ', u.apellido) AS nombre_usuario_origen
            FROM revisiones_informe_3 r
            INNER JOIN informes o ON o.id_informe = r.id_informe_origen
            INNER JOIN asignaciones_usuarios a ON a.id_asignacion = o.id_asignacion_creador
            INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
            LEFT JOIN estados e ON e.id_estado = a.id_estado
            LEFT JOIN regiones rg ON rg.id_region = COALESCE(a.id_region, e.id_region)
            WHERE r.id_informe_destino = :id_destino
              AND r.id_asignacion_revisor = :id_asignacion
            ORDER BY r.id_informe_origen
        ");
        $qRev->execute(['id_destino' => $idInforme, 'id_asignacion' => $ctx['id_asignacion']]);
        $revisiones = $qRev->fetchAll(PDO::FETCH_ASSOC);
        $porOrigen = [];
        foreach ($revisiones as $r) {
            $r['id_revision_3'] = (int)$r['id_revision_3'];
            $r['id_informe_origen'] = (int)$r['id_informe_origen'];
            $porOrigen[(int)$r['id_informe_origen']] = $r;
        }

        // Historial visible de las correcciones aplicadas a este informe.
        $qh = $this->conexion->prepare("
            SELECT rd.id_revision_detalle_3, rd.id_revision_3, rd.id_aporte, rd.id_gasto,
                   rd.campo_modificado, rd.valor_anterior, rd.valor_nuevo, rd.motivo,
                   rd.fecha_modificacion, rd.id_usuario_revisor,
                   CONCAT(ur.nombre, ' ', ur.apellido) AS nombre_revisor,
                   ri.id_informe_origen, io.nombre_centro AS centro_origen,
                   CONCAT(uo.nombre, ' ', uo.apellido) AS usuario_origen
            FROM revisiones_detalle_informe_3 rd
            INNER JOIN revisiones_informe_3 ri ON ri.id_revision_3 = rd.id_revision_3
            INNER JOIN usuarios ur ON ur.id_usuario = rd.id_usuario_revisor
            INNER JOIN informes io ON io.id_informe = ri.id_informe_origen
            INNER JOIN asignaciones_usuarios ao ON ao.id_asignacion = io.id_asignacion_creador
            INNER JOIN usuarios uo ON uo.id_usuario = ao.id_usuario
            WHERE ri.id_informe_destino = :id_destino
            ORDER BY rd.fecha_modificacion, rd.id_revision_detalle_3
        ");
        $qh->execute(['id_destino' => $idInforme]);
        $historial = $qh->fetchAll(PDO::FETCH_ASSOC);

        $totalAportes = 0;
        $totalGastos = 0;
        foreach ($secciones as $sec) {
            $totalAportes += (int)$sec['total_aportes_centavos'];
            $totalGastos += (int)$sec['total_gastos_centavos'];
        }
        return [
            'informe' => $informe,
            'contexto' => $ctx,
            'secciones' => $secciones,
            'revisiones' => array_values($porOrigen),
            'revisiones_por_origen' => $porOrigen,
            'historial' => $historial,
            'total_aportes' => $this->desdeCentavos($totalAportes),
            'total_gastos' => $this->desdeCentavos($totalGastos),
            'saldo' => $this->desdeCentavos($totalAportes - $totalGastos),
        ];
    }

    /** Guardado transaccional del formulario inicial: reemplaza solo filas de un borrador propio sin referencias. */
    public function guardarBorradorInicial(int $idInforme, int $idUsuario, string $nombreCentro, ?string $paisEquipo, array $aportesPost, array $gastosPost): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $informe = $this->validarInformePropioBorrador($idInforme, $ctx, [5]);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], 5);
        $nombreCentro = trim($nombreCentro);
        if ($nombreCentro === '' || $this->longitud($nombreCentro) > 150) {
            throw new InvalidArgumentException('El nombre del centro es obligatorio y no debe superar 150 caracteres.');
        }
        $paisEquipo = $this->normalizarPaisEquipo($paisEquipo);

        try {
            $this->conexion->beginTransaction();
            $this->bloquearInformeBorrador($idInforme, (int)$ctx['id_asignacion']);
            // Un informe inicial sin enviar no debe tener revisiones ni hijos. Esto protege las FK de trazabilidad.
            $this->asegurarSinReferenciasPosteriores($idInforme);
            $qUp = $this->conexion->prepare("UPDATE informes SET nombre_centro = :centro, pais_equipo = :pais WHERE id_informe = :id");
            $qUp->execute(['centro' => $nombreCentro, 'pais' => $paisEquipo, 'id' => $idInforme]);

            $qD = $this->conexion->prepare("SELECT id_detalle, id_fuente_3 FROM detalle_informe_3 WHERE id_informe = :id ORDER BY id_fuente_3");
            $qD->execute(['id' => $idInforme]);
            $detalles = $qD->fetchAll(PDO::FETCH_ASSOC);
            if (count($detalles) !== 4) throw new DomainException('Faltan secciones de fuentes en este informe.');

            $qDelA = $this->conexion->prepare("DELETE FROM aportes_informe_3 WHERE id_detalle = :id_detalle");
            $qDelG = $this->conexion->prepare("DELETE FROM gastos_informe_3 WHERE id_detalle = :id_detalle");
            $insA = $this->conexion->prepare("INSERT INTO aportes_informe_3 (id_detalle, fecha_recepcion, nombre_aportante, monto) VALUES (:id_detalle, :fecha, :nombre, :monto)");
            $insG = $this->conexion->prepare("INSERT INTO gastos_informe_3 (id_detalle, descripcion, monto) VALUES (:id_detalle, :descripcion, :monto)");
            foreach ($detalles as $d) {
                $idFuente = (int)$d['id_fuente_3'];
                if (!in_array($idFuente, self::FUENTES_ESPERADAS, true)) continue;
                $idDetalle = (int)$d['id_detalle'];
                $filasA = $this->normalizarAportesPost($aportesPost[$idFuente] ?? []);
                $filasG = $this->normalizarGastosPost($gastosPost[$idFuente] ?? [], false);
                $esSinFondos = static fn(array $fila): bool =>
                    (function_exists('mb_strtoupper') ? mb_strtoupper(trim((string)$fila['descripcion']), 'UTF-8') : strtoupper(trim((string)$fila['descripcion'])) ) === 'SIN FONDOS'
                    && (string)$fila['monto'] === '0.00';

                if ($filasA === []) {
                    if ($filasG === []) {
                        // Mantiene el formato oficial incluso mientras el borrador está guardado.
                        $filasG = [['descripcion' => 'SIN FONDOS', 'monto' => '0.00']];
                    } elseif (count($filasG) !== 1 || !$esSinFondos($filasG[0])) {
                        throw new InvalidArgumentException('Si una fuente no recibió aportes, su uso de fondos debe quedar como una única fila SIN FONDOS por Bs 0,00.');
                    }
                } else {
                    // Elimina el marcador automático si después se agregan aportes a esa fuente.
                    $filasG = array_values(array_filter($filasG, static fn(array $fila): bool => !$esSinFondos($fila)));
                }

                $qDelA->execute(['id_detalle' => $idDetalle]);
                $qDelG->execute(['id_detalle' => $idDetalle]);
                foreach ($filasA as $a) {
                    $insA->execute(['id_detalle' => $idDetalle, 'fecha' => $a['fecha_recepcion'], 'nombre' => $a['nombre_aportante'], 'monto' => $a['monto']]);
                }
                foreach ($filasG as $g) {
                    $insG->execute(['id_detalle' => $idDetalle, 'descripcion' => $g['descripcion'], 'monto' => $g['monto']]);
                }
            }
            $this->asegurarCuatroDetalles($idInforme);
            $this->actualizarResumenInforme($idInforme);
            $this->registrarMovimiento($idInforme, $idUsuario, 'GUARDAR_BORRADOR_I3', 'BORRADOR', 'BORRADOR', 'Se actualizaron los aportes, gastos y metadatos del Informe 3 inicial.');
            $this->auditoria->registrar($idUsuario, 'GUARDAR_BORRADOR_I3', 'informes', $idInforme, null,
                ['nombre_centro' => $nombreCentro, 'pais_equipo' => $paisEquipo], 'Guardado del borrador de finanzas.');
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /** Guardado de cambios de revisión. Todo campo cambiado necesita su propio motivo. */
    public function guardarCambiosRevision(int $idInforme, int $idUsuario, array $aportesPost, array $gastosPost, array $motivosAporte, array $motivosGasto): int
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if (!in_array($ctx['id_rol'], [2, 3, 4], true)) throw new DomainException('Tu rol no puede revisar este informe.');
        $informe = $this->validarInformePropioBorrador($idInforme, $ctx, [2, 3, 4]);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], (int)$ctx['id_rol']);

        try {
            $this->conexion->beginTransaction();
            $this->bloquearInformeBorrador($idInforme, (int)$ctx['id_asignacion']);
            $cambios = 0;
            foreach ($aportesPost as $idAporteRaw => $campos) {
                $idAporte = filter_var($idAporteRaw, FILTER_VALIDATE_INT);
                if ($idAporte === false || $idAporte < 1 || !is_array($campos)) throw new InvalidArgumentException('Se recibió una fila de aporte inválida.');
                $actual = $this->buscarAporteDeDestino((int)$idAporte, $idInforme);
                if (!$actual) throw new DomainException('Un aporte enviado no pertenece a este informe.');
                $idOrigen = $this->obtenerIdInformeOrigenAporte((int)($actual['id_aporte_origen'] ?? 0));
                if ($idOrigen === null) throw new DomainException('La procedencia de un aporte no puede verificarse.');
                $revision = $this->buscarRevision($idOrigen, $idInforme, (int)$ctx['id_asignacion']);
                if (!$revision) throw new DomainException('No existe una revisión autorizada para el aporte enviado.');
                $valores = [];
                foreach (['fecha_recepcion', 'nombre_aportante', 'monto'] as $campo) {
                    if (!array_key_exists($campo, $campos)) continue;
                    $nuevo = $this->normalizarCampoAporte($campo, $campos[$campo]);
                    $anterior = $this->normalizarCampoAporte($campo, $actual[$campo]);
                    if ($nuevo === $anterior) continue;
                    if ($revision['estado_revision'] !== 'PENDIENTE') throw new DomainException('Una revisión ya finalizada no puede modificarse. Reábrela antes de editar sus datos.');
                    $motivo = trim((string)($motivosAporte[$idAporte][$campo] ?? ''));
                    if ($motivo === '' || $this->longitud($motivo) > 500) throw new InvalidArgumentException('Cada campo modificado requiere un motivo de hasta 500 caracteres. Aporte #' . $idAporte . ', campo ' . $campo . '.');
                    $valores[$campo] = $nuevo;
                    $this->insertarHistorialCambio((int)$revision['id_revision_3'], $idAporte, null, $campo, $anterior, $nuevo, $motivo, $idUsuario);
                    $this->auditoria->registrar($idUsuario, 'CAMBIAR_DATO_I3', 'aportes_informe_3', $idAporte,
                        [$campo => $anterior], [$campo => $nuevo, 'motivo' => $motivo, 'id_informe_origen' => $idOrigen], 'Corrección de un campo de aporte en revisión de Informe 3.');
                    $cambios++;
                }
                if ($valores !== []) $this->actualizarAporte((int)$idAporte, $valores);
            }

            foreach ($gastosPost as $idGastoRaw => $campos) {
                $idGasto = filter_var($idGastoRaw, FILTER_VALIDATE_INT);
                if ($idGasto === false || $idGasto < 1 || !is_array($campos)) throw new InvalidArgumentException('Se recibió una fila de gasto inválida.');
                $actual = $this->buscarGastoDeDestino((int)$idGasto, $idInforme);
                if (!$actual) throw new DomainException('Un gasto enviado no pertenece a este informe.');
                $idOrigen = $this->obtenerIdInformeOrigenGasto((int)($actual['id_gasto_origen'] ?? 0));
                if ($idOrigen === null) throw new DomainException('La procedencia de un gasto no puede verificarse.');
                $revision = $this->buscarRevision($idOrigen, $idInforme, (int)$ctx['id_asignacion']);
                if (!$revision) throw new DomainException('No existe una revisión autorizada para el gasto enviado.');
                $valores = [];
                foreach (['descripcion', 'monto'] as $campo) {
                    if (!array_key_exists($campo, $campos)) continue;
                    $nuevo = $this->normalizarCampoGasto($campo, $campos[$campo]);
                    if ($campo === 'descripcion' && $this->esDescripcionSinFondos($nuevo)) {
                        throw new InvalidArgumentException('SIN FONDOS es un marcador automático para una fuente sin movimientos; no puede usarse como descripción de un gasto real.');
                    }
                    $anterior = $this->normalizarCampoGasto($campo, $actual[$campo]);
                    if ($nuevo === $anterior) continue;
                    if ($revision['estado_revision'] !== 'PENDIENTE') throw new DomainException('Una revisión ya finalizada no puede modificarse. Reábrela antes de editar sus datos.');
                    $motivo = trim((string)($motivosGasto[$idGasto][$campo] ?? ''));
                    if ($motivo === '' || $this->longitud($motivo) > 500) throw new InvalidArgumentException('Cada campo modificado requiere un motivo de hasta 500 caracteres. Gasto #' . $idGasto . ', campo ' . $campo . '.');
                    $valores[$campo] = $nuevo;
                    $this->insertarHistorialCambio((int)$revision['id_revision_3'], null, $idGasto, $campo, $anterior, $nuevo, $motivo, $idUsuario);
                    $this->auditoria->registrar($idUsuario, 'CAMBIAR_DATO_I3', 'gastos_informe_3', $idGasto,
                        [$campo => $anterior], [$campo => $nuevo, 'motivo' => $motivo, 'id_informe_origen' => $idOrigen], 'Corrección de un campo de gasto en revisión de Informe 3.');
                    $cambios++;
                }
                if ($valores !== []) $this->actualizarGasto((int)$idGasto, $valores);
            }

            if ($cambios > 0) {
                $this->actualizarResumenInforme($idInforme);
                $this->registrarMovimiento($idInforme, $idUsuario, 'GUARDAR_REVISION_I3', 'BORRADOR', 'BORRADOR', "Se guardaron {$cambios} cambio(s) de campo con motivo obligatorio.");
                $this->auditoria->registrar($idUsuario, 'GUARDAR_REVISION_I3', 'informes', $idInforme, null,
                    ['total_campos_modificados' => $cambios], 'Guardado de correcciones individuales de aportes y gastos del Informe 3.');
            }
            $this->conexion->commit();
            return $cambios;
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /** Finaliza la revisión de un informe de origen después de verificar campos y balances por categoría. */
    public function marcarRevisionRevisada(int $idInformeDestino, int $idInformeOrigen, int $idUsuario): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if (!in_array($ctx['id_rol'], [2, 3, 4], true)) throw new DomainException('Tu rol no puede finalizar revisiones del Informe 3.');
        $destino = $this->validarInformePropioBorrador($idInformeDestino, $ctx, [2, 3, 4]);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$destino['id_periodo'], (int)$ctx['id_rol']);

        try {
            $this->conexion->beginTransaction();
            $this->bloquearInformeBorrador($idInformeDestino, (int)$ctx['id_asignacion']);
            $this->omitirMarcadoresLegadosConsolidado($idInformeDestino, $idUsuario);
            $revision = $this->buscarRevision($idInformeOrigen, $idInformeDestino, (int)$ctx['id_asignacion']);
            if (!$revision) throw new DomainException('No existe una revisión asignada para ese informe de origen.');
            if ($revision['estado_revision'] === 'REVISADO') throw new DomainException('Esa revisión ya está finalizada. Puedes reabrirla mientras el consolidado siga en borrador.');
            $this->validarBalancePorOrigen($idInformeDestino, $idInformeOrigen);
            $q = $this->conexion->prepare("UPDATE revisiones_informe_3 SET estado_revision = 'REVISADO', fecha_revision = CURRENT_TIMESTAMP WHERE id_revision_3 = :id AND estado_revision = 'PENDIENTE'");
            $q->execute(['id' => (int)$revision['id_revision_3']]);
            if ($q->rowCount() !== 1) throw new DomainException('La revisión cambió de estado. Recarga la pantalla.');
            $this->registrarMovimiento($idInformeDestino, $idUsuario, 'MARCAR_REV_I3', 'PENDIENTE', 'REVISADO', 'Se revisó individualmente el informe de origen #' . $idInformeOrigen . '.');
            $this->auditoria->registrar($idUsuario, 'MARCAR_REVISION_I3', 'revisiones_informe_3', (int)$revision['id_revision_3'],
                ['estado_revision' => 'PENDIENTE'], ['estado_revision' => 'REVISADO'], 'Se validaron los campos y el balance por fuente del informe recibido.');
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /** Reabre una revisión solo mientras el destino siga en borrador. */
    public function reabrirRevision(int $idInformeDestino, int $idInformeOrigen, int $idUsuario): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if (!in_array($ctx['id_rol'], [2, 3, 4], true)) throw new DomainException('Tu rol no puede reabrir revisiones.');
        $destino = $this->validarInformePropioBorrador($idInformeDestino, $ctx, [2, 3, 4]);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$destino['id_periodo'], (int)$ctx['id_rol']);
        try {
            $this->conexion->beginTransaction();
            $this->bloquearInformeBorrador($idInformeDestino, (int)$ctx['id_asignacion']);
            $revision = $this->buscarRevision($idInformeOrigen, $idInformeDestino, (int)$ctx['id_asignacion']);
            if (!$revision) throw new DomainException('La revisión solicitada no existe.');
            if ($revision['estado_revision'] !== 'REVISADO') throw new DomainException('La revisión no se encuentra finalizada.');
            $q = $this->conexion->prepare("UPDATE revisiones_informe_3 SET estado_revision = 'PENDIENTE', fecha_revision = NULL WHERE id_revision_3 = :id AND estado_revision = 'REVISADO'");
            $q->execute(['id' => (int)$revision['id_revision_3']]);
            $this->registrarMovimiento($idInformeDestino, $idUsuario, 'REABRIR_REV_I3', 'REVISADO', 'PENDIENTE', 'Se reabrió la revisión del informe de origen #' . $idInformeOrigen . '.');
            $this->auditoria->registrar($idUsuario, 'REABRIR_REVISION_I3', 'revisiones_informe_3', (int)$revision['id_revision_3'],
                ['estado_revision' => 'REVISADO'], ['estado_revision' => 'PENDIENTE'], 'Reapertura para corregir el informe mientras el consolidado permanece en borrador.');
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /** Valida por completo y envía el informe. Después del envío queda bloqueado para edición. */
    public function enviar(int $idInforme, int $idUsuario): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $rol = (int)$ctx['id_rol'];
        $informe = $this->validarInformePropioBorrador($idInforme, $ctx, [2, 3, 4, 5]);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], $rol);

        try {
            $this->conexion->beginTransaction();
            $this->bloquearInformeBorrador($idInforme, (int)$ctx['id_asignacion']);
            if ($rol !== 5) {
                $this->omitirMarcadoresLegadosConsolidado($idInforme, $idUsuario);
            }
            $this->asegurarCuatroDetalles($idInforme);
            if ($rol === 5) {
                $centro = trim((string)($informe['nombre_centro'] ?? ''));
                if ($centro === '') throw new DomainException('El nombre del centro es obligatorio antes de enviar el informe.');
                $this->normalizarSeccionesSinFondos($idInforme);
                $this->validarBalanceInformeCompleto($idInforme);
            } else {
                $qR = $this->conexion->prepare("SELECT id_informe_origen, estado_revision FROM revisiones_informe_3 WHERE id_informe_destino = :id AND id_asignacion_revisor = :asignacion ORDER BY id_informe_origen");
                $qR->execute(['id' => $idInforme, 'asignacion' => $ctx['id_asignacion']]);
                $revs = $qR->fetchAll(PDO::FETCH_ASSOC);
                if ($revs === []) throw new DomainException('La consolidación no tiene informes de origen asociados.');
                $this->validarTrazabilidadConsolidacion($idInforme);
                $pendientes = array_filter($revs, static fn(array $r): bool => $r['estado_revision'] !== 'REVISADO');
                if ($pendientes !== []) throw new DomainException('No puedes enviar la consolidación: todavía hay ' . count($pendientes) . ' revisión(es) pendiente(s). Revisa cada informe por separado.');
                // Revalida el balance por cada informe de origen. Los marcadores SIN FONDOS
                // son omitidos del agregado: solo cuentan los aportes y usos reales de fondos.
                foreach ($revs as $revisionOrigen) {
                    $this->validarBalancePorOrigen($idInforme, (int)$revisionOrigen['id_informe_origen']);
                }
                $this->validarBalanceInformeCompleto($idInforme, false);
            }
            $this->actualizarResumenInforme($idInforme);
            $qUp = $this->conexion->prepare("UPDATE informes SET estado_informe = 'ENVIADO', fecha_envio = CURRENT_TIMESTAMP WHERE id_informe = :id AND estado_informe = 'BORRADOR'");
            $qUp->execute(['id' => $idInforme]);
            if ($qUp->rowCount() !== 1) throw new DomainException('El informe dejó de estar en borrador. Recarga la página.');
            $this->registrarMovimiento($idInforme, $idUsuario, 'ENVIAR_I3', 'BORRADOR', 'ENVIADO', 'Envío del Informe 3 tras validar campos, revisiones y balances.');
            $this->auditoria->registrar($idUsuario, 'ENVIAR_INFORME_3', 'informes', $idInforme,
                ['estado_informe' => 'BORRADOR'], ['estado_informe' => 'ENVIADO', 'fecha_envio' => date('Y-m-d H:i:s')],
                'Informe 3 enviado y bloqueado para modificaciones en este nivel.');
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /** Construye el conjunto de datos del PDF y su anexo de modificaciones. */
    public function datosPdf(int $idInforme, int $idUsuario): array
    {
        $datos = $this->detalleAutorizado($idInforme, $idUsuario);
        $datos['fecha_pdf'] = (new DateTimeImmutable('now', new DateTimeZone(self::ZONA_HORARIA)))->format('d/m/Y H:i');
        return $datos;
    }

    // ---------------------------------------------------------------------
    // Helpers de persistencia y reglas
    // ---------------------------------------------------------------------

    private function insertarCabecera(int $idPeriodo, int $idAsignacion, string $nombreCentro, ?string $paisEquipo): int
    {
        $q = $this->conexion->prepare("
            INSERT INTO informes (id_tipo_informe, id_periodo, id_asignacion_creador, estado_informe, pais_equipo, nombre_centro)
            VALUES (3, :periodo, :asignacion, 'BORRADOR', :pais, :centro)
        ");
        $q->execute(['periodo' => $idPeriodo, 'asignacion' => $idAsignacion, 'pais' => $paisEquipo, 'centro' => $nombreCentro]);
        return (int)$this->conexion->lastInsertId();
    }

    /** Devuelve mapa id_fuente => id_detalle recién creado. */
    private function crearDetallesFuentes(int $idInforme): array
    {
        $mapa = [];
        $qFuentes = $this->conexion->query("SELECT id_fuente_3 FROM fuentes_informe_3 WHERE activo = 1 ORDER BY id_fuente_3");
        $fuentes = array_map('intval', $qFuentes->fetchAll(PDO::FETCH_COLUMN));
        sort($fuentes);
        if ($fuentes !== self::FUENTES_ESPERADAS) throw new DomainException('El catálogo de fuentes del Informe 3 debe contener activas las cuatro fuentes oficiales.');
        $ins = $this->conexion->prepare("INSERT INTO detalle_informe_3 (id_informe, id_fuente_3, monto_recibido, monto_calculado, monto_final, uso_fondos) VALUES (:id_informe, :fuente, 0.00, 0.00, 0.00, NULL)");
        $get = $this->conexion->prepare("SELECT id_detalle FROM detalle_informe_3 WHERE id_informe = :id_informe AND id_fuente_3 = :fuente LIMIT 1");
        foreach (self::FUENTES_ESPERADAS as $fuente) {
            $ins->execute(['id_informe' => $idInforme, 'fuente' => $fuente]);
            $get->execute(['id_informe' => $idInforme, 'fuente' => $fuente]);
            $mapa[$fuente] = (int)$get->fetchColumn();
        }
        return $mapa;
    }

    private function validarFuentesCatalogo(): void
    {
        $q = $this->conexion->query("SELECT id_fuente_3 FROM fuentes_informe_3 WHERE activo = 1 ORDER BY id_fuente_3");
        $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        sort($ids);
        if ($ids !== self::FUENTES_ESPERADAS) throw new DomainException('La base de datos no tiene activas las cuatro fuentes del Informe 3. Verifica el catálogo antes de continuar.');
    }

    private function validarConfiguracionFlujo(int $rol, bool $consolidacion): void
    {
        $columnaRol = $consolidacion ? 'rol_destino' : 'rol_origen';
        $sql = "SELECT COUNT(*) FROM flujo_tipos_informe WHERE id_tipo_informe = 3 AND {$columnaRol} = :rol AND permite_edicion = 1";
        if ($consolidacion) $sql .= " AND es_consolidacion = 1";
        else $sql .= " AND orden_paso = 1";
        $q = $this->conexion->prepare($sql);
        $q->execute(['rol' => $rol]);
        if ((int)$q->fetchColumn() < 1) throw new DomainException('El flujo del Informe 3 no está configurado para tu rol o no permite edición.');
    }

    private function obtenerInformesOrigenEsperados(int $idPeriodo, array $ctx): array
    {
        $rol = (int)$ctx['id_rol'];
        if ($rol === 4) {
            if (empty($ctx['id_estado'])) throw new DomainException('La asignación estadal no tiene un estado definido.');
            $sql = "SELECT a.id_asignacion, i.id_informe, a.id_estado, e.nombre AS nombre_estado, a.id_rol
                FROM asignaciones_usuarios a LEFT JOIN informes i ON i.id_asignacion_creador = a.id_asignacion AND i.id_tipo_informe = 3 AND i.id_periodo = :periodo AND i.estado_informe = 'ENVIADO'
                LEFT JOIN estados e ON e.id_estado = a.id_estado
                WHERE a.id_rol = 5 AND a.activo = 1 AND a.id_estado = :estado
                  AND a.fecha_inicio <= CURDATE() AND (a.fecha_fin IS NULL OR a.fecha_fin >= CURDATE())
                ORDER BY a.id_asignacion";
            $params = ['periodo' => $idPeriodo, 'estado' => $ctx['id_estado']];
        } elseif ($rol === 3) {
            if ((int)$ctx['region_efectiva'] < 1) throw new DomainException('La asignación regional no tiene una región definida.');
            $sql = "SELECT a.id_asignacion, i.id_informe, a.id_estado, e.nombre AS nombre_estado, a.id_rol
                FROM asignaciones_usuarios a INNER JOIN estados e ON e.id_estado = a.id_estado
                LEFT JOIN informes i ON i.id_asignacion_creador = a.id_asignacion AND i.id_tipo_informe = 3 AND i.id_periodo = :periodo AND i.estado_informe = 'ENVIADO'
                WHERE a.id_rol = 4 AND a.activo = 1 AND e.id_region = :region
                  AND a.fecha_inicio <= CURDATE() AND (a.fecha_fin IS NULL OR a.fecha_fin >= CURDATE())
                ORDER BY e.nombre, a.id_asignacion";
            $params = ['periodo' => $idPeriodo, 'region' => $ctx['region_efectiva']];
        } else {
            $sql = "SELECT a.id_asignacion, i.id_informe, a.id_estado, e.nombre AS nombre_estado, a.id_rol,
                           rg.nombre AS nombre_region
                FROM asignaciones_usuarios a
                LEFT JOIN estados e ON e.id_estado = a.id_estado
                LEFT JOIN regiones rg ON rg.id_region = COALESCE(a.id_region, e.id_region)
                LEFT JOIN informes i ON i.id_asignacion_creador = a.id_asignacion AND i.id_tipo_informe = 3 AND i.id_periodo = :periodo AND i.estado_informe = 'ENVIADO'
                WHERE a.id_rol = 3 AND a.activo = 1
                  AND a.fecha_inicio <= CURDATE() AND (a.fecha_fin IS NULL OR a.fecha_fin >= CURDATE())
                ORDER BY rg.nombre, a.id_asignacion";
            $params = ['periodo' => $idPeriodo];
        }
        $q = $this->conexion->prepare($sql);
        $q->execute($params);
        $filas = $q->fetchAll(PDO::FETCH_ASSOC);
        if ($filas === []) throw new DomainException('No hay asignaciones activas del nivel inferior dentro del territorio que te corresponde.');
        return $filas;
    }

    private function validarInformeOrigenCompleto(int $idInforme): void
    {
        $q = $this->conexion->prepare("SELECT i.id_informe, i.estado_informe, i.nombre_centro, a.id_rol AS rol_creador
            FROM informes i
            INNER JOIN asignaciones_usuarios a ON a.id_asignacion = i.id_asignacion_creador
            WHERE i.id_informe = :id AND i.id_tipo_informe = 3 LIMIT 1");
        $q->execute(['id' => $idInforme]);
        $i = $q->fetch(PDO::FETCH_ASSOC);
        if (!$i || $i['estado_informe'] !== 'ENVIADO' || trim((string)$i['nombre_centro']) === '') {
            throw new DomainException('Un informe de origen no está enviado o no tiene nombre del centro.');
        }
        $rolOrigen = (int)$i['rol_creador'];
        $qD = $this->conexion->prepare("SELECT id_detalle, id_fuente_3 FROM detalle_informe_3 WHERE id_informe = :id ORDER BY id_fuente_3");
        $qD->execute(['id' => $idInforme]);
        $detalles = $qD->fetchAll(PDO::FETCH_ASSOC);
        if (count($detalles) !== 4) throw new DomainException('El informe de origen #' . $idInforme . ' no contiene las cuatro fuentes requeridas.');

        $qa = $this->conexion->prepare("SELECT COUNT(*), COALESCE(SUM(monto),0) FROM aportes_informe_3 WHERE id_detalle = :id");
        $qg = $this->conexion->prepare("SELECT id_gasto, descripcion, monto FROM gastos_informe_3 WHERE id_detalle = :id ORDER BY id_gasto");
        foreach ($detalles as $d) {
            $idDetalle = (int)$d['id_detalle'];
            $qa->execute(['id' => $idDetalle]);
            [$nA, $aTotal] = $qa->fetch(PDO::FETCH_NUM);
            $qg->execute(['id' => $idDetalle]);
            $gastos = $qg->fetchAll(PDO::FETCH_ASSOC);
            $totalGastos = 0;
            $marcadores = 0;
            $gastosReales = 0;
            foreach ($gastos as $g) {
                $monto = $this->aCentavos((string)$g['monto']);
                $totalGastos += $monto;
                if ($this->esDescripcionSinFondos((string)$g['descripcion'])) {
                    if ($monto !== 0) {
                        throw new DomainException('El informe de origen #' . $idInforme . ' contiene un marcador SIN FONDOS con monto distinto de cero.');
                    }
                    $marcadores++;
                } else {
                    $gastosReales++;
                }
            }
            if ($this->aCentavos((string)$aTotal) !== $totalGastos) {
                throw new DomainException('El informe de origen #' . $idInforme . ' tiene una fuente sin balance válido.');
            }
            if ((int)$nA === 0) {
                if ($rolOrigen === 5) {
                    // Un informe inicial de Subcoordinación siempre guarda el marcador explícito.
                    if (count($gastos) !== 1 || $marcadores !== 1 || $gastosReales !== 0) {
                        throw new DomainException('El informe inicial #' . $idInforme . ' debe representar la fuente sin fondos con una única fila SIN FONDOS por Bs 0,00.');
                    }
                } else {
                    // En un consolidado moderno la fuente sin fondos queda vacía.
                    // En consolidados anteriores se toleran los marcadores cero para poder
                    // revisarlos y volverlos a consolidar sin arrastrar el texto.
                    if ($gastosReales !== 0) {
                        throw new DomainException('El informe de origen #' . $idInforme . ' registra usos reales sin aportes en una fuente.');
                    }
                }
            } else {
                if ($gastosReales === 0) {
                    throw new DomainException('El informe de origen #' . $idInforme . ' tiene aportes, pero no registra usos reales de fondos.');
                }
                if ($rolOrigen === 5 && $marcadores > 0) {
                    throw new DomainException('El informe inicial #' . $idInforme . ' no puede combinar aportes con la fila SIN FONDOS.');
                }
            }
        }
    }

    /** Serialize concurrent creates by the same assignment. Must be called inside a transaction. */
    private function bloquearAsignacion(int $idAsignacion): void
    {
        $q = $this->conexion->prepare("SELECT id_asignacion FROM asignaciones_usuarios WHERE id_asignacion = :id AND activo = 1 FOR UPDATE");
        $q->execute(['id' => $idAsignacion]);
        if ($q->fetchColumn() === false) {
            throw new DomainException('La asignación dejó de estar activa. Recarga la sesión antes de continuar.');
        }
    }

    /** Lock and re-check the report status after entering the write transaction. */
    private function bloquearInformeBorrador(int $idInforme, int $idAsignacion): void
    {
        $q = $this->conexion->prepare("SELECT estado_informe FROM informes WHERE id_informe = :id AND id_tipo_informe = 3 AND id_asignacion_creador = :asignacion FOR UPDATE");
        $q->execute(['id' => $idInforme, 'asignacion' => $idAsignacion]);
        $estado = $q->fetchColumn();
        if ($estado === false) {
            throw new DomainException('El informe no pertenece a tu asignación o ya no existe.');
        }
        if ($estado !== 'BORRADOR') {
            throw new DomainException('El informe ya fue enviado y está bloqueado para edición.');
        }
    }

    private function validarInformePropioBorrador(int $idInforme, array $ctx, array $rolesPermitidos): array
    {
        if (!in_array((int)$ctx['id_rol'], $rolesPermitidos, true)) throw new DomainException('Tu rol no está autorizado para esta operación.');
        $informe = $this->buscarInforme($idInforme);
        if (!$informe || (int)$informe['id_tipo_informe'] !== 3) throw new DomainException('El Informe 3 solicitado no existe.');
        if ((int)$informe['id_asignacion_creador'] !== (int)$ctx['id_asignacion']) throw new DomainException('No tienes autorización sobre este informe.');
        if ($informe['estado_informe'] !== 'BORRADOR') throw new DomainException('El informe ya fue enviado y no se puede modificar desde este nivel.');
        return $informe;
    }

    private function buscarInforme(int $idInforme): ?array
    {
        if ($idInforme < 1) return null;
        $q = $this->conexion->prepare("
            SELECT i.id_informe, i.id_tipo_informe, i.id_periodo, i.id_asignacion_creador,
                   i.estado_informe, i.fecha_creacion, i.fecha_envio, i.fecha_revision,
                   i.fecha_cierre, i.observacion, i.pais_equipo, i.nombre_centro,
                   p.mes, p.anio, p.estado_periodo,
                   a.id_usuario AS id_usuario_creador, a.id_rol AS rol_creador,
                   a.id_estado AS estado_creador, COALESCE(a.id_region, e.id_region) AS region_creador,
                   r.nombre AS nombre_rol_creador,
                   e.nombre AS nombre_estado_creador, rg.nombre AS nombre_region_creador,
                   CONCAT(u.nombre, ' ', u.apellido) AS nombre_persona_crea
            FROM informes i
            INNER JOIN periodos_informes p ON p.id_periodo = i.id_periodo
            INNER JOIN asignaciones_usuarios a ON a.id_asignacion = i.id_asignacion_creador
            INNER JOIN roles r ON r.id_rol = a.id_rol
            INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
            LEFT JOIN estados e ON e.id_estado = a.id_estado
            LEFT JOIN regiones rg ON rg.id_region = COALESCE(a.id_region, e.id_region)
            WHERE i.id_informe = :id LIMIT 1
        ");
        $q->execute(['id' => $idInforme]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    private function buscarInformePorAsignacion(int $idPeriodo, int $idAsignacion): ?array
    {
        $q = $this->conexion->prepare("SELECT id_informe, estado_informe FROM informes WHERE id_tipo_informe = 3 AND id_periodo = :periodo AND id_asignacion_creador = :asignacion LIMIT 1");
        $q->execute(['periodo' => $idPeriodo, 'asignacion' => $idAsignacion]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    private function normalizarAportesPost(mixed $datos): array
    {
        if (!is_array($datos)) throw new InvalidArgumentException('El formato de los aportes no es válido.');
        $fechas = $datos['fecha_recepcion'] ?? [];
        $nombres = $datos['nombre_aportante'] ?? [];
        $montos = $datos['monto'] ?? [];
        if (!is_array($fechas) || !is_array($nombres) || !is_array($montos)) throw new InvalidArgumentException('Las filas de aportes no tienen un formato válido.');
        $n = max(count($fechas), count($nombres), count($montos));
        $salida = [];
        for ($i = 0; $i < $n; $i++) {
            $fechaRaw = trim((string)($fechas[$i] ?? ''));
            $nombreRaw = trim((string)($nombres[$i] ?? ''));
            $montoRaw = trim((string)($montos[$i] ?? ''));
            if ($fechaRaw === '' && $nombreRaw === '' && $montoRaw === '') continue;
            if ($fechaRaw === '' || $nombreRaw === '' || $montoRaw === '') throw new InvalidArgumentException('Cada aporte requiere fecha de recepción, nombre del aportante y monto.');
            if (!$this->fechaValida($fechaRaw)) throw new InvalidArgumentException('La fecha de recepción de un aporte no es válida.');
            if ($this->longitud($nombreRaw) > 255) throw new InvalidArgumentException('El nombre del aportante no debe superar 255 caracteres.');
            $monto = $this->normalizarMonto($montoRaw, false);
            $salida[] = ['fecha_recepcion' => $fechaRaw, 'nombre_aportante' => $nombreRaw, 'monto' => $monto];
        }
        return $salida;
    }

    private function normalizarGastosPost(mixed $datos, bool $permitirSinFondos): array
    {
        if (!is_array($datos)) throw new InvalidArgumentException('El formato de los gastos no es válido.');
        $descripciones = $datos['descripcion'] ?? [];
        $montos = $datos['monto'] ?? [];
        if (!is_array($descripciones) || !is_array($montos)) throw new InvalidArgumentException('Las filas de gastos no tienen un formato válido.');
        $n = max(count($descripciones), count($montos));
        $salida = [];
        for ($i = 0; $i < $n; $i++) {
            $descripcion = trim((string)($descripciones[$i] ?? ''));
            $montoRaw = trim((string)($montos[$i] ?? ''));
            if ($descripcion === '' && $montoRaw === '') continue;
            if ($descripcion === '' || $montoRaw === '') throw new InvalidArgumentException('Cada gasto requiere descripción y monto.');
            if ($this->longitud($descripcion) > 500) throw new InvalidArgumentException('La descripción del gasto no debe superar 500 caracteres.');
            $monto = $this->normalizarMonto($montoRaw, true);
            if (!$permitirSinFondos && (function_exists('mb_strtoupper') ? mb_strtoupper($descripcion, 'UTF-8') : strtoupper($descripcion)) === 'SIN FONDOS' && $this->aCentavos($monto) !== 0) {
                throw new InvalidArgumentException('La fila SIN FONDOS debe tener monto 0,00.');
            }
            $salida[] = ['descripcion' => $descripcion, 'monto' => $monto];
        }
        return $salida;
    }

    private function normalizarMonto(mixed $raw, bool $permitirCero): string
    {
        if (!is_string($raw) && !is_numeric($raw)) throw new InvalidArgumentException('El monto debe ser numérico.');
        $v = trim((string)$raw);
        $v = str_replace([' ', "\u{00A0}"], '', $v);
        if (str_contains($v, ',') && str_contains($v, '.')) {
            if (strrpos($v, ',') > strrpos($v, '.')) {
                $v = str_replace('.', '', $v);
                $v = str_replace(',', '.', $v);
            } else {
                $v = str_replace(',', '', $v);
            }
        } elseif (str_contains($v, ',')) {
            $v = str_replace(',', '.', $v);
        }
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $v)) throw new InvalidArgumentException('Escribe un monto válido, sin negativos y con máximo dos decimales.');
        [$entero, $decimal] = array_pad(explode('.', $v, 2), 2, '');
        $centavos = ((int)$entero * 100) + (int)str_pad($decimal, 2, '0');
        if (!$permitirCero && $centavos < 1) throw new InvalidArgumentException('Los aportes deben tener un monto mayor que cero.');
        return $this->desdeCentavos($centavos);
    }

    private function normalizarCampoAporte(string $campo, mixed $valor): string
    {
        $v = trim((string)$valor);
        return match ($campo) {
            'fecha_recepcion' => $this->validarFecha($v),
            'nombre_aportante' => $this->validarTexto($v, 255, 'El nombre del aportante es obligatorio.'),
            'monto' => $this->normalizarMonto($v, false),
            default => throw new InvalidArgumentException('Campo de aporte no permitido.'),
        };
    }

    private function normalizarCampoGasto(string $campo, mixed $valor): string
    {
        $v = trim((string)$valor);
        return match ($campo) {
            'descripcion' => $this->validarTexto($v, 500, 'La descripción del gasto es obligatoria.'),
            'monto' => $this->normalizarMonto($v, true),
            default => throw new InvalidArgumentException('Campo de gasto no permitido.'),
        };
    }

    private function validarFecha(string $valor): string
    {
        if (!$this->fechaValida($valor)) throw new InvalidArgumentException('La fecha de recepción debe ser una fecha válida.');
        return $valor;
    }

    private function fechaValida(string $valor): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $valor, new DateTimeZone(self::ZONA_HORARIA));
        return $d !== false && $d->format('Y-m-d') === $valor;
    }

    private function validarTexto(string $valor, int $max, string $mensaje): string
    {
        if ($valor === '' || $this->longitud($valor) > $max) throw new InvalidArgumentException($mensaje . ' Máximo: ' . $max . ' caracteres.');
        return $valor;
    }

    private function normalizarPaisEquipo(?string $paisEquipo): ?string
    {
        if ($paisEquipo === null) return null;
        $v = trim($paisEquipo);
        if ($v === '') return null;
        if ($this->longitud($v) > 100) throw new InvalidArgumentException('País/Equipo no puede superar 100 caracteres.');
        return $v;
    }

    private function longitud(string $s): int
    {
        return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
    }

    private function asegurarCuatroDetalles(int $idInforme): void
    {
        $q = $this->conexion->prepare("SELECT COUNT(*) FROM detalle_informe_3 WHERE id_informe = :id AND id_fuente_3 IN (1,2,3,4)");
        $q->execute(['id' => $idInforme]);
        if ((int)$q->fetchColumn() !== 4) throw new DomainException('El informe debe contener exactamente las cuatro secciones oficiales.');
    }

    private function asegurarSinReferenciasPosteriores(int $idInforme): void
    {
        $q = $this->conexion->prepare("SELECT COUNT(*) FROM relaciones_informes WHERE id_informe_origen = :id_origen OR id_informe_destino = :id_destino");
        $q->execute(['id_origen' => $idInforme, 'id_destino' => $idInforme]);
        if ((int)$q->fetchColumn() > 0) throw new DomainException('Este borrador ya tiene relaciones de consolidación y no se pueden reemplazar sus filas.');
        $q = $this->conexion->prepare("SELECT COUNT(*) FROM revisiones_detalle_informe_3 rd INNER JOIN revisiones_informe_3 r ON r.id_revision_3 = rd.id_revision_3 WHERE r.id_informe_origen = :id_origen OR r.id_informe_destino = :id_destino");
        $q->execute(['id_origen' => $idInforme, 'id_destino' => $idInforme]);
        if ((int)$q->fetchColumn() > 0) throw new DomainException('Este informe tiene un historial de revisión; no se permite reconstruir sus filas.');
    }

    private function actualizarResumenInforme(int $idInforme): void
    {
        $q = $this->conexion->prepare("SELECT id_detalle FROM detalle_informe_3 WHERE id_informe = :id");
        $q->execute(['id' => $idInforme]);
        $detalles = $q->fetchAll(PDO::FETCH_COLUMN);
        $qa = $this->conexion->prepare("SELECT COALESCE(SUM(monto),0) FROM aportes_informe_3 WHERE id_detalle = :id");
        $qg = $this->conexion->prepare("SELECT COALESCE(SUM(monto),0) FROM gastos_informe_3 WHERE id_detalle = :id");
        $ql = $this->conexion->prepare("SELECT descripcion, monto FROM gastos_informe_3 WHERE id_detalle = :id ORDER BY id_gasto");
        $qu = $this->conexion->prepare("UPDATE detalle_informe_3 SET monto_recibido = :recibido, monto_calculado = :calculado, monto_final = :final, uso_fondos = :uso WHERE id_detalle = :id");
        foreach ($detalles as $idDetalleRaw) {
            $idDetalle = (int)$idDetalleRaw;
            $qa->execute(['id' => $idDetalle]); $recibido = (string)$qa->fetchColumn();
            $qg->execute(['id' => $idDetalle]); $gastado = (string)$qg->fetchColumn();
            $ql->execute(['id' => $idDetalle]);
            $lineas = [];
            foreach ($ql->fetchAll(PDO::FETCH_ASSOC) as $g) $lineas[] = (string)$g['descripcion'] . ' — Bs ' . number_format((float)$g['monto'], 2, '.', ',');
            $qu->execute(['recibido' => $recibido, 'calculado' => $recibido, 'final' => $recibido, 'uso' => implode("\n", $lineas), 'id' => $idDetalle]);
        }
    }

    private function esDescripcionSinFondos(string $descripcion): bool
    {
        $normalizada = trim($descripcion);
        $normalizada = function_exists('mb_strtoupper') ? mb_strtoupper($normalizada, 'UTF-8') : strtoupper($normalizada);
        return $normalizada === 'SIN FONDOS';
    }

    /**
     * Retira de un borrador consolidado los marcadores heredados SIN FONDOS (Bs 0,00).
     * Si un marcador ya tiene historial de correcciones, no se borra para preservar la FK
     * y la trazabilidad; queda oculto en el detalle/PDF y se omite en las validaciones por origen.
     * Debe ejecutarse dentro de la transacción del guardado/revisión/envío.
     */
    private function omitirMarcadoresLegadosConsolidado(int $idInforme, int $idUsuario): int
    {
        $q = $this->conexion->prepare("SELECT g.id_gasto, g.id_detalle, g.id_gasto_origen, g.descripcion, g.monto
            FROM gastos_informe_3 g
            INNER JOIN detalle_informe_3 d ON d.id_detalle = g.id_detalle
            WHERE d.id_informe = :id_informe
              AND g.id_gasto_origen IS NOT NULL
              AND UPPER(TRIM(g.descripcion)) = 'SIN FONDOS'
              AND g.monto = 0.00
            ORDER BY g.id_gasto FOR UPDATE");
        $q->execute(['id_informe' => $idInforme]);
        $marcadores = $q->fetchAll(PDO::FETCH_ASSOC);
        if ($marcadores === []) return 0;

        $qHistorial = $this->conexion->prepare("SELECT COUNT(*) FROM revisiones_detalle_informe_3 WHERE id_gasto = :id_gasto");
        $qDelete = $this->conexion->prepare("DELETE FROM gastos_informe_3 WHERE id_gasto = :id_gasto AND id_detalle = :id_detalle AND id_gasto_origen = :id_origen");
        $eliminados = 0;
        foreach ($marcadores as $marcador) {
            $idGasto = (int)$marcador['id_gasto'];
            $qHistorial->execute(['id_gasto' => $idGasto]);
            if ((int)$qHistorial->fetchColumn() > 0) {
                continue; // No sacrificar el historial de corrección para borrar una fila antigua.
            }
            $qDelete->execute([
                'id_gasto' => $idGasto,
                'id_detalle' => (int)$marcador['id_detalle'],
                'id_origen' => (int)$marcador['id_gasto_origen'],
            ]);
            if ($qDelete->rowCount() !== 1) continue;
            $this->auditoria->registrar(
                $idUsuario,
                'OMITIR_SIN_FONDOS_I3',
                'gastos_informe_3',
                $idGasto,
                ['descripcion' => (string)$marcador['descripcion'], 'monto' => (string)$marcador['monto'], 'id_gasto_origen' => (int)$marcador['id_gasto_origen']],
                null,
                'Se omitió un marcador SIN FONDOS de un borrador consolidado del Informe 3; no representa un gasto real.'
            );
            $eliminados++;
        }
        if ($eliminados > 0) {
            $this->actualizarResumenInforme($idInforme);
            $this->registrarMovimiento($idInforme, $idUsuario, 'OMITIR_SIN_FONDOS_I3', 'BORRADOR', 'BORRADOR', 'Se omitieron ' . $eliminados . ' marcador(es) SIN FONDOS heredados en el consolidado.');
        }
        return $eliminados;
    }

    private function normalizarSeccionesSinFondos(int $idInforme): void
    {
        $qD = $this->conexion->prepare("SELECT id_detalle, id_fuente_3 FROM detalle_informe_3 WHERE id_informe = :id ORDER BY id_fuente_3");
        $qD->execute(['id' => $idInforme]);
        foreach ($qD->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $idDetalle = (int)$d['id_detalle'];
            $qa = $this->conexion->prepare("SELECT COUNT(*), COALESCE(SUM(monto),0) FROM aportes_informe_3 WHERE id_detalle = :id");
            $qa->execute(['id' => $idDetalle]); [$nA, $totalA] = $qa->fetch(PDO::FETCH_NUM);
            $qg = $this->conexion->prepare("SELECT id_gasto, descripcion, monto FROM gastos_informe_3 WHERE id_detalle = :id ORDER BY id_gasto");
            $qg->execute(['id' => $idDetalle]); $gastos = $qg->fetchAll(PDO::FETCH_ASSOC);
            if ((int)$nA === 0) {
                if ($gastos === []) {
                    $ins = $this->conexion->prepare("INSERT INTO gastos_informe_3 (id_detalle, descripcion, monto) VALUES (:id, 'SIN FONDOS', 0.00)");
                    $ins->execute(['id' => $idDetalle]);
                    continue;
                }
                if (count($gastos) !== 1 || (function_exists('mb_strtoupper') ? mb_strtoupper(trim((string)$gastos[0]['descripcion']), 'UTF-8') : strtoupper(trim((string)$gastos[0]['descripcion']))) !== 'SIN FONDOS' || $this->aCentavos((string)$gastos[0]['monto']) !== 0) {
                    throw new DomainException('La fuente sin aportes debe tener una sola fila de gasto: SIN FONDOS por Bs 0,00.');
                }
            } else {
                foreach ($gastos as $g) {
                    if ((function_exists('mb_strtoupper') ? mb_strtoupper(trim((string)$g['descripcion']), 'UTF-8') : strtoupper(trim((string)$g['descripcion']))) === 'SIN FONDOS') throw new DomainException('No se puede usar SIN FONDOS cuando hay aportes registrados.');
                }
                if ($gastos === []) throw new DomainException('Cada fuente que recibió fondos debe indicar el uso de esos fondos.');
            }
            // El balance se comprueba por cada fuente más abajo, en centavos.
            if ($this->aCentavos((string)$totalA) < 0) throw new DomainException('El total recibido no puede ser negativo.');
        }
    }

    /** Every detail line in a consolidation must descend from a reviewed source report. */
    private function validarTrazabilidadConsolidacion(int $idInforme): void
    {
        $q = $this->conexion->prepare("SELECT COUNT(*) FROM aportes_informe_3 a INNER JOIN detalle_informe_3 d ON d.id_detalle = a.id_detalle WHERE d.id_informe = :id AND a.id_aporte_origen IS NULL");
        $q->execute(['id' => $idInforme]);
        if ((int)$q->fetchColumn() > 0) {
            throw new DomainException('La consolidación contiene aportes sin procedencia. No se puede enviar.');
        }
        $q = $this->conexion->prepare("SELECT COUNT(*) FROM gastos_informe_3 g INNER JOIN detalle_informe_3 d ON d.id_detalle = g.id_detalle WHERE d.id_informe = :id AND g.id_gasto_origen IS NULL");
        $q->execute(['id' => $idInforme]);
        if ((int)$q->fetchColumn() > 0) {
            throw new DomainException('La consolidación contiene usos de fondos sin procedencia. No se puede enviar.');
        }
    }

    private function validarBalanceInformeCompleto(int $idInforme, bool $validarSemanticaSinFondos = true): void
    {
        $this->asegurarCuatroDetalles($idInforme);
        $qD = $this->conexion->prepare("SELECT id_detalle, id_fuente_3 FROM detalle_informe_3 WHERE id_informe = :id ORDER BY id_fuente_3");
        $qD->execute(['id' => $idInforme]);
        $totalA = 0; $totalG = 0;
        foreach ($qD->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $idDetalle = (int)$d['id_detalle'];
            $qa = $this->conexion->prepare("SELECT COUNT(*), COALESCE(SUM(monto),0) FROM aportes_informe_3 WHERE id_detalle = :id");
            $qa->execute(['id' => $idDetalle]); [$nA, $a] = $qa->fetch(PDO::FETCH_NUM);
            $qg = $this->conexion->prepare("SELECT COUNT(*), COALESCE(SUM(monto),0) FROM gastos_informe_3 WHERE id_detalle = :id");
            $qg->execute(['id' => $idDetalle]); [$nG, $g] = $qg->fetch(PDO::FETCH_NUM);
            if ((int)$nG < 1 && ($validarSemanticaSinFondos || (int)$nA > 0)) {
                throw new DomainException('Falta detallar el uso de fondos en la fuente ' . self::NOMBRES_FUENTE[(int)$d['id_fuente_3']] . '.');
            }
            if ($this->aCentavos((string)$a) !== $this->aCentavos((string)$g)) {
                throw new DomainException('El total recibido y el total usado no coinciden en la sección ' . self::NOMBRES_FUENTE[(int)$d['id_fuente_3']] . '. Recibido: Bs ' . number_format((float)$a, 2, ',', '.') . '; usado: Bs ' . number_format((float)$g, 2, ',', '.') . '.');
            }
            if ($validarSemanticaSinFondos) {
                if ((int)$nA === 0 && ((int)$nG !== 1 || $this->aCentavos((string)$g) !== 0)) throw new DomainException('La fuente ' . self::NOMBRES_FUENTE[(int)$d['id_fuente_3']] . ' sin fondos debe registrar únicamente SIN FONDOS por Bs 0,00.');
                if ((int)$nA > 0) {
                    $qs = $this->conexion->prepare("SELECT COUNT(*) FROM gastos_informe_3 WHERE id_detalle = :id AND UPPER(TRIM(descripcion)) = 'SIN FONDOS'");
                    $qs->execute(['id' => $idDetalle]);
                    if ((int)$qs->fetchColumn() > 0) throw new DomainException('El rótulo SIN FONDOS no puede coexistir con aportes en la sección ' . self::NOMBRES_FUENTE[(int)$d['id_fuente_3']] . '.');
                }
            } else {
                // En una consolidación, los marcadores cero de los centros sin fondos
                // deben conservar monto 0,00, pero no invalidan aportes de otros centros.
                $qs = $this->conexion->prepare("SELECT COUNT(*) FROM gastos_informe_3 WHERE id_detalle = :id AND UPPER(TRIM(descripcion)) = 'SIN FONDOS' AND monto <> 0.00");
                $qs->execute(['id' => $idDetalle]);
                if ((int)$qs->fetchColumn() > 0) throw new DomainException('Los registros SIN FONDOS deben conservar el monto cero en la consolidación de ' . self::NOMBRES_FUENTE[(int)$d['id_fuente_3']] . '.');
            }
            $totalA += $this->aCentavos((string)$a); $totalG += $this->aCentavos((string)$g);
        }
        if ($totalA !== $totalG) throw new DomainException('El total general de fondos recibidos debe coincidir con el total general usado.');
    }

    /** Valida el balance de cada categoría que pertenece al informe de origen revisado. */
    private function validarBalancePorOrigen(int $idDestino, int $idOrigen): void
    {
        $qDetalles = $this->conexion->prepare("SELECT id_detalle, id_fuente_3 FROM detalle_informe_3 WHERE id_informe = :origen ORDER BY id_fuente_3");
        $qDetalles->execute(['origen' => $idOrigen]);
        $detalles = $qDetalles->fetchAll(PDO::FETCH_ASSOC);
        if (count($detalles) !== 4) {
            throw new DomainException('El informe de origen #' . $idOrigen . ' no conserva las cuatro fuentes oficiales.');
        }

        $qAOrigen = $this->conexion->prepare("SELECT id_aporte, monto FROM aportes_informe_3 WHERE id_detalle = :detalle ORDER BY id_aporte");
        $qGOrigen = $this->conexion->prepare("SELECT id_gasto, descripcion, monto FROM gastos_informe_3 WHERE id_detalle = :detalle ORDER BY id_gasto");
        $qADestino = $this->conexion->prepare("SELECT a.id_aporte, a.monto FROM aportes_informe_3 a INNER JOIN detalle_informe_3 d ON d.id_detalle = a.id_detalle WHERE d.id_informe = :destino AND d.id_fuente_3 = :fuente AND a.id_aporte_origen = :origen_aporte");
        $qGDestino = $this->conexion->prepare("SELECT g.id_gasto, g.descripcion, g.monto FROM gastos_informe_3 g INNER JOIN detalle_informe_3 d ON d.id_detalle = g.id_detalle WHERE d.id_informe = :destino AND d.id_fuente_3 = :fuente AND g.id_gasto_origen = :origen_gasto");
        $qConteoAporteHuerfano = $this->conexion->prepare("SELECT COUNT(*) FROM aportes_informe_3 a INNER JOIN detalle_informe_3 d ON d.id_detalle = a.id_detalle WHERE d.id_informe = :destino AND d.id_fuente_3 = :fuente AND a.id_aporte_origen IS NULL");
        $qConteoGastoHuerfano = $this->conexion->prepare("SELECT COUNT(*) FROM gastos_informe_3 g INNER JOIN detalle_informe_3 d ON d.id_detalle = g.id_detalle WHERE d.id_informe = :destino AND d.id_fuente_3 = :fuente AND g.id_gasto_origen IS NULL");

        foreach ($detalles as $detalle) {
            $idDetalleOrigen = (int)$detalle['id_detalle'];
            $fuente = (int)$detalle['id_fuente_3'];
            if (!in_array($fuente, self::FUENTES_ESPERADAS, true)) {
                throw new DomainException('El informe de origen contiene una fuente no reconocida.');
            }

            $qAOrigen->execute(['detalle' => $idDetalleOrigen]);
            $aportesOrigen = $qAOrigen->fetchAll(PDO::FETCH_ASSOC);
            $qGOrigen->execute(['detalle' => $idDetalleOrigen]);
            $gastosOrigen = $qGOrigen->fetchAll(PDO::FETCH_ASSOC);

            $totalAportes = 0;
            $totalGastos = 0;
            foreach ($aportesOrigen as $aporte) {
                $qADestino->execute(['destino' => $idDestino, 'fuente' => $fuente, 'origen_aporte' => (int)$aporte['id_aporte']]);
                $copias = $qADestino->fetchAll(PDO::FETCH_ASSOC);
                if (count($copias) !== 1) {
                    throw new DomainException('La revisión del informe #' . $idOrigen . ' tiene aportes faltantes o duplicados en la consolidación.');
                }
                $totalAportes += $this->aCentavos((string)$copias[0]['monto']);
            }

            $gastosDestinoReales = [];
            foreach ($gastosOrigen as $gastoOrigen) {
                // La fila SIN FONDOS solo documenta que el origen no tuvo egresos.
                // Nunca debe tener una copia en el consolidado, porque puede coexistir
                // con aportes/gastos reales aportados por otros centros de la categoría.
                if ($this->esDescripcionSinFondos((string)$gastoOrigen['descripcion'])) {
                    if ($this->aCentavos((string)$gastoOrigen['monto']) !== 0) {
                        throw new DomainException('El informe de origen #' . $idOrigen . ' contiene un marcador SIN FONDOS con monto distinto de cero.');
                    }
                    continue;
                }
                $qGDestino->execute(['destino' => $idDestino, 'fuente' => $fuente, 'origen_gasto' => (int)$gastoOrigen['id_gasto']]);
                $copias = $qGDestino->fetchAll(PDO::FETCH_ASSOC);
                if (count($copias) !== 1) {
                    throw new DomainException('La revisión del informe #' . $idOrigen . ' tiene usos de fondos faltantes o duplicados en la consolidación.');
                }
                if ($this->esDescripcionSinFondos((string)$copias[0]['descripcion'])) {
                    throw new DomainException('Una fila SIN FONDOS no puede sustituir un uso real de fondos en ' . self::NOMBRES_FUENTE[$fuente] . '.');
                }
                $gastosDestinoReales[] = $copias[0];
                $totalGastos += $this->aCentavos((string)$copias[0]['monto']);
            }

            $qConteoAporteHuerfano->execute(['destino' => $idDestino, 'fuente' => $fuente]);
            if ((int)$qConteoAporteHuerfano->fetchColumn() > 0) {
                throw new DomainException('Hay aportes sin procedencia asignada en la consolidación.');
            }
            $qConteoGastoHuerfano->execute(['destino' => $idDestino, 'fuente' => $fuente]);
            if ((int)$qConteoGastoHuerfano->fetchColumn() > 0) {
                throw new DomainException('Hay usos de fondos sin procedencia asignada en la consolidación.');
            }

            if ($aportesOrigen === [] && $gastosDestinoReales !== []) {
                throw new DomainException('La fuente ' . self::NOMBRES_FUENTE[$fuente] . ' del informe #' . $idOrigen . ' no tiene aportes y no debe importar usos de fondos reales.');
            }
            if ($aportesOrigen !== [] && $gastosDestinoReales === []) {
                throw new DomainException('La fuente ' . self::NOMBRES_FUENTE[$fuente] . ' del informe #' . $idOrigen . ' tiene aportes, pero sus usos reales no aparecen en la consolidación.');
            }
            if ($totalAportes !== $totalGastos) {
                throw new DomainException('No se puede finalizar la revisión: la fuente ' . self::NOMBRES_FUENTE[$fuente] . ' del informe #' . $idOrigen . ' no está balanceada. Ajusta los campos necesarios y guarda los motivos.');
            }
        }
    }

    private function buscarAporteDeDestino(int $idAporte, int $idInforme): ?array
    {
        $q = $this->conexion->prepare("SELECT a.id_aporte, a.id_aporte_origen, a.fecha_recepcion, a.nombre_aportante, a.monto, d.id_fuente_3, d.id_informe FROM aportes_informe_3 a INNER JOIN detalle_informe_3 d ON d.id_detalle = a.id_detalle WHERE a.id_aporte = :id AND d.id_informe = :informe LIMIT 1");
        $q->execute(['id' => $idAporte, 'informe' => $idInforme]);
        $r = $q->fetch(PDO::FETCH_ASSOC); return $r ?: null;
    }

    private function buscarGastoDeDestino(int $idGasto, int $idInforme): ?array
    {
        $q = $this->conexion->prepare("SELECT g.id_gasto, g.id_gasto_origen, g.descripcion, g.monto, d.id_fuente_3, d.id_informe FROM gastos_informe_3 g INNER JOIN detalle_informe_3 d ON d.id_detalle = g.id_detalle WHERE g.id_gasto = :id AND d.id_informe = :informe LIMIT 1");
        $q->execute(['id' => $idGasto, 'informe' => $idInforme]);
        $r = $q->fetch(PDO::FETCH_ASSOC); return $r ?: null;
    }

    private function obtenerIdInformeOrigenAporte(int $idAporte): ?int
    {
        if ($idAporte < 1) return null;
        $q = $this->conexion->prepare("SELECT d.id_informe FROM aportes_informe_3 a INNER JOIN detalle_informe_3 d ON d.id_detalle = a.id_detalle WHERE a.id_aporte = :id LIMIT 1");
        $q->execute(['id' => $idAporte]); $v = $q->fetchColumn(); return $v === false ? null : (int)$v;
    }

    private function obtenerIdInformeOrigenGasto(int $idGasto): ?int
    {
        if ($idGasto < 1) return null;
        $q = $this->conexion->prepare("SELECT d.id_informe FROM gastos_informe_3 g INNER JOIN detalle_informe_3 d ON d.id_detalle = g.id_detalle WHERE g.id_gasto = :id LIMIT 1");
        $q->execute(['id' => $idGasto]); $v = $q->fetchColumn(); return $v === false ? null : (int)$v;
    }

    private function buscarRevision(int $idOrigen, int $idDestino, int $idAsignacion): ?array
    {
        $q = $this->conexion->prepare("SELECT id_revision_3, estado_revision FROM revisiones_informe_3 WHERE id_informe_origen = :origen AND id_informe_destino = :destino AND id_asignacion_revisor = :asignacion LIMIT 1");
        $q->execute(['origen' => $idOrigen, 'destino' => $idDestino, 'asignacion' => $idAsignacion]);
        $r = $q->fetch(PDO::FETCH_ASSOC); return $r ?: null;
    }

    private function actualizarAporte(int $idAporte, array $valores): void
    {
        if ($valores === []) return;
        $permitidos = ['fecha_recepcion', 'nombre_aportante', 'monto']; $sets = [];
        foreach ($valores as $c => $_) { if (!in_array($c, $permitidos, true)) throw new InvalidArgumentException('Campo de aporte no autorizado.'); $sets[] = $c . ' = :' . $c; }
        $valores['id'] = $idAporte;
        $q = $this->conexion->prepare('UPDATE aportes_informe_3 SET ' . implode(', ', $sets) . ' WHERE id_aporte = :id');
        $q->execute($valores);
    }

    private function actualizarGasto(int $idGasto, array $valores): void
    {
        if ($valores === []) return;
        $permitidos = ['descripcion', 'monto']; $sets = [];
        foreach ($valores as $c => $_) { if (!in_array($c, $permitidos, true)) throw new InvalidArgumentException('Campo de gasto no autorizado.'); $sets[] = $c . ' = :' . $c; }
        $valores['id'] = $idGasto;
        $q = $this->conexion->prepare('UPDATE gastos_informe_3 SET ' . implode(', ', $sets) . ' WHERE id_gasto = :id');
        $q->execute($valores);
    }

    private function insertarHistorialCambio(int $idRevision, ?int $idAporte, ?int $idGasto, string $campo, string $anterior, string $nuevo, string $motivo, int $idUsuario): void
    {
        $q = $this->conexion->prepare("
            INSERT INTO revisiones_detalle_informe_3
                (id_revision_3, id_aporte, id_gasto, campo_modificado, valor_anterior, valor_nuevo, motivo, id_usuario_revisor)
            VALUES (:revision, :aporte, :gasto, :campo, :anterior, :nuevo, :motivo, :usuario)
        ");
        $q->execute(['revision' => $idRevision, 'aporte' => $idAporte, 'gasto' => $idGasto, 'campo' => $campo, 'anterior' => $anterior, 'nuevo' => $nuevo, 'motivo' => $motivo, 'usuario' => $idUsuario]);
    }

    private function crearRelacionSiNoExiste(int $idOrigen, int $idDestino): void
    {
        $q = $this->conexion->prepare("SELECT COUNT(*) FROM relaciones_informes WHERE id_informe_origen = :origen AND id_informe_destino = :destino AND tipo_relacion = 'CONSOLIDACION'");
        $q->execute(['origen' => $idOrigen, 'destino' => $idDestino]);
        if ((int)$q->fetchColumn() === 0) {
            $ins = $this->conexion->prepare("INSERT INTO relaciones_informes (id_informe_origen, id_informe_destino, tipo_relacion) VALUES (:origen, :destino, 'CONSOLIDACION')");
            $ins->execute(['origen' => $idOrigen, 'destino' => $idDestino]);
        }
    }

    private function registrarMovimiento(int $idInforme, int $idUsuario, string $accion, ?string $anterior, ?string $nuevo, string $observacion): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $q = $this->conexion->prepare("SELECT id_flujo FROM flujo_tipos_informe WHERE id_tipo_informe = 3 AND (rol_origen = :rol1 OR rol_destino = :rol2) ORDER BY orden_paso ASC LIMIT 1");
        $q->execute(['rol1' => $ctx['id_rol'], 'rol2' => $ctx['id_rol']]);
        $idFlujoRaw = $q->fetchColumn();
        $idFlujo = $idFlujoRaw === false ? null : (int)$idFlujoRaw;
        $this->movimientos->registrar($idInforme, $idUsuario, $idFlujo, null, $accion, $anterior, $nuevo, $observacion);
    }

    private function nombreConsolidado(array $ctx): string
    {
        $territorio = match ((int)$ctx['id_rol']) {
            4 => (string)($ctx['nombre_estado'] ?? 'ESTADAL'),
            3 => (string)($ctx['nombre_region'] ?? 'REGIONAL'),
            2 => 'NACIONAL',
            default => 'INFORME',
        };
        return 'CONSOLIDADO ' . (function_exists('mb_strtoupper') ? mb_strtoupper((string)$ctx['nombre_rol'], 'UTF-8') : strtoupper((string)$ctx['nombre_rol'])) . ' — ' . (function_exists('mb_strtoupper') ? mb_strtoupper($territorio, 'UTF-8') : strtoupper($territorio));
    }

    /** Carga ancestros en lotes para que cada fila muestre al usuario/centro de origen y la ruta jerárquica. */
    private function cargarTrazabilidad(string $tipo, array $filasActuales): array
    {
        $campoId = $tipo === 'aporte' ? 'id_aporte' : 'id_gasto';
        $campoOrigen = $tipo === 'aporte' ? 'id_aporte_origen' : 'id_gasto_origen';
        $tabla = $tipo === 'aporte' ? 'aportes_informe_3' : 'gastos_informe_3';
        $ids = [];
        foreach ($filasActuales as $f) if (!empty($f[$campoOrigen])) $ids[] = (int)$f[$campoOrigen];
        $ids = array_values(array_unique($ids));
        $mapa = [];
        $profundidad = 0;
        while ($ids !== [] && $profundidad++ < 8) {
            $pendientes = array_values(array_diff($ids, array_keys($mapa)));
            if ($pendientes === []) break;
            $placeholders = implode(',', array_fill(0, count($pendientes), '?'));
            $sql = "SELECT x.{$campoId} AS id_fila, x.{$campoOrigen} AS id_origen, d.id_informe,
                           i.nombre_centro, i.id_asignacion_creador,
                           CONCAT(u.nombre, ' ', u.apellido) AS usuario,
                           r.nombre AS rol, e.nombre AS estado,
                           rg.nombre AS region
                    FROM {$tabla} x
                    INNER JOIN detalle_informe_3 d ON d.id_detalle = x.id_detalle
                    INNER JOIN informes i ON i.id_informe = d.id_informe
                    INNER JOIN asignaciones_usuarios a ON a.id_asignacion = i.id_asignacion_creador
                    INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                    INNER JOIN roles r ON r.id_rol = a.id_rol
                    LEFT JOIN estados e ON e.id_estado = a.id_estado
                    LEFT JOIN regiones rg ON rg.id_region = COALESCE(a.id_region, e.id_region)
                    WHERE x.{$campoId} IN ({$placeholders})";
            $q = $this->conexion->prepare($sql); $q->execute($pendientes);
            $next = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $r['id_fila'] = (int)$r['id_fila'];
                $r['id_origen'] = $r['id_origen'] === null ? null : (int)$r['id_origen'];
                $r['id_informe'] = (int)$r['id_informe'];
                $mapa[$r['id_fila']] = $r;
                if ($r['id_origen'] !== null) $next[] = $r['id_origen'];
            }
            $ids = array_values(array_unique($next));
        }
        $resultado = [];
        foreach ($filasActuales as $f) {
            $id = (int)$f[$campoId];
            $idOrigen = $f[$campoOrigen] === null ? null : (int)$f[$campoOrigen];
            if ($idOrigen === null) {
                $resultado[$id] = ['source_report_id' => null, 'origen_label' => 'Registro propio', 'ruta_origen' => ''];
                continue;
            }
            $ruta = []; $primero = $mapa[$idOrigen] ?? null; $cur = $idOrigen; $guard = 0;
            while (isset($mapa[$cur]) && $guard++ < 8) {
                $m = $mapa[$cur];
                $etiqueta = trim((string)($m['usuario'] ?? 'Usuario'));
                $territorio = trim((string)($m['estado'] ?: $m['region'] ?? ''));
                if ($territorio !== '') $etiqueta .= ' — ' . $territorio;
                $centro = trim((string)($m['nombre_centro'] ?? ''));
                if ($centro !== '') $etiqueta .= ' (' . $centro . ')';
                $ruta[] = $etiqueta;
                if ($m['id_origen'] === null) break;
                $cur = (int)$m['id_origen'];
            }
            $resultado[$id] = [
                'source_report_id' => $primero ? (int)$primero['id_informe'] : null,
                'origen_label' => $ruta !== [] ? $ruta[count($ruta) - 1] : 'Origen no disponible',
                'ruta_origen' => implode(' → ', array_reverse($ruta)),
            ];
        }
        return $resultado;
    }

    private function aCentavos(string $monto): int
    {
        $v = trim($monto);
        if ($v === '') return 0;
        if (str_contains($v, ',')) $v = str_replace(',', '.', $v);
        if (!preg_match('/^(-?\d+)(?:\.(\d{1,2}))?$/', $v, $m)) return (int)round((float)$v * 100);
        $enteros = (int)$m[1]; $dec = (int)str_pad($m[2] ?? '', 2, '0');
        return $enteros * 100 + ($enteros < 0 ? -$dec : $dec);
    }

    private function desdeCentavos(int $centavos): string
    {
        $signo = $centavos < 0 ? '-' : '';
        $absoluto = abs($centavos);
        return $signo . intdiv($absoluto, 100) . '.' . str_pad((string)($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }

    private function sumarMontos(array $filas): int
    {
        $total = 0;
        foreach ($filas as $f) $total += $this->aCentavos((string)($f['monto'] ?? '0'));
        return $total;
    }
}
