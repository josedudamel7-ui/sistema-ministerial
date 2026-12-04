<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Informe4GastosService;
use App\Services\PdfInforme4Service;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Controlador independiente para el Informe 4. */
final class Informe4GastosController
{
    private Informe4GastosService $servicio;

    public function __construct(private PDO $conexion)
    {
        $this->servicio = new Informe4GastosService($conexion);
    }

    public function index(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $datos = $this->servicio->datosListadoGeneral($idUsuario);
            $mensaje = $_SESSION['flash_informe4_mensaje'] ?? null;
            $tipoMensaje = $_SESSION['flash_informe4_tipo'] ?? 'info';
            unset($_SESSION['flash_informe4_mensaje'], $_SESSION['flash_informe4_tipo']);
            require __DIR__ . '/../../views/informes/informe4_index.php';
        } catch (Throwable $e) {
            $this->registrarError('index', $e);
            $this->paginaError('No fue posible cargar el Informe 4. Verifica que su migración específica esté aplicada y consulta storage/logs/app.log.', 500);
        }
    }

    public function detalle(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $raw = filter_var($_GET['id_informe'] ?? null, FILTER_VALIDATE_INT);
        if ($raw === false || $raw === null || $raw < 1) $this->redirigirLista('error', 'El identificador del informe no es válido.');
        try {
            $datos = $this->servicio->detalleAutorizado((int)$raw, $idUsuario);
            $mensaje = $_SESSION['flash_informe4_mensaje'] ?? null;
            $tipoMensaje = $_SESSION['flash_informe4_tipo'] ?? 'info';
            unset($_SESSION['flash_informe4_mensaje'], $_SESSION['flash_informe4_tipo']);
            $modo = 'detalle';
            require __DIR__ . '/../../views/informes/informe4_detalle.php';
        } catch (DomainException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('detalle', $e);
            $this->redirigirLista('error', 'No fue posible abrir el Informe 4. Revisa el registro técnico si el problema continúa.');
        }
    }

    public function revision(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $raw = filter_var($_GET['id_informe_origen'] ?? null, FILTER_VALIDATE_INT);
        if ($raw === false || $raw === null || $raw < 1) $this->redirigirLista('error', 'El informe regional indicado no es válido.');
        try {
            $datos = $this->servicio->datosRevisionOrigen((int)$raw, $idUsuario);
            $mensaje = $_SESSION['flash_informe4_mensaje'] ?? null;
            $tipoMensaje = $_SESSION['flash_informe4_tipo'] ?? 'info';
            unset($_SESSION['flash_informe4_mensaje'], $_SESSION['flash_informe4_tipo']);
            $modo = 'revision';
            require __DIR__ . '/../../views/informes/informe4_detalle.php';
        } catch (DomainException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('revision', $e);
            $this->redirigirLista('error', 'No fue posible abrir la revisión nacional del Informe 4.');
        }
    }

    public function pdf(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $raw = filter_var($_GET['id_informe'] ?? null, FILTER_VALIDATE_INT);
        if ($raw === false || $raw === null || $raw < 1) $this->redirigirLista('error', 'El identificador del informe no es válido.');
        try {
            $datos = $this->servicio->datosPdf((int)$raw, $idUsuario);
            $pdf = (new PdfInforme4Service())->generar($datos);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="Informe_4_Gastos_' . (int)$raw . '.pdf"');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
        } catch (DomainException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('pdf', $e);
            $this->redirigirLista('error', 'No fue posible generar el PDF del Informe 4. Revisa el registro de errores.');
        }
    }

    public function crear(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idPeriodo = $this->postInt('id_periodo', 'Selecciona un período válido.');
            $idInforme = $this->servicio->crearRegional($idUsuario, $idPeriodo, null);
            $this->redirigirDetalle($idInforme, 'exito', 'Se creó el borrador regional. Antes de llenar la Matriz de gastos, registra País/Equipo.');
        } catch (DomainException | InvalidArgumentException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('crear', $e);
            $this->redirigirLista('error', 'No se pudo crear el Informe 4. La operación se revirtió sin guardar cambios parciales.');
        }
    }

    public function guardarDatosGenerales(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idInforme = $this->postInt('id_informe', 'El informe no es válido.');
            $pais = $this->postRequiredString('pais_equipo', 'Debes indicar País/Equipo antes de comenzar a llenar el informe.');
            $this->servicio->guardarDatosGenerales($idInforme, $idUsuario, $pais);
            $this->redirigirDetalle($idInforme, 'exito', 'País/Equipo guardado. Ya puedes comenzar a completar las cuatro fuentes de gastos.');
        } catch (DomainException | InvalidArgumentException $e) {
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('guardarDatosGenerales', $e);
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', 'No se pudieron guardar los datos generales del Informe 4.');
            $this->redirigirLista('error', 'No se pudieron guardar los datos generales del Informe 4.');
        }
    }

    public function guardar(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idInforme = $this->postInt('id_informe', 'El informe no es válido.');
            $this->servicio->guardarRegional($idInforme, $idUsuario, $_POST['registros'] ?? null, $_POST['montos'] ?? null);
            $this->redirigirDetalle($idInforme, 'exito', 'Se guardó el borrador del Informe 4. Revisa las cuatro fuentes antes de enviarlo.');
        } catch (DomainException | InvalidArgumentException $e) {
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('guardar', $e);
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', 'No se pudieron guardar los cambios. La transacción fue cancelada.');
            $this->redirigirLista('error', 'No se pudieron guardar los cambios del Informe 4.');
        }
    }

    public function guardarFilasNacionales(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idInforme = $this->postInt('id_informe', 'El consolidado no es válido.');
            $resultado = $this->servicio->guardarFilasNacionales(
                $idInforme,
                $idUsuario,
                $_POST['registros_nacionales'] ?? null,
                $_POST['montos_nacionales'] ?? null,
                $_POST['filas_nacionales_existentes'] ?? [],
                $_POST['montos_nacionales_existentes'] ?? [],
                $_POST['motivos_nombres_nacionales'] ?? [],
                $_POST['motivos_montos_nacionales'] ?? []
            );
            $this->redirigirDetalle(
                $idInforme,
                'exito',
                sprintf('Se guardaron las filas adicionales nacionales. Filas nuevas: %d; campos corregidos: %d. Los importes se incluyen en los totales de su sección.', $resultado['filas_agregadas'], $resultado['campos_modificados'])
            );
        } catch (DomainException | InvalidArgumentException $e) {
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('guardarFilasNacionales', $e);
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', 'No se pudieron guardar las filas adicionales nacionales. La transacción fue cancelada.');
            $this->redirigirLista('error', 'No se pudieron guardar las filas adicionales nacionales del Informe 4.');
        }
    }

    public function enviarRegional(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idInforme = $this->postInt('id_informe', 'El informe no es válido.');
            $this->servicio->enviarRegional($idInforme, $idUsuario);
            $this->redirigirDetalle($idInforme, 'exito', 'El Informe 4 regional fue enviado y quedó bloqueado para edición.');
        } catch (DomainException | InvalidArgumentException $e) {
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('enviarRegional', $e);
            $this->redirigirLista('error', 'No se pudo enviar el Informe 4 regional.');
        }
    }

    public function guardarRevision(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idOrigen = $this->postInt('id_informe_origen', 'El informe regional no es válido.');
            $cambios = $this->servicio->guardarRevision(
                $idOrigen,
                $idUsuario,
                $_POST['nombres'] ?? null,
                $_POST['montos'] ?? null,
                $_POST['motivos_nombre'] ?? null,
                $_POST['motivos_monto'] ?? null
            );
            $this->redirigirRevision($idOrigen, 'exito', $cambios === 0
                ? 'No se detectaron cambios. Puedes marcar el informe como revisado.'
                : "Se guardaron {$cambios} corrección(es), con motivo e historial; los valores regionales originales permanecen intactos.");
        } catch (DomainException | InvalidArgumentException $e) {
            $idOrigen = (int)($_POST['id_informe_origen'] ?? 0);
            if ($idOrigen > 0) $this->redirigirRevision($idOrigen, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('guardarRevision', $e);
            $this->redirigirLista('error', 'No se pudieron guardar las correcciones de la revisión nacional.');
        }
    }

    public function marcarRevisado(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idOrigen = $this->postInt('id_informe_origen', 'El informe regional no es válido.');
            $this->servicio->marcarRevisado($idOrigen, $idUsuario);
            $this->redirigirRevision($idOrigen, 'exito', 'El informe regional quedó marcado como REVISADO.');
        } catch (DomainException | InvalidArgumentException $e) {
            $idOrigen = (int)($_POST['id_informe_origen'] ?? 0);
            if ($idOrigen > 0) $this->redirigirRevision($idOrigen, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('marcarRevisado', $e);
            $this->redirigirLista('error', 'No se pudo cerrar la revisión nacional.');
        }
    }

    public function consolidarNacional(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idPeriodo = $this->postInt('id_periodo', 'Selecciona un período válido.');
            $idInforme = $this->servicio->crearConsolidacionNacional($idUsuario, $idPeriodo, null);
            $this->redirigirDetalle($idInforme, 'exito', 'Se creó el borrador del consolidado nacional. Antes de editar la matriz, registra País/Equipo.');
        } catch (DomainException | InvalidArgumentException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('consolidarNacional', $e);
            $this->redirigirLista('error', 'No se pudo generar el consolidado nacional. No se guardaron cambios parciales.');
        }
    }

    public function sincronizarFilasRegionales(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idInforme = $this->postInt('id_informe', 'El consolidado no es válido.');
            $resultado = $this->servicio->sincronizarFilasRegionalesConsolidado($idInforme, $idUsuario);
            $this->redirigirDetalle($idInforme, 'exito', sprintf(
                'Se comprobó la importación regional. Filas recuperadas: %d; filas ya presentes: %d; informes regionales comprobados: %d.',
                $resultado['filas_importadas'], $resultado['filas_omitidas'], $resultado['informes_origen']
            ));
        } catch (DomainException | InvalidArgumentException $e) {
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('sincronizarFilasRegionales', $e);
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', 'No se pudieron recuperar las filas regionales. La transacción fue cancelada.');
            $this->redirigirLista('error', 'No se pudieron recuperar las filas regionales del consolidado.');
        }
    }

    public function enviarNacional(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idInforme = $this->postInt('id_informe', 'El consolidado no es válido.');
            $this->servicio->enviarNacional($idInforme, $idUsuario);
            $this->redirigirDetalle($idInforme, 'exito', 'El consolidado nacional del Informe 4 fue enviado y quedó cerrado.');
        } catch (DomainException | InvalidArgumentException $e) {
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('enviarNacional', $e);
            $this->redirigirLista('error', 'No se pudo enviar el consolidado nacional.');
        }
    }

    private function validarSolicitudPost(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405); header('Allow: POST'); echo 'Método no permitido.'; return false;
        }
        require_once __DIR__ . '/../../auth/csrf.php';
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !\verifyCsrfToken($token)) {
            http_response_code(403); echo 'La solicitud no es válida o ha expirado. Recarga la página.'; return false;
        }
        return true;
    }

    private function usuarioAutenticadoId(): int
    {
        require_once __DIR__ . '/../../auth/auth.php';
        \requireLogin();
        $id = filter_var($_SESSION['id_usuario'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) { header('Location: /login', true, 303); exit; }
        return (int)$id;
    }

    private function postInt(string $key, string $mensaje): int
    {
        $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || $value === null || $value < 1) throw new InvalidArgumentException($mensaje);
        return (int)$value;
    }

    private function postRequiredString(string $key, string $mensaje): string
    {
        $raw = $_POST[$key] ?? null;
        if (!is_string($raw) || trim($raw) === '') throw new InvalidArgumentException($mensaje);
        return trim($raw);
    }

    private function postOptionalString(string $key): ?string
    {
        $raw = $_POST[$key] ?? null;
        if ($raw === null) return null;
        if (!is_string($raw)) throw new InvalidArgumentException('El campo ' . $key . ' no es válido.');
        $value = trim($raw); return $value === '' ? null : $value;
    }

    private function redirigirDetalle(int $idInforme, string $tipo, string $mensaje): never
    {
        $_SESSION['flash_informe4_tipo'] = $tipo; $_SESSION['flash_informe4_mensaje'] = $mensaje;
        header('Location: /informes/gastos/detalle?id_informe=' . $idInforme, true, 303); exit;
    }

    private function redirigirRevision(int $idInforme, string $tipo, string $mensaje): never
    {
        $_SESSION['flash_informe4_tipo'] = $tipo; $_SESSION['flash_informe4_mensaje'] = $mensaje;
        header('Location: /informes/gastos/revision?id_informe_origen=' . $idInforme, true, 303); exit;
    }

    private function redirigirLista(string $tipo, string $mensaje): never
    {
        $_SESSION['flash_informe4_tipo'] = $tipo; $_SESSION['flash_informe4_mensaje'] = $mensaje;
        header('Location: /informes/gastos', true, 303); exit;
    }

    private function registrarError(string $metodo, Throwable $error): void
    {
        error_log('[Informe4GastosController::' . $metodo . '] ' . $error->getMessage());
    }

    private function paginaError(string $mensaje, int $codigo): void
    {
        http_response_code($codigo);
        $e = htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Informe 4</title><body style="font-family:Arial,sans-serif;padding:2rem"><h1>Informe 4 · Gastos</h1><p>' . $e . '</p><p><a href="/informes">Volver a informes</a></p></body></html>';
    }
}
