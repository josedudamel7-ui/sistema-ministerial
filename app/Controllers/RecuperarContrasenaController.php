<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\RecuperarContrasenaService;
use PDO;
use RuntimeException;
use Throwable;

class RecuperarContrasenaController
{
    private RecuperarContrasenaService $service;

    public function __construct(PDO $conexion)
    {
        $this->service = new RecuperarContrasenaService($conexion);
    }

    public function mostrarFormulario(): void
    {
        if (isset($_SESSION['id_usuario'])) {
            header('Location: /dashboard', true, 303);
            exit;
        }

        $this->expirarIntentoSiCorresponde();
        $error = $_SESSION['error_recuperacion'] ?? null;
        unset($_SESSION['error_recuperacion']);
        $preguntas = $_SESSION['recuperacion_preguntas'] ?? null;
        $usuarioBuscado = (string) ($_SESSION['recuperacion_usuario'] ?? '');
        require __DIR__ . '/../../views/auth/recuperar_contrasena.php';
    }

    public function validarIdentidad(): void
    {
        require_once __DIR__ . '/../../auth/csrf.php';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !\verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $_SESSION['error_recuperacion'] = 'La solicitud no es válida o ha expirado. Inténtalo nuevamente.';
            $this->redirigir();
        }

        $usuario = trim((string) ($_POST['usuario_login'] ?? ''));
        $correo = strtolower(trim((string) ($_POST['correo'] ?? '')));
        unset($_SESSION['recuperacion_usuario_id'], $_SESSION['recuperacion_preguntas'], $_SESSION['recuperacion_fecha'], $_SESSION['recuperacion_usuario']);

        if ($usuario === '' || $correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error_recuperacion'] = 'Ingresa el usuario y el correo electrónico registrados.';
            $this->redirigir();
        }

        if ($this->estaBloqueada($usuario)) {
            $_SESSION['error_recuperacion'] = 'Se alcanzó el límite de intentos. Inténtalo nuevamente más tarde.';
            $this->redirigir();
        }

        try {
            $registro = $this->service->obtenerPreguntas($usuario, $correo);
            if ($registro === null) {
                $this->registrarFallo($usuario);
                $_SESSION['error_recuperacion'] = 'No fue posible validar los datos o esta cuenta aún no tiene preguntas de seguridad configuradas. Contacta al administrador si necesitas ayuda.';
                $this->redirigir();
            }

            $_SESSION['recuperacion_usuario_id'] = $registro['id_usuario'];
            $_SESSION['recuperacion_usuario'] = $registro['usuario_login'];
            $_SESSION['recuperacion_preguntas'] = [
                'pregunta_1' => $registro['pregunta_1'],
                'pregunta_2' => $registro['pregunta_2'],
            ];
            $_SESSION['recuperacion_fecha'] = time();
            $this->redirigir();
        } catch (Throwable $e) {
            error_log('[RecuperarContrasenaController::validarIdentidad] ' . $e->getMessage());
            $_SESSION['error_recuperacion'] = 'No fue posible iniciar la recuperación por un problema interno. Inténtalo nuevamente.';
            $this->redirigir();
        }
    }

    public function restablecerContrasena(): void
    {
        require_once __DIR__ . '/../../auth/csrf.php';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !\verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $_SESSION['error_recuperacion'] = 'La solicitud no es válida o ha expirado. Inténtalo nuevamente.';
            $this->redirigir();
        }

        $this->expirarIntentoSiCorresponde();
        $idUsuario = filter_var($_SESSION['recuperacion_usuario_id'] ?? null, FILTER_VALIDATE_INT);
        $usuario = (string) ($_SESSION['recuperacion_usuario'] ?? '');
        if (!is_int($idUsuario) || $idUsuario <= 0 || empty($_SESSION['recuperacion_preguntas'])) {
            $_SESSION['error_recuperacion'] = 'La sesión de recuperación expiró. Comienza nuevamente.';
            $this->redirigir();
        }

        if ($this->estaBloqueada($usuario)) {
            $_SESSION['error_recuperacion'] = 'Se alcanzó el límite de intentos. Inténtalo nuevamente más tarde.';
            $this->redirigir();
        }

        try {
            $resultado = $this->service->restablecer(
                $idUsuario,
                (string) ($_POST['respuesta_1'] ?? ''),
                (string) ($_POST['respuesta_2'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_POST['password_confirmacion'] ?? '')
            );

            if (!$resultado) {
                $this->registrarFallo($usuario);
                $_SESSION['error_recuperacion'] = 'No se pudieron verificar las respuestas de seguridad. Revisa ambas respuestas e inténtalo nuevamente.';
                $this->redirigir();
            }

            $this->limpiarIntentos($usuario);
            unset($_SESSION['recuperacion_usuario_id'], $_SESSION['recuperacion_preguntas'], $_SESSION['recuperacion_fecha'], $_SESSION['recuperacion_usuario']);
            $_SESSION['success'] = 'Tu contraseña fue restablecida. Ya puedes iniciar sesión con la nueva contraseña.';
            header('Location: /login', true, 303);
            exit;
        } catch (RuntimeException $e) {
            $_SESSION['error_recuperacion'] = $e->getMessage();
            $this->redirigir();
        } catch (Throwable $e) {
            error_log('[RecuperarContrasenaController::restablecerContrasena] ' . $e->getMessage());
            $_SESSION['error_recuperacion'] = 'No fue posible restablecer la contraseña por un problema interno. Inténtalo nuevamente.';
            $this->redirigir();
        }
    }

    private function expirarIntentoSiCorresponde(): void
    {
        $inicio = (int) ($_SESSION['recuperacion_fecha'] ?? 0);
        if ($inicio > 0 && (time() - $inicio) > 900) {
            unset($_SESSION['recuperacion_usuario_id'], $_SESSION['recuperacion_preguntas'], $_SESSION['recuperacion_fecha'], $_SESSION['recuperacion_usuario']);
            $_SESSION['error_recuperacion'] = 'La sesión de recuperación expiró por seguridad. Comienza nuevamente.';
        }
    }

    private function estaBloqueada(string $usuario): bool
    {
        if (!function_exists('estaBloqueado')) {
            return false;
        }
        $ip = function_exists('obtenerIpCliente') ? \obtenerIpCliente() : (string) ($_SERVER['REMOTE_ADDR'] ?? 'IP_DESCONOCIDA');
        return \estaBloqueado('IP', 'RECUPERACION:' . $ip)
            || ($usuario !== '' && \estaBloqueado('USUARIO', 'RECUPERACION:' . strtolower($usuario)));
    }

    private function registrarFallo(string $usuario): void
    {
        if (!function_exists('registrarIntentoFallido')) {
            return;
        }
        $ip = function_exists('obtenerIpCliente') ? \obtenerIpCliente() : (string) ($_SERVER['REMOTE_ADDR'] ?? 'IP_DESCONOCIDA');
        \registrarIntentoFallido('IP', 'RECUPERACION:' . $ip);
        if ($usuario !== '') {
            \registrarIntentoFallido('USUARIO', 'RECUPERACION:' . strtolower($usuario));
        }
    }

    private function limpiarIntentos(string $usuario): void
    {
        if (!function_exists('limpiarRateLimit')) {
            return;
        }
        $ip = function_exists('obtenerIpCliente') ? \obtenerIpCliente() : (string) ($_SERVER['REMOTE_ADDR'] ?? 'IP_DESCONOCIDA');
        \limpiarRateLimit('IP', 'RECUPERACION:' . $ip);
        if ($usuario !== '') {
            \limpiarRateLimit('USUARIO', 'RECUPERACION:' . strtolower($usuario));
        }
    }

    private function redirigir(): void
    {
        header('Location: /recuperar-contrasena', true, 303);
        exit;
    }
}
