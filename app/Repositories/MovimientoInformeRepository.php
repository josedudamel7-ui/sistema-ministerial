<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class MovimientoInformeRepository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /**
     * Registra una acción realizada sobre un informe.
     *
     * La fecha y hora las completa MySQL automáticamente.
     */
    public function registrar(
        int $idInforme,
        int $idUsuario,
        ?int $idFlujo,
        ?int $idUsuarioDestino,
        string $accion,
        ?string $estadoAnterior = null,
        ?string $estadoNuevo = null,
        ?string $observacion = null
    ): int {
        if ($idInforme < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException(
                'El informe y el usuario deben tener identificadores válidos.'
            );
        }

        if ($idFlujo !== null && $idFlujo < 1) {
            throw new InvalidArgumentException(
                'El paso del flujo no es válido.'
            );
        }

        if (
            $idUsuarioDestino !== null
            && $idUsuarioDestino < 1
        ) {
            throw new InvalidArgumentException(
                'El usuario destinatario no es válido.'
            );
        }

        $accion = trim($accion);

        if ($accion === '' || strlen($accion) > 30) {
            throw new InvalidArgumentException(
                'La acción debe contener entre 1 y 30 caracteres.'
            );
        }

        foreach (
            [
                'estado anterior' => $estadoAnterior,
                'estado nuevo' => $estadoNuevo,
            ] as $nombre => $estado
        ) {
            if (
                $estado !== null
                && strlen($estado) > 30
            ) {
                throw new InvalidArgumentException(
                    'El ' . $nombre . ' no puede superar 30 caracteres.'
                );
            }
        }

        $sql = "
            INSERT INTO movimientos_informe (
                id_informe,
                id_flujo,
                id_usuario,
                id_usuario_destino,
                accion,
                estado_anterior,
                estado_nuevo,
                observacion
            ) VALUES (
                :id_informe,
                :id_flujo,
                :id_usuario,
                :id_usuario_destino,
                :accion,
                :estado_anterior,
                :estado_nuevo,
                :observacion
            )
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_informe' => $idInforme,
            'id_flujo' => $idFlujo,
            'id_usuario' => $idUsuario,
            'id_usuario_destino' => $idUsuarioDestino,
            'accion' => $accion,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $estadoNuevo,
            'observacion' => $observacion,
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    /**
     * Consulta el historial de movimientos de un informe.
     */
    public function listarPorInforme(int $idInforme): array
    {
        if ($idInforme < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe no es válido.'
            );
        }

        $sql = "
            SELECT
                id_movimiento,
                id_informe,
                id_flujo,
                id_usuario,
                id_usuario_destino,
                accion,
                fecha_hora,
                estado_anterior,
                estado_nuevo,
                observacion
            FROM movimientos_informe
            WHERE id_informe = :id_informe
            ORDER BY fecha_hora ASC, id_movimiento ASC
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_informe' => $idInforme,
        ]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }
}