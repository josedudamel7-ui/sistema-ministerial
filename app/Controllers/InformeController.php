<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\FlujoInformeRepository;
use App\Repositories\InformeRepository;
use App\Repositories\PeriodoInformeRepository;
use App\Repositories\TipoInformeRepository;
use App\Services\InformeService;
use App\Services\DisponibilidadConsolidacionService;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

final class InformeController
{
    private PDO $conexion;
    private AsignacionUsuarioRepository $asignaciones;
    private FlujoInformeRepository $flujos;
    private InformeRepository $informes;
    private PeriodoInformeRepository $periodos;
    private TipoInformeRepository $tipos;
    private InformeService $servicio;
    private DisponibilidadConsolidacionService $disponibilidadConsolidacion;

    public function __construct(PDO $conexion)
    {
        $this->conexion = $conexion;
        $this->asignaciones = new AsignacionUsuarioRepository($conexion);
        $this->flujos = new FlujoInformeRepository($conexion);
        $this->informes = new InformeRepository($conexion);
        $this->periodos = new PeriodoInformeRepository($conexion);
        $this->tipos = new TipoInformeRepository($conexion);
        $this->servicio = new InformeService($conexion);
        $this->disponibilidadConsolidacion = new DisponibilidadConsolidacionService($conexion);
    }

    /** Muestra los tipos y períodos disponibles para el usuario autenticado. */
    public function index(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        $periodos = $this->periodos->listarAbiertos();
        $idPeriodoSeleccionado = null;

        $solicitado = filter_var(
            $_GET['id_periodo'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($solicitado !== false && $solicitado !== null && $solicitado > 0) {
            foreach ($periodos as $periodo) {
                if ((int) $periodo['id_periodo'] === $solicitado) {
                    $idPeriodoSeleccionado = $solicitado;
                    break;
                }
            }
        }

        if ($idPeriodoSeleccionado === null && $periodos !== []) {
            $idPeriodoSeleccionado = (int) $periodos[0]['id_periodo'];
        }

        $asignacion = $this->asignaciones->buscarActivaPorUsuario($idUsuario);
        $tiposDisponibles = [];
        $disponibilidades = [];
        $errorAcceso = null;

        if ($asignacion === null || !$asignacion->esActiva()) {
            $errorAcceso =
                'Tu usuario no tiene una asignación activa para gestionar informes.';
        } else {
            foreach ($this->tipos->listarActivos() as $tipo) {
                $idTipo = (int) $tipo['id_tipo_informe'];

                // El Informe 3 aparece en el selector, pero su alta y gestión se
                // realizan en el módulo especializado de Finanzas.
                $opciones = [];
                $pasos = $this->flujos->obtenerPasosPorTipo($idTipo);

                if ($pasos === []) {
                    continue;
                }

                $primerPaso = $pasos[0];

                if (
                    (int) $primerPaso['rol_origen'] === $asignacion->idRol
                    && (int) $primerPaso['permite_edicion'] === 1
                ) {
                    $opciones[] = [
                        'valor' => $idTipo . '|INICIAL',
                        'texto' => $idTipo === 3 ? 'Iniciar informe de finanzas' : 'Iniciar informe',
                        'disponible' => true,
                        'mensaje' => null,
                    ];
                }

                foreach ($pasos as $paso) {
                    if (
                        (int) $paso['rol_destino'] !== $asignacion->idRol
                        || (int) $paso['es_consolidacion'] !== 1
                        || (int) $paso['permite_edicion'] !== 1
                    ) {
                        continue;
                    }

                    if ($idPeriodoSeleccionado === null) {
                        $resultado = [
                            'disponible' => false,
                            'mensaje' => 'No hay un período abierto seleccionado.',
                            'total_requeridos' => 0,
                            'total_enviados' => 0,
                            'total_pendientes' => 0,
                            'pendientes' => [],
                        ];
                    } else {
                        $resultado = $this->disponibilidadConsolidacion->evaluar(
                            $idTipo,
                            $idPeriodoSeleccionado,
                            $idUsuario
                        );
                    }

                    $resultado['nombre_tipo'] = $tipo['nombre'];
                    $resultado['id_tipo_informe'] = $idTipo;
                    $disponibilidades[$idTipo] = $resultado;

                    $textoOpcion = 'Crear informe para consolidación';

                    if (!$resultado['disponible']) {
                        $totalPendientes = (int) ($resultado['total_pendientes'] ?? 0);
                        $textoOpcion .= $totalPendientes > 0
                            ? " — BLOQUEADO: faltan {$totalPendientes}"
                            : ' — BLOQUEADO';
                    }

                    $opciones[] = [
                        'valor' => $idTipo . '|CONSOLIDADO',
                        'texto' => $textoOpcion,
                        'disponible' => (bool) $resultado['disponible'],
                        'mensaje' => $resultado['mensaje'],
                    ];

                    break;
                }

                if ($opciones !== []) {
                    $tipo['opciones'] = $opciones;
                    $tiposDisponibles[] = $tipo;
                }
            }
        }

        $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
        $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';
        unset($_SESSION['flash_informe_mensaje'], $_SESSION['flash_informe_tipo']);

        $nombreRol = $asignacion?->nombreRol ?? 'Sin asignación activa';

        // Seguimiento de los informes relacionados con la asignación activa.
        // Se muestran todos los informes existentes del usuario y, para períodos
        // abiertos, las tareas que todavía no se han iniciado o que pueden consolidarse.
        $seguimientoInformes = [];

        if ($asignacion !== null && $asignacion->esActiva()) {
            $tiposSeguimiento = [];

            foreach ($this->tipos->listarActivos() as $tipoSeguimiento) {
                $idTipoSeguimiento = (int) $tipoSeguimiento['id_tipo_informe'];
                $pasosSeguimiento = $this->flujos->obtenerPasosPorTipo($idTipoSeguimiento);
                if ($pasosSeguimiento === []) {
                    continue;
                }

                $primerPasoSeguimiento = $pasosSeguimiento[0];
                $puedeIniciarInicial =
                    (int) $primerPasoSeguimiento['rol_origen'] === $asignacion->idRol
                    && (int) $primerPasoSeguimiento['permite_edicion'] === 1;

                $puedeConsolidarSeguimiento = false;
                foreach ($pasosSeguimiento as $pasoSeguimiento) {
                    if (
                        (int) $pasoSeguimiento['rol_destino'] === $asignacion->idRol
                        && (int) $pasoSeguimiento['es_consolidacion'] === 1
                        && (int) $pasoSeguimiento['permite_edicion'] === 1
                    ) {
                        $puedeConsolidarSeguimiento = true;
                        break;
                    }
                }

                if (!$puedeIniciarInicial && !$puedeConsolidarSeguimiento) {
                    continue;
                }

                $tiposSeguimiento[] = [
                    'id_tipo_informe' => $idTipoSeguimiento,
                    'nombre' => (string) $tipoSeguimiento['nombre'],
                    'puede_iniciar' => $puedeIniciarInicial,
                    'puede_consolidar' => $puedeConsolidarSeguimiento,
                ];
            }

            foreach ($this->periodos->listarTodos() as $periodoSeguimiento) {
                $idPeriodoSeguimiento = (int) ($periodoSeguimiento->idPeriodo ?? 0);
                if ($idPeriodoSeguimiento < 1) {
                    continue;
                }

                $estadoPeriodoSeguimiento = strtoupper($periodoSeguimiento->estadoPeriodo);
                $periodoEstaAbierto = $estadoPeriodoSeguimiento === 'ABIERTO';
                $periodoDatosSeguimiento = [
                    'id_periodo' => $idPeriodoSeguimiento,
                    'mes' => $periodoSeguimiento->mes,
                    'anio' => $periodoSeguimiento->anio,
                    'estado_periodo' => $estadoPeriodoSeguimiento,
                ];

                $informesPeriodoSeguimiento = $this->informes->listarPorAsignacionYPeriodo(
                    $asignacion->idAsignacion,
                    $idPeriodoSeguimiento
                );
                $informePorTipoSeguimiento = [];
                foreach ($informesPeriodoSeguimiento as $informePeriodoSeguimiento) {
                    $idTipoExistente = (int) $informePeriodoSeguimiento['id_tipo_informe'];
                    // El repositorio ordena del más reciente al más antiguo.
                    if (!isset($informePorTipoSeguimiento[$idTipoExistente])) {
                        $informePorTipoSeguimiento[$idTipoExistente] = $informePeriodoSeguimiento;
                    }
                }

                foreach ($tiposSeguimiento as $tipoSeguimiento) {
                    $idTipoSeguimiento = (int) $tipoSeguimiento['id_tipo_informe'];
                    $informeExistenteSeguimiento = $informePorTipoSeguimiento[$idTipoSeguimiento] ?? null;
                    $esNivelConsolidador = (bool) $tipoSeguimiento['puede_consolidar'];
                    $modoSeguimiento = $esNivelConsolidador ? 'CONSOLIDADO' : 'INICIAL';

                    $rutaGestionTipo = match ($idTipoSeguimiento) {
                        3 => '/informes/finanzas?id_periodo=' . $idPeriodoSeguimiento,
                        4 => '/informes/gastos?id_periodo=' . $idPeriodoSeguimiento,
                        default => '/informes?id_periodo=' . $idPeriodoSeguimiento
                            . '&iniciar_tipo=' . $idTipoSeguimiento
                            . '&modo=' . $modoSeguimiento
                            . '#create-report-title',
                    };

                    if ($informeExistenteSeguimiento !== null) {
                        $idInformeSeguimiento = (int) $informeExistenteSeguimiento['id_informe'];
                        $estadoInformeSeguimiento = strtoupper((string) ($informeExistenteSeguimiento['estado_informe'] ?? 'BORRADOR'));
                        $estaTerminado = in_array(
                            $estadoInformeSeguimiento,
                            ['ENVIADO', 'REVISADO', 'CERRADO', 'CONSOLIDADO', 'FINALIZADO'],
                            true
                        );

                        $rutaDetalleSeguimiento = match ($idTipoSeguimiento) {
                            1 => '/informes/detalle?id=' . $idInformeSeguimiento,
                            2 => '/informes/estadistica-regional/detalle?id=' . $idInformeSeguimiento,
                            3 => '/informes/finanzas/detalle?id_informe=' . $idInformeSeguimiento,
                            4 => '/informes/gastos/detalle?id_informe=' . $idInformeSeguimiento,
                            default => '/informes',
                        };
                        $rutaPdfSeguimiento = match ($idTipoSeguimiento) {
                            1 => '/informes/detalle/pdf?id=' . $idInformeSeguimiento,
                            2 => '/informes/estadistica-regional/pdf?id=' . $idInformeSeguimiento,
                            3 => '/informes/finanzas/pdf?id_informe=' . $idInformeSeguimiento,
                            4 => '/informes/gastos/pdf?id_informe=' . $idInformeSeguimiento,
                            default => '',
                        };

                        if ($estaTerminado) {
                            $categoriaSeguimiento = 'terminado';
                            $estadoVisibleSeguimiento = $esNivelConsolidador
                                ? 'Consolidado enviado'
                                : ($estadoInformeSeguimiento === 'ENVIADO' ? 'Enviado' : $estadoInformeSeguimiento);
                            $detalleVisibleSeguimiento = $estadoInformeSeguimiento === 'ENVIADO'
                                ? 'Informe enviado en este nivel. Puedes abrir su PDF.'
                                : 'Informe finalizado. Puedes consultar su PDF.';
                            $rutaAccionSeguimiento = $rutaPdfSeguimiento;
                            $etiquetaAccionSeguimiento = 'Ver PDF';
                            $estiloAccionSeguimiento = 'button';
                            $abrirNuevaPestanaSeguimiento = true;
                        } else {
                            $categoriaSeguimiento = $estadoInformeSeguimiento === 'BORRADOR' ? 'borrador' : 'en-proceso';
                            $estadoVisibleSeguimiento = $estadoInformeSeguimiento === 'BORRADOR'
                                ? ($esNivelConsolidador ? 'Consolidado en borrador' : 'Borrador')
                                : $estadoInformeSeguimiento;
                            $detalleVisibleSeguimiento = $periodoEstaAbierto
                                ? 'Quedan datos por completar o revisar en este informe.'
                                : 'El período está cerrado; puedes consultar el informe, pero la edición puede estar restringida.';
                            $rutaAccionSeguimiento = $rutaDetalleSeguimiento;
                            $etiquetaAccionSeguimiento = $periodoEstaAbierto ? 'Continuar' : 'Consultar';
                            $estiloAccionSeguimiento = 'button button-outline';
                            $abrirNuevaPestanaSeguimiento = false;
                        }

                        $seguimientoInformes[] = [
                            'id_tipo_informe' => $idTipoSeguimiento,
                            'nombre_tipo' => (string) $tipoSeguimiento['nombre'],
                            'id_periodo' => $idPeriodoSeguimiento,
                            'mes' => $periodoDatosSeguimiento['mes'],
                            'anio' => $periodoDatosSeguimiento['anio'],
                            'estado_periodo' => $estadoPeriodoSeguimiento,
                            'id_informe' => $idInformeSeguimiento,
                            'estado_informe' => $estadoInformeSeguimiento,
                            'estado_visible' => $estadoVisibleSeguimiento,
                            'categoria' => $categoriaSeguimiento,
                            'detalle' => $detalleVisibleSeguimiento,
                            'url_accion' => $rutaAccionSeguimiento,
                            'etiqueta_accion' => $etiquetaAccionSeguimiento,
                            'clase_accion' => $estiloAccionSeguimiento,
                            'nueva_pestana' => $abrirNuevaPestanaSeguimiento,
                        ];
                        continue;
                    }

                    // Los períodos cerrados solo se muestran en la tabla cuando existe
                    // un informe real; no se crean tareas ficticias para períodos pasados.
                    if (!$periodoEstaAbierto) {
                        continue;
                    }

                    if ($esNivelConsolidador) {
                        $disponibleParaConsolidar = false;
                        $mensajeDisponibilidadSeguimiento = 'No se pudo determinar si la consolidación está lista.';
                        $totalPendientesSeguimiento = 0;

                        try {
                            if ($idTipoSeguimiento === 3) {
                                $datosFinanzasSeguimiento = (new \App\Services\Informe3FinanzasService($this->conexion))
                                    ->datosListado($idUsuario, $idPeriodoSeguimiento);
                                $disponibilidadSeguimiento = $datosFinanzasSeguimiento['disponibilidad'] ?? [];
                                $disponibleParaConsolidar = (bool) ($datosFinanzasSeguimiento['puede_crear_consolidacion'] ?? false);
                                $mensajeDisponibilidadSeguimiento = (string) ($disponibilidadSeguimiento['mensaje'] ?? $mensajeDisponibilidadSeguimiento);
                                $totalPendientesSeguimiento = (int) ($disponibilidadSeguimiento['total_pendientes'] ?? 0);
                            } elseif ($idTipoSeguimiento === 4) {
                                $datosGastosSeguimiento = (new \App\Services\Informe4GastosService($this->conexion))
                                    ->datosListado($idUsuario, $idPeriodoSeguimiento);
                                $disponibilidadSeguimiento = $datosGastosSeguimiento['disponibilidad'] ?? [];
                                $disponibleParaConsolidar = (bool) ($datosGastosSeguimiento['puede_crear_nacional'] ?? false);
                                $mensajeDisponibilidadSeguimiento = (string) ($disponibilidadSeguimiento['mensaje'] ?? $mensajeDisponibilidadSeguimiento);
                                $totalPendientesSeguimiento = (int) ($disponibilidadSeguimiento['total_pendientes'] ?? 0);
                                if (
                                    !$disponibleParaConsolidar
                                    && (bool) ($disponibilidadSeguimiento['disponible'] ?? false)
                                    && empty($datosGastosSeguimiento['revision_completa'])
                                ) {
                                    $mensajeDisponibilidadSeguimiento = 'Los informes regionales fueron enviados, pero todavía falta completar una o más revisiones nacionales.';
                                }
                            } else {
                                $disponibilidadSeguimiento = $this->disponibilidadConsolidacion->evaluar(
                                    $idTipoSeguimiento,
                                    $idPeriodoSeguimiento,
                                    $idUsuario
                                );
                                $disponibleParaConsolidar = (bool) ($disponibilidadSeguimiento['disponible'] ?? false);
                                $mensajeDisponibilidadSeguimiento = (string) ($disponibilidadSeguimiento['mensaje'] ?? $mensajeDisponibilidadSeguimiento);
                                $totalPendientesSeguimiento = (int) ($disponibilidadSeguimiento['total_pendientes'] ?? 0);
                            }
                        } catch (Throwable $errorSeguimiento) {
                            error_log('[InformeController::seguimiento] ' . $errorSeguimiento->getMessage());
                            $mensajeDisponibilidadSeguimiento = 'No fue posible comprobar la disponibilidad. Abre el módulo para consultar los requisitos.';
                        }

                        $categoriaSeguimiento = $disponibleParaConsolidar ? 'consolidar' : 'bloqueado';
                        $estadoVisibleSeguimiento = $disponibleParaConsolidar
                            ? 'Disponible para consolidar'
                            : ($totalPendientesSeguimiento > 0 ? 'Esperando informes' : 'Consolidación pendiente');
                        $detalleVisibleSeguimiento = $mensajeDisponibilidadSeguimiento;
                        $rutaAccionSeguimiento = $disponibleParaConsolidar
                            ? $rutaGestionTipo
                            : '/informes?id_periodo=' . $idPeriodoSeguimiento . '#availability-title';
                        $etiquetaAccionSeguimiento = $disponibleParaConsolidar ? 'Consolidar' : 'Ver requisitos';
                        $estiloAccionSeguimiento = $disponibleParaConsolidar ? 'button' : 'button button-outline';
                        $abrirNuevaPestanaSeguimiento = false;
                    } elseif ((bool) $tipoSeguimiento['puede_iniciar']) {
                        $categoriaSeguimiento = 'sin-iniciar';
                        $estadoVisibleSeguimiento = 'Sin iniciar';
                        $detalleVisibleSeguimiento = 'Todavía no has comenzado este informe para el período.';
                        $rutaAccionSeguimiento = $rutaGestionTipo;
                        $etiquetaAccionSeguimiento = 'Iniciar informe';
                        $estiloAccionSeguimiento = 'button button-outline';
                        $abrirNuevaPestanaSeguimiento = false;
                    } else {
                        continue;
                    }

                    $seguimientoInformes[] = [
                        'id_tipo_informe' => $idTipoSeguimiento,
                        'nombre_tipo' => (string) $tipoSeguimiento['nombre'],
                        'id_periodo' => $idPeriodoSeguimiento,
                        'mes' => $periodoDatosSeguimiento['mes'],
                        'anio' => $periodoDatosSeguimiento['anio'],
                        'estado_periodo' => $estadoPeriodoSeguimiento,
                        'id_informe' => null,
                        'estado_informe' => null,
                        'estado_visible' => $estadoVisibleSeguimiento,
                        'categoria' => $categoriaSeguimiento,
                        'detalle' => $detalleVisibleSeguimiento,
                        'url_accion' => $rutaAccionSeguimiento,
                        'etiqueta_accion' => $etiquetaAccionSeguimiento,
                        'clase_accion' => $estiloAccionSeguimiento,
                        'nueva_pestana' => $abrirNuevaPestanaSeguimiento,
                    ];
                }
            }

            // Primero se ven los períodos más recientes y, dentro de cada uno, los informes por tipo.
            usort($seguimientoInformes, static function (array $a, array $b): int {
                $compararAnio = (int) $b['anio'] <=> (int) $a['anio'];
                if ($compararAnio !== 0) {
                    return $compararAnio;
                }

                $compararMes = (int) $b['mes'] <=> (int) $a['mes'];
                if ($compararMes !== 0) {
                    return $compararMes;
                }

                return (int) $a['id_tipo_informe'] <=> (int) $b['id_tipo_informe'];
            });
        }

        require __DIR__ . '/../../views/informes/index.php';
    }

    /** Procesa la creación inicial o de un informe para consolidación. */
    public function crear(): void
    {
        $idUsuarioActual = $this->usuarioAutenticadoId();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Método no permitido.';
            return;
        }

        require_once __DIR__ . '/../../auth/csrf.php';
        $token = $_POST['csrf_token'] ?? '';

        if (!is_string($token) || !\verifyCsrfToken($token)) {
            http_response_code(403);
            echo 'La solicitud no es válida o ha expirado. Recarga la página.';
            return;
        }

        try {
            $operacion = $_POST['operacion'] ?? null;

            if (!is_string($operacion)) {
                throw new InvalidArgumentException('Selecciona una operación válida.');
            }

            $partes = explode('|', $operacion);
            if (count($partes) !== 2) {
                throw new InvalidArgumentException('La operación seleccionada no es válida.');
            }

            $idTipoInforme = filter_var($partes[0], FILTER_VALIDATE_INT);
            $modo = $partes[1];

            if ($idTipoInforme === false || $idTipoInforme < 1) {
                throw new InvalidArgumentException('El tipo de informe seleccionado no es válido.');
            }

            $idPeriodo = filter_var(
                $_POST['id_periodo'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($idPeriodo === false || $idPeriodo < 1) {
                throw new InvalidArgumentException('Selecciona un período válido.');
            }

            $paisEquipo = $_POST['pais_equipo'] ?? null;
            if ($paisEquipo !== null && !is_string($paisEquipo)) {
                throw new InvalidArgumentException('El campo país/equipo no es válido.');
            }

            $mensajeExito = null;

            if ((int)$idTipoInforme === 3) {
                // Finanzas se crea como borrador vacío de datos generales.
                // Al pulsar Continuar se solicitarán país/equipo y nombre del centro.
                $servicioFinanzas = new \App\Services\Informe3FinanzasService($this->conexion);
                if ($modo === 'INICIAL') {
                    $idInforme = $servicioFinanzas->crearInicial(
                        $idUsuarioActual,
                        (int)$idPeriodo,
                        '',
                        null
                    );
                } elseif ($modo === 'CONSOLIDADO') {
                    $idInforme = $servicioFinanzas->crearConsolidacion(
                        $idUsuarioActual,
                        (int)$idPeriodo,
                        null
                    );
                } else {
                    throw new InvalidArgumentException('El modo de creación seleccionado no es válido.');
                }
                $mensajeExito = "El borrador del Informe 3 #{$idInforme} se creó correctamente. Pulsa Continuar para completar sus datos generales.";
            } elseif ((int)$idTipoInforme === 4) {
                // La Matriz de gastos también se genera desde la tabla como borrador
                // del período; el usuario continúa después hacia el formulario propio.
                $servicioGastos = new \App\Services\Informe4GastosService($this->conexion);
                if ($modo === 'INICIAL') {
                    $idInforme = $servicioGastos->crearRegional(
                        $idUsuarioActual,
                        (int)$idPeriodo,
                        null
                    );
                } elseif ($modo === 'CONSOLIDADO') {
                    $idInforme = $servicioGastos->crearConsolidacionNacional(
                        $idUsuarioActual,
                        (int)$idPeriodo,
                        null
                    );
                } else {
                    throw new InvalidArgumentException('El modo de creación seleccionado no es válido.');
                }
                $mensajeExito = "El borrador de la Matriz de gastos #{$idInforme} se creó correctamente para el período seleccionado. Pulsa Continuar para registrar País/Equipo y abrir la matriz.";
            } elseif ($modo === 'INICIAL') {
                $idInforme = $this->servicio->crearInforme(
                    (int) $idTipoInforme,
                    (int) $idPeriodo,
                    $idUsuarioActual,
                    $paisEquipo
                );
            } elseif ($modo === 'CONSOLIDADO') {
                $asignacionActual = $this->asignaciones
                    ->buscarActivaPorUsuario($idUsuarioActual);

                if (
                    (int) $idTipoInforme === 1
                    && $asignacionActual !== null
                    && $asignacionActual->esActiva()
                    && $asignacionActual->idRol === 2
                ) {
                    // La consolidación nacional se calcula y guarda en una sola transacción.
                    $resultado = (new \App\Services\ConsolidacionInforme1Service(
                        $this->conexion
                    ))->consolidarNacional(
                        (int) $idTipoInforme,
                        (int) $idPeriodo,
                        $idUsuarioActual,
                        $paisEquipo
                    );

                    $idInforme = (int) $resultado['id_informe_destino'];
                } elseif (
                    (int) $idTipoInforme === 1
                    && $asignacionActual !== null
                    && $asignacionActual->esActiva()
                    && $asignacionActual->idRol === 4
                ) {
                    // Estadal (sección 21): primero se crea el borrador propio, con su
                    // movimiento y auditoría, y luego se calcula el consolidado con los
                    // informes REVISADOS. Si el borrador ya existe, se regenera.
                    $existente = $this->informes->buscarPorTipoPeriodoAsignacion(
                        (int) $idTipoInforme,
                        (int) $idPeriodo,
                        $asignacionActual->idAsignacion
                    );

                    if ($existente === null) {
                        $this->servicio->crearInformeConsolidado(
                            (int) $idTipoInforme,
                            (int) $idPeriodo,
                            $idUsuarioActual,
                            $paisEquipo
                        );
                    }

                    $resultado = (new \App\Services\ConsolidacionInforme1Service(
                        $this->conexion
                    ))->consolidarEstadal(
                        (int) $idTipoInforme,
                        (int) $idPeriodo,
                        $idUsuarioActual
                    );

                    $idInforme = (int) $resultado['id_informe_destino'];

                    $mensajeExito = sprintf(
                        'El consolidado #%d se generó con los valores revisados de %d informe(s) de subcoordinadores y quedó en estado BORRADOR.',
                        $idInforme,
                        (int) $resultado['total_informes_origen']
                    );
                } else {
                    // Se conserva el comportamiento original de Estadal y Regional.
                    $idInforme = $this->servicio->crearInformeConsolidado(
                        (int) $idTipoInforme,
                        (int) $idPeriodo,
                        $idUsuarioActual,
                        $paisEquipo
                    );
                }
            } else {
                throw new InvalidArgumentException(
                    'El modo de creación seleccionado no es válido.'
                );
            }

            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] =
                $mensajeExito
                ?? "El informe #{$idInforme} se creó correctamente en estado BORRADOR.";
        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $error->getMessage();
        } catch (Throwable $error) {
            error_log('[InformeController] ' . $error->getMessage());
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'Ocurrió un error al crear el informe. Inténtalo nuevamente.';
        }

        header('Location: /informes', true, 303);
        exit;
    }

    private function usuarioAutenticadoId(): int
    {
        require_once __DIR__ . '/../../auth/auth.php';
        \requireLogin();

        $idUsuario = filter_var(
            $_SESSION['id_usuario'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idUsuario === false || $idUsuario < 1) {
            header('Location: /login', true, 303);
            exit;
        }

        return (int) $idUsuario;
    }
}
