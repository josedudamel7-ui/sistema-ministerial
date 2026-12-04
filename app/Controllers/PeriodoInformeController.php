<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\PeriodoInformeRepository;
use App\Services\PeriodoInformeService;
use App\Repositories\AuditoriaRepository;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

final class PeriodoInformeController
{
    private PeriodoInformeService $servicio;

    public function __construct(PDO $conexion)
    {
        $repositorio = new PeriodoInformeRepository($conexion);
        $auditoria = new AuditoriaRepository($conexion);

        $this->servicio = new PeriodoInformeService(
            $repositorio,
            $auditoria,
            $conexion
        );
    }

    public function index(): void
    {
        $this->exigirAdministrador();

        header(
            'Cache-Control: no-store, no-cache, must-revalidate, max-age=0'
        );

        $periodos = $this->servicio->listarPeriodos();

        $mensaje = $_SESSION['flash_periodo_mensaje'] ?? null;
        $tipoMensaje = $_SESSION['flash_periodo_tipo'] ?? 'info';

        unset(
            $_SESSION['flash_periodo_mensaje'],
            $_SESSION['flash_periodo_tipo']
        );

        require __DIR__ . '/../../views/periodos/index.php';
    }

    public function crear(): void
    {
        $this->ejecutarAccion(
            function (): void {
                $this->servicio->crearPeriodo($_POST, (int) ($_SESSION['id_usuario'] ?? 0));
            },
            'Período creado correctamente en estado BORRADOR.'
        );
    }

    public function abrir(): void
    {
        $this->ejecutarAccion(
            function (): void {
                $this->servicio->abrirPeriodo($this->obtenerIdPeriodo(),(int) ($_SESSION['id_usuario'] ?? 0));
            },
            'El período se encuentra ABIERTO.'
        );
    }

    public function cerrar(): void
    {
        $this->ejecutarAccion(
            function (): void {
                $this->servicio->cerrarPeriodo($this->obtenerIdPeriodo(),(int) ($_SESSION['id_usuario'] ?? 0));
            },
            'El período se encuentra CERRADO.'
        );
    }

    private function ejecutarAccion(
        callable $accion,
        string $mensajeExito
    ): void {
        $this->exigirAdministrador();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Método no permitido.';
            return;
        }

        
        $token = $_POST['csrf_token'] ?? '';

        if (!is_string($token) || !\verifyCsrfToken($token)) {
            http_response_code(403);
            echo 'La solicitud no es válida o ha expirado. Recarga la página.';
            return;
        }

        try {
            $accion();

            $_SESSION['flash_periodo_tipo'] = 'exito';
            $_SESSION['flash_periodo_mensaje'] = $mensajeExito;
        } catch (InvalidArgumentException | DomainException $error) {
            $_SESSION['flash_periodo_tipo'] = 'error';
            $_SESSION['flash_periodo_mensaje'] = $error->getMessage();
        } catch (Throwable $error) {
            error_log(
                '[PeriodoInformeController] ' . $error->getMessage()
            );

            $_SESSION['flash_periodo_tipo'] = 'error';
            $_SESSION['flash_periodo_mensaje'] =
                'Ocurrió un error al procesar la operación. Inténtalo nuevamente.';
        }

        $this->redirigirListado();
    }

    
    private function exigirAdministrador(): void
    {
        require_once __DIR__ . '/../../auth/auth.php';
        \requireLogin();
        \requireRole(1);
    }

    private function obtenerIdPeriodo(): int
    {
        $valor = $_POST['id_periodo'] ?? null;

        if (!is_string($valor) && !is_int($valor)) {
            throw new InvalidArgumentException(
                'El identificador del período no es válido.'
            );
        }

        $id = filter_var($valor, FILTER_VALIDATE_INT);

        if ($id === false || $id < 1) {
            throw new InvalidArgumentException(
                'Debes seleccionar un período válido.'
            );
        }

        return (int) $id;
    }

    private function redirigirListado(): void
    {
        header('Location: /periodos', true, 303);
        exit;
    }
}