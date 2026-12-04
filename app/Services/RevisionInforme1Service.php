<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AsignacionUsuario;
use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\AuditoriaRepository;
use App\Repositories\MovimientoInformeRepository;
use App\Repositories\RevisionInforme1Repository;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Revisión jerárquica del Informe 1 (sección 21 del documento maestro).
 *
 * Paso 1: Coordinación Estadal revisa, uno por uno, los informes ENVIADOS
 * por los subcoordinadores de su estado.
 *
 * Reglas principales:
 *  - Los valores originales del subcoordinador NUNCA se modifican
 *    (viven en detalle_informe_1).
 *  - Los cambios del estadal se guardan en revisiones_detalle_informe_1.
 *  - Todo cambio exige un motivo y queda en auditoria.
 *  - Este servicio todavía NO consolida: eso se conecta en el paso 2.
 */
final class RevisionInforme1Service
{
    private const ROL_ESTADAL = 4;
    private const LONGITUD_MAXIMA_MOTIVO = 500;

    private RevisionInforme1Repository $revisiones;
    private AsignacionUsuarioRepository $asignaciones;
    private AuditoriaRepository $auditoria;
    private MovimientoInformeRepository $movimientos;
    private ReglasPeriodoInformeService $reglasPeriodo;

    public function __construct(
        private PDO $conexion
    ) {
        $this->revisiones = new RevisionInforme1Repository($conexion);
        $this->asignaciones = new AsignacionUsuarioRepository($conexion);
        $this->auditoria = new AuditoriaRepository($conexion);
        $this->movimientos = new MovimientoInformeRepository($conexion);
        $this->reglasPeriodo = new ReglasPeriodoInformeService($conexion);
    }

    /* ==================================================================
     * CONSULTAS (no escriben en la base de datos)
     * ================================================================ */

    /**
     * Datos de la pantalla principal: los informes de los subcoordinadores
     * del estado, identificados por autor, con el estado de su revisión.
     */
    public function obtenerListado(
        int $idUsuario,
        ?int $idPeriodoSolicitado
    ): array {
        $asignacion = $this->contextoEstadal($idUsuario);

        $periodos = $this->revisiones->listarPeriodos();

        if ($periodos === []) {
            throw new DomainException(
                'Todavía no hay períodos registrados.'
            );
        }

        $periodo = null;

        if ($idPeriodoSolicitado !== null) {
            foreach ($periodos as $candidato) {
                if ((int) $candidato['id_periodo'] === $idPeriodoSolicitado) {
                    $periodo = $candidato;
                    break;
                }
            }

            if ($periodo === null) {
                throw new DomainException('El período solicitado no existe.');
            }
        } else {
            foreach ($periodos as $candidato) {
                if ($candidato['estado_periodo'] === 'ABIERTO') {
                    $periodo = $candidato;
                    break;
                }
            }

            $periodo ??= $periodos[0];
        }

        $fuentes = $this->revisiones->listarFuentes(
            (int) $asignacion->idEstado,
            (int) $asignacion->idRegion,
            (int) $periodo['id_periodo']
        );

        $totalEnviadas = 0;
        $totalRevisadas = 0;

        foreach ($fuentes as $indice => $fuente) {
            $enviado = ($fuente['estado_informe'] ?? null) === 'ENVIADO';
            $estadoRevision = $fuente['estado_revision'] ?? null;

            if ($enviado) {
                $totalEnviadas++;
            }

            if ($estadoRevision === 'REVISADO') {
                $totalRevisadas++;
            }

            $fuentes[$indice]['autor'] = $this->nombreCompleto(
                $fuente['nombre_usuario'] ?? null,
                $fuente['apellido_usuario'] ?? null
            );
            $fuentes[$indice]['enviado'] = $enviado;
            $fuentes[$indice]['estado_revision'] = $estadoRevision ?? 'SIN_INICIAR';
            $fuentes[$indice]['total_modificados'] = (int) ($fuente['total_modificados'] ?? 0);
        }

        $total = count($fuentes);

        return [
            'asignacion' => $asignacion,
            'periodos' => $periodos,
            'periodo' => $periodo,
            'periodoAbierto' => $periodo['estado_periodo'] === 'ABIERTO',
            'fuentes' => $fuentes,
            'resumen' => [
                'total' => $total,
                'enviadas' => $totalEnviadas,
                'revisadas' => $totalRevisadas,
                'listo_para_consolidar' => $total > 0
                    && $totalEnviadas === $total
                    && $totalRevisadas === $total,
            ],
        ];
    }

    /** Datos de la pantalla de revisión de UN informe de subcoordinador. */
    public function obtenerDetalleFuente(
        int $idUsuario,
        int $idInformeOrigen
    ): array {
        $asignacion = $this->contextoEstadal($idUsuario);
        $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);

        if ($fuente['estado_informe'] !== 'ENVIADO') {
            throw new DomainException(
                'Este informe todavía no ha sido enviado por el subcoordinador, por lo que no puede revisarse.'
            );
        }

        $revision = $this->revisiones->buscarRevisionPorOrigen($idInformeOrigen);
        $detalles = [];

        if ($revision === null) {
            foreach ($this->revisiones->listarOriginalesDeInforme($idInformeOrigen) as $fila) {
                $orden = (int) $fila['orden'];
                $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $capellan = $this->normalizarDecimal($fila['capellan'], $etiquetaUno);
                $voluntario = $this->normalizarDecimal($fila['voluntario'], $etiquetaDos);

                $detalles[] = [
                    'id_indicador' => (int) $fila['id_indicador'],
                    'nombre' => (string) $fila['nombre'],
                    'orden' => $orden,
                    'capellan_original' => $capellan,
                    'voluntario_original' => $voluntario,
                    'capellan_revisado' => $capellan,
                    'voluntario_revisado' => $voluntario,
                    'motivo' => null,
                    'modificado' => false,
                ];
            }
        } else {
            foreach ($this->revisiones->listarDetalles((int) $revision['id_revision']) as $fila) {
                $orden = (int) $fila['orden'];
                $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $capellanOriginal = $this->normalizarDecimal($fila['capellan_original'], $etiquetaUno . ' originales');
                $voluntarioOriginal = $this->normalizarDecimal($fila['voluntario_original'], $etiquetaDos . ' originales');
                $capellanRevisado = $this->normalizarDecimal($fila['capellan_revisado'], $etiquetaUno . ' revisados');
                $voluntarioRevisado = $this->normalizarDecimal($fila['voluntario_revisado'], $etiquetaDos . ' revisados');

                $detalles[] = [
                    'id_indicador' => (int) $fila['id_indicador'],
                    'nombre' => (string) $fila['nombre'],
                    'orden' => $orden,
                    'capellan_original' => $capellanOriginal,
                    'voluntario_original' => $voluntarioOriginal,
                    'capellan_revisado' => $capellanRevisado,
                    'voluntario_revisado' => $voluntarioRevisado,
                    'motivo' => $fila['motivo'] !== null ? (string) $fila['motivo'] : null,
                    'modificado' => $capellanOriginal !== $capellanRevisado
                        || $voluntarioOriginal !== $voluntarioRevisado,
                ];
            }
        }

        $bloqueo = $this->motivoBloqueoEscritura($asignacion, $fuente);

        if (
            $bloqueo === null
            && $revision !== null
            && (int) $revision['id_asignacion_revisor'] !== $asignacion->idAsignacion
        ) {
            $bloqueo = 'Esta revisión fue iniciada desde otra asignación y no puedes modificarla.';
        }

        $estadoRevision = $revision['estado_revision'] ?? 'SIN_INICIAR';
        $totalModificados = count(array_filter(
            $detalles,
            static fn (array $detalle): bool => $detalle['modificado']
        ));

        $fuente['autor'] = $this->nombreCompleto(
            $fuente['nombre_usuario'] ?? null,
            $fuente['apellido_usuario'] ?? null
        );

        return [
            'asignacion' => $asignacion,
            'fuente' => $fuente,
            'revision' => $revision,
            'estadoRevision' => $estadoRevision,
            'detalles' => $detalles,
            'totalModificados' => $totalModificados,
            'motivoBloqueo' => $bloqueo,
            'consolidadoEnBorrador' => $this->revisiones->estadoInformeDestinoConsolidacion(
                (int) $fuente['id_informe']
            ) === 'BORRADOR',
            'puedeIniciar' => $bloqueo === null && $revision === null,
            'puedeEditar' => $bloqueo === null && $estadoRevision === 'EN_REVISION',
            'puedeMarcarRevisado' => $bloqueo === null && $estadoRevision === 'EN_REVISION',
            'puedeReabrir' => $bloqueo === null && $estadoRevision === 'REVISADO',
        ];
    }

    /* ==================================================================
     * ACCIONES (escriben en la base de datos dentro de una transacción)
     * ================================================================ */

    /** Crea la revisión y fija los valores originales como punto de partida. */
    public function iniciarRevision(int $idUsuario, int $idInformeOrigen): void
    {
        $asignacion = $this->contextoEstadal($idUsuario);

        $this->enTransaccion(function () use ($asignacion, $idUsuario, $idInformeOrigen): void {
            $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
            $this->exigirEscritura($asignacion, $fuente);

            if ($this->revisiones->buscarRevisionPorOrigen($idInformeOrigen, true) !== null) {
                throw new DomainException(
                    'La revisión de este informe ya había sido iniciada.'
                );
            }

            $idsEsperados = $this->revisiones->listarIdsIndicadoresSubcoordinador();

            $idRevision = $this->revisiones->crearRevision(
                $idInformeOrigen,
                $asignacion->idAsignacion
            );

            $creados = $this->revisiones->copiarOriginalesComoRevisados(
                $idRevision,
                $idInformeOrigen,
                $idUsuario
            );

            if ($idsEsperados === [] || $creados !== count($idsEsperados)) {
                throw new DomainException(sprintf(
                    'El informe del subcoordinador debe tener los %d indicadores completos para poder revisarse (se encontraron %d).',
                    count($idsEsperados),
                    $creados
                ));
            }

            $this->auditoria->registrar(
                $idUsuario,
                'INICIAR_REVISION_I1',
                'revisiones_informe',
                $idRevision,
                null,
                [
                    'id_informe_origen' => $idInformeOrigen,
                    'estado_revision' => 'EN_REVISION',
                    'indicadores' => $creados,
                ],
                'La Coordinación Estadal inició la revisión del informe de un subcoordinador.'
            );

            $this->movimientos->registrar(
                $idInformeOrigen,
                $idUsuario,
                null,
                null,
                'REVISION_INICIADA',
                'SIN_INICIAR',
                'EN_REVISION',
                'La Coordinación Estadal inició la revisión de este informe.'
            );
        });
    }

    /**
     * Guarda los valores revisados de todos los indicadores.
     *
     * @param mixed $valores  [id_indicador => ['capellan' => x, 'voluntario' => y]]
     * @param mixed $motivos  [id_indicador => texto]
     * @return int cantidad de indicadores cuyo registro cambió
     */
    public function guardarRevision(
        int $idUsuario,
        int $idInformeOrigen,
        mixed $valores,
        mixed $motivos
    ): int {
        if (!is_array($valores)) {
            throw new InvalidArgumentException(
                'No se recibieron los valores a guardar.'
            );
        }

        if (!is_array($motivos)) {
            $motivos = [];
        }

        $asignacion = $this->contextoEstadal($idUsuario);

        return $this->enTransaccion(
            function () use ($asignacion, $idUsuario, $idInformeOrigen, $valores, $motivos): int {
                $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
                $this->exigirEscritura($asignacion, $fuente);
                $revision = $this->exigirRevisionEnCurso($asignacion, $idInformeOrigen);
                $idRevision = (int) $revision['id_revision'];

                $detallesActuales = $this->revisiones->listarDetalles($idRevision);

                if ($detallesActuales === []) {
                    throw new DomainException(
                        'La revisión no contiene indicadores.'
                    );
                }

                $this->validarIndicadoresRecibidos($detallesActuales, $valores);

                $cambios = 0;

                foreach ($detallesActuales as $actual) {
                    $idIndicador = (int) $actual['id_indicador'];
                    $orden = (int) $actual['orden'];
                    $fila = $valores[$idIndicador] ?? null;

                    $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                    $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                    if (
                        !is_array($fila)
                        || !array_key_exists('capellan', $fila)
                        || !array_key_exists('voluntario', $fila)
                    ) {
                        throw new InvalidArgumentException(
                            "Indicador {$orden}: debes indicar {$etiquetaUno} y {$etiquetaDos}."
                        );
                    }

                    $capellanNuevo = $this->normalizarDecimal(
                        $fila['capellan'],
                        "Indicador {$orden}, {$etiquetaUno}"
                    );
                    $voluntarioNuevo = $this->normalizarDecimal(
                        $fila['voluntario'],
                        "Indicador {$orden}, {$etiquetaDos}"
                    );
                    $motivo = $this->normalizarMotivo(
                        $motivos[$idIndicador] ?? null,
                        $orden
                    );

                    $capellanOriginal = $this->normalizarDecimal($actual['capellan_original'], $etiquetaUno . ' originales');
                    $voluntarioOriginal = $this->normalizarDecimal($actual['voluntario_original'], $etiquetaDos . ' originales');
                    $capellanActual = $this->normalizarDecimal($actual['capellan_revisado'], $etiquetaUno . ' revisados');
                    $voluntarioActual = $this->normalizarDecimal($actual['voluntario_revisado'], $etiquetaDos . ' revisados');

                    $difiereDelOriginal = $capellanNuevo !== $capellanOriginal
                        || $voluntarioNuevo !== $voluntarioOriginal;

                    if ($difiereDelOriginal && $motivo === null) {
                        throw new InvalidArgumentException(
                            "Indicador {$orden}: cambiaste un valor, debes explicar el motivo."
                        );
                    }

                    if (!$difiereDelOriginal) {
                        // Si el valor vuelve al original, el motivo ya no aplica.
                        $motivo = null;
                    }

                    $motivoActual = ($actual['motivo'] ?? null) !== null && $actual['motivo'] !== ''
                        ? (string) $actual['motivo']
                        : null;

                    if (
                        $capellanNuevo === $capellanActual
                        && $voluntarioNuevo === $voluntarioActual
                        && $motivo === $motivoActual
                    ) {
                        continue;
                    }

                    $this->revisiones->actualizarDetalle(
                        $idRevision,
                        $idIndicador,
                        $capellanNuevo,
                        $voluntarioNuevo,
                        $motivo,
                        $idUsuario
                    );

                    $this->auditoria->registrar(
                        $idUsuario,
                        'REVISAR_I1_VALOR',
                        'revisiones_detalle_informe_1',
                        (int) $actual['id_revision_detalle'],
                        [
                            'id_informe_origen' => $idInformeOrigen,
                            'id_indicador' => $idIndicador,
                            'capellan_revisado' => $capellanActual,
                            'voluntario_revisado' => $voluntarioActual,
                            'motivo' => $motivoActual,
                        ],
                        [
                            'id_informe_origen' => $idInformeOrigen,
                            'id_indicador' => $idIndicador,
                            'capellan_original' => $capellanOriginal,
                            'voluntario_original' => $voluntarioOriginal,
                            'capellan_revisado' => $capellanNuevo,
                            'voluntario_revisado' => $voluntarioNuevo,
                            'motivo' => $motivo,
                        ],
                        $motivo
                    );

                    $cambios++;
                }

                if ($cambios > 0) {
                    $this->movimientos->registrar(
                        $idInformeOrigen,
                        $idUsuario,
                        null,
                        null,
                        'REVISION_GUARDADA',
                        'EN_REVISION',
                        'EN_REVISION',
                        sprintf('Se actualizaron %d indicador(es) durante la revisión.', $cambios)
                    );
                }

                return $cambios;
            }
        );
    }

    /** Cierra la revisión: sus valores ya pueden usarse al consolidar (paso 2). */
    public function marcarRevisado(int $idUsuario, int $idInformeOrigen): void
    {
        $asignacion = $this->contextoEstadal($idUsuario);

        $this->enTransaccion(function () use ($asignacion, $idUsuario, $idInformeOrigen): void {
            $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
            $this->exigirEscritura($asignacion, $fuente);
            $revision = $this->exigirRevisionEnCurso($asignacion, $idInformeOrigen);
            $idRevision = (int) $revision['id_revision'];

            $detalles = $this->revisiones->listarDetalles($idRevision);
            $idsEsperados = $this->revisiones->listarIdsIndicadoresSubcoordinador();

            if ($idsEsperados === [] || count($detalles) !== count($idsEsperados)) {
                throw new DomainException(
                    'La revisión no tiene todos los indicadores. No se puede marcar como revisada.'
                );
            }

            $modificados = 0;

            foreach ($detalles as $detalle) {
                $orden = (int) ($detalle['orden'] ?? 0);
                $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $difiere = $this->normalizarDecimal($detalle['capellan_original'], $etiquetaUno)
                        !== $this->normalizarDecimal($detalle['capellan_revisado'], $etiquetaUno)
                    || $this->normalizarDecimal($detalle['voluntario_original'], $etiquetaDos)
                        !== $this->normalizarDecimal($detalle['voluntario_revisado'], $etiquetaDos);

                if ($difiere) {
                    $modificados++;

                    if (trim((string) ($detalle['motivo'] ?? '')) === '') {
                        throw new DomainException(sprintf(
                            'El indicador %d fue modificado y no tiene motivo. Guarda el motivo antes de marcar como revisado.',
                            (int) $detalle['orden']
                        ));
                    }
                }
            }

            $this->revisiones->actualizarEstado($idRevision, 'REVISADO', true);

            $this->auditoria->registrar(
                $idUsuario,
                'COMPLETAR_REVISION_I1',
                'revisiones_informe',
                $idRevision,
                ['estado_revision' => 'EN_REVISION'],
                [
                    'estado_revision' => 'REVISADO',
                    'indicadores_modificados' => $modificados,
                ],
                'La Coordinación Estadal marcó como revisado el informe de un subcoordinador.'
            );

            $this->movimientos->registrar(
                $idInformeOrigen,
                $idUsuario,
                null,
                null,
                'REVISION_COMPLETADA',
                'EN_REVISION',
                'REVISADO',
                sprintf('Revisión completada con %d indicador(es) modificado(s).', $modificados)
            );
        });
    }

    /** Devuelve una revisión REVISADA a EN_REVISION (solo antes de consolidar). */
    public function reabrirRevision(int $idUsuario, int $idInformeOrigen): void
    {
        $asignacion = $this->contextoEstadal($idUsuario);

        $this->enTransaccion(function () use ($asignacion, $idUsuario, $idInformeOrigen): void {
            $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
            $this->exigirEscritura($asignacion, $fuente);

            $revision = $this->revisiones->buscarRevisionPorOrigen($idInformeOrigen, true);

            if ($revision === null) {
                throw new DomainException(
                    'Este informe todavía no tiene una revisión iniciada.'
                );
            }

            if ((int) $revision['id_asignacion_revisor'] !== $asignacion->idAsignacion) {
                throw new DomainException(
                    'Esta revisión fue iniciada desde otra asignación y no puedes modificarla.'
                );
            }

            if ($revision['estado_revision'] !== 'REVISADO') {
                throw new DomainException(
                    'Solo se puede reabrir una revisión que esté marcada como revisada.'
                );
            }

            $idRevision = (int) $revision['id_revision'];

            $this->revisiones->actualizarEstado($idRevision, 'EN_REVISION', false);

            $this->auditoria->registrar(
                $idUsuario,
                'REABRIR_REVISION_I1',
                'revisiones_informe',
                $idRevision,
                ['estado_revision' => 'REVISADO'],
                ['estado_revision' => 'EN_REVISION'],
                'La Coordinación Estadal reabrió la revisión de un informe.'
            );

            $this->movimientos->registrar(
                $idInformeOrigen,
                $idUsuario,
                null,
                null,
                'REVISION_REABIERTA',
                'REVISADO',
                'EN_REVISION',
                'La Coordinación Estadal reabrió la revisión de este informe.'
            );
        });
    }

    /**
     * Datos de los informes de subcoordinadores usados en un consolidado
     * estadal, con los valores revisados, para anexarlos al PDF.
     *
     * Solo devuelve datos si el consolidado pertenece a la asignación
     * estadal del usuario. Si un informe de origen no pasó por revisión
     * (consolidados anteriores a esta función), se anexan sus valores
     * originales marcados como "sin revisión".
     *
     * @return list<array<string,mixed>>
     */
    public function obtenerAnexosDeConsolidadoEstadal(
        int $idUsuario,
        int $idInformeConsolidado
    ): array {
        $asignacion = $this->contextoEstadal($idUsuario);

        $consolidado = $this->revisiones->buscarInformePorId($idInformeConsolidado);

        if (
            $consolidado === null
            || (int) $consolidado['id_tipo_informe'] !== 1
            || (int) $consolidado['id_asignacion_creador'] !== $asignacion->idAsignacion
        ) {
            throw new DomainException(
                'El consolidado solicitado no pertenece a tu asignación.'
            );
        }

        $anexos = [];

        foreach ($this->revisiones->listarFuentesDeConsolidado($idInformeConsolidado) as $fuente) {
            $idOrigen = (int) $fuente['id_informe'];
            $revision = $this->revisiones->buscarRevisionPorOrigen($idOrigen);

            $valores = [];
            $modificados = [];
            $cambios = [];

            if ($revision !== null) {
                foreach ($this->revisiones->listarDetalles((int) $revision['id_revision']) as $fila) {
                    $idIndicador = (int) $fila['id_indicador'];

                    $capellanOriginal = $this->normalizarDecimal($fila['capellan_original'], 'Capellanes');
                    $voluntarioOriginal = $this->normalizarDecimal($fila['voluntario_original'], 'Voluntarios');
                    $capellanRevisado = $this->normalizarDecimal($fila['capellan_revisado'], 'Capellanes');
                    $voluntarioRevisado = $this->normalizarDecimal($fila['voluntario_revisado'], 'Voluntarios');

                    $valores[$idIndicador] = [
                        'capellan' => $capellanRevisado,
                        'voluntario' => $voluntarioRevisado,
                    ];

                    if (
                        $capellanOriginal !== $capellanRevisado
                        || $voluntarioOriginal !== $voluntarioRevisado
                    ) {
                        $modificados[$idIndicador] = true;
                        $cambios[] = [
                            'orden' => (int) $fila['orden'],
                            'nombre' => (string) $fila['nombre'],
                            'capellan_original' => $capellanOriginal,
                            'voluntario_original' => $voluntarioOriginal,
                            'capellan_revisado' => $capellanRevisado,
                            'voluntario_revisado' => $voluntarioRevisado,
                            'motivo' => (string) ($fila['motivo'] ?? ''),
                        ];
                    }
                }
            } else {
                foreach ($this->revisiones->listarOriginalesDeInforme($idOrigen) as $fila) {
                    $valores[(int) $fila['id_indicador']] = [
                        'capellan' => $this->normalizarDecimal($fila['capellan'], 'Capellanes'),
                        'voluntario' => $this->normalizarDecimal($fila['voluntario'], 'Voluntarios'),
                    ];
                }
            }

            $anexos[] = [
                'id_informe' => $idOrigen,
                'autor' => $this->nombreCompleto(
                    $fuente['nombre_usuario'] ?? null,
                    $fuente['apellido_usuario'] ?? null
                ),
                'nombre_estado' => (string) ($fuente['nombre_estado'] ?? ''),
                'pais_equipo' => trim((string) ($fuente['pais_equipo'] ?? '')),
                'revisado' => $revision !== null
                    && $revision['estado_revision'] === 'REVISADO',
                'valores' => $valores,
                'modificados' => $modificados,
                'cambios' => $cambios,
            ];
        }

        return $anexos;
    }

    /* ==================================================================
     * AUTORIZACIÓN Y REGLAS (privado)
     * ================================================================ */

    /** Solo una Coordinación Estadal activa, con estado y región habilitados. */
    private function contextoEstadal(int $idUsuario): AsignacionUsuario
    {
        if ($idUsuario < 1) {
            throw new InvalidArgumentException('El usuario no es válido.');
        }

        $asignacion = $this->asignaciones->buscarActivaPorUsuario($idUsuario);

        if (
            $asignacion === null
            || !$asignacion->esActiva()
            || $asignacion->idRol !== self::ROL_ESTADAL
        ) {
            throw new DomainException(
                'Solo una Coordinación Estadal con asignación activa puede revisar los informes de sus subcoordinadores.'
            );
        }

        if ($asignacion->idEstado === null || $asignacion->idRegion === null) {
            throw new DomainException(
                'Tu asignación estadal debe tener un estado y una región definidos.'
            );
        }

        if (!$this->revisiones->territorioHabilitado($asignacion->idEstado, $asignacion->idRegion)) {
            throw new DomainException(
                'El estado o la región de tu asignación no está habilitado.'
            );
        }

        return $asignacion;
    }

    /** El informe debe ser de un subcoordinador activo de TU estado y región. */
    private function fuenteAutorizada(
        AsignacionUsuario $asignacion,
        int $idInformeOrigen
    ): array {
        if ($idInformeOrigen < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe no es válido.'
            );
        }

        $fuente = $this->revisiones->buscarFuente(
            $idInformeOrigen,
            (int) $asignacion->idEstado,
            (int) $asignacion->idRegion
        );

        if ($fuente === null) {
            throw new DomainException(
                'El informe solicitado no existe o no pertenece a tu estado.'
            );
        }

        return $fuente;
    }

    /**
     * Devuelve el motivo por el que NO se puede escribir, o null si se puede.
     * Se usa para mostrar la pantalla en solo lectura y para bloquear las acciones.
     */
    private function motivoBloqueoEscritura(
        AsignacionUsuario $asignacion,
        array $fuente
    ): ?string {
        $idPeriodo = (int) $fuente['id_periodo'];

        try {
            $this->reglasPeriodo->validarPeriodoParaInforme(
                $idPeriodo,
                self::ROL_ESTADAL
            );
        } catch (DomainException $error) {
            return $error->getMessage();
        }

        if (($fuente['estado_informe'] ?? '') !== 'ENVIADO') {
            return 'El informe del subcoordinador todavía no ha sido enviado.';
        }

        $propio = $this->revisiones->buscarInformePropioEstadal(
            $idPeriodo,
            $asignacion->idAsignacion
        );

        if ($propio !== null && $propio['estado_informe'] !== 'BORRADOR') {
            return 'Ya enviaste tu informe consolidado de este período, por lo que las revisiones quedaron bloqueadas.';
        }

        $estadoDestino = $this->revisiones->estadoInformeDestinoConsolidacion(
            (int) $fuente['id_informe']
        );

        if ($estadoDestino !== null && $estadoDestino !== 'BORRADOR') {
            return 'Este informe ya forma parte de un consolidado enviado; sus valores revisados ya no pueden modificarse.';
        }

        return null;
    }

    private function exigirEscritura(
        AsignacionUsuario $asignacion,
        array $fuente
    ): void {
        $motivo = $this->motivoBloqueoEscritura($asignacion, $fuente);

        if ($motivo !== null) {
            throw new DomainException($motivo);
        }
    }

    /** Revisión existente, de esta asignación y todavía EN_REVISION (con bloqueo de fila). */
    private function exigirRevisionEnCurso(
        AsignacionUsuario $asignacion,
        int $idInformeOrigen
    ): array {
        $revision = $this->revisiones->buscarRevisionPorOrigen($idInformeOrigen, true);

        if ($revision === null) {
            throw new DomainException(
                'Primero debes iniciar la revisión de este informe.'
            );
        }

        if ((int) $revision['id_asignacion_revisor'] !== $asignacion->idAsignacion) {
            throw new DomainException(
                'Esta revisión fue iniciada desde otra asignación y no puedes modificarla.'
            );
        }

        if ($revision['estado_revision'] !== 'EN_REVISION') {
            throw new DomainException(
                'Esta revisión ya fue marcada como revisada. Reábrela si necesitas modificarla.'
            );
        }

        return $revision;
    }

    /** Exige que se reciban exactamente los indicadores de la revisión. */
    private function validarIndicadoresRecibidos(
        array $detallesActuales,
        array $valores
    ): void {
        $esperados = array_map(
            static fn (array $detalle): int => (int) $detalle['id_indicador'],
            $detallesActuales
        );

        $recibidos = [];

        foreach (array_keys($valores) as $clave) {
            $id = filter_var((string) $clave, FILTER_VALIDATE_INT);

            if ($id === false || $id < 1) {
                throw new InvalidArgumentException(
                    'Se recibió un indicador no válido.'
                );
            }

            $recibidos[] = (int) $id;
        }

        sort($esperados, SORT_NUMERIC);
        sort($recibidos, SORT_NUMERIC);

        if ($recibidos !== $esperados) {
            throw new InvalidArgumentException(
                'Debes enviar todos los indicadores de la revisión, sin faltantes ni indicadores de más.'
            );
        }
    }

    /* ==================================================================
     * UTILIDADES (privado)
     * ================================================================ */

    /** Ejecuta la operación en una transacción; si algo falla, deshace todo. */
    private function enTransaccion(callable $operacion): mixed
    {
        if ($this->conexion->inTransaction()) {
            throw new RuntimeException(
                'Ya existe una transacción activa en esta conexión.'
            );
        }

        $this->conexion->beginTransaction();

        try {
            $resultado = $operacion();
            $this->conexion->commit();

            return $resultado;
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            if (
                $error instanceof PDOException
                && (string) $error->getCode() === '23000'
            ) {
                error_log('[RevisionInforme1Service] ' . $error->getMessage());

                throw new DomainException(
                    'La operación entró en conflicto con otra solicitud simultánea. Recarga la página e inténtalo de nuevo.'
                );
            }

            throw $error;
        }
    }

    private function nombreCompleto(mixed $nombre, mixed $apellido): string
    {
        $texto = trim((string) ($nombre ?? '') . ' ' . (string) ($apellido ?? ''));

        return $texto !== '' ? $texto : 'Subcoordinador sin nombre';
    }

    /** Número no negativo, hasta 13 enteros y 2 decimales (acepta coma o punto). */
    private function normalizarDecimal(mixed $valor, string $campo): string
    {
        if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
            throw new InvalidArgumentException(
                "{$campo}: debes introducir un valor numérico válido."
            );
        }

        if (is_float($valor) && !is_finite($valor)) {
            throw new InvalidArgumentException(
                "{$campo}: el valor no es válido."
            );
        }

        $texto = str_replace(',', '.', trim((string) $valor));

        if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $texto)) {
            throw new InvalidArgumentException(
                "{$campo}: introduce un número no negativo con un máximo de dos decimales."
            );
        }

        $partes = explode('.', $texto, 2);
        $entero = ltrim($partes[0], '0');

        if ($entero === '') {
            $entero = '0';
        }

        $decimal = str_pad($partes[1] ?? '', 2, '0');

        return $entero . '.' . $decimal;
    }

    /** Devuelve el motivo limpio, o null si viene vacío. */
    private function normalizarMotivo(mixed $motivo, int $orden): ?string
    {
        if ($motivo === null) {
            return null;
        }

        if (!is_string($motivo)) {
            throw new InvalidArgumentException(
                "Indicador {$orden}: el motivo no es válido."
            );
        }

        $limpio = preg_replace('/\s+/u', ' ', trim($motivo));

        if ($limpio === null) {
            throw new InvalidArgumentException(
                "Indicador {$orden}: el motivo contiene caracteres no válidos."
            );
        }

        $limpio = trim($limpio);

        if ($limpio === '') {
            return null;
        }

        $longitud = function_exists('mb_strlen')
            ? mb_strlen($limpio, 'UTF-8')
            : strlen($limpio);

        if ($longitud > self::LONGITUD_MAXIMA_MOTIVO) {
            throw new InvalidArgumentException(sprintf(
                'Indicador %d: el motivo no puede superar %d caracteres.',
                $orden,
                self::LONGITUD_MAXIMA_MOTIVO
            ));
        }

        return $limpio;
    }
}
