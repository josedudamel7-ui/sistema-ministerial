<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Recuperación de contraseña con verificación de dos respuestas protegidas. */
class RecuperarContrasenaService
{
    public function __construct(private PDO $conexion)
    {
    }

    /** Devuelve solo las preguntas, nunca las respuestas almacenadas. */
    public function obtenerPreguntas(string $usuarioLogin, string $correo): ?array
    {
        $stmt = $this->conexion->prepare(
            "SELECT id_usuario, usuario_login, pregunta_1, respuesta_1, pregunta_2, respuesta_2
             FROM usuarios
             WHERE LOWER(usuario_login) = LOWER(:usuario)
               AND LOWER(correo) = LOWER(:correo)
               AND estado_usuario = 'ACTIVO'
             LIMIT 1"
        );
        $stmt->execute([
            ':usuario' => trim($usuarioLogin),
            ':correo' => trim($correo),
        ]);
        $registro = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$registro || trim((string) ($registro['pregunta_1'] ?? '')) === '' || trim((string) ($registro['pregunta_2'] ?? '')) === '' || empty($registro['respuesta_1']) || empty($registro['respuesta_2'])) {
            return null;
        }

        return [
            'id_usuario' => (int) $registro['id_usuario'],
            'usuario_login' => (string) $registro['usuario_login'],
            'pregunta_1' => (string) $registro['pregunta_1'],
            'pregunta_2' => (string) $registro['pregunta_2'],
        ];
    }

    /**
     * Comprueba ambas respuestas y restablece la contraseña en una transacción.
     * Devuelve false cuando no coinciden; los problemas de contraseña nueva lanzan RuntimeException.
     */
    public function restablecer(
        int $idUsuario,
        string $respuesta1,
        string $respuesta2,
        string $password,
        string $confirmacion
    ): bool {
        if ($idUsuario <= 0) {
            return false;
        }
        if ($this->longitud($password) < 10) {
            throw new RuntimeException('La nueva contraseña debe tener al menos 10 caracteres.');
        }
        if (strlen($password) > 128) {
            throw new RuntimeException('La nueva contraseña no puede superar 128 bytes.');
        }
        if ($password !== $confirmacion) {
            throw new RuntimeException('La nueva contraseña y su confirmación no coinciden.');
        }
        if (trim($respuesta1) === '' || trim($respuesta2) === '') {
            throw new RuntimeException('Escribe las dos respuestas de seguridad.');
        }

        $this->conexion->beginTransaction();
        try {
            $stmt = $this->conexion->prepare(
                "SELECT respuesta_1, respuesta_2
                 FROM usuarios
                 WHERE id_usuario = :id AND estado_usuario = 'ACTIVO'
                 FOR UPDATE"
            );
            $stmt->execute([':id' => $idUsuario]);
            $registro = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$registro || empty($registro['respuesta_1']) || empty($registro['respuesta_2'])) {
                $this->conexion->rollBack();
                return false;
            }

            $hashRespuesta1 = (string) $registro['respuesta_1'];
            $hashRespuesta2 = (string) $registro['respuesta_2'];
            $correcta1 = password_verify(hash('sha256', $this->normalizarRespuesta($respuesta1)), $hashRespuesta1);
            $correcta2 = password_verify(hash('sha256', $this->normalizarRespuesta($respuesta2)), $hashRespuesta2);

            if (!$correcta1 || !$correcta2) {
                $this->conexion->rollBack();
                return false;
            }

            $actualizar = $this->conexion->prepare(
                "UPDATE usuarios
                 SET password_hash = :password_hash
                 WHERE id_usuario = :id AND estado_usuario = 'ACTIVO'"
            );
            $actualizar->execute([
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ':id' => $idUsuario,
            ]);

            $this->conexion->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $e;
        }
    }

    private function normalizarRespuesta(string $valor): string
    {
        $valor = preg_replace('/\s+/u', ' ', trim($valor)) ?? trim($valor);
        $valor = function_exists('mb_strtolower') ? mb_strtolower($valor, 'UTF-8') : strtolower($valor);
        if (function_exists('iconv')) {
            $sinTildes = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
            if ($sinTildes !== false) {
                $valor = $sinTildes;
            }
        }
        return $valor;
    }

    private function longitud(string $valor): int
    {
        return function_exists('mb_strlen') ? mb_strlen($valor, 'UTF-8') : strlen($valor);
    }
}
