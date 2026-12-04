<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditoriaRepository;
use App\Repositories\MovimientoInformeRepository;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/** Lógica independiente del Informe 4: matriz de gastos por procedencia. */
final class Informe4GastosService
{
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

    /** Contexto actual derivado de la asignación activa del usuario. */
    public function contextoUsuario(int $idUsuario): array
    {
        $q = $this->conexion->prepare(<<<'SQL'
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
        SQL);
        $q->execute(['id_usuario' => $idUsuario]);
        $ctx = $q->fetch(PDO::FETCH_ASSOC);
        if (!$ctx) {
            throw new DomainException('Tu usuario no tiene una asignación activa para gestionar el Informe 4.');
        }
        $ctx['region_efectiva'] = (int)($ctx['id_region'] ?? $ctx['region_del_estado'] ?? 0);
        foreach (['id_asignacion', 'id_usuario', 'id_rol'] as $field) $ctx[$field] = (int)$ctx[$field];
        $ctx['id_estado'] = $ctx['id_estado'] === null ? null : (int)$ctx['id_estado'];
        if (!in_array($ctx['id_rol'], [2, 3], true)) {
            throw new DomainException('El Informe 4 está habilitado únicamente para Coordinación Regional y Coordinación Nacional.');
        }
        if ($ctx['id_rol'] === 3 && $ctx['region_efectiva'] < 1) {
            throw new DomainException('Tu asignación regional no tiene una región activa asociada.');
        }
        return $ctx;
    }

    public function listarPeriodos(): array
    {
        $q = $this->conexion->query(<<<'SQL'
            SELECT id_periodo, mes, anio, fecha_inicio, fecha_fin,
                   fecha_limite_regional, fecha_limite_nacional, estado_periodo
            FROM periodos_informes
            ORDER BY anio DESC, mes DESC
        SQL);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lista todos los informes del tipo 4 asociados a la asignación vigente.
     * La pantalla de Gastos utiliza este método para mostrar todos los períodos
     * en una sola tabla, sin selector de período.
     * Para Coordinación Nacional también devuelve todos los informes regionales
     * existentes que pueden requerir revisión.
     */
    public function datosListadoGeneral(int $idUsuario): array
    {
        $ctx = $this->contextoUsuario($idUsuario);

        $sqlPropios = <<<'SQL'
            SELECT
                i.id_informe,
                i.id_tipo_informe,
                i.id_periodo,
                i.id_asignacion_creador,
                i.estado_informe,
                i.fecha_creacion,
                i.fecha_envio,
                i.pais_equipo,
                p.mes,
                p.anio,
                p.estado_periodo,
                COALESCE(a.id_region, e.id_region) AS id_region,
                rg.nombre AS nombre_region,
                (SELECT COUNT(*)
                   FROM registros_informe_4 r
                  WHERE r.id_informe = i.id_informe) AS total_registros,
                (SELECT COUNT(DISTINCT r.id_fuente_4)
                   FROM registros_informe_4 r
                  WHERE r.id_informe = i.id_informe) AS total_fuentes,
                (SELECT COALESCE(SUM(d.monto), 0)
                   FROM registros_informe_4 r
                   INNER JOIN detalle_gastos_informe_4 d ON d.id_registro = r.id_registro
                  WHERE r.id_informe = i.id_informe) AS total_monto,
                (SELECT COUNT(*)
                   FROM relaciones_informes rel
                  WHERE rel.id_informe_destino = i.id_informe
                    AND rel.tipo_relacion = 'CONSOLIDACION') AS total_informes_relacionados
            FROM informes i
            INNER JOIN periodos_informes p ON p.id_periodo = i.id_periodo
            INNER JOIN asignaciones_usuarios a ON a.id_asignacion = i.id_asignacion_creador
            LEFT JOIN estados e ON e.id_estado = a.id_estado
            LEFT JOIN regiones rg ON rg.id_region = COALESCE(a.id_region, e.id_region)
            WHERE i.id_tipo_informe = 4
              AND i.id_asignacion_creador = :id_asignacion
            ORDER BY p.anio DESC, p.mes DESC, i.fecha_creacion DESC, i.id_informe DESC
        SQL;
        $qPropios = $this->conexion->prepare($sqlPropios);
        $qPropios->execute(['id_asignacion' => (int)$ctx['id_asignacion']]);
        $informes = $qPropios->fetchAll(PDO::FETCH_ASSOC);

        $informesRegionales = [];
        if ((int)$ctx['id_rol'] === 2) {
            $sqlRegionales = <<<'SQL'
                SELECT
                    i.id_informe,
                    i.id_periodo,
                    i.estado_informe,
                    i.fecha_creacion,
                    i.fecha_envio,
                    i.pais_equipo,
                    p.mes,
                    p.anio,
                    p.estado_periodo,
                    a.id_asignacion,
                    a.id_usuario,
                    COALESCE(a.id_region, e.id_region) AS id_region,
                    rg.nombre AS nombre_region,
                    u.nombre AS nombre_usuario,
                    u.apellido AS apellido_usuario,
                    COALESCE(rv.estado_revision, 'PENDIENTE') AS estado_revision,
                    rv.fecha_revision,
                    (SELECT COUNT(*)
                       FROM registros_informe_4 r
                      WHERE r.id_informe = i.id_informe) AS total_registros,
                    (SELECT COUNT(DISTINCT r.id_fuente_4)
                       FROM registros_informe_4 r
                      WHERE r.id_informe = i.id_informe) AS total_fuentes,
                    (SELECT COALESCE(SUM(d.monto), 0)
                       FROM registros_informe_4 r
                       INNER JOIN detalle_gastos_informe_4 d ON d.id_registro = r.id_registro
                      WHERE r.id_informe = i.id_informe) AS total_monto,
                    (SELECT COUNT(*)
                       FROM revisiones_detalle_informe_4 rd
                       WHERE rd.id_revision_4 = rv.id_revision_4) AS total_modificaciones
                FROM informes i
                INNER JOIN periodos_informes p ON p.id_periodo = i.id_periodo
                INNER JOIN asignaciones_usuarios a ON a.id_asignacion = i.id_asignacion_creador
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                LEFT JOIN estados e ON e.id_estado = a.id_estado
                LEFT JOIN regiones rg ON rg.id_region = COALESCE(a.id_region, e.id_region)
                LEFT JOIN revisiones_informe_4 rv ON rv.id_informe_origen = i.id_informe
                WHERE i.id_tipo_informe = 4
                  AND a.id_rol = 3
                ORDER BY p.anio DESC, p.mes DESC, i.fecha_creacion DESC, i.id_informe DESC
            SQL;
            $qRegionales = $this->conexion->query($sqlRegionales);
            $informesRegionales = $qRegionales->fetchAll(PDO::FETCH_ASSOC);
        }

        return [
            'contexto' => $ctx,
            'informes' => $informes,
            'informes_regionales' => $informesRegionales,
        ];
    }

    /** Datos de la pantalla principal según rol y periodo seleccionado. */
    public function datosListado(int $idUsuario, int $idPeriodo): array
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $periodos = $this->listarPeriodos();
        if ($idPeriodo < 1 && $periodos !== []) {
            $idPeriodo = (int)$periodos[0]['id_periodo'];
        }
        $periodo = null;
        foreach ($periodos as $p) {
            if ((int)$p['id_periodo'] === $idPeriodo) { $periodo = $p; break; }
        }
        $propios = [];
        $fuentesRegionales = [];
        $disponibilidad = null;
        $revisionCompleta = false;
        $consolidado = null;
        if ($periodo !== null) {
            $q = $this->conexion->prepare(<<<'SQL'
                SELECT i.id_informe, i.id_tipo_informe, i.id_periodo, i.id_asignacion_creador,
                       i.estado_informe, i.fecha_creacion, i.fecha_envio, i.pais_equipo,
                       p.mes, p.anio, p.estado_periodo
                FROM informes i
                INNER JOIN periodos_informes p ON p.id_periodo = i.id_periodo
                WHERE i.id_tipo_informe = 4
                  AND i.id_periodo = :id_periodo
                  AND i.id_asignacion_creador = :id_asignacion
                ORDER BY i.id_informe DESC
            SQL);
            $q->execute(['id_periodo' => $idPeriodo, 'id_asignacion' => $ctx['id_asignacion']]);
            $propios = $q->fetchAll(PDO::FETCH_ASSOC);
            if ($ctx['id_rol'] === 2) {
                $disponibilidad = $this->evaluarDisponibilidadSegura($idPeriodo, $idUsuario);
                $fuentesRegionales = $this->listarFuentesRegionales($idPeriodo);
                $revisionCompleta = $fuentesRegionales !== [];
                foreach ($fuentesRegionales as $f) {
                    if (($f['estado_informe'] ?? null) !== 'ENVIADO' || ($f['estado_revision'] ?? null) !== 'REVISADO') {
                        $revisionCompleta = false;
                        break;
                    }
                }
                $consolidado = $propios[0] ?? null;
            }
        }
        $existente = $propios[0] ?? null;
        $puedeCrearRegional = $ctx['id_rol'] === 3
            && $periodo !== null
            && $existente === null
            && ($periodo['estado_periodo'] ?? '') === 'ABIERTO';
        $puedeCrearNacional = $ctx['id_rol'] === 2
            && $periodo !== null
            && $existente === null
            && ($periodo['estado_periodo'] ?? '') === 'ABIERTO'
            && (bool)($disponibilidad['disponible'] ?? false)
            && $revisionCompleta;
        return [
            'contexto' => $ctx,
            'periodos' => $periodos,
            'id_periodo_seleccionado' => $idPeriodo,
            'periodo_seleccionado' => $periodo,
            'informes' => $propios,
            'informe_propio' => $existente,
            'fuentes_regionales' => $fuentesRegionales,
            'disponibilidad' => $disponibilidad,
            'revision_completa' => $revisionCompleta,
            'puede_crear_regional' => $puedeCrearRegional,
            'puede_crear_nacional' => $puedeCrearNacional,
            'consolidado' => $consolidado,
        ];
    }

    /** Crea un borrador regional. */
    public function crearRegional(int $idUsuario, int $idPeriodo, ?string $paisEquipo = null): int
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 3) throw new DomainException('Solo Coordinación Regional puede crear el Informe 4 inicial.');
        $this->reglasPeriodo->validarPeriodoParaInforme($idPeriodo, 3);
        $this->validarFlujo();
        // La creación solo registra el borrador. País/Equipo se captura después,
        // al pulsar Continuar y abrir la pantalla de datos generales.
        $paisEquipo = $this->normalizarTextoOpcional($paisEquipo, 100, 'País/equipo');
        $this->validarCatalogos();

        try {
            $this->conexion->beginTransaction();
            $lock = $this->conexion->prepare('SELECT id_asignacion FROM asignaciones_usuarios WHERE id_asignacion = :asignacion AND id_usuario = :usuario AND activo = 1 FOR UPDATE');
            $lock->execute(['asignacion' => $ctx['id_asignacion'], 'usuario' => $idUsuario]);
            if (!$lock->fetchColumn()) throw new DomainException('La asignación regional ya no está activa. Actualiza la sesión e inténtalo de nuevo.');
            if ($this->buscarInformeDeAsignacion($idPeriodo, (int)$ctx['id_asignacion'])) {
                throw new DomainException('Ya existe un Informe 4 para esta asignación y período. Abre el borrador existente.');
            }
            $q = $this->conexion->prepare("INSERT INTO informes (id_tipo_informe,id_periodo,id_asignacion_creador,estado_informe,pais_equipo) VALUES (4,:periodo,:asignacion,'BORRADOR',:pais)");
            $q->execute(['periodo' => $idPeriodo, 'asignacion' => $ctx['id_asignacion'], 'pais' => $paisEquipo]);
            $idInforme = (int)$this->conexion->lastInsertId();
            $this->registrarMovimiento($idInforme, $idUsuario, 'CREAR_I4_REGIONAL', null, 'BORRADOR', 'Creación del borrador regional del Informe 4.');
            $this->auditoria->registrar($idUsuario, 'CREAR_INFORME_4', 'informes', $idInforme, null,
                ['id_tipo_informe' => 4, 'id_periodo' => $idPeriodo, 'id_asignacion_creador' => $ctx['id_asignacion'], 'pais_equipo' => $paisEquipo],
                'Coordinación Regional creó el borrador del Informe 4.');
            $this->conexion->commit();
            return $idInforme;
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Ya existe un Informe 4 para esta asignación y período.', 0, $e);
            }
            throw $e;
        }
    }

    /** Registra País/Equipo antes de permitir la captura de las fuentes del Informe 4. */
    public function guardarDatosGenerales(int $idInforme, int $idUsuario, string $paisEquipo): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $rol = (int)$ctx['id_rol'];
        if (!in_array($rol, [2, 3], true)) {
            throw new DomainException('Solo Coordinación Regional o Nacional puede completar los datos generales del Informe 4.');
        }

        $paisEquipo = $this->normalizarTextoObligatorio($paisEquipo, 100, 'País/equipo');
        $informe = $this->buscarInformeParaActualizar($idInforme, (int)$ctx['id_asignacion'], $rol);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], $rol);

        if (trim((string)($informe['pais_equipo'] ?? '')) !== '') {
            throw new DomainException('Los datos generales de este informe ya fueron registrados.');
        }

        try {
            $this->conexion->beginTransaction();
            $lock = $this->conexion->prepare(
                'SELECT pais_equipo,estado_informe FROM informes WHERE id_informe=:informe AND id_asignacion_creador=:asignacion AND id_tipo_informe=4 FOR UPDATE'
            );
            $lock->execute(['informe' => $idInforme, 'asignacion' => $ctx['id_asignacion']]);
            $actual = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$actual || ($actual['estado_informe'] ?? '') !== 'BORRADOR') {
                throw new DomainException('El informe ya no está disponible para completar sus datos generales.');
            }
            if (trim((string)($actual['pais_equipo'] ?? '')) !== '') {
                throw new DomainException('Los datos generales de este informe ya fueron registrados.');
            }

            $update = $this->conexion->prepare(
                'UPDATE informes SET pais_equipo=:pais WHERE id_informe=:informe AND id_asignacion_creador=:asignacion AND id_tipo_informe=4 AND estado_informe=\'BORRADOR\''
            );
            $update->execute(['pais' => $paisEquipo, 'informe' => $idInforme, 'asignacion' => $ctx['id_asignacion']]);
            if ($update->rowCount() !== 1) {
                throw new DomainException('No se pudo guardar País/Equipo. Recarga el informe e inténtalo nuevamente.');
            }

            $this->registrarMovimiento(
                $idInforme,
                $idUsuario,
                'DATOS_GENERALES_I4',
                null,
                $paisEquipo,
                'Registro de País/Equipo antes de iniciar la captura de la Matriz de gastos.'
            );
            $this->auditoria->registrar(
                $idUsuario,
                'GUARDAR_DATOS_GENERALES_INFORME_4',
                'informes',
                $idInforme,
                null,
                ['pais_equipo' => $paisEquipo],
                'Se registró País/Equipo del Informe 4 antes de completar las fuentes de gastos.'
            );
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /** Obtiene informe propio, categorías por fuente y registros detallados. */
    public function detalleAutorizado(int $idInforme, int $idUsuario): array
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $informe = $this->buscarInforme($idInforme);
        if (!$informe || (int)$informe['id_tipo_informe'] !== 4) throw new DomainException('El Informe 4 solicitado no existe.');
        if ((int)$informe['id_asignacion_creador'] !== (int)$ctx['id_asignacion']) {
            throw new DomainException('No tienes permiso para abrir este informe desde tu asignación actual.');
        }
        if ($ctx['id_rol'] === 3 && (int)$informe['rol_creador'] !== 3) throw new DomainException('El ámbito del informe no corresponde a Coordinación Regional.');
        if ($ctx['id_rol'] === 2 && (int)$informe['rol_creador'] !== 2) throw new DomainException('El informe nacional no corresponde a tu asignación actual.');
        $fuentes = $this->cargarFuentesConRegistros($idInforme, $ctx['id_rol'] === 2);
        $periodo = $this->buscarPeriodo((int)$informe['id_periodo']);
        return [
            'contexto' => $ctx,
            'informe' => $informe,
            'periodo' => $periodo,
            'fuentes' => $fuentes,
            'puede_editar' => $ctx['id_rol'] === 3 && $informe['estado_informe'] === 'BORRADOR'
                && ($periodo['estado_periodo'] ?? '') === 'ABIERTO',
            'puede_editar_nacional' => $ctx['id_rol'] === 2 && (int)$informe['rol_creador'] === 2
                && $informe['estado_informe'] === 'BORRADOR'
                && ($periodo['estado_periodo'] ?? '') === 'ABIERTO',
            'es_nacional' => $ctx['id_rol'] === 2,
        ];
    }

    /** Guarda el formulario de origen regional: validación servidor y reemplazo transaccional controlado. */
    public function guardarRegional(int $idInforme, int $idUsuario, mixed $registrosPost, mixed $montosPost): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 3) throw new DomainException('Solo Coordinación Regional puede editar los datos originales del Informe 4.');
        if (!is_array($registrosPost) || !is_array($montosPost)) throw new InvalidArgumentException('El formulario contiene una estructura de datos no válida.');
        $informe = $this->buscarInformeParaActualizar($idInforme, (int)$ctx['id_asignacion'], 3);
        $this->validarPaisEquipoRegistrado($informe);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], 3);
        $mapaCampos = $this->camposPorFuente();
        $normalizados = $this->normalizarRegistros($registrosPost, $montosPost, $mapaCampos);

        try {
            $this->conexion->beginTransaction();
            $lock = $this->conexion->prepare("SELECT estado_informe FROM informes WHERE id_informe = :id_informe AND id_asignacion_creador = :asignacion AND id_tipo_informe = 4 FOR UPDATE");
            $lock->execute(['id_informe' => $idInforme, 'asignacion' => $ctx['id_asignacion']]);
            if ($lock->fetchColumn() !== 'BORRADOR') throw new DomainException('El informe dejó de estar en borrador. Recarga la página antes de continuar.');
            $q = $this->conexion->prepare('SELECT COUNT(*) FROM relaciones_informes WHERE id_informe_origen = :id_o OR id_informe_destino = :id_d');
            $q->execute(['id_o' => $idInforme, 'id_d' => $idInforme]);
            if ((int)$q->fetchColumn() > 0) throw new DomainException('El informe ya está vinculado a una consolidación y no puede reemplazarse como borrador regional.');

            $delDetails = $this->conexion->prepare('DELETE d FROM detalle_gastos_informe_4 d INNER JOIN registros_informe_4 r ON r.id_registro = d.id_registro WHERE r.id_informe = :id_informe');
            $delDetails->execute(['id_informe' => $idInforme]);
            $delRecords = $this->conexion->prepare('DELETE FROM registros_informe_4 WHERE id_informe = :id_informe');
            $delRecords->execute(['id_informe' => $idInforme]);

            $insertRecord = $this->conexion->prepare('INSERT INTO registros_informe_4 (id_informe,id_fuente_4,numero,nombre_procedencia) VALUES (:informe,:fuente,:numero,:nombre)');
            $insertDetail = $this->conexion->prepare('INSERT INTO detalle_gastos_informe_4 (id_registro,id_categoria_gasto,monto,monto_calculado,monto_final) VALUES (:registro,:categoria,:monto,NULL,NULL)');
            foreach ($normalizados as $idFuente => $rows) {
                $numero = 0;
                foreach ($rows as $row) {
                    $numero++;
                    $insertRecord->execute(['informe' => $idInforme, 'fuente' => $idFuente, 'numero' => $numero, 'nombre' => $row['nombre']]);
                    $idRegistro = (int)$this->conexion->lastInsertId();
                    foreach ($row['montos'] as $idCampo => $valor) {
                        $categoria = $mapaCampos[$idFuente][$idCampo];
                        $insertDetail->execute([
                            'registro' => $idRegistro,
                            'categoria' => $categoria['id_categoria_gasto'],
                            'monto' => $valor,
                        ]);
                    }
                }
            }
            $this->registrarMovimiento($idInforme, $idUsuario, 'GUARDAR_I4_REGIONAL', 'BORRADOR', 'BORRADOR', 'Guardado de registros y gastos regionales del Informe 4.');
            $this->auditoria->registrar($idUsuario, 'GUARDAR_INFORME_4', 'informes', $idInforme,
                null, ['filas' => array_sum(array_map('count', $normalizados))], 'Guardado del detalle regional de gastos.');
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /**
     * Guarda filas adicionales propias de Coordinación Nacional y actualiza únicamente
     * sus filas nacionales mientras el consolidado siga en borrador.
     * Las filas copiadas de regiones nunca pueden alterarse desde este método.
     */
    public function guardarFilasNacionales(
        int $idInforme,
        int $idUsuario,
        mixed $registrosNuevosPost,
        mixed $montosNuevosPost,
        mixed $filasExistentesPost,
        mixed $montosExistentesPost,
        mixed $motivosNombrePost,
        mixed $motivosMontoPost
    ): array {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 2) {
            throw new DomainException('Solo Coordinación Nacional puede agregar filas nacionales al consolidado.');
        }
        foreach ([
            'registros adicionales' => $registrosNuevosPost,
            'montos adicionales' => $montosNuevosPost,
        ] as $etiqueta => $valor) {
            if (!is_array($valor)) throw new InvalidArgumentException('La estructura de ' . $etiqueta . ' no es válida.');
        }
        $filasExistentesPost = is_array($filasExistentesPost) ? $filasExistentesPost : [];
        $montosExistentesPost = is_array($montosExistentesPost) ? $montosExistentesPost : [];
        $motivosNombrePost = is_array($motivosNombrePost) ? $motivosNombrePost : [];
        $motivosMontoPost = is_array($motivosMontoPost) ? $motivosMontoPost : [];

        $informe = $this->buscarInformeParaActualizar($idInforme, (int)$ctx['id_asignacion'], 2);
        $this->validarPaisEquipoRegistrado($informe);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], 2);
        if (($informe['estado_informe'] ?? '') !== 'BORRADOR') {
            throw new DomainException('El consolidado nacional ya fue enviado y no admite cambios.');
        }
        $mapaCampos = $this->camposPorFuente();
        $nuevasFilas = $this->normalizarRegistros($registrosNuevosPost, $montosNuevosPost, $mapaCampos);

        $nuevasAgregadas = 0;
        $cambiosGuardados = 0;
        try {
            $this->conexion->beginTransaction();
            $lockInforme = $this->conexion->prepare("SELECT estado_informe FROM informes WHERE id_informe=:informe AND id_tipo_informe=4 AND id_asignacion_creador=:asignacion FOR UPDATE");
            $lockInforme->execute(['informe' => $idInforme, 'asignacion' => $ctx['id_asignacion']]);
            if ($lockInforme->fetchColumn() !== 'BORRADOR') {
                throw new DomainException('El consolidado dejó de estar en borrador. Recarga la página.');
            }

            $rel = $this->conexion->prepare("SELECT COUNT(*) FROM relaciones_informes WHERE id_informe_destino=:destino AND tipo_relacion='CONSOLIDACION'");
            $rel->execute(['destino' => $idInforme]);
            if ((int)$rel->fetchColumn() < 1) {
                throw new DomainException('No se puede agregar una fila nacional a un informe que no tenga consolidación regional.');
            }

            $q = $this->conexion->prepare(<<<'SQL'
                SELECT r.id_registro,r.id_fuente_4,r.numero,r.nombre_procedencia,
                       d.id_detalle_gasto,d.id_categoria_gasto,d.monto,d.monto_calculado,d.monto_final
                FROM registros_informe_4 r
                INNER JOIN detalle_gastos_informe_4 d ON d.id_registro=r.id_registro
                WHERE r.id_informe=:informe AND r.es_fila_nacional=1
                ORDER BY r.id_fuente_4,r.numero,d.id_categoria_gasto
                FOR UPDATE
            SQL);
            $q->execute(['informe' => $idInforme]);
            $propias = [];
            $detallePropio = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $idRegistro = (int)$row['id_registro'];
                $idDetalle = (int)$row['id_detalle_gasto'];
                if (!isset($propias[$idRegistro])) {
                    $propias[$idRegistro] = [
                        'id_fuente_4' => (int)$row['id_fuente_4'],
                        'numero' => (int)$row['numero'],
                        'nombre' => (string)$row['nombre_procedencia'],
                    ];
                }
                $detallePropio[$idDetalle] = [
                    'id_registro' => $idRegistro,
                    'id_categoria_gasto' => (int)$row['id_categoria_gasto'],
                    'actual' => (string)($row['monto_final'] ?? $row['monto_calculado'] ?? $row['monto']),
                ];
            }

            $historial = $this->conexion->prepare(<<<'SQL'
                INSERT INTO historial_ediciones_nacionales_informe_4
                    (id_informe,id_registro,id_detalle_gasto,campo_modificado,valor_anterior,valor_nuevo,motivo,id_usuario)
                VALUES (:informe,:registro,:detalle,:campo,:anterior,:nuevo,:motivo,:usuario)
            SQL);

            foreach ($filasExistentesPost as $idRegistroRaw => $rowPost) {
                $idRegistro = filter_var($idRegistroRaw, FILTER_VALIDATE_INT);
                if ($idRegistro === false || $idRegistro < 1 || !isset($propias[$idRegistro])) {
                    throw new InvalidArgumentException('Intentaste modificar una fila que no fue agregada por Coordinación Nacional.');
                }
                if (!is_array($rowPost)) throw new InvalidArgumentException('Una fila nacional editable tiene estructura inválida.');
                $nombreRaw = $rowPost['nombre_procedencia'] ?? null;
                if (!is_string($nombreRaw)) throw new InvalidArgumentException('El nombre de la fila nacional no es válido.');
                $nombreNuevo = trim($nombreRaw);
                if ($nombreNuevo === '' || $this->longitudTexto($nombreNuevo) > 255) {
                    throw new InvalidArgumentException('Las filas nacionales guardadas deben tener una procedencia de entre 1 y 255 caracteres.');
                }
                $nombreAnterior = $propias[$idRegistro]['nombre'];
                if ($nombreNuevo !== $nombreAnterior) {
                    $motivo = trim((string)($motivosNombrePost[$idRegistro] ?? ''));
                    if ($motivo === '') throw new InvalidArgumentException('Indica el motivo para corregir el nombre de la fila nacional #' . $idRegistro . '.');
                    if ($this->longitudTexto($motivo) > 4000) throw new InvalidArgumentException('El motivo de una corrección supera el máximo permitido.');
                    $up = $this->conexion->prepare('UPDATE registros_informe_4 SET nombre_procedencia=:nombre WHERE id_registro=:registro AND id_informe=:informe AND es_fila_nacional=1');
                    $up->execute(['nombre' => $nombreNuevo, 'registro' => $idRegistro, 'informe' => $idInforme]);
                    $historial->execute(['informe' => $idInforme, 'registro' => $idRegistro, 'detalle' => null, 'campo' => 'nombre_procedencia', 'anterior' => $nombreAnterior, 'nuevo' => $nombreNuevo, 'motivo' => $motivo, 'usuario' => $idUsuario]);
                    $this->auditoria->registrar($idUsuario, 'CORREGIR_FILA_NACIONAL_I4', 'registros_informe_4', $idRegistro,
                        ['nombre_procedencia' => $nombreAnterior], ['nombre_procedencia' => $nombreNuevo], 'Corrección de procedencia propia del consolidado nacional del Informe 4. Motivo: ' . $motivo);
                    $cambiosGuardados++;
                }
            }

            foreach ($montosExistentesPost as $idDetalleRaw => $rawMonto) {
                $idDetalle = filter_var($idDetalleRaw, FILTER_VALIDATE_INT);
                if ($idDetalle === false || $idDetalle < 1 || !isset($detallePropio[$idDetalle])) {
                    throw new InvalidArgumentException('Intentaste modificar un monto que no pertenece a una fila agregada por Coordinación Nacional.');
                }
                $nuevoMonto = $this->normalizarMonto($rawMonto, true);
                $actual = $detallePropio[$idDetalle]['actual'];
                if ($this->aCentavos($nuevoMonto) === $this->aCentavos($actual)) continue;
                $motivo = trim((string)($motivosMontoPost[$idDetalle] ?? ''));
                if ($motivo === '') throw new InvalidArgumentException('Indica el motivo para modificar el monto de la fila nacional #' . $detallePropio[$idDetalle]['id_registro'] . '.');
                if ($this->longitudTexto($motivo) > 4000) throw new InvalidArgumentException('El motivo de una corrección supera el máximo permitido.');
                $up = $this->conexion->prepare('UPDATE detalle_gastos_informe_4 SET monto_final=:monto WHERE id_detalle_gasto=:detalle AND id_registro=:registro');
                $up->execute(['monto' => $nuevoMonto, 'detalle' => $idDetalle, 'registro' => $detallePropio[$idDetalle]['id_registro']]);
                $historial->execute(['informe' => $idInforme, 'registro' => $detallePropio[$idDetalle]['id_registro'], 'detalle' => $idDetalle, 'campo' => 'monto', 'anterior' => $actual, 'nuevo' => $nuevoMonto, 'motivo' => $motivo, 'usuario' => $idUsuario]);
                $this->auditoria->registrar($idUsuario, 'CORREGIR_MONTO_FILA_NACIONAL_I4', 'detalle_gastos_informe_4', $idDetalle,
                    ['monto_efectivo' => $actual], ['monto_efectivo' => $nuevoMonto], 'Corrección de monto en fila propia del consolidado nacional del Informe 4. Motivo: ' . $motivo);
                $cambiosGuardados++;
            }

            $insertRecord = $this->conexion->prepare('INSERT INTO registros_informe_4 (id_informe,id_fuente_4,numero,nombre_procedencia,es_fila_nacional) VALUES (:informe,:fuente,:numero,:nombre,1)');
            $insertDetail = $this->conexion->prepare('INSERT INTO detalle_gastos_informe_4 (id_registro,id_categoria_gasto,monto,monto_calculado,monto_final) VALUES (:registro,:categoria,:monto,NULL,NULL)');
            foreach ($nuevasFilas as $idFuente => $rows) {
                $numeroQ = $this->conexion->prepare('SELECT COALESCE(MAX(numero),0) FROM registros_informe_4 WHERE id_informe=:informe AND id_fuente_4=:fuente');
                $numeroQ->execute(['informe' => $idInforme, 'fuente' => $idFuente]);
                $numero = (int)$numeroQ->fetchColumn();
                foreach ($rows as $row) {
                    $numero++;
                    $insertRecord->execute(['informe' => $idInforme, 'fuente' => $idFuente, 'numero' => $numero, 'nombre' => $row['nombre']]);
                    $idRegistroNuevo = (int)$this->conexion->lastInsertId();
                    foreach ($row['montos'] as $idCategoria => $monto) {
                        if (!isset($mapaCampos[$idFuente][$idCategoria])) throw new InvalidArgumentException('La fila nacional contiene una categoría de gasto no autorizada.');
                        $insertDetail->execute(['registro' => $idRegistroNuevo, 'categoria' => $mapaCampos[$idFuente][$idCategoria]['id_categoria_gasto'], 'monto' => $monto]);
                    }
                    $this->auditoria->registrar($idUsuario, 'AGREGAR_FILA_NACIONAL_I4', 'registros_informe_4', $idRegistroNuevo, null,
                        ['id_informe' => $idInforme, 'id_fuente_4' => $idFuente, 'numero' => $numero, 'nombre_procedencia' => $row['nombre'], 'es_fila_nacional' => 1, 'montos' => $row['montos']],
                        'Coordinación Nacional agregó una fila al consolidado del Informe 4.');
                    $nuevasAgregadas++;
                }
            }

            if ($nuevasAgregadas > 0 || $cambiosGuardados > 0) {
                $detalleEvento = sprintf('Filas nacionales agregadas: %d. Campos nacionales modificados: %d.', $nuevasAgregadas, $cambiosGuardados);
                $this->registrarMovimiento($idInforme, $idUsuario, 'GUARDAR_FILAS_NACIONALES_I4', 'BORRADOR', 'BORRADOR', $detalleEvento);
                $this->auditoria->registrar($idUsuario, 'GUARDAR_FILAS_NACIONALES_I4', 'informes', $idInforme, null,
                    ['filas_agregadas' => $nuevasAgregadas, 'campos_modificados' => $cambiosGuardados], $detalleEvento);
            }
            $this->conexion->commit();
            return ['filas_agregadas' => $nuevasAgregadas, 'campos_modificados' => $cambiosGuardados];
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    public function enviarRegional(int $idInforme, int $idUsuario): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 3) throw new DomainException('Solo Coordinación Regional puede enviar este informe.');
        $informe = $this->buscarInformeParaActualizar($idInforme, (int)$ctx['id_asignacion'], 3);
        $this->validarPaisEquipoRegistrado($informe);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], 3);
        $this->validarRegistrosCompletos($idInforme);
        try {
            $this->conexion->beginTransaction();
            $q = $this->conexion->prepare("UPDATE informes SET estado_informe='ENVIADO', fecha_envio=CURRENT_TIMESTAMP WHERE id_informe=:id_informe AND id_asignacion_creador=:asignacion AND id_tipo_informe=4 AND estado_informe='BORRADOR'");
            $q->execute(['id_informe' => $idInforme, 'asignacion' => $ctx['id_asignacion']]);
            if ($q->rowCount() !== 1) throw new DomainException('El informe ya fue enviado o dejó de ser editable.');
            $this->registrarMovimiento($idInforme, $idUsuario, 'ENVIAR_I4_REGIONAL', 'BORRADOR', 'ENVIADO', 'Envío del Informe 4 regional.');
            $this->auditoria->registrar($idUsuario, 'ENVIAR_INFORME_4', 'informes', $idInforme,
                ['estado_informe' => 'BORRADOR'], ['estado_informe' => 'ENVIADO'], 'Coordinación Regional envió el Informe 4.');
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /** Vista nacional de una región: devuelve valores originales más las capas de corrección. */
    public function datosRevisionOrigen(int $idInformeOrigen, int $idUsuario): array
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 2) throw new DomainException('Solo Coordinación Nacional puede revisar los informes regionales.');
        $informe = $this->buscarInforme($idInformeOrigen);
        if (!$informe || (int)$informe['id_tipo_informe'] !== 4 || (int)$informe['rol_creador'] !== 3) {
            throw new DomainException('El informe regional que intentas revisar no existe.');
        }
        if ($informe['estado_informe'] !== 'ENVIADO') throw new DomainException('Solo se pueden revisar informes regionales enviados.');
        $periodo = $this->buscarPeriodo((int)$informe['id_periodo']);
        $q = $this->conexion->prepare('SELECT id_revision_4,id_informe_origen,id_usuario_revisor,estado_revision,huella_origen,fecha_creacion,fecha_revision FROM revisiones_informe_4 WHERE id_informe_origen=:informe LIMIT 1');
        $q->execute(['informe' => $idInformeOrigen]);
        $revision = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        $fuentes = $this->cargarFuentesConRegistros($idInformeOrigen, false);
        $cambios = [];
        if ($revision) {
            $cq = $this->conexion->prepare('SELECT id_registro,id_detalle_gasto,campo_modificado,valor_nuevo FROM revisiones_detalle_informe_4 WHERE id_revision_4=:revision ORDER BY id_revision_detalle_4 ASC');
            $cq->execute(['revision' => $revision['id_revision_4']]);
            foreach ($cq->fetchAll(PDO::FETCH_ASSOC) as $c) {
                if ($c['campo_modificado'] === 'nombre_procedencia' && $c['id_registro'] !== null) {
                    $cambios['nombre'][(int)$c['id_registro']] = (string)$c['valor_nuevo'];
                } elseif ($c['campo_modificado'] === 'monto' && $c['id_detalle_gasto'] !== null) {
                    $cambios['monto'][(int)$c['id_detalle_gasto']] = (string)$c['valor_nuevo'];
                }
            }
        }
        foreach ($fuentes as &$fuente) {
            foreach ($fuente['registros'] as &$registro) {
                $idRegistro = (int)$registro['id_registro'];
                if (isset($cambios['nombre'][$idRegistro])) $registro['nombre_efectivo'] = $cambios['nombre'][$idRegistro];
                else $registro['nombre_efectivo'] = $registro['nombre_procedencia'];
                foreach ($registro['detalles'] as &$detalle) {
                    $idDetalle = (int)$detalle['id_detalle_gasto'];
                    $detalle['monto_efectivo'] = $cambios['monto'][$idDetalle] ?? (string)$detalle['monto'];
                }
                unset($detalle);
            }
            unset($registro);
        }
        unset($fuente);
        return [
            'contexto' => $ctx,
            'informe' => $informe,
            'periodo' => $periodo,
            'fuentes' => $fuentes,
            'revision' => $revision,
            'hash_actual' => $this->huellaOrigen($idInformeOrigen),
            'puede_editar_revision' => ($periodo['estado_periodo'] ?? '') === 'ABIERTO' && (!$revision || $revision['estado_revision'] === 'PENDIENTE'),
            'es_revision' => true,
        ];
    }

    public function guardarRevision(int $idInformeOrigen, int $idUsuario, mixed $nombresPost, mixed $montosPost, mixed $motivosNombrePost, mixed $motivosMontoPost): int
    {
        if (!is_array($nombresPost) || !is_array($montosPost) || !is_array($motivosNombrePost) || !is_array($motivosMontoPost)) {
            throw new InvalidArgumentException('El formulario de revisión tiene una estructura no válida.');
        }
        $data = $this->datosRevisionOrigen($idInformeOrigen, $idUsuario);
        if (!$data['puede_editar_revision']) throw new DomainException('La revisión ya está cerrada o el período no permite editar.');
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$data['informe']['id_periodo'], 2);
        $revision = $data['revision'];
        $hash = (string)$data['hash_actual'];
        if ($revision && !hash_equals((string)$revision['huella_origen'], $hash)) {
            throw new DomainException('El informe de origen cambió después de abrirse la revisión. Recarga los datos antes de corregirlo.');
        }
        $registroIndex = [];
        $detalleIndex = [];
        foreach ($data['fuentes'] as $fuente) foreach ($fuente['registros'] as $registro) {
            $registroIndex[(int)$registro['id_registro']] = $registro;
            foreach ($registro['detalles'] as $detalle) $detalleIndex[(int)$detalle['id_detalle_gasto']] = ['registro' => (int)$registro['id_registro'], 'detalle' => $detalle];
        }
        $cambiosPropuestos = [];
        foreach ($registroIndex as $idRegistro => $registro) {
            $nuevoNombre = trim((string)($nombresPost[$idRegistro] ?? $registro['nombre_efectivo']));
            if ($this->longitudTexto($nuevoNombre) > 255) throw new InvalidArgumentException('La procedencia no puede superar 255 caracteres.');
            if ($nuevoNombre === '') throw new InvalidArgumentException('La procedencia no puede quedar vacía.');
            $anterior = (string)$registro['nombre_efectivo'];
            if ($nuevoNombre !== $anterior) {
                $motivo = $this->validarMotivo($motivosNombrePost[$idRegistro] ?? '');
                $cambiosPropuestos[] = ['tipo' => 'nombre', 'id_registro' => $idRegistro, 'id_detalle' => null, 'campo' => 'nombre_procedencia', 'anterior' => $anterior, 'nuevo' => $nuevoNombre, 'motivo' => $motivo];
            }
        }
        foreach ($detalleIndex as $idDetalle => $ref) {
            $nuevoMonto = $this->normalizarMonto($montosPost[$idDetalle] ?? $ref['detalle']['monto_efectivo']);
            $anterior = $this->normalizarMonto($ref['detalle']['monto_efectivo']);
            if ($nuevoMonto !== $anterior) {
                $motivo = $this->validarMotivo($motivosMontoPost[$idDetalle] ?? '');
                $cambiosPropuestos[] = ['tipo' => 'monto', 'id_registro' => $ref['registro'], 'id_detalle' => $idDetalle, 'campo' => 'monto', 'anterior' => $anterior, 'nuevo' => $nuevoMonto, 'motivo' => $motivo];
            }
        }
        try {
            $this->conexion->beginTransaction();
            if (!$revision) {
                $q = $this->conexion->prepare("INSERT INTO revisiones_informe_4 (id_informe_origen,id_usuario_revisor,estado_revision,huella_origen) VALUES (:origen,:usuario,'PENDIENTE',:huella)");
                $q->execute(['origen' => $idInformeOrigen, 'usuario' => $idUsuario, 'huella' => $hash]);
                $idRevision = (int)$this->conexion->lastInsertId();
            } else {
                $idRevision = (int)$revision['id_revision_4'];
                $lock = $this->conexion->prepare("SELECT estado_revision,huella_origen FROM revisiones_informe_4 WHERE id_revision_4=:id_revision FOR UPDATE");
                $lock->execute(['id_revision' => $idRevision]);
                $estado = $lock->fetch(PDO::FETCH_ASSOC);
                if (!$estado || $estado['estado_revision'] !== 'PENDIENTE' || !hash_equals((string)$estado['huella_origen'], $hash)) {
                    throw new DomainException('La revisión se modificó en otra sesión o ya se cerró. Recarga la página.');
                }
                $up = $this->conexion->prepare('UPDATE revisiones_informe_4 SET id_usuario_revisor=:usuario WHERE id_revision_4=:revision');
                $up->execute(['usuario' => $idUsuario, 'revision' => $idRevision]);
            }
            $insert = $this->conexion->prepare('INSERT INTO revisiones_detalle_informe_4 (id_revision_4,id_registro,id_detalle_gasto,campo_modificado,valor_anterior,valor_nuevo,motivo,id_usuario_revisor) VALUES (:revision,:registro,:detalle,:campo,:anterior,:nuevo,:motivo,:usuario)');
            foreach ($cambiosPropuestos as $c) {
                $insert->execute(['revision' => $idRevision, 'registro' => $c['id_registro'], 'detalle' => $c['id_detalle'], 'campo' => $c['campo'], 'anterior' => $c['anterior'], 'nuevo' => $c['nuevo'], 'motivo' => $c['motivo'], 'usuario' => $idUsuario]);
                $tabla = $c['tipo'] === 'nombre' ? 'registros_informe_4' : 'detalle_gastos_informe_4';
                $idAfectado = $c['tipo'] === 'nombre' ? (int)$c['id_registro'] : (int)$c['id_detalle'];
                $this->auditoria->registrar($idUsuario, 'CORREGIR_INFORME_4', $tabla, $idAfectado,
                    ['campo' => $c['campo'], 'valor' => $c['anterior'], 'id_informe_origen' => $idInformeOrigen],
                    ['campo' => $c['campo'], 'valor' => $c['nuevo'], 'id_informe_origen' => $idInformeOrigen],
                    'Motivo de la corrección: ' . $c['motivo']);
            }
            $this->registrarMovimiento($idInformeOrigen, $idUsuario, 'REVISION_I4_GUARDADA', 'ENVIADO', 'ENVIADO', 'Se guardaron correcciones propuestas en la revisión nacional; los originales regionales se conservaron.');
            $this->conexion->commit();
            return count($cambiosPropuestos);
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) throw new DomainException('La revisión fue abierta en otra sesión. Recarga los datos.', 0, $e);
            throw $e;
        }
    }

    public function marcarRevisado(int $idInformeOrigen, int $idUsuario): void
    {
        $data = $this->datosRevisionOrigen($idInformeOrigen, $idUsuario);
        if ($data['revision'] && $data['revision']['estado_revision'] === 'REVISADO') throw new DomainException('Este informe regional ya está marcado como revisado.');
        if (($data['periodo']['estado_periodo'] ?? '') !== 'ABIERTO') throw new DomainException('El período está cerrado; no se puede cerrar una revisión nueva.');
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$data['informe']['id_periodo'], 2);
        $hash = (string)$data['hash_actual'];
        try {
            $this->conexion->beginTransaction();
            $rev = $data['revision'];
            if (!$rev) {
                $q = $this->conexion->prepare("INSERT INTO revisiones_informe_4 (id_informe_origen,id_usuario_revisor,estado_revision,huella_origen) VALUES (:origen,:usuario,'PENDIENTE',:huella)");
                $q->execute(['origen' => $idInformeOrigen, 'usuario' => $idUsuario, 'huella' => $hash]);
                $idRevision = (int)$this->conexion->lastInsertId();
            } else {
                $idRevision = (int)$rev['id_revision_4'];
            }
            $lock = $this->conexion->prepare('SELECT estado_revision,huella_origen FROM revisiones_informe_4 WHERE id_revision_4=:id_revision FOR UPDATE');
            $lock->execute(['id_revision' => $idRevision]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current || $current['estado_revision'] !== 'PENDIENTE') throw new DomainException('La revisión se cerró en otra sesión. Recarga los datos.');
            if (!hash_equals((string)$current['huella_origen'], $hash)) throw new DomainException('El informe de origen cambió después de abrir la revisión; no se puede marcar como revisado.');
            $up = $this->conexion->prepare("UPDATE revisiones_informe_4 SET estado_revision='REVISADO',id_usuario_revisor=:usuario,fecha_revision=CURRENT_TIMESTAMP WHERE id_revision_4=:revision AND estado_revision='PENDIENTE'");
            $up->execute(['usuario' => $idUsuario, 'revision' => $idRevision]);
            if ($up->rowCount() !== 1) throw new DomainException('No se pudo cerrar la revisión porque cambió de estado.');
            $this->registrarMovimiento($idInformeOrigen, $idUsuario, 'REVISION_I4_CERRADA', 'ENVIADO', 'ENVIADO', 'Coordinación Nacional marcó como revisado el informe regional.');
            $this->auditoria->registrar($idUsuario, 'REVISAR_INFORME_4', 'informes', $idInformeOrigen,
                ['estado_revision' => 'PENDIENTE'], ['estado_revision' => 'REVISADO'], 'Finalización de la revisión nacional de un informe regional.');
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) throw new DomainException('La revisión fue creada en otra sesión. Recarga los datos.', 0, $e);
            throw $e;
        }
    }

    /** Solo se consolida después de que TODAS las regiones participantes hayan enviado y sido revisadas. */
    public function crearConsolidacionNacional(int $idUsuario, int $idPeriodo, ?string $paisEquipo = null): int
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 2) throw new DomainException('Solo Coordinación Nacional puede crear el consolidado del Informe 4.');
        $this->reglasPeriodo->validarPeriodoParaInforme($idPeriodo, 2);
        $this->validarFlujo();
        // El consolidado se crea como borrador sin datos generales; estos se
        // completan al continuarlo, antes de editar la matriz importada.
        $paisEquipo = $this->normalizarTextoOpcional($paisEquipo, 100, 'País/equipo');
        $disponibilidad = $this->evaluarDisponibilidadSegura($idPeriodo, $idUsuario);
        if (!(bool)($disponibilidad['disponible'] ?? false)) throw new DomainException((string)($disponibilidad['mensaje'] ?? 'Aún faltan informes regionales por enviar.'));
        $fuentes = $this->listarFuentesRegionales($idPeriodo);
        if ($fuentes === []) throw new DomainException('No hay informes regionales que consolidar.');
        foreach ($fuentes as $f) {
            if (($f['estado_informe'] ?? '') !== 'ENVIADO') throw new DomainException('Todas las regiones participantes deben enviar su Informe 4 antes de consolidar.');
            if (($f['estado_revision'] ?? '') !== 'REVISADO') throw new DomainException('Antes de consolidar, debes revisar individualmente todos los informes regionales. Falta revisar: ' . ($f['nombre_region'] ?? 'Región sin nombre') . '.');
            if (!$this->huellaRevisionCoincide((int)$f['id_informe'], (string)$f['huella_origen'])) throw new DomainException('El informe de ' . ($f['nombre_region'] ?? 'una región') . ' cambió después de revisarse. Debe actualizarse la revisión antes de consolidar.');
        }
        try {
            $this->conexion->beginTransaction();
            $lock = $this->conexion->prepare('SELECT id_asignacion FROM asignaciones_usuarios WHERE id_asignacion=:asignacion AND id_usuario=:usuario AND id_rol=2 AND activo=1 FOR UPDATE');
            $lock->execute(['asignacion' => $ctx['id_asignacion'], 'usuario' => $idUsuario]);
            if (!$lock->fetchColumn()) throw new DomainException('La asignación nacional ya no está activa.');
            if ($this->buscarInformeDeAsignacion($idPeriodo, (int)$ctx['id_asignacion'])) throw new DomainException('Ya existe una consolidación nacional para este período.');
            $create = $this->conexion->prepare("INSERT INTO informes (id_tipo_informe,id_periodo,id_asignacion_creador,estado_informe,pais_equipo) VALUES (4,:periodo,:asignacion,'BORRADOR',:pais)");
            $create->execute(['periodo' => $idPeriodo, 'asignacion' => $ctx['id_asignacion'], 'pais' => $paisEquipo]);
            $idDestino = (int)$this->conexion->lastInsertId();
            $revisionCache = [];
            $numeroPorFuente = [];
            foreach ($fuentes as $f) {
                $idOrigen = (int)$f['id_informe'];
                $revisionCache[$idOrigen] = $this->obtenerCorreccionesOrigen($idOrigen);
                $rows = $this->cargarRegistrosOrigenParaConsolidar($idOrigen, $revisionCache[$idOrigen]);
                foreach ($rows as $row) {
                    $sourceId = (int)$row['id_fuente_4'];
                    $numeroPorFuente[$sourceId] = ($numeroPorFuente[$sourceId] ?? 0) + 1;
                    $insRecord = $this->conexion->prepare('INSERT INTO registros_informe_4 (id_informe,id_fuente_4,numero,nombre_procedencia) VALUES (:informe,:fuente,:numero,:nombre)');
                    $insRecord->execute(['informe' => $idDestino, 'fuente' => $sourceId, 'numero' => $numeroPorFuente[$sourceId], 'nombre' => $row['nombre_efectivo']]);
                    $idRegistroDestino = (int)$this->conexion->lastInsertId();
                    $link = $this->conexion->prepare('INSERT INTO origenes_registros_informe_4 (id_registro_destino,id_informe_origen,id_registro_origen,huella_origen) VALUES (:destino,:informe_origen,:registro_origen,:huella)');
                    $link->execute(['destino' => $idRegistroDestino, 'informe_origen' => $idOrigen, 'registro_origen' => $row['id_registro'], 'huella' => $f['huella_origen']]);
                    $insDetail = $this->conexion->prepare('INSERT INTO detalle_gastos_informe_4 (id_registro,id_categoria_gasto,monto,monto_calculado,monto_final) VALUES (:registro,:categoria,:monto,:calculado,NULL)');
                    foreach ($row['detalles'] as $det) {
                        $insDetail->execute([
                            'registro' => $idRegistroDestino,
                            'categoria' => $det['id_categoria_gasto'],
                            'monto' => $det['monto_original'],
                            'calculado' => $det['monto_efectivo'],
                        ]);
                    }
                }
                $this->crearRelacionSiNoExiste($idOrigen, $idDestino);
            }
            $this->registrarMovimiento($idDestino, $idUsuario, 'CREAR_CONSOLIDADO_I4', null, 'BORRADOR', 'Consolidación nacional creada después de revisar todos los informes regionales.');
            $this->auditoria->registrar($idUsuario, 'CONSOLIDAR_INFORME_4', 'informes', $idDestino, null,
                ['id_tipo_informe' => 4, 'id_periodo' => $idPeriodo, 'informes_origen' => count($fuentes)],
                'Creación del consolidado nacional del Informe 4 después de revisión individual.');
            $this->conexion->commit();
            return $idDestino;
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) throw new DomainException('Ya existe una consolidación o una de sus relaciones. Recarga el listado y revisa el período.', 0, $e);
            throw $e;
        }
    }

    /**
     * Recupera, de forma idempotente, las filas regionales faltantes de un consolidado
     * nacional que ya existe en borrador. No borra ni modifica filas existentes.
     * Solo importa orígenes enviados, revisados y cuya huella no haya cambiado.
     */
    public function sincronizarFilasRegionalesConsolidado(int $idInforme, int $idUsuario): array
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 2) {
            throw new DomainException('Solo Coordinación Nacional puede recuperar filas del consolidado.');
        }

        $informe = $this->buscarInforme($idInforme);
        if (!$informe || (int)$informe['id_tipo_informe'] !== 4 || (int)$informe['rol_creador'] !== 2
            || (int)$informe['id_asignacion_creador'] !== (int)$ctx['id_asignacion']) {
            throw new DomainException('El consolidado nacional no existe o no pertenece a tu asignación activa.');
        }
        if (($informe['estado_informe'] ?? '') !== 'BORRADOR') {
            throw new DomainException('Solo se pueden recuperar filas en un consolidado nacional que siga en borrador.');
        }
        $periodo = $this->buscarPeriodo((int)$informe['id_periodo']);
        if (($periodo['estado_periodo'] ?? '') !== 'ABIERTO') {
            throw new DomainException('El período está cerrado; no se pueden recuperar filas regionales.');
        }
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], 2);
        $fuentes = $this->listarFuentesRegionales((int)$informe['id_periodo']);
        if ($fuentes === []) {
            throw new DomainException('No hay asignaciones regionales participantes para este período.');
        }
        foreach ($fuentes as $f) {
            $idOrigen = (int)($f['id_informe'] ?? 0);
            if ($idOrigen < 1 || ($f['estado_informe'] ?? '') !== 'ENVIADO') {
                throw new DomainException('No se pueden recuperar filas: todas las regiones participantes deben tener un informe enviado. Pendiente: ' . ($f['nombre_region'] ?? 'Región sin nombre') . '.');
            }
            if (($f['estado_revision'] ?? '') !== 'REVISADO') {
                throw new DomainException('No se pueden recuperar filas: falta revisar el informe de ' . ($f['nombre_region'] ?? 'una región') . '.');
            }
            if (!$this->huellaRevisionCoincide($idOrigen, (string)($f['huella_origen'] ?? ''))) {
                throw new DomainException('El informe de ' . ($f['nombre_region'] ?? 'una región') . ' cambió después de revisarse. Actualiza su revisión antes de importar las filas.');
            }
        }

        $filasImportadas = 0;
        $filasOmitidas = 0;
        try {
            $this->conexion->beginTransaction();
            $lock = $this->conexion->prepare("SELECT id_informe,estado_informe,id_periodo,id_asignacion_creador FROM informes WHERE id_informe=:id AND id_tipo_informe=4 FOR UPDATE");
            $lock->execute(['id' => $idInforme]);
            $consolidadoActual = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$consolidadoActual || $consolidadoActual['estado_informe'] !== 'BORRADOR'
                || (int)$consolidadoActual['id_periodo'] !== (int)$informe['id_periodo']
                || (int)$consolidadoActual['id_asignacion_creador'] !== (int)$ctx['id_asignacion']) {
                throw new DomainException('El consolidado cambió o dejó de estar editable. Recarga la página.');
            }

            // No inferir el origen por coincidencia de nombres: evita duplicar filas antiguas sin trazabilidad.
            $huérfanas = $this->conexion->prepare(<<<'SQL'
                SELECT COUNT(*)
                FROM registros_informe_4 r
                LEFT JOIN origenes_registros_informe_4 o ON o.id_registro_destino=r.id_registro
                WHERE r.id_informe=:destino
                  AND COALESCE(r.es_fila_nacional,0)=0
                  AND o.id_registro_destino IS NULL
            SQL);
            $huérfanas->execute(['destino' => $idInforme]);
            if ((int)$huérfanas->fetchColumn() > 0) {
                throw new DomainException('El consolidado contiene filas regionales antiguas sin vínculo de origen. Para evitar duplicados, la recuperación automática se detuvo; revisa la tabla origenes_registros_informe_4 antes de continuar.');
            }

            $relacionQ = $this->conexion->prepare("SELECT id_informe_destino FROM relaciones_informes WHERE id_informe_origen=:origen AND tipo_relacion='CONSOLIDACION' LIMIT 1 FOR UPDATE");
            $relacionInsert = $this->conexion->prepare("INSERT INTO relaciones_informes (id_informe_origen,id_informe_destino,tipo_relacion) VALUES (:origen,:destino,'CONSOLIDACION')");
            $vinculoQ = $this->conexion->prepare('SELECT o.id_registro_destino,r.id_informe AS id_destino FROM origenes_registros_informe_4 o INNER JOIN registros_informe_4 r ON r.id_registro=o.id_registro_destino WHERE o.id_informe_origen=:origen AND o.id_registro_origen=:registro LIMIT 1 FOR UPDATE');
            $maxQ = $this->conexion->prepare('SELECT COALESCE(MAX(numero),0) FROM registros_informe_4 WHERE id_informe=:destino AND id_fuente_4=:fuente');
            $insertRecord = $this->conexion->prepare('INSERT INTO registros_informe_4 (id_informe,id_fuente_4,numero,nombre_procedencia,es_fila_nacional) VALUES (:destino,:fuente,:numero,:nombre,0)');
            $insertLink = $this->conexion->prepare('INSERT INTO origenes_registros_informe_4 (id_registro_destino,id_informe_origen,id_registro_origen,huella_origen) VALUES (:destino_registro,:origen,:origen_registro,:huella)');
            $insertDetail = $this->conexion->prepare('INSERT INTO detalle_gastos_informe_4 (id_registro,id_categoria_gasto,monto,monto_calculado,monto_final) VALUES (:registro,:categoria,:monto,:calculado,NULL)');
            $numeroPorFuente = [];

            foreach ($fuentes as $f) {
                $idOrigen = (int)$f['id_informe'];
                $huella = (string)$f['huella_origen'];
                $relacionQ->execute(['origen' => $idOrigen]);
                $destinoRelacionado = $relacionQ->fetchColumn();
                if ($destinoRelacionado !== false && (int)$destinoRelacionado !== $idInforme) {
                    throw new DomainException('El informe de ' . ($f['nombre_region'] ?? 'una región') . ' ya está vinculado a otra consolidación.');
                }
                if ($destinoRelacionado === false) {
                    $relacionInsert->execute(['origen' => $idOrigen, 'destino' => $idInforme]);
                }

                $correcciones = $this->obtenerCorreccionesOrigen($idOrigen);
                $rows = $this->cargarRegistrosOrigenParaConsolidar($idOrigen, $correcciones);
                foreach ($rows as $row) {
                    $idRegistroOrigen = (int)$row['id_registro'];
                    $vinculoQ->execute(['origen' => $idOrigen, 'registro' => $idRegistroOrigen]);
                    $vinculo = $vinculoQ->fetch(PDO::FETCH_ASSOC);
                    if ($vinculo) {
                        if ((int)$vinculo['id_destino'] !== $idInforme) {
                            throw new DomainException('Una fila regional ya está vinculada a otro consolidado; no se copiará dos veces.');
                        }
                        $filasOmitidas++;
                        continue;
                    }

                    $sourceId = (int)$row['id_fuente_4'];
                    if (!isset($numeroPorFuente[$sourceId])) {
                        $maxQ->execute(['destino' => $idInforme, 'fuente' => $sourceId]);
                        $numeroPorFuente[$sourceId] = (int)$maxQ->fetchColumn();
                    }
                    $numeroPorFuente[$sourceId]++;
                    $insertRecord->execute([
                        'destino' => $idInforme,
                        'fuente' => $sourceId,
                        'numero' => $numeroPorFuente[$sourceId],
                        'nombre' => $row['nombre_efectivo'],
                    ]);
                    $idRegistroDestino = (int)$this->conexion->lastInsertId();
                    $insertLink->execute([
                        'destino_registro' => $idRegistroDestino,
                        'origen' => $idOrigen,
                        'origen_registro' => $idRegistroOrigen,
                        'huella' => $huella,
                    ]);
                    foreach ($row['detalles'] as $det) {
                        $insertDetail->execute([
                            'registro' => $idRegistroDestino,
                            'categoria' => (int)$det['id_categoria_gasto'],
                            'monto' => (string)$det['monto_original'],
                            'calculado' => (string)$det['monto_efectivo'],
                        ]);
                    }
                    $filasImportadas++;
                }
            }

            $this->registrarMovimiento($idInforme, $idUsuario, 'RECUPERAR_FILAS_REGIONALES_I4', 'BORRADOR', 'BORRADOR',
                'Recuperación idempotente de filas regionales faltantes. Filas importadas: ' . $filasImportadas . '; filas ya vinculadas: ' . $filasOmitidas . '.');
            $this->auditoria->registrar($idUsuario, 'RECUPERAR_FILAS_REGIONALES_I4', 'informes', $idInforme, null,
                ['filas_importadas' => $filasImportadas, 'filas_omitidas' => $filasOmitidas, 'informes_origen' => count($fuentes)],
                'Se verificó/reparó el detalle del consolidado nacional sin borrar ni duplicar filas regionales existentes.');
            $this->conexion->commit();
            return ['filas_importadas' => $filasImportadas, 'filas_omitidas' => $filasOmitidas, 'informes_origen' => count($fuentes)];
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Otra sesión importó las filas al mismo tiempo. Recarga el consolidado para ver el resultado.', 0, $e);
            }
            throw $e;
        }
    }

    public function enviarNacional(int $idInforme, int $idUsuario): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        if ($ctx['id_rol'] !== 2) throw new DomainException('Solo Coordinación Nacional puede enviar la consolidación.');
        $informe = $this->buscarInformeParaActualizar($idInforme, (int)$ctx['id_asignacion'], 2);
        $this->validarPaisEquipoRegistrado($informe);
        $this->reglasPeriodo->validarPeriodoParaInforme((int)$informe['id_periodo'], 2);
        $fuentes = $this->listarFuentesRegionales((int)$informe['id_periodo']);
        if ($fuentes === []) throw new DomainException('No hay informes regionales que respaldan esta consolidación.');
        foreach ($fuentes as $f) {
            if (($f['estado_informe'] ?? '') !== 'ENVIADO' || ($f['estado_revision'] ?? '') !== 'REVISADO') {
                throw new DomainException('No se puede enviar el consolidado mientras exista un informe regional pendiente de envío o revisión.');
            }
            if (!$this->huellaRevisionCoincide((int)$f['id_informe'], (string)$f['huella_origen'])) {
                throw new DomainException('Se detectó un cambio posterior a la revisión en ' . ($f['nombre_region'] ?? 'una región') . '. Debes revisar nuevamente antes de enviar.');
            }
        }
        $q = $this->conexion->prepare("SELECT COUNT(*) FROM relaciones_informes WHERE id_informe_destino=:destino AND tipo_relacion='CONSOLIDACION'");
        $q->execute(['destino' => $idInforme]);
        if ((int)$q->fetchColumn() !== count($fuentes)) throw new DomainException('La consolidación no contiene la relación con todos los informes regionales requeridos.');
        $this->validarRegistrosCompletos($idInforme);
        try {
            $this->conexion->beginTransaction();
            $q = $this->conexion->prepare("UPDATE informes SET estado_informe='ENVIADO',fecha_envio=CURRENT_TIMESTAMP,fecha_cierre=CURRENT_TIMESTAMP WHERE id_informe=:informe AND id_asignacion_creador=:asignacion AND id_tipo_informe=4 AND estado_informe='BORRADOR'");
            $q->execute(['informe' => $idInforme, 'asignacion' => $ctx['id_asignacion']]);
            if ($q->rowCount() !== 1) throw new DomainException('La consolidación ya fue enviada o dejó de estar editable.');
            $this->registrarMovimiento($idInforme, $idUsuario, 'ENVIAR_CONSOLIDADO_I4', 'BORRADOR', 'ENVIADO', 'Envío del consolidado nacional del Informe 4.');
            $this->auditoria->registrar($idUsuario, 'ENVIAR_INFORME_4_NACIONAL', 'informes', $idInforme,
                ['estado_informe' => 'BORRADOR'], ['estado_informe' => 'ENVIADO'], 'Coordinación Nacional envió el consolidado del Informe 4.');
            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) $this->conexion->rollBack();
            throw $e;
        }
    }

    /** Prepara datos para el PDF oficial del Informe 4. */
    public function datosPdf(int $idInforme, int $idUsuario): array
    {
        $detalle = $this->detalleAutorizado($idInforme, $idUsuario);
        $fuentes = $detalle['fuentes'];
        $granTotal = 0;
        foreach ($fuentes as &$fuente) {
            $totalFuente = 0;
            foreach ($fuente['registros'] as &$registro) {
                $totalRegistro = 0;
                foreach ($registro['detalles'] as &$d) {
                    $monto = $detalle['es_nacional']
                        ? (string)($d['monto_final'] ?? $d['monto_calculado'] ?? $d['monto'])
                        : (string)$d['monto'];
                    $d['monto_efectivo'] = $monto;
                    $totalRegistro += $this->aCentavos($monto);
                }
                unset($d);
                $registro['total_registro'] = $this->desdeCentavos($totalRegistro);
                $totalFuente += $totalRegistro;
                $granTotal += $totalRegistro;
            }
            unset($registro);
            $fuente['total_centavos'] = $totalFuente;
            $fuente['total'] = $this->desdeCentavos($totalFuente);
        }
        unset($fuente);
        $correcciones = $detalle['es_nacional'] ? $this->historialCorreccionesConsolidadas($idInforme) : [];
        return array_merge($detalle, [
            'fuentes' => $fuentes,
            'total_general' => $this->desdeCentavos($granTotal),
            'correcciones' => $correcciones,
            'fecha_pdf' => date('d/m/Y H:i'),
        ]);
    }

    private function normalizarRegistros(array $registrosPost, array $montosPost, array $mapaCampos): array
    {
        $resultado = [];
        foreach ($mapaCampos as $idFuente => $campos) {
            $rows = $registrosPost[$idFuente] ?? [];
            $montosFuente = $montosPost[$idFuente] ?? [];
            if (!is_array($rows) || !is_array($montosFuente)) throw new InvalidArgumentException('Los registros de una fuente tienen formato no válido.');
            $resultado[$idFuente] = [];
            foreach ($rows as $rowKey => $row) {
                if (!is_array($row)) throw new InvalidArgumentException('Una fila del formulario no es válida.');
                $nombreRaw = $row['nombre_procedencia'] ?? '';
                if (!is_string($nombreRaw)) throw new InvalidArgumentException('El nombre de procedencia no es válido.');
                $nombre = trim($nombreRaw);
                if ($this->longitudTexto($nombre) > 255) throw new InvalidArgumentException('La procedencia no puede superar 255 caracteres.');
                $montoFila = $montosFuente[$rowKey] ?? [];
                if (!is_array($montoFila)) throw new InvalidArgumentException('Los importes de una fila no son válidos.');
                $montos = [];
                $tieneMonto = false;
                foreach ($campos as $idCampo => $campo) {
                    $raw = $montoFila[$idCampo] ?? '';
                    $valor = $this->normalizarMonto($raw, true);
                    $montos[$idCampo] = $valor;
                    if ($this->aCentavos($valor) !== 0) $tieneMonto = true;
                }
                foreach ($montoFila as $postedId => $_) {
                    if (!isset($campos[(int)$postedId])) throw new InvalidArgumentException('El formulario contiene una categoría de gasto no autorizada.');
                }
                if ($nombre === '' && !$tieneMonto) continue;
                if ($nombre === '') throw new InvalidArgumentException('Escribe la institución/procedencia para cada fila que tenga importes.');
                $resultado[$idFuente][] = ['nombre' => $nombre, 'montos' => $montos];
            }
        }
        foreach ($registrosPost as $idFuente => $_) {
            if (!isset($mapaCampos[(int)$idFuente])) throw new InvalidArgumentException('El formulario contiene una fuente no autorizada.');
        }
        return $resultado;
    }

    private function cargarFuentesConRegistros(int $idInforme, bool $conOrigen): array
    {
        $fuentes = $this->conexion->query('SELECT id_fuente_4,nombre FROM fuentes_informe_4 WHERE activo=1 ORDER BY id_fuente_4')->fetchAll(PDO::FETCH_ASSOC);
        $resultado = [];
        foreach ($fuentes as $fuenteRow) {
            $idFuente = (int)$fuenteRow['id_fuente_4'];
            $campos = $this->camposFuente($idFuente);
            $sql = 'SELECT r.id_registro,r.id_informe,r.id_fuente_4,r.numero,r.nombre_procedencia,r.es_fila_nacional';
            if ($conOrigen) $sql .= ',o.id_informe_origen,o.id_registro_origen,rg.nombre AS region_origen';
            else $sql .= ',NULL AS id_informe_origen,NULL AS id_registro_origen,NULL AS region_origen';
            $sql .= ' FROM registros_informe_4 r';
            if ($conOrigen) $sql .= ' LEFT JOIN origenes_registros_informe_4 o ON o.id_registro_destino=r.id_registro LEFT JOIN informes io ON io.id_informe=o.id_informe_origen LEFT JOIN asignaciones_usuarios ao ON ao.id_asignacion=io.id_asignacion_creador LEFT JOIN estados eo ON eo.id_estado=ao.id_estado LEFT JOIN regiones rg ON rg.id_region=COALESCE(ao.id_region,eo.id_region)';
            $sql .= ' WHERE r.id_informe=:informe AND r.id_fuente_4=:fuente ORDER BY r.numero,r.id_registro';
            $q = $this->conexion->prepare($sql);
            $q->execute(['informe' => $idInforme, 'fuente' => $idFuente]);
            $registros = $q->fetchAll(PDO::FETCH_ASSOC);
            foreach ($registros as &$registro) {
                $registro['es_fila_nacional'] = (int)($registro['es_fila_nacional'] ?? 0);
                $dq = $this->conexion->prepare('SELECT id_detalle_gasto,id_registro,id_categoria_gasto,monto,monto_calculado,monto_final FROM detalle_gastos_informe_4 WHERE id_registro=:registro ORDER BY id_categoria_gasto,id_detalle_gasto');
                $dq->execute(['registro' => (int)$registro['id_registro']]);
                $detallesPorCategoria = [];
                foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $d) {
                    $catId = (int)$d['id_categoria_gasto'];
                    if (isset($detallesPorCategoria[$catId])) {
                        throw new DomainException('El registro #' . (int)$registro['id_registro'] . ' contiene más de un monto para la misma categoría. Debe revisarse antes de continuar.');
                    }
                    $detallesPorCategoria[$catId] = $d;
                }
                $detalles = [];
                foreach ($campos as $idCategoria => $categoria) {
                    $d = $detallesPorCategoria[$idCategoria] ?? null;
                    if ($d) {
                        $detalles[] = $d + ['id_campo_gasto_4' => $idCategoria, 'etiqueta' => $categoria['etiqueta'], 'clave' => $categoria['clave'], 'orden_campo' => $categoria['orden']];
                    } else {
                        $detalles[] = ['id_detalle_gasto' => 0, 'id_registro' => (int)$registro['id_registro'], 'id_categoria_gasto' => $idCategoria, 'id_campo_gasto_4' => $idCategoria, 'monto' => '0.00', 'monto_calculado' => null, 'monto_final' => null, 'etiqueta' => $categoria['etiqueta'], 'clave' => $categoria['clave'], 'orden_campo' => $categoria['orden'], 'faltante' => true];
                    }
                }
                $registro['detalles'] = $detalles;
            }
            unset($registro);
            $nombrePresentacion = $idFuente === 4 ? 'BUENAS NUEVA' : (string)$fuenteRow['nombre'];
            $resultado[$idFuente] = ['id_fuente_4' => $idFuente, 'nombre' => $nombrePresentacion, 'campos' => $campos, 'registros' => $registros];
        }
        foreach ([1=>'IGLESIA',2=>'EMPRESA',3=>'PERSONAS NATURALES',4=>'BUENAS NUEVA'] as $idFuente => $nombre) {
            if (!isset($resultado[$idFuente])) $resultado[$idFuente] = ['id_fuente_4'=>$idFuente,'nombre'=>$nombre,'campos'=>$this->camposFuente($idFuente),'registros'=>[]];
        }
        ksort($resultado);
        return $resultado;
    }

    /** Las 17 categorías canónicas de categorias_gasto; idénticas para las cuatro fuentes. */
    private function categoriasInforme4(): array
    {
        $q = $this->conexion->query(<<<'SQL'
            SELECT id_categoria_gasto,nombre,orden
            FROM categorias_gasto
            WHERE activo=1 AND LOWER(TRIM(nombre)) <> 'envases'
            ORDER BY orden,id_categoria_gasto
            LIMIT 17
        SQL);
        $categorias = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($categorias) !== 17) {
            throw new DomainException('El catálogo de gastos del Informe 4 debe contener las 17 categorías activas existentes en la base de datos. Se encontraron ' . count($categorias) . '. No se han creado categorías nuevas.');
        }
        foreach ($categorias as &$categoria) {
            $categoria['id_categoria_gasto'] = (int)$categoria['id_categoria_gasto'];
            $categoria['orden'] = (int)$categoria['orden'];
            $categoria['clave'] = 'categoria_' . $categoria['id_categoria_gasto'];
            $categoria['etiqueta'] = (string)$categoria['nombre'];
            $categoria['etiqueta_ui'] = (string)$categoria['nombre'];
        }
        unset($categoria);
        return $categorias;
    }

    private function camposPorFuente(): array
    {
        $fuentes = $this->conexion->query('SELECT id_fuente_4,nombre FROM fuentes_informe_4 WHERE activo=1 ORDER BY id_fuente_4')->fetchAll(PDO::FETCH_ASSOC);
        if (count($fuentes) !== 4) throw new DomainException('El catálogo del Informe 4 debe tener las cuatro fuentes activas.');
        $categorias = $this->categoriasInforme4();
        $out = [];
        foreach ($fuentes as $fuente) {
            $idFuente = (int)$fuente['id_fuente_4'];
            foreach ($categorias as $categoria) {
                $idCategoria = (int)$categoria['id_categoria_gasto'];
                $out[$idFuente][$idCategoria] = [
                    'id_fuente_4' => $idFuente,
                    'id_campo_gasto_4' => $idCategoria,
                    'id_categoria_gasto' => $idCategoria,
                    'clave' => $categoria['clave'],
                    'etiqueta' => $categoria['etiqueta'],
                    'etiqueta_ui' => $categoria['etiqueta_ui'],
                    'orden' => (int)$categoria['orden'],
                    'activo' => 1,
                ];
            }
        }
        return $out;
    }

    private function camposFuente(int $idFuente): array
    {
        $all = $this->camposPorFuente();
        return $all[$idFuente] ?? [];
    }

    private function listarFuentesRegionales(int $idPeriodo): array
    {
        $q = $this->conexion->prepare(<<<'SQL'
            SELECT a.id_asignacion,a.id_usuario,rg.id_region,rg.nombre AS nombre_region,
                   u.nombre AS nombre_usuario,u.apellido AS apellido_usuario,
                   i.id_informe,i.estado_informe,i.fecha_envio,
                   rv.id_revision_4,rv.estado_revision,rv.huella_origen
            FROM asignaciones_usuarios a
            INNER JOIN usuarios u ON u.id_usuario=a.id_usuario
            LEFT JOIN estados e ON e.id_estado=a.id_estado
            INNER JOIN regiones rg ON rg.id_region=COALESCE(a.id_region,e.id_region) AND rg.activo=1
            LEFT JOIN informes i ON i.id_asignacion_creador=a.id_asignacion
                 AND i.id_tipo_informe=4 AND i.id_periodo=:periodo_informe
            LEFT JOIN revisiones_informe_4 rv ON rv.id_informe_origen=i.id_informe
            WHERE a.id_rol=3 AND a.activo=1
              AND (a.fecha_fin IS NULL OR a.fecha_fin>=CURDATE())
              AND a.fecha_inicio<=CURDATE()
            ORDER BY rg.nombre,u.apellido,u.nombre,a.id_asignacion
        SQL);
        $q->execute(['periodo_informe' => $idPeriodo]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private function evaluarDisponibilidadSegura(int $idPeriodo, int $idUsuario): array
    {
        try {
            return $this->disponibilidad->evaluar(4, $idPeriodo, $idUsuario);
        } catch (Throwable $e) {
            return ['disponible' => false, 'mensaje' => 'No fue posible comprobar todos los informes regionales. Verifica el registro técnico antes de consolidar.', 'total_requeridos' => 0, 'total_enviados' => 0, 'total_pendientes' => 0, 'pendientes' => []];
        }
    }

    private function validarFlujo(): void
    {
        $q = $this->conexion->query("SELECT COUNT(*) FROM flujo_tipos_informe WHERE id_tipo_informe=4 AND orden_paso=1 AND rol_origen=3 AND rol_destino=2 AND es_consolidacion=1");
        if ((int)$q->fetchColumn() !== 1) throw new DomainException('El flujo del Informe 4 debe estar configurado como Regional → Nacional.');
        $t = $this->conexion->prepare('SELECT activo FROM tipos_informes WHERE id_tipo_informe=:tipo LIMIT 1');
        $t->execute(['tipo' => 4]);
        if ((int)$t->fetchColumn() !== 1) throw new DomainException('El tipo de Informe 4 no existe o está inactivo.');
    }

    private function validarCatalogos(): void
    {
        $q = $this->conexion->query('SELECT COUNT(*) FROM fuentes_informe_4 WHERE activo=1');
        if ((int)$q->fetchColumn() !== 4) throw new DomainException('Deben existir las cuatro fuentes activas del Informe 4.');
        $campos = $this->camposPorFuente();
        foreach ([1,2,3,4] as $idFuente) if (empty($campos[$idFuente])) throw new DomainException('Faltan categorías configuradas para una de las fuentes del Informe 4.');
    }

    private function buscarInforme(int $idInforme): ?array
    {
        $q = $this->conexion->prepare(<<<'SQL'
            SELECT i.id_informe,i.id_tipo_informe,ti.nombre AS tipo_informe,i.id_periodo,
                   p.mes,p.anio,p.estado_periodo,i.id_asignacion_creador,
                   a.id_usuario AS id_usuario_creador,a.id_rol AS rol_creador,
                   a.id_estado AS estado_creador,COALESCE(a.id_region,e.id_region) AS region_creador,
                   rg.nombre AS nombre_region,i.estado_informe,i.fecha_creacion,i.fecha_envio,
                   i.fecha_revision,i.fecha_cierre,i.observacion,i.pais_equipo,
                   CONCAT_WS(' ',u.nombre,u.apellido) AS nombre_persona_crea
            FROM informes i
            INNER JOIN tipos_informes ti ON ti.id_tipo_informe=i.id_tipo_informe
            INNER JOIN periodos_informes p ON p.id_periodo=i.id_periodo
            INNER JOIN asignaciones_usuarios a ON a.id_asignacion=i.id_asignacion_creador
            INNER JOIN usuarios u ON u.id_usuario=a.id_usuario
            LEFT JOIN estados e ON e.id_estado=a.id_estado
            LEFT JOIN regiones rg ON rg.id_region=COALESCE(a.id_region,e.id_region)
            WHERE i.id_informe=:informe LIMIT 1
        SQL);
        $q->execute(['informe' => $idInforme]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function buscarInformeParaActualizar(int $idInforme, int $idAsignacion, int $rolEsperado): array
    {
        $informe = $this->buscarInforme($idInforme);
        if (!$informe || (int)$informe['id_tipo_informe'] !== 4) throw new DomainException('El informe solicitado no existe o no pertenece al Informe 4.');
        if ((int)$informe['id_asignacion_creador'] !== $idAsignacion || (int)$informe['rol_creador'] !== $rolEsperado) throw new DomainException('No tienes permiso para modificar este informe.');
        if ($informe['estado_informe'] !== 'BORRADOR') throw new DomainException('El informe ya fue enviado y está bloqueado para cambios.');
        return $informe;
    }

    private function buscarPeriodo(int $idPeriodo): array
    {
        $q = $this->conexion->prepare('SELECT id_periodo,mes,anio,estado_periodo,fecha_limite_regional,fecha_limite_nacional FROM periodos_informes WHERE id_periodo=:periodo LIMIT 1');
        $q->execute(['periodo' => $idPeriodo]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('El período del informe ya no existe.');
        return $row;
    }

    private function buscarInformeDeAsignacion(int $idPeriodo, int $idAsignacion): ?int
    {
        $q = $this->conexion->prepare('SELECT id_informe FROM informes WHERE id_tipo_informe=:tipo AND id_periodo=:periodo AND id_asignacion_creador=:asignacion LIMIT 1');
        $q->execute(['tipo' => 4, 'periodo' => $idPeriodo, 'asignacion' => $idAsignacion]);
        $v = $q->fetchColumn();
        return $v === false ? null : (int)$v;
    }

    private function huellaOrigen(int $idInforme): string
    {
        $q = $this->conexion->prepare('SELECT id_registro,id_fuente_4,numero,nombre_procedencia FROM registros_informe_4 WHERE id_informe=:informe ORDER BY id_fuente_4,numero,id_registro');
        $q->execute(['informe' => $idInforme]);
        $registros = $q->fetchAll(PDO::FETCH_ASSOC);
        $dq = $this->conexion->prepare(<<<'SQL'
            SELECT d.id_detalle_gasto,d.id_registro,d.id_categoria_gasto,d.monto
            FROM detalle_gastos_informe_4 d
            INNER JOIN registros_informe_4 r ON r.id_registro=d.id_registro
            WHERE r.id_informe=:informe
            ORDER BY r.id_fuente_4,r.numero,d.id_categoria_gasto,d.id_detalle_gasto
        SQL);
        $dq->execute(['informe' => $idInforme]);
        return hash('sha256', json_encode(['registros' => $registros, 'detalles' => $dq->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function huellaRevisionCoincide(int $idInforme, string $huella): bool
    {
        if ($huella === '' || !hash_equals($huella, $this->huellaOrigen($idInforme))) return false;
        $q = $this->conexion->prepare('SELECT huella_origen FROM revisiones_informe_4 WHERE id_informe_origen=:informe AND estado_revision=\'REVISADO\' LIMIT 1');
        $q->execute(['informe' => $idInforme]);
        $stored = $q->fetchColumn();
        return $stored !== false && hash_equals((string)$stored, $huella);
    }

    private function obtenerCorreccionesOrigen(int $idInforme): array
    {
        $q = $this->conexion->prepare('SELECT rv.id_revision_4,rv.estado_revision,rv.huella_origen,rd.id_registro,rd.id_detalle_gasto,rd.campo_modificado,rd.valor_nuevo FROM revisiones_informe_4 rv LEFT JOIN revisiones_detalle_informe_4 rd ON rd.id_revision_4=rv.id_revision_4 WHERE rv.id_informe_origen=:informe AND rv.estado_revision=\'REVISADO\' ORDER BY rd.id_revision_detalle_4 ASC');
        $q->execute(['informe' => $idInforme]);
        $out = ['hash' => '', 'nombre' => [], 'monto' => []];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out['hash'] = (string)$row['huella_origen'];
            if ($row['campo_modificado'] === 'nombre_procedencia' && $row['id_registro'] !== null) $out['nombre'][(int)$row['id_registro']] = (string)$row['valor_nuevo'];
            if ($row['campo_modificado'] === 'monto' && $row['id_detalle_gasto'] !== null) $out['monto'][(int)$row['id_detalle_gasto']] = (string)$row['valor_nuevo'];
        }
        return $out;
    }

    private function cargarRegistrosOrigenParaConsolidar(int $idInforme, array $correcciones): array
    {
        $q = $this->conexion->prepare('SELECT id_registro,id_informe,id_fuente_4,numero,nombre_procedencia FROM registros_informe_4 WHERE id_informe=:informe ORDER BY id_fuente_4,numero,id_registro');
        $q->execute(['informe' => $idInforme]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $dq = $this->conexion->prepare('SELECT id_detalle_gasto,id_registro,id_categoria_gasto,monto FROM detalle_gastos_informe_4 WHERE id_registro=:registro ORDER BY id_categoria_gasto,id_detalle_gasto');
        $fieldsAll = $this->camposPorFuente();
        foreach ($rows as &$row) {
            $rid = (int)$row['id_registro'];
            $idFuente = (int)$row['id_fuente_4'];
            $row['nombre_efectivo'] = $correcciones['nombre'][$rid] ?? (string)$row['nombre_procedencia'];
            $dq->execute(['registro' => $rid]);
            $byCategory = [];
            foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $idCategoria = (int)$d['id_categoria_gasto'];
                if (isset($byCategory[$idCategoria])) throw new DomainException('El informe regional contiene más de un monto para una categoría. Revisa el registro antes de consolidar.');
                $byCategory[$idCategoria] = $d;
            }
            $details = [];
            foreach ($fieldsAll[$idFuente] ?? [] as $idCategoria => $categoria) {
                $d = $byCategory[$idCategoria] ?? ['id_detalle_gasto'=>0,'id_registro'=>$rid,'id_categoria_gasto'=>$idCategoria,'monto'=>'0.00'];
                $d['id_campo_gasto_4'] = $idCategoria;
                $d['monto_original'] = (string)$d['monto'];
                $idDetalle = (int)$d['id_detalle_gasto'];
                $d['monto_efectivo'] = $idDetalle > 0 ? ($correcciones['monto'][$idDetalle] ?? (string)$d['monto']) : '0.00';
                $details[] = $d;
            }
            $row['detalles'] = $details;
        }
        unset($row);
        return $rows;
    }

    private function historialCorreccionesConsolidadas(int $idDestino): array
    {
        $q = $this->conexion->prepare(<<<'SQL'
            SELECT ior.id_informe AS id_informe_origen, rg.nombre AS nombre_region,
                   u.nombre AS revisor_nombre,u.apellido AS revisor_apellido,
                   rd.campo_modificado,rd.valor_anterior,rd.valor_nuevo,rd.motivo,rd.fecha_hora,
                   r.nombre_procedencia, cg.nombre AS etiqueta
            FROM relaciones_informes rel
            INNER JOIN informes ior ON ior.id_informe=rel.id_informe_origen
            INNER JOIN revisiones_informe_4 rv ON rv.id_informe_origen=ior.id_informe
            INNER JOIN revisiones_detalle_informe_4 rd ON rd.id_revision_4=rv.id_revision_4
            INNER JOIN asignaciones_usuarios a ON a.id_asignacion=ior.id_asignacion_creador
            LEFT JOIN estados e ON e.id_estado=a.id_estado
            LEFT JOIN regiones rg ON rg.id_region=COALESCE(a.id_region,e.id_region)
            INNER JOIN usuarios u ON u.id_usuario=rd.id_usuario_revisor
            LEFT JOIN registros_informe_4 r ON r.id_registro=rd.id_registro
            LEFT JOIN detalle_gastos_informe_4 d ON d.id_detalle_gasto=rd.id_detalle_gasto
            LEFT JOIN categorias_gasto cg ON cg.id_categoria_gasto=d.id_categoria_gasto
            WHERE rel.id_informe_destino=:destino AND rel.tipo_relacion='CONSOLIDACION'
            ORDER BY rd.fecha_hora,rd.id_revision_detalle_4
        SQL);
        $q->execute(['destino' => $idDestino]);
        $historial = $q->fetchAll(PDO::FETCH_ASSOC);
        $nacional = $this->conexion->prepare(<<<'SQL'
            SELECT 'COORDINACIÓN NACIONAL' AS nombre_region,
                   u.nombre AS revisor_nombre,u.apellido AS revisor_apellido,
                   h.campo_modificado,h.valor_anterior,h.valor_nuevo,h.motivo,h.fecha_hora,
                   r.nombre_procedencia,cg.nombre AS etiqueta
            FROM historial_ediciones_nacionales_informe_4 h
            INNER JOIN usuarios u ON u.id_usuario=h.id_usuario
            INNER JOIN registros_informe_4 r ON r.id_registro=h.id_registro
            LEFT JOIN detalle_gastos_informe_4 d ON d.id_detalle_gasto=h.id_detalle_gasto
            LEFT JOIN categorias_gasto cg ON cg.id_categoria_gasto=d.id_categoria_gasto
            WHERE h.id_informe=:informe
            ORDER BY h.fecha_hora,h.id_historial_nacional
        SQL);
        $nacional->execute(['informe' => $idDestino]);
        $historial = array_merge($historial, $nacional->fetchAll(PDO::FETCH_ASSOC));
        usort($historial, static fn(array $a, array $b): int => strcmp((string)($a['fecha_hora'] ?? ''), (string)($b['fecha_hora'] ?? '')));
        return $historial;
    }

    private function validarRegistrosCompletos(int $idInforme): void
    {
        $camposAll = $this->camposPorFuente();
        $q = $this->conexion->prepare('SELECT id_registro,id_fuente_4,nombre_procedencia FROM registros_informe_4 WHERE id_informe=:informe');
        $q->execute(['informe' => $idInforme]);
        $d = $this->conexion->prepare('SELECT id_categoria_gasto,monto,monto_calculado,monto_final FROM detalle_gastos_informe_4 WHERE id_registro=:registro');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $idFuente = (int)$row['id_fuente_4'];
            if (trim((string)$row['nombre_procedencia']) === '') throw new DomainException('Hay una fila sin institución/procedencia.');
            $d->execute(['registro' => (int)$row['id_registro']]);
            $details = $d->fetchAll(PDO::FETCH_ASSOC);
            $presentes = [];
            foreach ($details as $x) {
                $idCategoria = (int)$x['id_categoria_gasto'];
                if (!isset($camposAll[$idFuente][$idCategoria])) throw new DomainException('Un gasto no pertenece a las 17 categorías oficiales del Informe 4.');
                if (isset($presentes[$idCategoria])) throw new DomainException('Una fila tiene más de un importe para la misma categoría de gasto.');
                $presentes[$idCategoria] = true;
                foreach (['monto','monto_calculado','monto_final'] as $field) {
                    if ($x[$field] !== null && $this->aCentavos((string)$x[$field]) < 0) throw new DomainException('Los gastos no pueden tener montos negativos.');
                }
            }
            if (count($presentes) !== 17) throw new DomainException('Una fila no contiene las 17 categorías de gasto. Guarda nuevamente el borrador para completar con ceros las categorías vacías.');
        }
    }

    private function crearRelacionSiNoExiste(int $idOrigen, int $idDestino): void
    {
        $q = $this->conexion->prepare("SELECT COUNT(*) FROM relaciones_informes WHERE id_informe_origen=:origen AND tipo_relacion='CONSOLIDACION'");
        $q->execute(['origen' => $idOrigen]);
        if ((int)$q->fetchColumn() > 0) throw new DomainException('Un informe regional ya está vinculado a otra consolidación.');
        $ins = $this->conexion->prepare("INSERT INTO relaciones_informes (id_informe_origen,id_informe_destino,tipo_relacion) VALUES (:origen,:destino,'CONSOLIDACION')");
        $ins->execute(['origen' => $idOrigen, 'destino' => $idDestino]);
    }

    private function registrarMovimiento(int $idInforme, int $idUsuario, string $accion, ?string $anterior, ?string $nuevo, string $observacion): void
    {
        $ctx = $this->contextoUsuario($idUsuario);
        $q = $this->conexion->prepare('SELECT id_flujo FROM flujo_tipos_informe WHERE id_tipo_informe=:tipo AND (rol_origen=:rol_origen OR rol_destino=:rol_destino) ORDER BY orden_paso LIMIT 1');
        $q->execute(['tipo' => 4, 'rol_origen' => $ctx['id_rol'], 'rol_destino' => $ctx['id_rol']]);
        $value = $q->fetchColumn();
        $this->movimientos->registrar($idInforme, $idUsuario, $value === false ? null : (int)$value, null, $accion, $anterior, $nuevo, $observacion);
    }

    private function validarMotivo(mixed $raw): string
    {
        if (!is_string($raw)) throw new InvalidArgumentException('Cada campo corregido debe tener un motivo escrito.');
        $motivo = trim($raw);
        if ($motivo === '') throw new InvalidArgumentException('Cada campo corregido debe tener su propio motivo.');
        if ($this->longitudTexto($motivo) > 2000) throw new InvalidArgumentException('El motivo no puede superar 2000 caracteres.');
        return $motivo;
    }


    /** Cuenta caracteres UTF-8 sin exigir la extensión mbstring en el entorno PHP. */
    private function longitudTexto(string $texto): int
    {
        $resultado = preg_match_all('/./us', $texto, $coincidencias);
        return $resultado === false ? strlen($texto) : $resultado;
    }

    private function normalizarMonto(mixed $raw, bool $permitirVacio = false): string
    {
        if (!is_string($raw) && !is_numeric($raw) && $raw !== null) throw new InvalidArgumentException('Uno de los montos de gasto no tiene un formato válido.');
        $s = trim((string)($raw ?? ''));
        if ($s === '' && $permitirVacio) return '0.00';
        if ($s === '') throw new InvalidArgumentException('Escribe un monto válido.');
        $s = str_replace(',', '.', $s);
        if (!preg_match('/^(?:0|[1-9][0-9]{0,12})(?:\.[0-9]{1,2})?$/', $s)) throw new InvalidArgumentException('Los montos deben ser positivos o cero, con máximo dos decimales y sin separadores de miles.');
        [$entero,$decimal] = array_pad(explode('.', $s, 2), 2, '0');
        return $entero . '.' . str_pad($decimal, 2, '0');
    }

    private function aCentavos(string $monto): int
    {
        $monto = str_replace(',', '.', trim($monto));
        if (!preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $monto, $m)) throw new InvalidArgumentException('El monto almacenado no tiene formato decimal válido.');
        return ((int)$m[1] * 100) + (int)str_pad($m[2] ?? '0', 2, '0');
    }

    private function desdeCentavos(int $centavos): string
    {
        return intdiv($centavos, 100) . '.' . str_pad((string)($centavos % 100), 2, '0');
    }

    /** Evita guardar o enviar la matriz mientras falten los datos generales. */
    private function validarPaisEquipoRegistrado(array $informe): void
    {
        if (trim((string)($informe['pais_equipo'] ?? '')) === '') {
            throw new DomainException('Completa País/Equipo antes de llenar o enviar el Informe 4.');
        }
    }

    private function normalizarTextoOpcional(?string $texto, int $max, string $campo): ?string
    {
        if ($texto === null) return null;
        $texto = trim($texto);
        if ($texto === '') return null;
        if ($this->longitudTexto($texto) > $max) throw new InvalidArgumentException($campo . ' no puede superar ' . $max . ' caracteres.');
        return $texto;
    }

    private function normalizarTextoObligatorio(?string $texto, int $max, string $campo): string
    {
        $normalizado = $this->normalizarTextoOpcional($texto, $max, $campo);
        if ($normalizado === null) throw new InvalidArgumentException('Debes indicar ' . $campo . ' antes de comenzar a llenar el Informe 4.');
        return $normalizado;
    }
}
