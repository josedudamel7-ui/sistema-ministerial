<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class AuditoriaRepository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    public function registrar(
        int $idUsuario,
        string $accion,
        string $tablaAfectada,
        ?int $idRegistroAfectado = null,
        ?array $valorAnterior = null,
        ?array $valorNuevo = null,
        ?string $detalle = null
    ): void {
        if ($idUsuario < 1) {
            throw new InvalidArgumentException(
                'El usuario que realiza la acción no es válido.'
            );
        }

        $accion = trim($accion);
        $tablaAfectada = trim($tablaAfectada);

        if ($accion === '' || strlen($accion) > 50) {
            throw new InvalidArgumentException(
                'La acción de auditoría no es válida.'
            );
        }

        if ($tablaAfectada === '' || strlen($tablaAfectada) > 100) {
            throw new InvalidArgumentException(
                'La tabla afectada no es válida.'
            );
        }

        if ($idRegistroAfectado !== null && $idRegistroAfectado < 1) {
            throw new InvalidArgumentException(
                'El identificador del registro afectado no es válido.'
            );
        }

        $sql = "
            INSERT INTO auditoria (
                id_usuario,
                accion,
                tabla_afectada,
                id_registro_afectado,
                valor_anterior,
                valor_nuevo,
                detalle
            ) VALUES (
                :id_usuario,
                :accion,
                :tabla_afectada,
                :id_registro_afectado,
                :valor_anterior,
                :valor_nuevo,
                :detalle
            )
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_usuario' => $idUsuario,
            'accion' => $accion,
            'tabla_afectada' => $tablaAfectada,
            'id_registro_afectado' => $idRegistroAfectado,
            'valor_anterior' => $this->convertirAJson($valorAnterior),
            'valor_nuevo' => $this->convertirAJson($valorNuevo),
            'detalle' => $detalle,
        ]);
    }

    private function convertirAJson(?array $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        return json_encode(
            $valor,
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
        );
    }
}