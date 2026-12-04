<?php

namespace App\Controllers;

use App\Services\AuthService;
use PDO;
use RuntimeException;

class AuthController
{
    private AuthService $authService;

    public function __construct(PDO $conexion)
    {
        $this->authService = new AuthService($conexion);
    }

    public function mostrarFormulario(): void
{
    if (isset($_SESSION['id_usuario'])) {
        header('Location: /dashboard');
        exit;
    }

    $error = $_SESSION['error'] ?? null;
    $success = $_SESSION['success'] ?? null;

    unset($_SESSION['error'], $_SESSION['success']);

    require __DIR__ . '/../../views/auth/login.php';
}

    /**
     * Procesa el formulario de inicio de sesión.
     */
    public function procesarLogin(): void
    {
        // 1. Aceptar solamente solicitudes POST.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirigirLogin();
        }

        // 2. Verificar el token CSRF.
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $_SESSION['error'] =
                'La solicitud no es válida o ha expirado.';

            $this->redirigirLogin();
        }

        // 3. Recibir los datos.
        $usuarioLogin = trim($_POST['usuario_login'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($usuarioLogin === '' || $password === '') {
            $_SESSION['error'] =
                'Debe ingresar el usuario y la contraseña.';

            $this->redirigirLogin();
        }

        // 4. Preparar las claves del Rate Limiting.
        $claveIp = obtenerIpCliente();
        $claveUsuario = strtolower($usuarioLogin);

        // 5. Comprobar si la IP está bloqueada.
        if (estaBloqueado('IP', $claveIp)) {
            $_SESSION['error'] =
                'Demasiados intentos fallidos. Intente nuevamente más tarde.';

            $this->redirigirLogin();
        }

        // 6. Comprobar si el usuario está bloqueado.
        if (estaBloqueado('USUARIO', $claveUsuario)) {
            $_SESSION['error'] =
                'Demasiados intentos fallidos. Intente nuevamente más tarde.';

            $this->redirigirLogin();
        }

        // 7. Autenticar y recuperar la asignación activa.
        try {
            $resultado = $this->authService->autenticar(
                $usuarioLogin,
                $password
            );
        } catch (RuntimeException $e) {
            $mensaje = $e->getMessage();

            // Registrar los intentos fallidos correspondientes.
            if (
                $mensaje === 'Usuario o contraseña incorrectos.' ||
                $mensaje === 'El usuario no se encuentra activo.'
            ) {
                registrarIntentoFallido('IP', $claveIp);
                registrarIntentoFallido(
                    'USUARIO',
                    $claveUsuario
                );
            }

            $_SESSION['error'] = $mensaje;

            $this->redirigirLogin();
        }

        $usuario = $resultado['usuario'];
        $asignacion = $resultado['asignacion'];

        // 8. Actualizar el último acceso.
        $this->authService->registrarUltimoAcceso(
            $usuario->idUsuario
        );

        // 9. Limpiar los intentos fallidos.
        limpiarRateLimit('IP', $claveIp);
        limpiarRateLimit('USUARIO', $claveUsuario);

        // 10. Regenerar la sesión para evitar session fixation.
        session_regenerate_id(true);

        // 11. Guardar los datos del usuario.
        $_SESSION['id_usuario'] = $usuario->idUsuario;
        $_SESSION['cedula'] = $usuario->cedula;
        $_SESSION['nombre'] = $usuario->nombre;
        $_SESSION['apellido'] = $usuario->apellido;
        $_SESSION['correo'] = $usuario->correo;
        $_SESSION['usuario_login'] = $usuario->usuarioLogin;

        // 12. Guardar los datos de su asignación.
        $_SESSION['id_asignacion'] = $asignacion->idAsignacion;

        $_SESSION['id_rol'] = $asignacion->idRol;
        $_SESSION['nombre_rol'] = $asignacion->nombreRol;

        $_SESSION['id_region'] = $asignacion->idRegion;
        $_SESSION['nombre_region'] = $asignacion->nombreRegion;

        $_SESSION['id_estado'] = $asignacion->idEstado;
        $_SESSION['nombre_estado'] = $asignacion->nombreEstado;

        // 13. Acceder al dashboard.
        header('Location: /dashboard');
        exit;
    }

    /**
     * Redirige al formulario de inicio de sesión.
     */
    private function redirigirLogin(): void
    {
        header('Location: /login');
        exit;
    }
}