<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\InformeRepository;
use App\Repositories\PeriodoInformeRepository;
use App\Repositories\IndicadorInforme1Repository;
use App\Repositories\DetalleInforme1Repository;
use App\Services\DetalleInforme1Service;
use App\Services\PdfInforme1Service;
use App\Services\RevisionInforme1Service;
use App\Services\RevisionInforme1SuperiorService;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

final class DetalleInforme1Controller
{
    private PDO $conexion;
    private AsignacionUsuarioRepository $asignaciones;
    private InformeRepository $informes;
    private PeriodoInformeRepository $periodos;
    private IndicadorInforme1Repository $indicadores;
    private DetalleInforme1Repository $detalles;
    private DetalleInforme1Service $servicio;

    public function __construct(PDO $conexion)
    {
        $this->conexion = $conexion;
        $this->asignaciones =
            new AsignacionUsuarioRepository($conexion);

        $this->informes =
            new InformeRepository($conexion);

        $this->periodos =
            new PeriodoInformeRepository($conexion);

        $this->indicadores =
            new IndicadorInforme1Repository($conexion);

        $this->detalles =
            new DetalleInforme1Repository($conexion);

        $this->servicio =
            new DetalleInforme1Service($conexion);
    }

    /**
     * Muestra los indicadores autorizados
     * para el rol del usuario autenticado.
     */
    public function mostrar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

        $idInforme = filter_var(
            $_GET['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            http_response_code(400);
            echo 'El identificador del informe no es válido.';
            return;
        }

        $asignacion = $this->asignaciones
            ->buscarActivaPorUsuario($idUsuario);

        if (
            $asignacion === null
            || !$asignacion->esActiva()
            || !in_array($asignacion->idRol, [2, 3, 4, 5], true)
        ) {
            http_response_code(403);
            echo 'Tu rol no está autorizado para capturar estos indicadores.';
            return;
        }

        $informe = $this->informes
            ->buscarPorId((int) $idInforme);

        if (
            $informe === null
            || (int) ($informe['id_tipo_informe'] ?? 0) !== 1
        ) {
            http_response_code(404);
            echo 'El informe no existe o no tienes permiso para acceder.';
            return;
        }

        // Cada usuario solo puede abrir su propio informe.
        $idUsuarioCreador = (int) (
            $informe['id_usuario_creador'] ?? 0
        );

        $idAsignacionInforme = isset(
            $informe['id_asignacion_creador']
        )
            ? (int) $informe['id_asignacion_creador']
            : null;

        if (
            $idUsuarioCreador !== $idUsuario
            || (
                $idAsignacionInforme !== null
                && $idAsignacionInforme !== $asignacion->idAsignacion
            )
        ) {
            http_response_code(403);
            echo 'No tienes permiso para consultar este informe.';
            return;
        }

        $periodo = $this->periodos->buscarPorId(
            (int) $informe['id_periodo']
        );

        $esConsolidadoEstadal = $asignacion->idRol === 4;

        $esConsolidadoRegional = $asignacion->idRol === 3;

        $esConsolidadoNacional = $asignacion->idRol === 2;

        $periodoAbierto = (
            $periodo !== null
            && $periodo->estadoPeriodo === 'ABIERTO'
        );

        // El borrador se crea desde la tabla de seguimiento. Al continuarlo,
        // primero se solicita el país/equipo responsable si aún no está guardado.
        if (
            $periodoAbierto
            && ($informe['estado_informe'] ?? '') === 'BORRADOR'
            && trim((string)($informe['pais_equipo'] ?? '')) === ''
        ) {
            require_once __DIR__ . '/../../auth/csrf.php';
            $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
            $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';
            unset($_SESSION['flash_informe_mensaje'], $_SESSION['flash_informe_tipo']);
            $escapar = static fn(mixed $valor): string => htmlspecialchars(
                (string)($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
            );
            require __DIR__ . '/../../views/informes/configurar_datos_i1.php';
            return;
        }

        $editable = (
            in_array($asignacion->idRol, [3, 5], true)
            && $periodoAbierto
            && ($informe['estado_informe'] ?? '') === 'BORRADOR'
        );

        $editableFinal = (
            $esConsolidadoEstadal
            && $periodoAbierto
            && ($informe['estado_informe'] ?? '') === 'BORRADOR'
        );

        $editableFinalNacional = (
            $esConsolidadoNacional
            && $periodoAbierto
            && ($informe['estado_informe'] ?? '') === 'BORRADOR'
        );

        $puedeEditarFinales = $editableFinal || $editableFinalNacional;

        $puedeGuardarValores = $esConsolidadoEstadal
            ? $editableFinal
            : (
                $esConsolidadoNacional
                ? $editableFinalNacional
                : $editable
            );

        $nivelCaptura = match ($asignacion->idRol) {
            4, 5 => 'SUBCOORDINADOR',
            3 => 'REGIONAL',
            default => '',
        };

        $nombreNivel = match ($asignacion->idRol) {
            4 => 'Consolidación estadal',
            5 => 'Subcoordinación',
            3 => 'Coordinación regional',
            2 => 'Coordinación nacional',
            default => 'No definido',
        };

        /*
         * El repositorio puede ofrecer indicadores de distintos niveles.
         * Aquí se limita la pantalla al nivel que captura este usuario.
         */
        $rolCatalogo = $esConsolidadoNacional
            ? 3
            : $asignacion->idRol;

        $indicadoresDisponibles = $this->indicadores
            ->listarDisponiblesParaRol($rolCatalogo);

        $indicadores = array_values(array_filter(
            $indicadoresDisponibles,
            static function (array $indicador) use ($asignacion, $nivelCaptura): bool {
                $nivel = strtoupper(trim(
                    (string) ($indicador['nivel_desde'] ?? '')
                ));

                $activo = (int) ($indicador['activo'] ?? 0) === 1;

                // Regional necesita los 19 indicadores heredados
                // y sus tres indicadores adicionales.
                if (in_array($asignacion->idRol, [2, 3], true)) {
                    return $activo && in_array(
                        $nivel,
                        ['SUBCOORDINADOR', 'REGIONAL'],
                        true
                    );
                }

                // Estadal y Subcoordinación conservan su filtro actual.
                return $activo && $nivel === $nivelCaptura;
            }
        ));

        // Recuperar los valores guardados del informe.
        $valoresGuardados = [];

        foreach (
            $this->detalles->listarPorInforme((int) $idInforme)
            as $detalle
        ) {
            $idIndicador = (int) $detalle['id_indicador'];

            if ($esConsolidadoEstadal || $esConsolidadoNacional) {
                // Estadal y Nacional muestran valores calculados y finales.
                $valoresGuardados[$idIndicador] = [
                    'capellan_calculado' =>
                        $detalle['capellan_calculado'] ?? '',
                    'voluntario_calculado' =>
                        $detalle['voluntario_calculado'] ?? '',
                    'capellan_final' =>
                        $detalle['capellan_final'] ?? null,
                    'voluntario_final' =>
                        $detalle['voluntario_final'] ?? null,
                ];

            } elseif ($esConsolidadoRegional) {
                // Regional recibe los valores calculados y finales del estadal,
                // además de sus propios valores capturados.
                $valoresGuardados[$idIndicador] = [
                    'capellan' =>
                        $detalle['capellan'] ?? '',
                    'voluntario' =>
                        $detalle['voluntario'] ?? '',
                    'capellan_calculado' =>
                        $detalle['capellan_calculado'] ?? '',
                    'voluntario_calculado' =>
                        $detalle['voluntario_calculado'] ?? '',
                    'capellan_final' =>
                        $detalle['capellan_final'] ?? null,
                    'voluntario_final' =>
                        $detalle['voluntario_final'] ?? null,
                ];

            } else {
                // Subcoordinación conserva sus valores originales.
                $valoresGuardados[$idIndicador] = [
                    'capellan' =>
                        $detalle['capellan'] ?? '',
                    'voluntario' =>
                        $detalle['voluntario'] ?? '',
                ];
            }
        }

        require_once __DIR__ . '/../../auth/csrf.php';

        $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
        $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';

        unset(
            $_SESSION['flash_informe_mensaje'],
            $_SESSION['flash_informe_tipo']
        );

        $escapar = static function (mixed $valor): string {
            return htmlspecialchars(
                (string) ($valor ?? ''),
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            );
        };

        require __DIR__ . '/../../views/informes/detalle_i1.php';
    }

    /** Guarda el país/equipo solicitado al continuar un borrador del Informe 1. */
    public function guardarDatosGenerales(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Método no permitido.';
            return;
        }

        require_once __DIR__ . '/../../auth/csrf.php';
        $token = $_POST['csrf_token'] ?? '';
        $idInforme = filter_var($_POST['id_informe'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($token) || !\verifyCsrfToken($token)) {
            http_response_code(403);
            echo 'La solicitud no es válida o ha expirado. Recarga la página.';
            return;
        }

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = 'El identificador del informe no es válido.';
            header('Location: /informes', true, 303);
            exit;
        }

        try {
            $paisEquipo = $_POST['pais_equipo'] ?? null;
            if (!is_string($paisEquipo)) {
                throw new InvalidArgumentException('Indica el país o equipo responsable.');
            }
            $this->servicio->guardarDatosGenerales((int)$idInforme, $idUsuario, $paisEquipo);
            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] = 'Datos generales guardados. Ya puedes continuar con los indicadores del informe.';
            header('Location: /informes/detalle?id=' . (int)$idInforme, true, 303);
            exit;
        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $error->getMessage();
        } catch (Throwable $error) {
            error_log('[DetalleInforme1Controller::guardarDatosGenerales] ' . $error->getMessage());
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = 'No se pudieron guardar los datos generales del informe.';
        }

        header('Location: /informes/detalle?id=' . (int)$idInforme, true, 303);
        exit;
    }

    /**
     * Genera un PDF descargable con los valores correspondientes al nivel
     * asignado al usuario y sin permitir consultar informes ajenos.
     */
    public function generarPdf(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idInforme = filter_var(
            $_GET['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            http_response_code(400);
            echo 'El identificador del informe no es válido.';
            return;
        }

        try {
            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuario);

            if (
                $asignacion === null
                || !$asignacion->esActiva()
                || !in_array($asignacion->idRol, [2, 3, 4, 5], true)
            ) {
                http_response_code(403);
                echo 'Tu rol no está autorizado para generar este PDF.';
                return;
            }

            $informe = $this->informes->buscarPorId((int) $idInforme);
            if (
                $informe === null
                || (int) ($informe['id_tipo_informe'] ?? 0) !== 1
            ) {
                http_response_code(404);
                echo 'El Informe 1 no existe.';
                return;
            }

            $idUsuarioCreador = (int) ($informe['id_usuario_creador'] ?? 0);
            $idAsignacionInforme = isset($informe['id_asignacion_creador'])
                ? (int) $informe['id_asignacion_creador']
                : null;

            if (
                $idUsuarioCreador !== $idUsuario
                || (
                    $idAsignacionInforme !== null
                    && $idAsignacionInforme !== $asignacion->idAsignacion
                )
            ) {
                http_response_code(403);
                echo 'No tienes permiso para consultar este informe.';
                return;
            }

            $periodo = $this->periodos->buscarPorId(
                (int) ($informe['id_periodo'] ?? 0)
            );

            $rol = (int) $asignacion->idRol;
            $nombreNivel = match ($rol) {
                5 => 'Subcoordinación',
                4 => 'Consolidación estadal',
                3 => 'Coordinación regional',
                2 => 'Coordinación nacional',
                default => 'Nivel no definido',
            };

            $nivelCaptura = match ($rol) {
                4, 5 => 'SUBCOORDINADOR',
                3 => 'REGIONAL',
                default => '',
            };

            // Nacional requiere el mismo catálogo completo que Regional.
            $rolCatalogo = $rol === 2 ? 3 : $rol;
            $indicadoresDisponibles = $this->indicadores
                ->listarDisponiblesParaRol($rolCatalogo);

            $indicadores = array_values(array_filter(
                $indicadoresDisponibles,
                static function (array $indicador) use ($rol, $nivelCaptura): bool {
                    $nivel = strtoupper(trim(
                        (string) ($indicador['nivel_desde'] ?? '')
                    ));
                    $activo = (int) ($indicador['activo'] ?? 0) === 1;

                    if (in_array($rol, [2, 3], true)) {
                        return $activo && in_array(
                            $nivel,
                            ['SUBCOORDINADOR', 'REGIONAL'],
                            true
                        );
                    }

                    return $activo && $nivel === $nivelCaptura;
                }
            ));

            $periodosMeses = [
                1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo',
                4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
                7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre',
                10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
            ];
            $mes = $periodo !== null
                ? ($periodosMeses[(int) $periodo->mes] ?? (string) $periodo->mes)
                : 'Mes no disponible';
            $anio = $periodo !== null
                ? (string) $periodo->anio
                : 'Año no disponible';

            // Prioriza el nombre y apellido registrados en la tabla usuarios.
            // La sesión se usa como respaldo para instalaciones con otro esquema.
            $personaCompleta = $this->obtenerNombreCompletoUsuario($idUsuario);
            if ($personaCompleta === '') {
                $personaCompleta = $this->nombreCompletoDesdeSesion();
            }
            if ($personaCompleta === '') {
                $personaCompleta = 'Usuario #' . $idUsuario;
            }

            $metadata = [
                'id_informe' => (int) $idInforme,
                'nivel' => $nombreNivel,
                'periodo' => $mes . ' ' . $anio,
                'estado' => (string) ($informe['estado_informe'] ?? 'No disponible'),
                'pais_equipo' => trim((string) ($informe['pais_equipo'] ?? '')),
                'persona_completa' => $personaCompleta,
            ];

            $detalles = $this->detalles->listarPorInforme((int) $idInforme);
            // Sección 21: el PDF estadal incluye, como anexos, los informes de los
            // subcoordinadores con los valores ya revisados.
            $anexos = [];

            if ($rol === 4) {
                $anexos = (new RevisionInforme1Service($this->conexion))
                    ->obtenerAnexosDeConsolidadoEstadal($idUsuario, (int) $idInforme);
            } elseif ($rol === 3) {
                $anexos = (new RevisionInforme1SuperiorService($this->conexion))
                    ->obtenerAnexosDeConsolidadoRegional($idUsuario, (int) $idInforme);
            } elseif ($rol === 2) {
                $anexos = (new RevisionInforme1SuperiorService($this->conexion))
                    ->obtenerAnexosDeConsolidadoNacional($idUsuario, (int) $idInforme);
            }

            $contenidoPdf = (new PdfInforme1Service())->generar(
                $metadata,
                $indicadores,
                $detalles,
                $rol,
                $anexos
            );

            $filename = sprintf(
                'informe_1_rol_%d_%s_%s.pdf',
                $rol,
                $periodo !== null ? (string) $periodo->anio : date('Y'),
                $periodo !== null ? str_pad((string) $periodo->mes, 2, '0', STR_PAD_LEFT) : date('m')
            );

            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($contenidoPdf));
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            echo $contenidoPdf;
            return;

        } catch (Throwable $error) {
            error_log(
                '[DetalleInforme1Controller::generarPdf] ' . $error->getMessage()
            );
            http_response_code(500);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'No fue posible generar el PDF del informe. Revisa el registro de errores de la aplicación.';
        }
    }

    /**
     * Procesa el guardado de los indicadores propios.
     */
    public function guardar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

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

        $idInforme = filter_var(
            $_POST['id_informe'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'El identificador del informe no es válido.';

            header('Location: /informes', true, 303);
            exit;
        }

        try {
            $valores = $_POST['valores'] ?? [];

            if (!is_array($valores)) {
                throw new InvalidArgumentException(
                    'Los valores enviados no tienen un formato válido.'
                );
            }

            $this->servicio->guardarIndicadoresPropios(
                (int) $idInforme,
                $idUsuario,
                $valores
            );

            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] =
                'Los indicadores se guardaron correctamente.';

        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $error->getMessage();

        } catch (Throwable $error) {
            error_log(
                '[DetalleInforme1Controller] ' . $error->getMessage()
            );

            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'Ocurrió un error al guardar los indicadores. Inténtalo nuevamente.';
        }

        header(
            'Location: /informes/detalle?id=' . (int) $idInforme,
            true,
            303
        );
        exit;
    }

    /**
     * Guarda los valores finales heredados y los indicadores propios regionales.
     */
    public function guardarValoresRegionales(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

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

        $idInforme = filter_var(
            $_POST['id_informe'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'El identificador del informe no es válido.';

            header('Location: /informes', true, 303);
            exit;
        }

        try {
            $valoresFinales = $_POST['valores_finales'] ?? [];
            $valoresPropios = $_POST['valores'] ?? [];

            if (!is_array($valoresFinales) || !is_array($valoresPropios)) {
                throw new InvalidArgumentException(
                    'Los valores enviados no tienen un formato válido.'
                );
            }

            $this->servicio->guardarValoresRegionales(
                (int) $idInforme,
                $idUsuario,
                $valoresFinales,
                $valoresPropios
            );

            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] =
                'Los valores finales regionales y los indicadores propios se guardaron correctamente.';

        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $error->getMessage();

        } catch (Throwable $error) {
            error_log(
                '[DetalleInforme1Controller::guardarValoresRegionales] '
                . $error->getMessage()
            );

            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'Ocurrió un error al guardar los valores regionales. Inténtalo nuevamente.';
        }

        header(
            'Location: /informes/detalle?id=' . (int) $idInforme,
            true,
            303
        );
        exit;
    }

    /**
     * Guarda los valores finales de la consolidación estadal.
     */
    public function guardarFinalesEstadales(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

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

        $idInforme = filter_var(
            $_POST['id_informe'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'El identificador del informe no es válido.';

            header('Location: /informes', true, 303);
            exit;
        }

        try {
            $valores = $_POST['valores_finales'] ?? [];

            if (!is_array($valores)) {
                throw new InvalidArgumentException(
                    'Los valores finales enviados no tienen un formato válido.'
                );
            }

            $this->servicio->guardarValoresFinalesEstadal(
                (int) $idInforme,
                $idUsuario,
                $valores
            );

            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] =
                'Los valores finales del consolidado estadal se guardaron correctamente. '
                . 'Los valores originales y calculados se conservaron.';

        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $error->getMessage();

        } catch (Throwable $error) {
            error_log(
                '[DetalleInforme1Controller::guardarFinalesEstadales] '
                . $error->getMessage()
            );

            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'Ocurrió un error al guardar los valores finales. Inténtalo nuevamente.';
        }

        header(
            'Location: /informes/detalle?id=' . (int) $idInforme,
            true,
            303
        );
        exit;
    }

    public function guardarFinalesNacionales(): void
    {
        $this->procesarFinalesNacionales(false);
    }

    public function enviarConsolidadoNacional(): void
    {
        $this->procesarFinalesNacionales(true);
    }

    /**
     * Bloquea el guardado manual de valores nacionales y procesa su envío.
     */
    private function procesarFinalesNacionales(bool $finalizar): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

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

        $idInforme = filter_var(
            $_POST['id_informe'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'El identificador del informe no es válido.';

            header('Location: /informes', true, 303);
            exit;
        }

        try {
            if (!$finalizar) {
                // Se conserva la ruta antigua por compatibilidad, pero ya no
                // permite editar acumulados ni valores finales nacionales.
                $this->servicio->guardarValoresFinalesNacional(
                    (int) $idInforme,
                    $idUsuario,
                    []
                );
            }

            // Los valores nacionales proceden de los acumulados calculados.
            // El servicio valida nuevamente las revisiones de origen y alinea
            // los campos finales internos con esos cálculos antes de enviar.
            $this->servicio->enviarConsolidacionNacional(
                (int) $idInforme,
                $idUsuario
            );

            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] =
                'La consolidación nacional se envió correctamente con los valores calculados. No se editaron los acumulados.';

        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $error->getMessage();

        } catch (Throwable $error) {
            error_log(
                '[DetalleInforme1Controller::procesarFinalesNacionales] '
                . $error->getMessage()
            );

            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'Ocurrió un error al enviar la consolidación nacional. Inténtalo nuevamente.';
        }

        header(
            'Location: /informes/detalle?id=' . (int) $idInforme,
            true,
            303
        );
        exit;
    }

    /**
     * Guarda los valores regionales y envía el consolidado.
     */
    public function enviarConsolidadoRegional(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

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

        $idInforme = filter_var(
            $_POST['id_informe'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'El identificador del informe no es válido.';

            header('Location: /informes', true, 303);
            exit;
        }

        $valoresGuardados = false;

        try {
            $valoresFinales = $_POST['valores_finales'] ?? [];
            $valoresPropios = $_POST['valores'] ?? [];

            if (!is_array($valoresFinales) || !is_array($valoresPropios)) {
                throw new InvalidArgumentException(
                    'Los valores enviados no tienen un formato válido.'
                );
            }

            // Guardar primero todos los finales heredados y las capturas regionales.
            $this->servicio->guardarValoresRegionales(
                (int) $idInforme,
                $idUsuario,
                $valoresFinales,
                $valoresPropios
            );

            $valoresGuardados = true;

            // Solo enviar después de guardar correctamente.
            $this->servicio->enviarConsolidacionRegional(
                (int) $idInforme,
                $idUsuario
            );

            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] =
                'El consolidado regional se guardó y envió correctamente. Ya no podrás editarlo.';

        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $error->getMessage();

            if ($valoresGuardados) {
                $_SESSION['flash_informe_mensaje'] .=
                    ' Los valores quedaron guardados, pero el informe no se envió; sigue en BORRADOR.';
            }

        } catch (Throwable $error) {
            error_log(
                '[DetalleInforme1Controller::enviarConsolidadoRegional] '
                . $error->getMessage()
            );

            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $valoresGuardados
                ? 'Los valores quedaron guardados, pero ocurrió un error al enviar el informe. Verifica su estado.'
                : 'Ocurrió un error al guardar y enviar el consolidado regional.';
        }

        header(
            'Location: /informes/detalle?id=' . (int) $idInforme,
            true,
            303
        );
        exit;
    }

    /**
     * Guarda los ajustes finales recibidos y envía el consolidado estadal.
     */
    public function enviarConsolidadoEstadal(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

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

        $idInforme = filter_var(
            $_POST['id_informe'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'El identificador del informe no es válido.';

            header('Location: /informes', true, 303);
            exit;
        }

        $valoresGuardados = false;

        try {
            $valores = $_POST['valores_finales'] ?? [];

            if (!is_array($valores)) {
                throw new InvalidArgumentException(
                    'Los valores finales no tienen un formato válido.'
                );
            }

            // Guardar primero cualquier ajuste que el usuario haya realizado.
            $this->servicio->guardarValoresFinalesEstadal(
                (int) $idInforme,
                $idUsuario,
                $valores
            );

            $valoresGuardados = true;

            // Enviar el informe una vez guardados los ajustes.
            $this->servicio->enviarConsolidacionEstadal(
                (int) $idInforme,
                $idUsuario
            );

            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] =
                'El consolidado estadal fue guardado y enviado correctamente. '
                . 'Ya no podrás editarlo.';
        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';

            $_SESSION['flash_informe_mensaje'] = $error->getMessage();

            if ($valoresGuardados) {
                $_SESSION['flash_informe_mensaje'] .=
                    ' Los valores finales quedaron guardados, pero el informe '
                    . 'no se envió; sigue en BORRADOR.';
            }
        } catch (Throwable $error) {
            error_log(
                '[DetalleInforme1Controller::enviarConsolidadoEstadal] '
                . $error->getMessage()
            );

            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                $valoresGuardados
                ? 'Los valores finales se guardaron, pero ocurrió un error '
                . 'al enviar el informe. Verifica su estado.'
                : 'Ocurrió un error al procesar el envío del consolidado.';
        }

        header(
            'Location: /informes/detalle?id=' . (int) $idInforme,
            true,
            303
        );
        exit;
    }

    /**
     * Procesa el envío del Informe 1.
     */
    public function enviar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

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

        $idInforme = filter_var(
            $_POST['id_informe'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'El identificador del informe no es válido.';

            header('Location: /informes', true, 303);
            exit;
        }

        try {
            $this->servicio->enviarInforme1(
                (int) $idInforme,
                $idUsuario
            );

            $_SESSION['flash_informe_tipo'] = 'exito';
            $_SESSION['flash_informe_mensaje'] =
                "El informe #{$idInforme} fue enviado correctamente. Ya no podrás editarlo.";

        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] = $error->getMessage();

        } catch (Throwable $error) {
            error_log(
                '[DetalleInforme1Controller::enviar] '
                . $error->getMessage()
            );

            $_SESSION['flash_informe_tipo'] = 'error';
            $_SESSION['flash_informe_mensaje'] =
                'Ocurrió un error al enviar el informe. Inténtalo nuevamente.';
        }

        header(
            'Location: /informes/detalle?id=' . (int) $idInforme,
            true,
            303
        );
        exit;
    }

    /**
     * Obtiene nombre(s) y apellido(s) del usuario autenticado.
     * Se admiten nombres de columnas habituales para no depender de una sola
     * convención de nombres en la tabla usuarios.
     */
    private function obtenerNombreCompletoUsuario(int $idUsuario): string
    {
        try {
            $consulta = $this->conexion->prepare(
                'SELECT * FROM usuarios WHERE id_usuario = :id_usuario LIMIT 1'
            );
            $consulta->execute(['id_usuario' => $idUsuario]);
            $usuario = $consulta->fetch(PDO::FETCH_ASSOC);

            if (is_array($usuario)) {
                $campos = [];
                foreach ($usuario as $clave => $valor) {
                    if (is_string($valor) || is_numeric($valor)) {
                        $campos[strtolower(trim((string) $clave))] = trim((string) $valor);
                    }
                }

                foreach ([
                    'nombre_completo',
                    'nombres_completos',
                    'nombre_y_apellido',
                    'nombres_y_apellidos',
                    'nombre_apellido',
                    'nombre_completo_usuario',
                ] as $claveCompleta) {
                    if (!empty($campos[$claveCompleta])) {
                        return preg_replace('/\s+/u', ' ', $campos[$claveCompleta]) ?? $campos[$claveCompleta];
                    }
                }

                $obtenerCampo = static function (array $fuentes) use ($campos): string {
                    foreach ($fuentes as $fuente) {
                        if (!empty($campos[$fuente])) {
                            return $campos[$fuente];
                        }
                    }
                    return '';
                };

                $nombre = $obtenerCampo(['nombres', 'nombre', 'primer_nombre', 'first_name']);
                $segundoNombre = $obtenerCampo(['segundo_nombre', 'middle_name']);
                $apellido = $obtenerCampo(['apellidos', 'apellido', 'primer_apellido', 'last_name', 'surname']);
                $segundoApellido = $obtenerCampo(['segundo_apellido', 'second_last_name']);

                $nombreCompleto = trim(implode(' ', array_filter([
                    $nombre,
                    $segundoNombre,
                    $apellido,
                    $segundoApellido,
                ], static fn (string $parte): bool => $parte !== '')));

                if ($nombreCompleto !== '') {
                    return preg_replace('/\s+/u', ' ', $nombreCompleto) ?? $nombreCompleto;
                }
            }
        } catch (Throwable $error) {
            // Si la instalación usa otra estructura, se intenta con la sesión.
            error_log('[DetalleInforme1Controller::obtenerNombreCompletoUsuario] ' . $error->getMessage());
        }

        return '';
    }

    /** Busca nombre y apellido en la sesión como alternativa al registro de usuario. */
    private function nombreCompletoDesdeSesion(): string
    {
        foreach ([
            'nombre_completo',
            'nombres_completos',
            'nombre_y_apellido',
        ] as $claveCompleta) {
            $valor = $_SESSION[$claveCompleta] ?? '';
            if ((is_string($valor) || is_numeric($valor)) && trim((string) $valor) !== '') {
                return trim((string) $valor);
            }
        }

        $obtenerSesion = static function (array $claves): string {
            foreach ($claves as $clave) {
                $valor = $_SESSION[$clave] ?? '';
                if ((is_string($valor) || is_numeric($valor)) && trim((string) $valor) !== '') {
                    return trim((string) $valor);
                }
            }
            return '';
        };

        $nombre = $obtenerSesion(['nombres', 'nombre', 'primer_nombre', 'first_name']);
        $segundoNombre = $obtenerSesion(['segundo_nombre', 'middle_name']);
        $apellido = $obtenerSesion(['apellidos', 'apellido', 'primer_apellido', 'last_name', 'surname']);
        $segundoApellido = $obtenerSesion(['segundo_apellido', 'second_last_name']);

        $nombreCompleto = trim(implode(' ', array_filter([
            $nombre,
            $segundoNombre,
            $apellido,
            $segundoApellido,
        ], static fn (string $parte): bool => $parte !== '')));

        if ($nombreCompleto !== '') {
            return preg_replace('/\s+/u', ' ', $nombreCompleto) ?? $nombreCompleto;
        }

        foreach (['nombre_usuario', 'usuario_nombre', 'usuario'] as $clave) {
            $valor = $_SESSION[$clave] ?? '';
            if ((is_string($valor) || is_numeric($valor)) && trim((string) $valor) !== '') {
                return trim((string) $valor);
            }
        }

        return '';
    }

    private function usuarioAutenticadoId(): int
    {
        require_once __DIR__ . '/../../auth/auth.php';

        \requireLogin();

        $idUsuario = filter_var(
            $_SESSION['id_usuario'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($idUsuario === false || $idUsuario === null || $idUsuario < 1) {
            header('Location: /login', true, 303);
            exit;
        }

        return (int) $idUsuario;
    }
}
