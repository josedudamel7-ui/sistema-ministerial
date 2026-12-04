<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AsignacionUsuario;
use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\AuditoriaRepository;
use App\Repositories\DetalleInforme2Repository;
use App\Repositories\IndicadorInforme2Repository;
use App\Repositories\InformeRepository;
use App\Repositories\MovimientoInformeRepository;
use App\Repositories\RegistroInforme2Repository;
use App\Repositories\RelacionInformeRepository;
use DomainException;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class EstadisticaRegionalInforme2Service
{
    private AsignacionUsuarioRepository $asignaciones;
    private AuditoriaRepository $auditoria;
    private DetalleInforme2Repository $detalles;
    private IndicadorInforme2Repository $indicadores;
    private InformeRepository $informes;
    private MovimientoInformeRepository $movimientos;
    private RegistroInforme2Repository $registros;
    private RelacionInformeRepository $relaciones;
    private ReglasPeriodoInformeService $reglasPeriodo;
    private DisponibilidadConsolidacionService $disponibilidad;

    public function __construct(
        private PDO $conexion
    ) {
        $this->asignaciones = new AsignacionUsuarioRepository($conexion);
        $this->auditoria = new AuditoriaRepository($conexion);
        $this->detalles = new DetalleInforme2Repository($conexion);
        $this->indicadores = new IndicadorInforme2Repository($conexion);
        $this->informes = new InformeRepository($conexion);
        $this->movimientos = new MovimientoInformeRepository($conexion);
        $this->registros = new RegistroInforme2Repository($conexion);
        $this->relaciones = new RelacionInformeRepository($conexion);
        $this->reglasPeriodo = new ReglasPeriodoInformeService($conexion);
        $this->disponibilidad = new DisponibilidadConsolidacionService($conexion);
    }

    /** Lista los informes de Estadística Regional de la asignación activa. */
    public function listarInformes(int $idUsuario): array
    {
        $asignacion = $this->obtenerAsignacionPermitida($idUsuario, [2, 3]);

        $sql = "
            SELECT
                i.id_informe,
                i.estado_informe,
                i.fecha_creacion,
                i.fecha_envio,
                i.id_periodo,
                p.mes,
                p.anio,
                p.estado_periodo,
                COALESCE(a.id_region, e.id_region) AS id_region,
                r.nombre AS nombre_region,
                (
                    SELECT COUNT(*)
                    FROM registros_informe_2 ri
                    WHERE ri.id_informe = i.id_informe
                ) AS total_registros,
                (
                    SELECT COUNT(*)
                    FROM relaciones_informes rel
                    WHERE rel.id_informe_destino = i.id_informe
                      AND rel.tipo_relacion = 'CONSOLIDACION'
                ) AS total_regionales_relacionadas
            FROM informes i
            INNER JOIN periodos_informes p
                ON p.id_periodo = i.id_periodo
            INNER JOIN asignaciones_usuarios a
                ON a.id_asignacion = i.id_asignacion_creador
            LEFT JOIN estados e
                ON e.id_estado = a.id_estado
            LEFT JOIN regiones r
                ON r.id_region = COALESCE(a.id_region, e.id_region)
            WHERE i.id_tipo_informe = 2
              AND i.id_asignacion_creador = :id_asignacion
            ORDER BY p.anio DESC, p.mes DESC, i.fecha_creacion DESC, i.id_informe DESC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_asignacion' => $asignacion->idAsignacion]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Prepara todos los datos necesarios para mostrar el formulario o la
     * revisión nacional, sin efectuar escrituras en la base de datos.
     */
    public function obtenerPantalla(int $idInforme, int $idUsuario): array
    {
        if ($idInforme < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException(
                'El informe y el usuario deben tener identificadores válidos.'
            );
        }

        $asignacion = $this->obtenerAsignacionPermitida($idUsuario, [2, 3]);
        $informe = $this->validarInformePropio($idInforme, $idUsuario, $asignacion);
        $catalogo = $this->obtenerCatalogoCompleto();
        $periodo = (new \App\Repositories\PeriodoInformeRepository($this->conexion))
            ->buscarPorId((int) $informe['id_periodo']);

        $idRegionCreador = (int) ($informe['region_creador'] ?? 0);
        if ($idRegionCreador > 0) {
            $consultaRegion = $this->conexion->prepare(
                'SELECT nombre FROM regiones WHERE id_region = :id_region LIMIT 1'
            );
            $consultaRegion->execute(['id_region' => $idRegionCreador]);
            $informe['nombre_region_creador'] = $consultaRegion->fetchColumn() ?: 'Región no definida';
        } else {
            $informe['nombre_region_creador'] = 'Nivel nacional';
        }

        if ($periodo === null) {
            throw new DomainException('El período del informe ya no existe.');
        }

        $esNacional = $asignacion->idRol === 2;
        $puedeEditar = ($informe['estado_informe'] ?? '') === 'BORRADOR'
            && $periodo->estadoPeriodo === 'ABIERTO';
        $mensajeLimite = null;

        if ($puedeEditar) {
            try {
                $this->reglasPeriodo->validarPeriodoParaInforme(
                    (int) $informe['id_periodo'],
                    $asignacion->idRol
                );
            } catch (DomainException $error) {
                $puedeEditar = false;
                $mensajeLimite = $error->getMessage();
            }
        }

        $registros = $this->registros->listarPorInforme($idInforme);
        $detallesPorRegistro = [];

        foreach ($registros as $registro) {
            $idRegistro = (int) $registro['id_registro'];
            $detallesPorRegistro[$idRegistro] = [];

            foreach ($this->detalles->listarPorRegistro($idRegistro) as $detalle) {
                $detallesPorRegistro[$idRegistro][(int) $detalle['id_indicador_2']] = $detalle;
            }
        }

        $estados = $this->listarEstadosDisponibles($asignacion);
        $relaciones = $esNacional
            ? $this->relaciones->listarOrigenesPorDestino($idInforme)
            : [];

        $disponibilidad = null;
        $puedeImportar = false;

        if ($esNacional && $puedeEditar) {
            $disponibilidad = $this->disponibilidad->evaluar(
                2,
                (int) $informe['id_periodo'],
                $idUsuario
            );

            $puedeImportar = (bool) ($disponibilidad['disponible'] ?? false)
                && $registros === []
                && $relaciones === [];
        }

        return [
            'asignacion' => $asignacion,
            'informe' => $informe,
            'periodo' => $periodo,
            'catalogo' => $catalogo,
            'registros' => $registros,
            'detallesPorRegistro' => $detallesPorRegistro,
            'estados' => $estados,
            'esNacional' => $esNacional,
            'puedeEditar' => $puedeEditar && !$esNacional,
            'puedeGuardarFinales' => $puedeEditar && $esNacional && $registros !== [] && $relaciones !== [],
            'puedeEnviar' => $puedeEditar && !$esNacional,
            'puedeEnviarNacional' => $puedeEditar && $esNacional && $registros !== [] && $relaciones !== [],
            'puedeImportar' => $puedeImportar,
            'relaciones' => $relaciones,
            'disponibilidad' => $disponibilidad,
            'mensajeLimite' => $mensajeLimite,
        ];
    }

    /** Guarda los registros y sus 22 indicadores capturados por la región. */
    public function guardarBorradorRegional(
        int $idInforme,
        int $idUsuario,
        array $filas
    ): void {
        if ($idInforme < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException('Los identificadores no son válidos.');
        }

        $this->iniciarTransaccionSegura();

        try {
            $asignacion = $this->obtenerAsignacionPermitida($idUsuario, [3]);
            $informe = $this->bloquearYValidarInformeEnEdicion(
                $idInforme,
                $idUsuario,
                $asignacion
            );
            $catalogo = $this->obtenerCatalogoCompleto();
            $idsEsperados = $this->idsCatalogo($catalogo);

            if ($filas === []) {
                throw new InvalidArgumentException(
                    'Agrega al menos un registro de estado e institución antes de guardar.'
                );
            }

            $numero = 1;
            $cantidadGuardada = 0;
            $cantidadEliminada = 0;

            foreach ($filas as $fila) {
                if (!is_array($fila)) {
                    throw new InvalidArgumentException('Uno de los registros tiene un formato inválido.');
                }

                $idRegistro = $this->leerIdOpcional($fila['id_registro'] ?? null);
                $eliminar = (string) ($fila['eliminar'] ?? '') === '1';

                if ($eliminar) {
                    if ($idRegistro !== null) {
                        $anterior = $this->registros->buscarPorIdEInforme($idRegistro, $idInforme);
                        if ($anterior === null) {
                            throw new DomainException('No puedes eliminar un registro que no pertenece a este informe.');
                        }

                        $this->detalles->eliminarPorRegistro($idRegistro);
                        $this->registros->eliminar($idRegistro, $idInforme);
                        $this->auditoria->registrar(
                            idUsuario: $idUsuario,
                            accion: 'ELIMINAR_REGISTRO_I2',
                            tablaAfectada: 'registros_informe_2',
                            idRegistroAfectado: $idRegistro,
                            valorAnterior: $anterior,
                            valorNuevo: null,
                            detalle: sprintf('Se eliminó el registro #%d del Informe 2 #%d.', $idRegistro, $idInforme)
                        );
                        $cantidadEliminada++;
                    }
                    continue;
                }

                $valores = $fila['valores'] ?? [];
                $estadoBruto = trim((string) ($fila['id_estado'] ?? ''));
                $nombreInstitucion = trim((string) ($fila['nombre_institucion'] ?? ''));
                $filaVacia = $idRegistro === null
                    && $estadoBruto === ''
                    && $nombreInstitucion === ''
                    && $this->valoresDeFilaVacios($valores);

                if ($filaVacia) {
                    continue;
                }

                $idEstado = filter_var($estadoBruto, FILTER_VALIDATE_INT);
                if ($idEstado === false || $idEstado < 1) {
                    throw new InvalidArgumentException(
                        'Selecciona el estado correspondiente a cada institución.'
                    );
                }

                $this->validarEstadoParaRegional((int) $idEstado, $asignacion);

                if ($nombreInstitucion === '' || mb_strlen($nombreInstitucion, 'UTF-8') > 255) {
                    throw new InvalidArgumentException(
                        'Cada registro necesita un nombre de institución de hasta 255 caracteres.'
                    );
                }

                $valoresValidados = $this->validarValoresDeFila($valores, $idsEsperados);

                if ($idRegistro === null) {
                    $idRegistro = $this->registros->crear(
                        $idInforme,
                        (int) $idEstado,
                        $numero,
                        $nombreInstitucion
                    );
                    $anteriorRegistro = null;
                } else {
                    $anteriorRegistro = $this->registros->buscarPorIdEInforme($idRegistro, $idInforme);
                    if ($anteriorRegistro === null) {
                        throw new DomainException(
                            'Uno de los registros enviados no pertenece a este informe.'
                        );
                    }
                    $this->registros->actualizar(
                        $idRegistro,
                        $idInforme,
                        (int) $idEstado,
                        $numero,
                        $nombreInstitucion
                    );
                }

                $registroActual = $this->registros->buscarPorIdEInforme($idRegistro, $idInforme);
                if ($registroActual === null) {
                    throw new RuntimeException('No fue posible verificar el registro guardado.');
                }

                if ($anteriorRegistro !== $registroActual) {
                    $this->auditoria->registrar(
                        idUsuario: $idUsuario,
                        accion: 'GUARDAR_REGISTRO_I2',
                        tablaAfectada: 'registros_informe_2',
                        idRegistroAfectado: $idRegistro,
                        valorAnterior: $anteriorRegistro,
                        valorNuevo: $registroActual,
                        detalle: sprintf('Guardado del registro #%d del Informe 2 #%d.', $idRegistro, $idInforme)
                    );
                }

                $detallesAntes = [];
                foreach ($this->detalles->listarPorRegistro($idRegistro) as $detalle) {
                    $detallesAntes[(int) $detalle['id_indicador_2']] = $detalle;
                }

                foreach ($valoresValidados as $idIndicador => $valor) {
                    $idDetalle = $this->detalles->guardarValores(
                        $idRegistro,
                        $idIndicador,
                        $valor['valor_1'],
                        $valor['valor_2']
                    );

                    $actual = $this->detalles->buscarPorRegistroEIndicador($idRegistro, $idIndicador);
                    if ($actual === null) {
                        throw new RuntimeException('No fue posible verificar un indicador guardado.');
                    }

                    $antes = $detallesAntes[$idIndicador] ?? null;
                    $antesAuditables = $antes === null ? null : [
                        'valor_1' => $antes['valor_1'] ?? null,
                        'valor_2' => $antes['valor_2'] ?? null,
                    ];
                    $nuevosAuditables = [
                        'valor_1' => $actual['valor_1'],
                        'valor_2' => $actual['valor_2'],
                    ];

                    $this->auditoria->registrar(
                        idUsuario: $idUsuario,
                        accion: 'GUARDAR_DETALLE_I2',
                        tablaAfectada: 'detalle_informe_2',
                        idRegistroAfectado: $idDetalle,
                        valorAnterior: $antesAuditables,
                        valorNuevo: $nuevosAuditables,
                        detalle: sprintf(
                            'Informe 2 #%d, registro #%d, indicador #%d.',
                            $idInforme,
                            $idRegistro,
                            $idIndicador
                        )
                    );
                }

                $numero++;
                $cantidadGuardada++;
            }

            if ($cantidadGuardada === 0) {
                throw new DomainException(
                    'No quedó ningún registro válido para guardar. Conserva al menos una institución.'
                );
            }

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuario,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'GUARDAR_I2_REGIONAL',
                estadoAnterior: null,
                estadoNuevo: null,
                observacion: sprintf(
                    'Se guardaron %d registros y se eliminaron %d del Informe 2 regional.',
                    $cantidadGuardada,
                    $cantidadEliminada
                )
            );

            $this->auditoria->registrar(
                idUsuario: $idUsuario,
                accion: 'GUARDAR_I2_REGIONAL',
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: null,
                valorNuevo: [
                    'total_registros_guardados' => $cantidadGuardada,
                    'total_registros_eliminados' => $cantidadEliminada,
                ],
                detalle: sprintf('Se guardó el borrador regional del Informe 2 #%d.', $idInforme)
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        }
    }

    /** Envía un informe regional solo si cada registro tiene los 22 indicadores completos. */
    public function enviarInformeRegional(int $idInforme, int $idUsuario): void
    {
        if ($idInforme < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException('Los identificadores no son válidos.');
        }

        $this->iniciarTransaccionSegura();

        try {
            $asignacion = $this->obtenerAsignacionPermitida($idUsuario, [3]);
            $informe = $this->bloquearYValidarInformeEnEdicion($idInforme, $idUsuario, $asignacion);
            $catalogo = $this->obtenerCatalogoCompleto();
            $idsEsperados = $this->idsCatalogo($catalogo);
            $registros = $this->registros->listarPorInforme($idInforme);

            if ($registros === []) {
                throw new DomainException('No puedes enviar un informe sin registros de estado e institución.');
            }

            foreach ($registros as $registro) {
                $this->validarEstadoParaRegional((int) $registro['id_estado'], $asignacion);
                if (trim((string) $registro['nombre_institucion']) === '') {
                    throw new DomainException('Existe un registro sin nombre de institución.');
                }
                $detalles = $this->detalles->listarPorRegistro((int) $registro['id_registro']);
                $this->validarDetallesCompletos($detalles, $idsEsperados, false);
            }

            $this->marcarEnviado($idInforme);
            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuario,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'ENVIAR_ESTADISTICA_REGIONAL',
                estadoAnterior: 'BORRADOR',
                estadoNuevo: 'ENVIADO',
                observacion: sprintf('La Coordinación Regional envió %d registros del Informe 2.', count($registros))
            );
            $this->auditoria->registrar(
                idUsuario: $idUsuario,
                accion: 'ENVIAR_ESTADISTICA_REGIONAL',
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: ['estado_informe' => 'BORRADOR'],
                valorNuevo: ['estado_informe' => 'ENVIADO', 'total_registros' => count($registros)],
                detalle: sprintf('Envío de Estadística Regional, informe #%d.', $idInforme)
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Crea el consolidado nacional a partir de todos los informes regionales
     * enviados y activos para el período. Copia cada registro institución/estado
     * individualmente para no mezclar instituciones por coincidencia de nombre.
     */
    public function importarInformesRegionalesEnNacional(int $idInforme, int $idUsuario): array
    {
        if ($idInforme < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException('Los identificadores no son válidos.');
        }

        $this->iniciarTransaccionSegura();

        try {
            $asignacion = $this->obtenerAsignacionPermitida($idUsuario, [2]);
            $this->validarAsignacionNacional($asignacion);
            $informe = $this->bloquearYValidarInformeEnEdicion($idInforme, $idUsuario, $asignacion);
            $this->reglasPeriodo->validarPeriodoParaInforme((int) $informe['id_periodo'], 2);

            if ($this->registros->contarPorInforme($idInforme) !== 0
                || $this->relaciones->listarOrigenesPorDestino($idInforme) !== []) {
                throw new DomainException(
                    'Este consolidado ya contiene datos o relaciones. No vuelvas a importar los informes regionales.'
                );
            }

            $disponibilidad = $this->disponibilidad->evaluar(
                2,
                (int) $informe['id_periodo'],
                $idUsuario
            );

            if (!(bool) ($disponibilidad['disponible'] ?? false)) {
                throw new DomainException((string) ($disponibilidad['mensaje'] ?? 'La consolidación no está disponible.'));
            }

            if ((int) ($disponibilidad['rol_destino'] ?? 0) !== 2
                || (int) ($disponibilidad['rol_origen'] ?? 0) !== 3) {
                throw new DomainException('La operación requiere Coordinación Nacional y origen regional.');
            }

            $participantes = $disponibilidad['participantes'] ?? [];
            if ($participantes === []) {
                throw new DomainException('No hay informes regionales enviados para importar.');
            }

            $catalogo = $this->obtenerCatalogoCompleto();
            $idsEsperados = $this->idsCatalogo($catalogo);
            $numeroDestino = 1;
            $totalRegistros = 0;
            $idsOrigen = [];

            foreach ($participantes as $participante) {
                $idOrigen = (int) ($participante['id_informe'] ?? 0);
                if ($idOrigen < 1 || ($participante['estado_informe'] ?? null) !== 'ENVIADO') {
                    throw new DomainException('Todas las coordinaciones regionales deben tener un informe enviado.');
                }

                $origen = $this->buscarInformeRegionalDeOrigenBloqueado(
                    $idOrigen,
                    (int) $informe['id_periodo'],
                    (int) ($participante['id_region'] ?? 0)
                );

                if ($origen === null) {
                    throw new DomainException(sprintf(
                        'El informe regional #%d no corresponde a una asignación activa y habilitada del período.',
                        $idOrigen
                    ));
                }

                $consultaRelacion = $this->conexion->prepare("
                    SELECT id_informe_destino
                    FROM relaciones_informes
                    WHERE id_informe_origen = :id_origen
                      AND tipo_relacion = 'CONSOLIDACION'
                    LIMIT 1
                    FOR UPDATE
                ");
                $consultaRelacion->execute(['id_origen' => $idOrigen]);
                if ($consultaRelacion->fetchColumn() !== false) {
                    throw new DomainException(sprintf(
                        'El informe regional #%d ya fue relacionado con una consolidación.',
                        $idOrigen
                    ));
                }

                $registrosOrigen = $this->registros->listarPorInforme($idOrigen);
                if ($registrosOrigen === []) {
                    throw new DomainException(sprintf(
                        'El informe regional #%d no contiene registros para importar.',
                        $idOrigen
                    ));
                }

                $idRelacion = $this->relaciones->crearRelacion(
                    $idOrigen,
                    $idInforme,
                    'CONSOLIDACION'
                );
                $idsOrigen[] = $idOrigen;

                $this->auditoria->registrar(
                    idUsuario: $idUsuario,
                    accion: 'RELACIONAR_I2_NACIONAL',
                    tablaAfectada: 'relaciones_informes',
                    idRegistroAfectado: $idRelacion,
                    valorAnterior: null,
                    valorNuevo: [
                        'id_informe_origen' => $idOrigen,
                        'id_informe_destino' => $idInforme,
                        'tipo_relacion' => 'CONSOLIDACION',
                    ],
                    detalle: sprintf('Se vinculó el informe regional #%d al consolidado nacional #%d.', $idOrigen, $idInforme)
                );

                foreach ($registrosOrigen as $registroOrigen) {
                    $idEstado = (int) $registroOrigen['id_estado'];
                    if (!$this->estadoActivoEnRegion(
                        $idEstado,
                        (int) $origen['id_region_creador']
                    )) {
                        throw new DomainException(sprintf(
                            'El registro #%d del informe regional #%d tiene un estado fuera de su región o deshabilitado.',
                            (int) $registroOrigen['id_registro'],
                            $idOrigen
                        ));
                    }

                    $detallesOrigen = $this->detalles->listarPorRegistro((int) $registroOrigen['id_registro']);
                    $detallesPorIndicador = $this->mapearYValidarDetalles($detallesOrigen, $idsEsperados, false);

                    $idRegistroDestino = $this->registros->crear(
                        $idInforme,
                        $idEstado,
                        $numeroDestino,
                        (string) $registroOrigen['nombre_institucion']
                    );

                    foreach ($idsEsperados as $idIndicador) {
                        $detalleOrigen = $detallesPorIndicador[$idIndicador];
                        $idDetalleDestino = $this->detalles->guardarValoresImportados(
                            $idRegistroDestino,
                            $idIndicador,
                            $detalleOrigen['valor_1'],
                            $detalleOrigen['valor_2']
                        );

                        $this->auditoria->registrar(
                            idUsuario: $idUsuario,
                            accion: 'IMPORTAR_DETALLE_I2',
                            tablaAfectada: 'detalle_informe_2',
                            idRegistroAfectado: $idDetalleDestino,
                            valorAnterior: null,
                            valorNuevo: [
                                'id_registro_destino' => $idRegistroDestino,
                                'id_indicador_2' => $idIndicador,
                                'valor_1_calculado' => $detalleOrigen['valor_1'],
                                'valor_2_calculado' => $detalleOrigen['valor_2'],
                            ],
                            detalle: sprintf(
                                'Importación del informe regional #%d al nacional #%d, registro destino #%d.',
                                $idOrigen,
                                $idInforme,
                                $idRegistroDestino
                            )
                        );
                    }

                    $this->auditoria->registrar(
                        idUsuario: $idUsuario,
                        accion: 'IMPORTAR_REGISTRO_I2',
                        tablaAfectada: 'registros_informe_2',
                        idRegistroAfectado: $idRegistroDestino,
                        valorAnterior: null,
                        valorNuevo: [
                            'id_informe_origen' => $idOrigen,
                            'numero' => $numeroDestino,
                            'id_estado' => $idEstado,
                            'nombre_institucion' => $registroOrigen['nombre_institucion'],
                        ],
                        detalle: sprintf('Registro importado desde el informe regional #%d.', $idOrigen)
                    );

                    $numeroDestino++;
                    $totalRegistros++;
                }
            }

            if ($totalRegistros < 1) {
                throw new DomainException('No se importó ningún registro regional.');
            }

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuario,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'IMPORTAR_REGIONALES_I2',
                estadoAnterior: null,
                estadoNuevo: null,
                observacion: sprintf(
                    'Se importaron %d informes regionales y %d registros institución/estado.',
                    count($idsOrigen),
                    $totalRegistros
                )
            );

            $this->auditoria->registrar(
                idUsuario: $idUsuario,
                accion: 'IMPORTAR_REGIONALES_I2',
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: ['total_registros' => 0],
                valorNuevo: [
                    'informes_origen' => $idsOrigen,
                    'total_informes_origen' => count($idsOrigen),
                    'total_registros_importados' => $totalRegistros,
                ],
                detalle: sprintf('Importación de informes regionales para el consolidado nacional #%d.', $idInforme)
            );

            $this->conexion->commit();

            return [
                'total_informes' => count($idsOrigen),
                'total_registros' => $totalRegistros,
            ];
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Devuelve el historial de cambios reales introducidos por Coordinación Nacional.
     * Solo devuelve eventos vinculados a los detalles del consolidado solicitado.
     *
     * @return list<array<string,mixed>>
     */
    public function listarModificacionesNacionales(int $idInforme, int $idUsuario): array
    {
        if ($idInforme < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException('Los identificadores no son válidos.');
        }

        $asignacion = $this->obtenerAsignacionPermitida($idUsuario, [2]);
        $this->validarAsignacionNacional($asignacion);
        $this->validarInformePropio($idInforme, $idUsuario, $asignacion);

        $sql = "
            SELECT
                a.id_auditoria,
                a.id_usuario,
                a.fecha_hora,
                a.valor_anterior,
                a.valor_nuevo,
                ri.numero AS numero_registro,
                ri.nombre_institucion,
                e.nombre AS nombre_estado,
                i.orden AS orden_indicador,
                i.nombre AS nombre_indicador,
                i.dimension_1,
                i.dimension_2,
                u.nombre AS nombre_usuario,
                u.apellido AS apellido_usuario
            FROM auditoria a
            INNER JOIN detalle_informe_2 d
                ON d.id_detalle = a.id_registro_afectado
            INNER JOIN registros_informe_2 ri
                ON ri.id_registro = d.id_registro
            INNER JOIN estados e
                ON e.id_estado = ri.id_estado
            INNER JOIN indicadores_informe_2 i
                ON i.id_indicador_2 = d.id_indicador_2
            LEFT JOIN usuarios u
                ON u.id_usuario = a.id_usuario
            WHERE ri.id_informe = :id_informe
              AND a.tabla_afectada = 'detalle_informe_2'
              AND a.accion = 'CORREGIR_VALORES_I2_NACIONAL'
            ORDER BY a.fecha_hora ASC, a.id_auditoria ASC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe' => $idInforme]);
        $filas = $consulta->fetchAll(PDO::FETCH_ASSOC);
        $resultado = [];

        foreach ($filas as $fila) {
            $anterior = json_decode((string) ($fila['valor_anterior'] ?? ''), true);
            $nuevo = json_decode((string) ($fila['valor_nuevo'] ?? ''), true);
            if (!is_array($anterior) || !is_array($nuevo)) {
                continue;
            }

            $motivo = trim((string) ($nuevo['motivo_modificacion'] ?? ''));
            if ($motivo === '') {
                // No se imprime como justificada una edición histórica sin motivo.
                continue;
            }

            $fila['valor_1_anterior'] = (string) ($anterior['valor_1'] ?? '');
            $fila['valor_2_anterior'] = (string) ($anterior['valor_2'] ?? '');
            $fila['valor_1_nuevo'] = (string) ($nuevo['valor_1'] ?? '');
            $fila['valor_2_nuevo'] = (string) ($nuevo['valor_2'] ?? '');
            $fila['motivo_modificacion'] = $motivo;
            $nombreUsuario = trim((string) ($fila['nombre_usuario'] ?? '') . ' ' . (string) ($fila['apellido_usuario'] ?? ''));
            $fila['usuario_modificador'] = $nombreUsuario !== ''
                ? $nombreUsuario
                : 'Usuario #' . (int) $fila['id_usuario'];
            $resultado[] = $fila;
        }

        return $resultado;
    }

    /** Guarda valores finales y exige el motivo cuando cambie cualquier dimensión. */
    public function guardarValoresFinalesNacionales(
        int $idInforme,
        int $idUsuario,
        array $valoresFinales,
        array $motivosModificacion = []
    ): void {
        if ($idInforme < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException('Los identificadores no son válidos.');
        }
        if ($valoresFinales === []) {
            throw new InvalidArgumentException('Debes proporcionar los valores finales de los registros importados.');
        }

        $this->iniciarTransaccionSegura();

        try {
            $asignacion = $this->obtenerAsignacionPermitida($idUsuario, [2]);
            $this->validarAsignacionNacional($asignacion);
            $informe = $this->bloquearYValidarInformeEnEdicion($idInforme, $idUsuario, $asignacion);
            $this->reglasPeriodo->validarPeriodoParaInforme((int) $informe['id_periodo'], 2);

            $relaciones = $this->relaciones->listarOrigenesPorDestino($idInforme);
            if ($relaciones === []) {
                throw new DomainException('Primero debes importar los informes regionales enviados.');
            }

            $catalogo = $this->obtenerCatalogoCompleto();
            $idsEsperados = $this->idsCatalogo($catalogo);
            $registros = $this->registros->listarPorInforme($idInforme);
            if ($registros === []) {
                throw new DomainException('El consolidado nacional no contiene registros para revisar.');
            }

            $idsRegistroEsperados = array_map(
                static fn(array $registro): int => (int) $registro['id_registro'],
                $registros
            );
            $idsRegistroEnviados = [];
            $registroPorId = [];
            foreach ($registros as $registroNacional) {
                $registroPorId[(int) $registroNacional['id_registro']] = $registroNacional;
            }

            foreach ($valoresFinales as $idRegistroBruto => $valoresIndicadores) {
                $idRegistro = filter_var((string) $idRegistroBruto, FILTER_VALIDATE_INT);
                if ($idRegistro === false || $idRegistro < 1 || !is_array($valoresIndicadores)) {
                    throw new InvalidArgumentException('Se recibió un registro final con formato inválido.');
                }
                if (!in_array((int) $idRegistro, $idsRegistroEsperados, true)) {
                    throw new DomainException('No puedes modificar registros que no pertenecen a este consolidado.');
                }

                $detalleActual = $this->mapearYValidarDetalles(
                    $this->detalles->listarPorRegistro((int) $idRegistro),
                    $idsEsperados,
                    false
                );
                $valoresValidados = $this->validarValoresFinalesFila($valoresIndicadores, $idsEsperados);

                foreach ($idsEsperados as $idIndicador) {
                    $anterior = $detalleActual[$idIndicador];
                    $nuevoValor1 = $valoresValidados[$idIndicador]['valor_1'];
                    $nuevoValor2 = $valoresValidados[$idIndicador]['valor_2'];

                    // Si aún no había valor final guardado, se compara contra el valor
                    // calculado/importado. Si ya existía, se compara contra el último final.
                    $base1 = is_numeric($anterior['valor_1_final'] ?? null)
                        ? $this->validarDecimal($anterior['valor_1_final'], 'Valor anterior de dimensión 1')
                        : $this->validarDecimal($anterior['valor_1_calculado'] ?? $anterior['valor_1'], 'Valor fuente de dimensión 1');
                    $base2 = is_numeric($anterior['valor_2_final'] ?? null)
                        ? $this->validarDecimal($anterior['valor_2_final'], 'Valor anterior de dimensión 2')
                        : $this->validarDecimal($anterior['valor_2_calculado'] ?? $anterior['valor_2'], 'Valor fuente de dimensión 2');

                    $cambioDetectado = ($nuevoValor1 !== $base1) || ($nuevoValor2 !== $base2);
                    $motivosRegistro = $motivosModificacion[(int) $idRegistro] ?? [];
                    if (!is_array($motivosRegistro)) {
                        throw new InvalidArgumentException(sprintf(
                            'Los motivos del registro #%d tienen un formato inválido.',
                            (int) $idRegistro
                        ));
                    }
                    $motivoBruto = $motivosRegistro[$idIndicador] ?? '';
                    if (!is_string($motivoBruto)) {
                        throw new InvalidArgumentException(sprintf(
                            'El motivo del registro #%d, indicador #%d tiene un formato inválido.',
                            (int) $idRegistro,
                            $idIndicador
                        ));
                    }
                    $motivo = trim($motivoBruto);
                    $longitudMotivo = preg_match_all('/./us', $motivo);
                    if ($longitudMotivo === false || $longitudMotivo > 500) {
                        throw new InvalidArgumentException('Cada motivo de modificación debe tener como máximo 500 caracteres válidos.');
                    }
                    if ($cambioDetectado && $motivo === '') {
                        $nombreInstitucion = (string) ($registroPorId[(int) $idRegistro]['nombre_institucion'] ?? ('#' . $idRegistro));
                        throw new DomainException(sprintf(
                            'Debes explicar por qué modificaste el indicador %d del registro "%s".',
                            $idIndicador,
                            $nombreInstitucion
                        ));
                    }

                    $idDetalle = $this->detalles->guardarValoresFinales(
                        (int) $idRegistro,
                        $idIndicador,
                        $nuevoValor1,
                        $nuevoValor2
                    );
                    $actual = $this->detalles->buscarPorRegistroEIndicador((int) $idRegistro, $idIndicador);
                    if ($actual === null) {
                        throw new RuntimeException('No fue posible verificar los valores finales guardados.');
                    }

                    // El historial/PDF contiene solo cambios de valor reales. Guardar sin
                    // cambios inicializa las columnas finales, pero no genera una anotación.
                    if ($cambioDetectado) {
                        $this->auditoria->registrar(
                            idUsuario: $idUsuario,
                            accion: 'CORREGIR_VALORES_I2_NACIONAL',
                            tablaAfectada: 'detalle_informe_2',
                            idRegistroAfectado: $idDetalle,
                            valorAnterior: [
                                'valor_1' => $base1,
                                'valor_2' => $base2,
                            ],
                            valorNuevo: [
                                'valor_1' => $actual['valor_1_final'],
                                'valor_2' => $actual['valor_2_final'],
                                'motivo_modificacion' => $motivo,
                            ],
                            detalle: sprintf(
                                'Informe 2 nacional #%d, registro #%d, indicador #%d. Motivo de modificación: %s',
                                $idInforme,
                                (int) $idRegistro,
                                $idIndicador,
                                $motivo
                            )
                        );
                    }
                }
                $idsRegistroEnviados[] = (int) $idRegistro;
            }

            sort($idsRegistroEsperados, SORT_NUMERIC);
            sort($idsRegistroEnviados, SORT_NUMERIC);
            if ($idsRegistroEsperados !== $idsRegistroEnviados) {
                throw new DomainException('Debes revisar y guardar los valores finales de todos los registros del consolidado.');
            }

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuario,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'GUARDAR_FINALES_I2_NACIONAL',
                estadoAnterior: null,
                estadoNuevo: null,
                observacion: sprintf('Se guardaron valores finales de %d registros del Informe 2 nacional.', count($registros))
            );
            $this->auditoria->registrar(
                idUsuario: $idUsuario,
                accion: 'GUARDAR_FINALES_I2_NACIONAL',
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: null,
                valorNuevo: ['total_registros_revisados' => count($registros)],
                detalle: sprintf('Guardado de valores finales del consolidado nacional #%d.', $idInforme)
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        }
    }

    /** Finaliza el consolidado nacional cuando todos los valores finales están completos. */
    public function enviarConsolidacionNacional(int $idInforme, int $idUsuario): void
    {
        if ($idInforme < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException('Los identificadores no son válidos.');
        }

        $this->iniciarTransaccionSegura();

        try {
            $asignacion = $this->obtenerAsignacionPermitida($idUsuario, [2]);
            $this->validarAsignacionNacional($asignacion);
            $informe = $this->bloquearYValidarInformeEnEdicion($idInforme, $idUsuario, $asignacion);
            $this->reglasPeriodo->validarPeriodoParaInforme((int) $informe['id_periodo'], 2);

            $disponibilidad = $this->disponibilidad->evaluar(2, (int) $informe['id_periodo'], $idUsuario);
            if (!(bool) ($disponibilidad['disponible'] ?? false)) {
                throw new DomainException((string) ($disponibilidad['mensaje'] ?? 'La consolidación nacional no está disponible.'));
            }

            $idsOrigenEsperados = [];
            foreach (($disponibilidad['participantes'] ?? []) as $participante) {
                $idOrigen = (int) ($participante['id_informe'] ?? 0);
                if ($idOrigen < 1 || ($participante['estado_informe'] ?? null) !== 'ENVIADO') {
                    throw new DomainException('Todos los informes regionales requeridos deben permanecer enviados.');
                }
                $idsOrigenEsperados[] = $idOrigen;
            }
            $idsOrigenRelacionados = array_map(
                static fn(array $relacion): int => (int) $relacion['id_informe_origen'],
                $this->relaciones->listarOrigenesPorDestino($idInforme)
            );
            sort($idsOrigenEsperados, SORT_NUMERIC);
            sort($idsOrigenRelacionados, SORT_NUMERIC);
            if ($idsOrigenEsperados === [] || $idsOrigenEsperados !== $idsOrigenRelacionados) {
                throw new DomainException('Las relaciones del consolidado no coinciden con todos los informes regionales requeridos.');
            }

            $catalogo = $this->obtenerCatalogoCompleto();
            $idsEsperados = $this->idsCatalogo($catalogo);
            $registros = $this->registros->listarPorInforme($idInforme);
            if ($registros === []) {
                throw new DomainException('No puedes enviar un consolidado nacional vacío.');
            }

            foreach ($registros as $registro) {
                $detalles = $this->mapearYValidarDetalles(
                    $this->detalles->listarPorRegistro((int) $registro['id_registro']),
                    $idsEsperados,
                    true
                );
                foreach ($idsEsperados as $idIndicador) {
                    $detalle = $detalles[$idIndicador];
                    if (!is_numeric($detalle['valor_1_final'] ?? null)
                        || !is_numeric($detalle['valor_2_final'] ?? null)) {
                        throw new DomainException(sprintf(
                            'El registro #%d aún tiene valores finales pendientes en el indicador %d.',
                            (int) $registro['id_registro'],
                            $idIndicador
                        ));
                    }
                }
            }

            $this->marcarEnviado($idInforme);
            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuario,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'ENVIAR_ESTADISTICA_NACIONAL',
                estadoAnterior: 'BORRADOR',
                estadoNuevo: 'ENVIADO',
                observacion: sprintf('La Coordinación Nacional finalizó el Informe 2 con %d registros.', count($registros))
            );
            $this->auditoria->registrar(
                idUsuario: $idUsuario,
                accion: 'ENVIAR_ESTADISTICA_NACIONAL',
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: ['estado_informe' => 'BORRADOR'],
                valorNuevo: ['estado_informe' => 'ENVIADO', 'total_registros' => count($registros)],
                detalle: sprintf('Finalización nacional del Informe 2 #%d.', $idInforme)
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        }
    }

    private function obtenerAsignacionPermitida(int $idUsuario, array $roles): AsignacionUsuario
    {
        if ($idUsuario < 1) {
            throw new InvalidArgumentException('El usuario no es válido.');
        }

        $asignacion = $this->asignaciones->buscarActivaPorUsuario($idUsuario);
        if ($asignacion === null || !$asignacion->esActiva()) {
            throw new DomainException('Tu usuario no tiene una asignación activa.');
        }

        if (!in_array($asignacion->idRol, $roles, true)) {
            throw new DomainException('Tu rol no está autorizado para gestionar Estadística Regional.');
        }

        if ($asignacion->idRol === 3) {
            if (
                $asignacion->idRegion === null
                || $asignacion->idEstado !== null
                || !$this->regionActiva($asignacion->idRegion)
            ) {
                throw new DomainException('La asignación regional debe tener una región activa y no debe estar limitada a un estado específico.');
            }
        } elseif ($asignacion->idRol === 2) {
            $this->validarAsignacionNacional($asignacion);
        }

        return $asignacion;
    }

    private function validarAsignacionNacional(AsignacionUsuario $asignacion): void
    {
        if ($asignacion->idRol !== 2 || $asignacion->idRegion !== null || $asignacion->idEstado !== null) {
            throw new DomainException('La asignación nacional no debe tener región ni estado específicos.');
        }
    }

    private function validarInformePropio(
        int $idInforme,
        int $idUsuario,
        AsignacionUsuario $asignacion
    ): array {
        $informe = $this->informes->buscarPorId($idInforme);
        if ($informe === null) {
            throw new DomainException('El informe de Estadística Regional no existe.');
        }
        if ((int) ($informe['id_tipo_informe'] ?? 0) !== 2) {
            throw new DomainException('El informe seleccionado no corresponde a Estadística Regional.');
        }
        if ((int) ($informe['tipo_informe_activo'] ?? 0) !== 1) {
            throw new DomainException('El tipo de informe está inactivo.');
        }
        if ((int) ($informe['id_usuario_creador'] ?? 0) !== $idUsuario
            || (int) ($informe['id_asignacion_creador'] ?? 0) !== $asignacion->idAsignacion) {
            throw new DomainException('Solo puedes acceder a un informe creado desde tu asignación activa.');
        }
        if ((int) ($informe['rol_creador'] ?? 0) !== $asignacion->idRol) {
            throw new DomainException('El rol creador del informe no coincide con tu asignación activa.');
        }
        return $informe;
    }

    private function bloquearYValidarInformeEnEdicion(
        int $idInforme,
        int $idUsuario,
        AsignacionUsuario $asignacion
    ): array {
        $consulta = $this->conexion->prepare("
            SELECT estado_informe
            FROM informes
            WHERE id_informe = :id_informe
            FOR UPDATE
        ");
        $consulta->execute(['id_informe' => $idInforme]);
        $estado = $consulta->fetchColumn();

        if ($estado === false) {
            throw new DomainException('El informe seleccionado no existe.');
        }
        if ($estado !== 'BORRADOR') {
            throw new DomainException('Solo se pueden modificar informes que estén en estado BORRADOR.');
        }

        $informe = $this->validarInformePropio($idInforme, $idUsuario, $asignacion);
        $this->reglasPeriodo->validarPeriodoParaInforme((int) $informe['id_periodo'], $asignacion->idRol);

        return $informe;
    }

    private function obtenerCatalogoCompleto(): array
    {
        $catalogo = $this->indicadores->listarActivos();
        if (count($catalogo) !== 22) {
            throw new DomainException(
                sprintf('El catálogo del Informe 2 debe tener 22 indicadores activos; actualmente tiene %d.', count($catalogo))
            );
        }

        return $catalogo;
    }

    private function idsCatalogo(array $catalogo): array
    {
        $ids = array_map(
            static fn(array $indicador): int => (int) $indicador['id_indicador_2'],
            $catalogo
        );
        sort($ids, SORT_NUMERIC);
        if (count(array_unique($ids)) !== 22) {
            throw new DomainException('El catálogo del Informe 2 contiene identificadores repetidos.');
        }

        return $ids;
    }

    private function listarEstadosDisponibles(AsignacionUsuario $asignacion): array
    {
        $sql = "
            SELECT
                e.id_estado,
                e.nombre AS nombre_estado,
                e.id_region,
                r.nombre AS nombre_region
            FROM estados e
            INNER JOIN regiones r
                ON r.id_region = e.id_region
            WHERE e.activo = 1
              AND r.activo = 1
        ";
        $parametros = [];
        if ($asignacion->idRol === 3) {
            $sql .= ' AND e.id_region = :id_region';
            $parametros['id_region'] = $asignacion->idRegion;
        }
        $sql .= ' ORDER BY r.nombre ASC, e.nombre ASC';

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    private function validarEstadoParaRegional(int $idEstado, AsignacionUsuario $asignacion): void
    {
        if ($asignacion->idRol !== 3 || $asignacion->idRegion === null) {
            throw new DomainException('Solo una asignación regional puede introducir registros en Estadística Regional.');
        }
        $consulta = $this->conexion->prepare("
            SELECT e.id_estado, e.id_region, e.activo AS estado_activo, r.activo AS region_activa
            FROM estados e
            INNER JOIN regiones r ON r.id_region = e.id_region
            WHERE e.id_estado = :id_estado
            LIMIT 1
        ");
        $consulta->execute(['id_estado' => $idEstado]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);

        if ($fila === false
            || (int) $fila['estado_activo'] !== 1
            || (int) $fila['region_activa'] !== 1
            || (int) $fila['id_region'] !== $asignacion->idRegion) {
            throw new DomainException('El estado seleccionado no está habilitado dentro de tu región asignada.');
        }
    }

    private function estadoActivoEnRegion(int $idEstado, int $idRegion): bool
    {
        $consulta = $this->conexion->prepare("
            SELECT 1
            FROM estados e
            INNER JOIN regiones r ON r.id_region = e.id_region
            WHERE e.id_estado = :id_estado
              AND e.id_region = :id_region
              AND e.activo = 1
              AND r.activo = 1
            LIMIT 1
        ");
        $consulta->execute([
            'id_estado' => $idEstado,
            'id_region' => $idRegion,
        ]);
        return $consulta->fetchColumn() !== false;
    }

    private function regionActiva(int $idRegion): bool
    {
        $consulta = $this->conexion->prepare('SELECT activo FROM regiones WHERE id_region = :id_region LIMIT 1');
        $consulta->execute(['id_region' => $idRegion]);
        return (int) $consulta->fetchColumn() === 1;
    }

    private function buscarInformeRegionalDeOrigenBloqueado(
        int $idInforme,
        int $idPeriodo,
        int $idRegionEsperada
    ): ?array {
        $sql = "
            SELECT
                i.id_informe,
                i.id_tipo_informe,
                i.id_periodo,
                i.id_asignacion_creador,
                i.estado_informe,
                a.id_usuario,
                a.id_rol,
                a.id_region,
                a.id_estado,
                COALESCE(a.id_region, e.id_region) AS id_region_creador,
                a.activo AS asignacion_activa,
                r.activo AS region_activa
            FROM informes i
            INNER JOIN asignaciones_usuarios a
                ON a.id_asignacion = i.id_asignacion_creador
            LEFT JOIN estados e
                ON e.id_estado = a.id_estado
            INNER JOIN regiones r
                ON r.id_region = COALESCE(a.id_region, e.id_region)
            WHERE i.id_informe = :id_informe
            LIMIT 1
            FOR UPDATE
        ";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe' => $idInforme]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);

        if ($fila === false
            || (int) $fila['id_tipo_informe'] !== 2
            || (int) $fila['id_periodo'] !== $idPeriodo
            || $fila['estado_informe'] !== 'ENVIADO'
            || (int) $fila['id_rol'] !== 3
            || (int) $fila['asignacion_activa'] !== 1
            || (int) $fila['region_activa'] !== 1
            || (int) $fila['id_region_creador'] !== $idRegionEsperada) {
            return null;
        }

        return $fila;
    }

    private function validarValoresDeFila(array $valores, array $idsEsperados): array
    {
        $mapa = [];
        foreach ($valores as $idBruto => $fila) {
            $id = filter_var((string) $idBruto, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1 || !is_array($fila)) {
                throw new InvalidArgumentException('Uno de los indicadores recibidos no tiene un formato válido.');
            }
            $mapa[(int) $id] = $fila;
        }

        $idsRecibidos = array_keys($mapa);
        sort($idsRecibidos, SORT_NUMERIC);
        if ($idsRecibidos !== $idsEsperados) {
            throw new InvalidArgumentException('Cada registro debe incluir los 22 indicadores activos del Informe 2.');
        }

        $resultado = [];
        foreach ($idsEsperados as $idIndicador) {
            $fila = $mapa[$idIndicador];
            if (!array_key_exists('valor_1', $fila) || !array_key_exists('valor_2', $fila)) {
                throw new InvalidArgumentException("Faltan los valores de las dos dimensiones del indicador {$idIndicador}.");
            }
            $resultado[$idIndicador] = [
                'valor_1' => $this->validarDecimal($fila['valor_1'], "Indicador {$idIndicador}, dimensión 1"),
                'valor_2' => $this->validarDecimal($fila['valor_2'], "Indicador {$idIndicador}, dimensión 2"),
            ];
        }

        return $resultado;
    }

    private function validarValoresFinalesFila(array $valores, array $idsEsperados): array
    {
        return $this->validarValoresDeFila($valores, $idsEsperados);
    }

    private function validarDetallesCompletos(array $detalles, array $idsEsperados, bool $exigirFinales): void
    {
        $mapa = $this->mapearYValidarDetalles($detalles, $idsEsperados, $exigirFinales);
        foreach ($idsEsperados as $idIndicador) {
            $detalle = $mapa[$idIndicador];
            if (!is_numeric($detalle['valor_1'] ?? null) || !is_numeric($detalle['valor_2'] ?? null)) {
                throw new DomainException("El indicador {$idIndicador} tiene valores fuente incompletos.");
            }
            if ($exigirFinales && (!is_numeric($detalle['valor_1_final'] ?? null)
                || !is_numeric($detalle['valor_2_final'] ?? null))) {
                throw new DomainException("El indicador {$idIndicador} tiene valores finales pendientes.");
            }
        }
    }

    private function mapearYValidarDetalles(array $detalles, array $idsEsperados, bool $exigirFinales): array
    {
        $mapa = [];
        foreach ($detalles as $detalle) {
            $id = (int) ($detalle['id_indicador_2'] ?? 0);
            if ($id < 1 || isset($mapa[$id])) {
                throw new DomainException('Un registro contiene identificadores de indicadores inválidos o repetidos.');
            }
            $mapa[$id] = $detalle;
        }
        $idsActuales = array_keys($mapa);
        sort($idsActuales, SORT_NUMERIC);
        if ($idsActuales !== $idsEsperados) {
            throw new DomainException('Cada registro debe tener exactamente los 22 indicadores activos del Informe 2.');
        }
        if ($exigirFinales) {
            foreach ($idsEsperados as $id) {
                if (!is_numeric($mapa[$id]['valor_1_final'] ?? null)
                    || !is_numeric($mapa[$id]['valor_2_final'] ?? null)) {
                    throw new DomainException("El indicador {$id} tiene valores finales pendientes.");
                }
            }
        }
        return $mapa;
    }

    private function valoresDeFilaVacios(mixed $valores): bool
    {
        if (!is_array($valores)) {
            return true;
        }
        foreach ($valores as $fila) {
            if (!is_array($fila)) {
                continue;
            }
            foreach (['valor_1', 'valor_2'] as $campo) {
                if (isset($fila[$campo]) && trim((string) $fila[$campo]) !== '') {
                    return false;
                }
            }
        }
        return true;
    }

    private function leerIdOpcional(mixed $valor): ?int
    {
        if ($valor === null || trim((string) $valor) === '') {
            return null;
        }
        $id = filter_var((string) $valor, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new InvalidArgumentException('El identificador de uno de los registros no es válido.');
        }
        return (int) $id;
    }

    private function validarDecimal(mixed $valor, string $campo): string
    {
        if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
            throw new InvalidArgumentException("{$campo}: introduce un valor numérico válido.");
        }
        if (is_float($valor) && !is_finite($valor)) {
            throw new InvalidArgumentException("{$campo}: el valor no es válido.");
        }
        $valor = trim((string) $valor);
        if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $valor)) {
            throw new InvalidArgumentException("{$campo}: introduce un número no negativo con máximo dos decimales.");
        }
        [$entero, $decimal] = array_pad(explode('.', $valor, 2), 2, '');
        $entero = ltrim($entero, '0');
        $entero = $entero === '' ? '0' : $entero;
        return $entero . '.' . str_pad($decimal, 2, '0');
    }

    private function marcarEnviado(int $idInforme): void
    {
        $consulta = $this->conexion->prepare("
            UPDATE informes
            SET estado_informe = 'ENVIADO',
                fecha_envio = CURRENT_TIMESTAMP
            WHERE id_informe = :id_informe
              AND estado_informe = 'BORRADOR'
        ");
        $consulta->execute(['id_informe' => $idInforme]);
        if ($consulta->rowCount() !== 1) {
            throw new DomainException('No fue posible cambiar el informe a ENVIADO. Verifica su estado.');
        }
    }

    private function iniciarTransaccionSegura(): void
    {
        if ($this->conexion->inTransaction()) {
            throw new RuntimeException('Ya existe una transacción activa en esta conexión.');
        }
        $this->conexion->beginTransaction();
    }
}
