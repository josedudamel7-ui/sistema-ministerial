<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\AsignacionUsuarioRepository;
use App\Services\EstadisticaRegionalInforme2Service;
use App\Services\PdfInforme2Service;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

final class EstadisticaRegionalInforme2Controller
{
    private EstadisticaRegionalInforme2Service $servicio;
    private AsignacionUsuarioRepository $asignaciones;

    public function __construct(PDO $conexion)
    {
        $this->servicio = new EstadisticaRegionalInforme2Service($conexion);
        $this->asignaciones = new AsignacionUsuarioRepository($conexion);
    }

    /** Lista informes de Estadística Regional de la asignación autenticada. */
    public function listar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

        try {
            $asignacion = $this->asignaciones->buscarActivaPorUsuario($idUsuario);
            if ($asignacion === null || !$asignacion->esActiva()) {
                throw new DomainException('Tu usuario no tiene una asignación activa.');
            }

            $informes = $this->servicio->listarInformes($idUsuario);
        } catch (DomainException $error) {
            http_response_code(403);
            echo htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return;
        } catch (Throwable $error) {
            error_log('[EstadisticaRegionalInforme2Controller::listar] ' . $error->getMessage());
            http_response_code(500);
            echo 'No fue posible cargar los informes de Estadística Regional.';
            return;
        }

        $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
        $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';
        unset($_SESSION['flash_informe_mensaje'], $_SESSION['flash_informe_tipo']);

        $escapar = static function (mixed $valor): string {
            return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };

        require __DIR__ . '/../../views/informes/estadistica_regional_lista.php';
    }

    /** Muestra el formulario regional o la revisión del consolidado nacional. */
    public function mostrar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idInforme = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            http_response_code(400);
            echo 'El identificador del informe no es válido.';
            return;
        }

        try {
            $datos = $this->servicio->obtenerPantalla((int) $idInforme, $idUsuario);
        } catch (DomainException $error) {
            http_response_code(403);
            echo htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return;
        } catch (InvalidArgumentException $error) {
            http_response_code(400);
            echo htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return;
        } catch (Throwable $error) {
            error_log('[EstadisticaRegionalInforme2Controller::mostrar] ' . $error->getMessage());
            http_response_code(500);
            echo 'Ocurrió un error al cargar el Informe 2. Revisa el registro de errores.';
            return;
        }

        extract($datos, EXTR_SKIP);
        require_once __DIR__ . '/../../auth/csrf.php';

        $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
        $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';
        unset($_SESSION['flash_informe_mensaje'], $_SESSION['flash_informe_tipo']);

        $escapar = static function (mixed $valor): string {
            return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };

        require __DIR__ . '/../../views/informes/estadistica_regional.php';
    }

    /** Genera el PDF con los valores de la región o los valores finales nacionales. */
    public function generarPdf(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idInforme = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            http_response_code(400);
            echo 'El identificador del informe no es válido.';
            return;
        }

        try {
            $datos = $this->servicio->obtenerPantalla((int) $idInforme, $idUsuario);
            $esNacional = (bool) ($datos['esNacional'] ?? false);
            if (($datos['registros'] ?? []) === []) {
                throw new DomainException($esNacional
                    ? 'El consolidado nacional no tiene instituciones para exportar.'
                    : 'El informe regional no tiene instituciones para exportar.');
            }

            $campo1 = $esNacional ? 'valor_1_final' : 'valor_1';
            $campo2 = $esNacional ? 'valor_2_final' : 'valor_2';
            $catalogo = $datos['catalogo'] ?? [];
            foreach ($datos['registros'] as $registro) {
                $idRegistro = (int) $registro['id_registro'];
                $detalles = $datos['detallesPorRegistro'][$idRegistro] ?? [];
                foreach ($catalogo as $indicador) {
                    $idIndicador = (int) $indicador['id_indicador_2'];
                    $detalle = $detalles[$idIndicador] ?? [];
                    if (!is_numeric($detalle[$campo1] ?? null)
                        || !is_numeric($detalle[$campo2] ?? null)) {
                        throw new DomainException(sprintf(
                            $esNacional
                                ? 'No se puede generar el PDF: faltan valores finales en la institución "%s", indicador %d. Guarda primero la revisión nacional completa.'
                                : 'No se puede generar el PDF: faltan valores en la institución "%s", indicador %d. Completa primero el informe regional.',
                            (string) ($registro['nombre_institucion'] ?? ''),
                            (int) ($indicador['orden'] ?? $idIndicador)
                        ));
                    }
                }
            }

            $modificacionesNacionales = $esNacional
                ? $this->servicio->listarModificacionesNacionales((int) $idInforme, $idUsuario)
                : [];

            $pdf = (new PdfInforme2Service())->generar(
                $datos['informe'],
                $datos['periodo'],
                $catalogo,
                $datos['registros'],
                $datos['detallesPorRegistro'],
                $esNacional,
                $modificacionesNacionales
            );
            $id = (int) $datos['informe']['id_informe'];
            $mes = (int) ($datos['periodo']->mes ?? 0);
            $anio = (int) ($datos['periodo']->anio ?? 0);
            $nombreArchivo = sprintf('informe-2-%s-%02d-%04d.pdf', $esNacional ? 'consolidado-nacional' : 'regional', $mes, $anio);

            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $nombreArchivo . '"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, no-store, max-age=0');
            echo $pdf;
            exit;
        } catch (DomainException | InvalidArgumentException $error) {
            http_response_code(409);
            header('Content-Type: text/plain; charset=UTF-8');
            echo $error->getMessage();
            return;
        } catch (Throwable $error) {
            error_log('[EstadisticaRegionalInforme2Controller::generarPdf] ' . $error->getMessage());
            http_response_code(500);
            echo 'No fue posible generar el PDF del Informe 2. Revisa el registro de errores.';
            return;
        }
    }

    public function guardar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInforme = $this->idInformePost();
        if ($idInforme === null) {
            $this->redirigirConMensaje('/informes/estadistica-regional', 'error', 'El identificador del informe no es válido.');
        }

        try {
            $filas = $_POST['registros'] ?? [];
            if (!is_array($filas)) {
                throw new InvalidArgumentException('Los registros enviados tienen un formato inválido.');
            }

            $this->servicio->guardarBorradorRegional($idInforme, $idUsuario, $filas);
            $this->redirigirConMensaje(
                '/informes/estadistica-regional/detalle?id=' . $idInforme,
                'exito',
                'Los registros y sus indicadores se guardaron correctamente.'
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', $error->getMessage());
        } catch (Throwable $error) {
            error_log('[EstadisticaRegionalInforme2Controller::guardar] ' . $error->getMessage());
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', 'Ocurrió un error al guardar el Informe 2. Revisa el registro de errores.');
        }
    }

    public function enviar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInforme = $this->idInformePost();
        if ($idInforme === null) {
            $this->redirigirConMensaje('/informes/estadistica-regional', 'error', 'El identificador del informe no es válido.');
        }

        try {
            $this->servicio->enviarInformeRegional($idInforme, $idUsuario);
            $this->redirigirConMensaje(
                '/informes/estadistica-regional/detalle?id=' . $idInforme,
                'exito',
                'El informe regional fue enviado correctamente y quedó bloqueado para edición.'
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', $error->getMessage());
        } catch (Throwable $error) {
            error_log('[EstadisticaRegionalInforme2Controller::enviar] ' . $error->getMessage());
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', 'Ocurrió un error al enviar el informe regional.');
        }
    }

    public function importar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInforme = $this->idInformePost();
        if ($idInforme === null) {
            $this->redirigirConMensaje('/informes/estadistica-regional', 'error', 'El identificador del informe no es válido.');
        }

        try {
            $resultado = $this->servicio->importarInformesRegionalesEnNacional($idInforme, $idUsuario);
            $this->redirigirConMensaje(
                '/informes/estadistica-regional/detalle?id=' . $idInforme,
                'exito',
                sprintf(
                    'Importación completada: %d informes regionales y %d registros institución/estado.',
                    (int) $resultado['total_informes'],
                    (int) $resultado['total_registros']
                )
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', $error->getMessage());
        } catch (Throwable $error) {
            error_log('[EstadisticaRegionalInforme2Controller::importar] ' . $error->getMessage());
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', 'Ocurrió un error al importar los informes regionales.');
        }
    }

    public function guardarFinales(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInforme = $this->idInformePost();
        if ($idInforme === null) {
            $this->redirigirConMensaje('/informes/estadistica-regional', 'error', 'El identificador del informe no es válido.');
        }

        try {
            $valores = $_POST['valores_finales'] ?? [];
            $motivos = $_POST['motivos_modificacion'] ?? [];
            if (!is_array($valores)) {
                throw new InvalidArgumentException('Los valores finales tienen un formato inválido.');
            }
            if (!is_array($motivos)) {
                throw new InvalidArgumentException('Los motivos de modificación tienen un formato inválido.');
            }
            $this->servicio->guardarValoresFinalesNacionales($idInforme, $idUsuario, $valores, $motivos);
            $this->redirigirConMensaje(
                '/informes/estadistica-regional/detalle?id=' . $idInforme,
                'exito',
                'Los valores finales nacionales se guardaron correctamente.'
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', $error->getMessage());
        } catch (Throwable $error) {
            error_log('[EstadisticaRegionalInforme2Controller::guardarFinales] ' . $error->getMessage());
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', 'Ocurrió un error al guardar los valores finales nacionales.');
        }
    }

    public function enviarNacional(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInforme = $this->idInformePost();
        if ($idInforme === null) {
            $this->redirigirConMensaje('/informes/estadistica-regional', 'error', 'El identificador del informe no es válido.');
        }

        try {
            $this->servicio->enviarConsolidacionNacional($idInforme, $idUsuario);
            $this->redirigirConMensaje(
                '/informes/estadistica-regional/detalle?id=' . $idInforme,
                'exito',
                'El consolidado nacional de Estadística Regional fue finalizado y enviado.'
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', $error->getMessage());
        } catch (Throwable $error) {
            error_log('[EstadisticaRegionalInforme2Controller::enviarNacional] ' . $error->getMessage());
            $this->redirigirConMensaje('/informes/estadistica-regional/detalle?id=' . $idInforme, 'error', 'Ocurrió un error al finalizar el consolidado nacional.');
        }
    }

    private function usuarioAutenticadoId(): int
    {
        require_once __DIR__ . '/../../auth/auth.php';
        \requireLogin();

        $idUsuario = filter_var($_SESSION['id_usuario'] ?? null, FILTER_VALIDATE_INT);
        if ($idUsuario === false || $idUsuario === null || $idUsuario < 1) {
            header('Location: /login', true, 303);
            exit;
        }

        return (int) $idUsuario;
    }

    private function validarPostYCsrf(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Método no permitido.';
            return false;
        }

        require_once __DIR__ . '/../../auth/csrf.php';
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !\verifyCsrfToken($token)) {
            http_response_code(403);
            echo 'La solicitud no es válida o ha expirado. Recarga la página.';
            return false;
        }

        return true;
    }

    private function idInformePost(): ?int
    {
        $idInforme = filter_var($_POST['id_informe'] ?? null, FILTER_VALIDATE_INT);
        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            return null;
        }
        return (int) $idInforme;
    }

    private function redirigirConMensaje(string $url, string $tipo, string $mensaje): never
    {
        $_SESSION['flash_informe_tipo'] = $tipo;
        $_SESSION['flash_informe_mensaje'] = $mensaje;
        header('Location: ' . $url, true, 303);
        exit;
    }
}
