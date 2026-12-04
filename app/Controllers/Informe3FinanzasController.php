<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Informe3FinanzasService;
use App\Services\PdfInforme3Service;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Controlador del módulo independiente de Finanzas (Informe 3). */
final class Informe3FinanzasController
{
    private Informe3FinanzasService $servicio;

    public function __construct(private PDO $conexion)
    {
        $this->servicio = new Informe3FinanzasService($conexion);
    }

    public function listar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idPeriodo = filter_var($_GET['id_periodo'] ?? 0, FILTER_VALIDATE_INT);
        $idPeriodo = ($idPeriodo === false || $idPeriodo < 1) ? 0 : (int)$idPeriodo;

        try {
            $datos = $this->servicio->datosListado($idUsuario, $idPeriodo);
            $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
            $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';
            unset($_SESSION['flash_informe_mensaje'], $_SESSION['flash_informe_tipo']);
            require __DIR__ . '/../../views/informes/finanzas_index.php';
        } catch (Throwable $e) {
            $this->registrarError('listar', $e);
            $this->paginaError('No fue posible cargar el módulo de Finanzas. Verifica que la migración de Informe 3 esté aplicada y consulta el registro de errores si el problema continúa.', 500);
        }
    }

    public function detalle(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idInforme = filter_var($_GET['id_informe'] ?? null, FILTER_VALIDATE_INT);
        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $this->redirigirLista('error', 'El identificador del informe no es válido.');
        }

        try {
            $datos = $this->servicio->detalleAutorizado((int)$idInforme, $idUsuario);
            $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
            $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';
            unset($_SESSION['flash_informe_mensaje'], $_SESSION['flash_informe_tipo']);
            require __DIR__ . '/../../views/informes/finanzas_detalle.php';
        } catch (DomainException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('detalle', $e);
            $this->redirigirLista('error', 'No fue posible abrir el informe. Revisa el registro de errores si el problema persiste.');
        }
    }

    public function crear(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idPeriodo = $this->postInt('id_periodo', 'Selecciona un período válido.');
            $centro = $this->postString('nombre_centro', 'El nombre del centro es obligatorio.');
            $pais = $this->postOptionalString('pais_equipo');
            $idInforme = $this->servicio->crearInicial($idUsuario, $idPeriodo, $centro, $pais);
            $this->redirigirDetalle($idInforme, 'exito', 'Se creó el borrador de Finanzas. Completa los aportes y el uso de fondos de las cuatro fuentes.');
        } catch (DomainException | InvalidArgumentException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('crear', $e);
            $this->redirigirLista('error', 'No se pudo crear el Informe 3. No se guardaron cambios parciales.');
        }
    }

    public function consolidar(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idPeriodo = $this->postInt('id_periodo', 'Selecciona un período válido.');
            $pais = $this->postOptionalString('pais_equipo');
            $idInforme = $this->servicio->crearConsolidacion($idUsuario, $idPeriodo, $pais);
            $this->redirigirDetalle($idInforme, 'exito', 'Se creó el borrador de consolidación. Revisa cada informe recibido por separado antes de enviarlo.');
        } catch (DomainException | InvalidArgumentException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('consolidar', $e);
            $this->redirigirLista('error', 'No se pudo crear la consolidación. Verifica los informes de origen y vuelve a intentarlo.');
        }
    }

    public function guardar(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idInforme = $this->postInt('id_informe', 'El informe no es válido.');
            $ctx = $this->servicio->contextoUsuario($idUsuario);
            $aportes = $_POST['aportes'] ?? [];
            $gastos = $_POST['gastos'] ?? [];
            if (!is_array($aportes) || !is_array($gastos)) {
                throw new InvalidArgumentException('Los detalles enviados tienen un formato incorrecto.');
            }

            if ((int)$ctx['id_rol'] === 5) {
                $centro = $this->postString('nombre_centro', 'El nombre del centro es obligatorio.');
                $pais = $this->postOptionalString('pais_equipo');
                $this->servicio->guardarBorradorInicial($idInforme, $idUsuario, $centro, $pais, $aportes, $gastos);
                $mensaje = 'El borrador se guardó correctamente. Verifica los balances antes de enviarlo.';
            } else {
                $motivosA = $_POST['motivos_aporte'] ?? [];
                $motivosG = $_POST['motivos_gasto'] ?? [];
                if (!is_array($motivosA) || !is_array($motivosG)) {
                    throw new InvalidArgumentException('Los motivos de corrección tienen un formato incorrecto.');
                }
                $cambios = $this->servicio->guardarCambiosRevision($idInforme, $idUsuario, $aportes, $gastos, $motivosA, $motivosG);
                $mensaje = $cambios === 0
                    ? 'No se detectaron cambios en los campos. Si modificas un dato, registra el motivo correspondiente en ese mismo campo.'
                    : "Se guardaron {$cambios} corrección(es) con su motivo y trazabilidad.";
            }
            $this->redirigirDetalle($idInforme, 'exito', $mensaje);
        } catch (DomainException | InvalidArgumentException $e) {
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('guardar', $e);
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', 'No se pudieron guardar los cambios. La transacción fue cancelada.');
            $this->redirigirLista('error', 'No se pudieron guardar los cambios.');
        }
    }

    public function enviar(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idInforme = $this->postInt('id_informe', 'El informe no es válido.');
            $this->servicio->enviar($idInforme, $idUsuario);
            $this->redirigirDetalle($idInforme, 'exito', 'El informe se envió correctamente y quedó bloqueado para edición en este nivel.');
        } catch (DomainException | InvalidArgumentException $e) {
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('enviar', $e);
            $idInforme = (int)($_POST['id_informe'] ?? 0);
            if ($idInforme > 0) $this->redirigirDetalle($idInforme, 'error', 'No se pudo enviar el informe. No se aplicaron cambios parciales.');
            $this->redirigirLista('error', 'No se pudo enviar el informe.');
        }
    }

    public function marcarRevisado(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idDestino = $this->postInt('id_informe', 'El informe destino no es válido.');
            $idOrigen = $this->postInt('id_informe_origen', 'El informe de origen no es válido.');
            $this->servicio->marcarRevisionRevisada($idDestino, $idOrigen, $idUsuario);
            $this->redirigirDetalle($idDestino, 'exito', "Se marcó como revisado el informe de origen #{$idOrigen}.");
        } catch (DomainException | InvalidArgumentException $e) {
            $idDestino = (int)($_POST['id_informe'] ?? 0);
            if ($idDestino > 0) $this->redirigirDetalle($idDestino, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('marcarRevisado', $e);
            $this->redirigirLista('error', 'No se pudo finalizar la revisión.');
        }
    }

    public function reabrir(): void
    {
        if (!$this->validarSolicitudPost()) return;
        $idUsuario = $this->usuarioAutenticadoId();
        try {
            $idDestino = $this->postInt('id_informe', 'El informe destino no es válido.');
            $idOrigen = $this->postInt('id_informe_origen', 'El informe de origen no es válido.');
            $this->servicio->reabrirRevision($idDestino, $idOrigen, $idUsuario);
            $this->redirigirDetalle($idDestino, 'exito', "Se reabrió la revisión del informe de origen #{$idOrigen}. Guarda las correcciones y vuelve a marcarla como revisada.");
        } catch (DomainException | InvalidArgumentException $e) {
            $idDestino = (int)($_POST['id_informe'] ?? 0);
            if ($idDestino > 0) $this->redirigirDetalle($idDestino, 'error', $e->getMessage());
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('reabrir', $e);
            $this->redirigirLista('error', 'No se pudo reabrir la revisión.');
        }
    }

    public function pdf(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idInforme = filter_var($_GET['id_informe'] ?? null, FILTER_VALIDATE_INT);
        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $this->redirigirLista('error', 'El identificador del informe PDF no es válido.');
        }
        try {
            $datos = $this->servicio->datosPdf((int)$idInforme, $idUsuario);
            $bytes = (new PdfInforme3Service())->generar($datos);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="informe_3_finanzas_' . (int)$idInforme . '.pdf"');
            header('Content-Length: ' . strlen($bytes));
            header('X-Content-Type-Options: nosniff');
            echo $bytes;
            exit;
        } catch (DomainException $e) {
            $this->redirigirLista('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->registrarError('pdf', $e);
            $this->redirigirLista('error', 'No se pudo generar el PDF del Informe 3.');
        }
    }

    private function validarSolicitudPost(): bool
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

    private function usuarioAutenticadoId(): int
    {
        require_once __DIR__ . '/../../auth/auth.php';
        \requireLogin();
        $id = filter_var($_SESSION['id_usuario'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            header('Location: /login', true, 303);
            exit;
        }
        return (int)$id;
    }

    private function postInt(string $key, string $mensaje): int
    {
        $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || $value === null || $value < 1) throw new InvalidArgumentException($mensaje);
        return (int)$value;
    }

    private function postString(string $key, string $mensaje): string
    {
        $value = $_POST[$key] ?? null;
        if (!is_string($value) || trim($value) === '') throw new InvalidArgumentException($mensaje);
        return trim($value);
    }

    private function postOptionalString(string $key): ?string
    {
        $value = $_POST[$key] ?? null;
        if ($value === null) return null;
        if (!is_string($value)) throw new InvalidArgumentException('El campo ' . $key . ' no es válido.');
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    private function redirigirDetalle(int $idInforme, string $tipo, string $mensaje): never
    {
        $_SESSION['flash_informe_tipo'] = $tipo;
        $_SESSION['flash_informe_mensaje'] = $mensaje;
        header('Location: /informes/finanzas/detalle?id_informe=' . $idInforme, true, 303);
        exit;
    }

    private function redirigirLista(string $tipo, string $mensaje): never
    {
        $_SESSION['flash_informe_tipo'] = $tipo;
        $_SESSION['flash_informe_mensaje'] = $mensaje;
        header('Location: /informes/finanzas', true, 303);
        exit;
    }

    private function registrarError(string $metodo, Throwable $error): void
    {
        error_log('[Informe3FinanzasController::' . $metodo . '] ' . $error->getMessage());
    }

    private function paginaError(string $mensaje, int $codigo): void
    {
        http_response_code($codigo);
        $esc = htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Informe 3</title><body style="font-family:Arial,sans-serif;padding:2rem"><h1>Informe 3: Finanzas</h1><p>' . $esc . '</p><p><a href="/informes">Volver a informes</a></p></body></html>';
    }
}
