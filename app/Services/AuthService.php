<?php

namespace App\Services;

use App\Models\AsignacionUsuario;
use App\Models\Usuario;
use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\UsuarioRepository;
use PDO;
use RuntimeException;

class AuthService
{
    private UsuarioRepository $usuarioRepository;

    private AsignacionUsuarioRepository $asignacionRepository;

    public function __construct(PDO $conexion)
    {
        $this->usuarioRepository = new UsuarioRepository($conexion);

        $this->asignacionRepository =
            new AsignacionUsuarioRepository($conexion);
    }

    /**
     * Autentica al usuario y obtiene su asignación activa.
     *
     * Devuelve un arreglo con:
     * - usuario: objeto Usuario
     * - asignacion: objeto AsignacionUsuario
     *
     * Verifica contraseñas con hash moderno y mantiene compatibilidad temporal
     * con cuentas antiguas de prueba que aún almacenan contraseñas en texto plano.
     */
    public function autenticar(
        string $usuarioLogin,
        string $password
    ): array {
        // 1. Buscar usuario.
        $usuario = $this->usuarioRepository
            ->buscarPorLogin($usuarioLogin);

        if ($usuario === null) {
            throw new RuntimeException(
                'Usuario o contraseña incorrectos.'
            );
        }

        // 2. Verificar que la cuenta esté activa.
        if (!$usuario->estaActivo()) {
            throw new RuntimeException(
                'El usuario no se encuentra activo.'
            );
        }

        // 3. Verificar contraseña.
        // Las cuentas de solicitud nueva usan password_hash(); las cuentas
        // antiguas de la base de pruebas pueden seguir teniendo texto plano.
        // Se conserva compatibilidad para no bloquear a los usuarios actuales.
        $infoHash = password_get_info($usuario->passwordHash);
        $esHashValido = isset($infoHash['algo']) && $infoHash['algo'] !== null;
        $passwordCorrecta = $esHashValido
            ? password_verify($password, $usuario->passwordHash)
            : hash_equals($usuario->passwordHash, $password);

        if (!$passwordCorrecta) {
            throw new RuntimeException(
                'Usuario o contraseña incorrectos.'
            );
        }

        // 4. Buscar la asignación activa.
        $asignacion = $this->asignacionRepository
            ->buscarActivaPorUsuario($usuario->idUsuario);

        if (!$asignacion instanceof AsignacionUsuario) {
            throw new RuntimeException(
                'El usuario no tiene una asignación activa en el sistema.'
            );
        }

        // 5. Entregar ambos objetos al controlador.
        return [
            'usuario' => $usuario,
            'asignacion' => $asignacion
        ];
    }

    /**
     * Actualiza la fecha del último acceso.
     */
    public function registrarUltimoAcceso(
        int $idUsuario
    ): void {
        $this->usuarioRepository
            ->actualizarUltimoAcceso($idUsuario);
    }
}