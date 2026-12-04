<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\RevisionInforme1SuperiorService;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Pantallas de revisión del Informe 1 realizadas por Regional y Nacional. */
final class RevisionInforme1SuperiorController
{
    private RevisionInforme1SuperiorService $servicio;

    public function __construct(PDO $conexion)
    {
        $this->servicio = new RevisionInforme1SuperiorService($conexion);
    }

    public function listarRegional(): void { $this->listar(3); }
    public function listarNacional(): void { $this->listar(2); }
    public function detalleRegional(): void { $this->detalle(3); }
    public function detalleNacional(): void { $this->detalle(2); }
    public function iniciarRegional(): void { $this->accion(3, 'iniciar'); }
    public function iniciarNacional(): void { $this->accion(2, 'iniciar'); }
    public function guardarRegional(): void { $this->accion(3, 'guardar'); }
    public function guardarNacional(): void { $this->accion(2, 'guardar'); }
    public function marcarRevisadoRegional(): void { $this->accion(3, 'marcar'); }
    public function marcarRevisadoNacional(): void { $this->accion(2, 'marcar'); }
    public function reabrirRegional(): void { $this->accion(3, 'reabrir'); }
    public function reabrirNacional(): void { $this->accion(2, 'reabrir'); }

    private function listar(int $rolRevisor): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idPeriodo = null;
        if (isset($_GET['id_periodo']) && $_GET['id_periodo'] !== '') {
            $valor = filter_var($_GET['id_periodo'], FILTER_VALIDATE_INT);
            if ($valor === false || $valor < 1) {
                $this->responderError(400, 'El período solicitado no es válido.');
                return;
            }
            $idPeriodo = (int) $valor;
        }

        try {
            $datos = $this->servicio->obtenerListado($idUsuario, $idPeriodo, $rolRevisor);
        } catch (DomainException $error) {
            $this->responderError(403, $error->getMessage());
            return;
        } catch (InvalidArgumentException $error) {
            $this->responderError(400, $error->getMessage());
            return;
        } catch (Throwable $error) {
            error_log('[RevisionInforme1SuperiorController::listar] ' . $error->getMessage());
            $this->responderError(500, 'Ocurrió un error al cargar los informes para revisión.');
            return;
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        extract($datos, EXTR_SKIP);
        [$mensaje, $tipoMensaje, $escapar] = $this->prepararVista();
        require __DIR__ . '/../../views/informes/revision_i1_superior_lista.php';
    }

    private function detalle(int $rolRevisor): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idInforme = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $this->responderError(400, 'El identificador del informe no es válido.');
            return;
        }

        try {
            $datos = $this->servicio->obtenerDetalleFuente($idUsuario, (int) $idInforme, $rolRevisor);
        } catch (DomainException $error) {
            $this->responderError(403, $error->getMessage());
            return;
        } catch (InvalidArgumentException $error) {
            $this->responderError(400, $error->getMessage());
            return;
        } catch (Throwable $error) {
            error_log('[RevisionInforme1SuperiorController::detalle] ' . $error->getMessage());
            $this->responderError(500, 'Ocurrió un error al cargar el detalle de revisión.');
            return;
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        require_once __DIR__ . '/../../auth/csrf.php';
        extract($datos, EXTR_SKIP);
        [$mensaje, $tipoMensaje, $escapar] = $this->prepararVista();
        require __DIR__ . '/../../views/informes/revision_i1_superior_detalle.php';
    }

    private function accion(int $rolRevisor, string $accion): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInforme = filter_var($_POST['id_informe_origen'] ?? null, FILTER_VALIDATE_INT);
        if ($idInforme === false || $idInforme === null || $idInforme < 1) {
            $this->redirigirConMensaje($this->urlBase($rolRevisor), 'error', 'El identificador del informe no es válido.');
        }

        $idInforme = (int) $idInforme;
        $urlDetalle = $this->urlDetalle($rolRevisor, $idInforme);

        try {
            switch ($accion) {
                case 'iniciar':
                    $this->servicio->iniciarRevision($idUsuario, $idInforme, $rolRevisor);
                    $mensaje = 'Revisión iniciada. Los valores que envió la coordinación de origen quedaron preservados como valores originales.';
                    break;
                case 'guardar':
                    $cantidad = $this->servicio->guardarRevision(
                        $idUsuario,
                        $idInforme,
                        $_POST['valores'] ?? null,
                        $_POST['motivos'] ?? [],
                        $rolRevisor
                    );
                    $mensaje = $cantidad > 0
                        ? sprintf('Revisión guardada: %d indicador(es) actualizado(s).', $cantidad)
                        : 'No había cambios nuevos que guardar.';
                    break;
                case 'marcar':
                    $this->servicio->marcarRevisado($idUsuario, $idInforme, $rolRevisor);
                    $mensaje = 'La revisión quedó completada. Los valores revisados ya pueden utilizarse para la consolidación del siguiente nivel.';
                    break;
                case 'reabrir':
                    $this->servicio->reabrirRevision($idUsuario, $idInforme, $rolRevisor);
                    $mensaje = 'La revisión fue reabierta. Guarda los cambios y vuelve a marcarla como revisada antes de consolidar.';
                    break;
                default:
                    throw new InvalidArgumentException('La acción solicitada no es válida.');
            }
            $this->redirigirConMensaje($urlDetalle, 'exito', $mensaje);
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje($urlDetalle, 'error', $error->getMessage());
        } catch (Throwable $error) {
            error_log('[RevisionInforme1SuperiorController::accion] ' . $error->getMessage());
            $this->redirigirConMensaje($urlDetalle, 'error', 'Ocurrió un error al procesar la revisión. Revisa el registro de errores.');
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

    private function prepararVista(): array
    {
        $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
        $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';
        unset($_SESSION['flash_informe_mensaje'], $_SESSION['flash_informe_tipo']);
        $escapar = static fn(mixed $valor): string => htmlspecialchars(
            (string) ($valor ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        return [$mensaje, (string) $tipoMensaje, $escapar];
    }

    private function responderError(int $codigo, string $mensaje): void
    {
        http_response_code($codigo);
        header('Content-Type: text/plain; charset=UTF-8');
        echo htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function redirigirConMensaje(string $url, string $tipo, string $mensaje): never
    {
        $_SESSION['flash_informe_tipo'] = $tipo;
        $_SESSION['flash_informe_mensaje'] = $mensaje;
        header('Location: ' . $url, true, 303);
        exit;
    }

    private function urlBase(int $rolRevisor): string
    {
        return $rolRevisor === 3
            ? '/informes/revision-informe-1-regional'
            : '/informes/revision-informe-1-nacional';
    }

    private function urlDetalle(int $rolRevisor, int $idInforme): string
    {
        return $this->urlBase($rolRevisor) . '/detalle?id=' . $idInforme;
    }
}
