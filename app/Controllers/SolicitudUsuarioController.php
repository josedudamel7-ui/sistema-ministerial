<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\SolicitudUsuarioService;
use PDO;
use RuntimeException;
use Throwable;

class SolicitudUsuarioController
{
    private SolicitudUsuarioService $service;

    public function __construct(PDO $conexion)
    {
        $this->service = new SolicitudUsuarioService($conexion);
    }

    public function mostrarFormulario(): void
    {
        require_once __DIR__ . '/../../auth/auth.php';
        if (isset($_SESSION['id_usuario'])) {
            header('Location: /dashboard', true, 303);
            exit;
        }

        $roles = $this->service->obtenerRolesSolicitables();
        $estados = $this->service->obtenerEstadosActivos();
        $error = $_SESSION['error_solicitud'] ?? null;
        $exito = $_SESSION['exito_solicitud'] ?? null;
        $old = $_SESSION['old_solicitud'] ?? [];
        unset($_SESSION['error_solicitud'], $_SESSION['exito_solicitud'], $_SESSION['old_solicitud']);

        require __DIR__ . '/../../views/auth/solicitar_usuario.php';
    }

    public function guardarSolicitud(): void
    {
        require_once __DIR__ . '/../../auth/csrf.php';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirigirFormulario();
        }

        if (!\verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $_SESSION['error_solicitud'] = 'La solicitud no es válida o ha expirado. Intenta nuevamente.';
            $this->redirigirFormulario();
        }

        try {
            $this->service->crearSolicitud($_POST);
            $_SESSION['exito_solicitud'] = 'Tu solicitud fue enviada correctamente. El administrador debe aprobarla antes de que puedas iniciar sesión.';
            unset($_SESSION['old_solicitud']);
        } catch (RuntimeException $e) {
            $_SESSION['error_solicitud'] = $e->getMessage();
            $_SESSION['old_solicitud'] = $this->datosAntiguos($_POST);
        } catch (Throwable $e) {
            error_log('[SolicitudUsuarioController::guardarSolicitud] ' . $e->getMessage());
            $_SESSION['error_solicitud'] = 'No fue posible registrar la solicitud por un problema interno. Inténtalo nuevamente.';
            $_SESSION['old_solicitud'] = $this->datosAntiguos($_POST);
        }

        $this->redirigirFormulario();
    }

    public function panelAdministrador(): void
    {
        $this->exigirAdministrador();
        $solicitudes = $this->service->listarSolicitudes();
        $error = $_SESSION['error_admin_solicitudes'] ?? null;
        $exito = $_SESSION['exito_admin_solicitudes'] ?? null;
        unset($_SESSION['error_admin_solicitudes'], $_SESSION['exito_admin_solicitudes']);

        require __DIR__ . '/../../views/admin/solicitudes_usuarios.php';
    }

    public function aprobar(): void
    {
        $this->exigirAdministrador();
        if (!$this->validarPostCsrf()) {
            $_SESSION['error_admin_solicitudes'] = 'La solicitud enviada no es válida o ha expirado.';
            $this->redirigirAdmin();
        }

        try {
            $idSolicitud = filter_var($_POST['id_solicitud'] ?? null, FILTER_VALIDATE_INT);
            if (!is_int($idSolicitud) || $idSolicitud <= 0) {
                throw new RuntimeException('La solicitud indicada no es válida.');
            }
            $this->service->resolverSolicitud($idSolicitud, (int) $_SESSION['id_usuario'], 'APROBAR');
            $_SESSION['exito_admin_solicitudes'] = 'Solicitud aprobada. La cuenta fue creada y quedó asociada al rol solicitado.';
        } catch (RuntimeException $e) {
            $_SESSION['error_admin_solicitudes'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('[SolicitudUsuarioController::aprobar] ' . $e->getMessage());
            $_SESSION['error_admin_solicitudes'] = 'No se pudo aprobar la solicitud. Verifica que los datos no estén duplicados y que la base de datos esté disponible.';
        }

        $this->redirigirAdmin();
    }

    public function rechazar(): void
    {
        $this->exigirAdministrador();
        if (!$this->validarPostCsrf()) {
            $_SESSION['error_admin_solicitudes'] = 'La solicitud enviada no es válida o ha expirado.';
            $this->redirigirAdmin();
        }

        try {
            $idSolicitud = filter_var($_POST['id_solicitud'] ?? null, FILTER_VALIDATE_INT);
            if (!is_int($idSolicitud) || $idSolicitud <= 0) {
                throw new RuntimeException('La solicitud indicada no es válida.');
            }
            $motivo = trim((string) ($_POST['motivo_rechazo'] ?? ''));
            $this->service->resolverSolicitud($idSolicitud, (int) $_SESSION['id_usuario'], 'RECHAZAR', $motivo);
            $_SESSION['exito_admin_solicitudes'] = 'La solicitud fue rechazada y quedó registrada en el historial.';
        } catch (RuntimeException $e) {
            $_SESSION['error_admin_solicitudes'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('[SolicitudUsuarioController::rechazar] ' . $e->getMessage());
            $_SESSION['error_admin_solicitudes'] = 'No se pudo rechazar la solicitud por un problema interno.';
        }

        $this->redirigirAdmin();
    }

    private function exigirAdministrador(): void
    {
        require_once __DIR__ . '/../../auth/auth.php';
        \requireLogin();
        \requireRole(1);
    }

    private function validarPostCsrf(): bool
    {
        require_once __DIR__ . '/../../auth/csrf.php';
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            && \verifyCsrfToken($_POST['csrf_token'] ?? null);
    }

    private function datosAntiguos(array $datos): array
    {
        unset($datos['csrf_token'], $datos['password'], $datos['password_confirmacion'], $datos['respuesta_1'], $datos['respuesta_2']);
        return $datos;
    }

    private function redirigirFormulario(): void
    {
        header('Location: /solicitar-usuario', true, 303);
        exit;
    }

    private function redirigirAdmin(): void
    {
        header('Location: /admin/solicitudes-usuarios', true, 303);
        exit;
    }
}
