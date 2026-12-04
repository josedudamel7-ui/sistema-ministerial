<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class DetalleInforme1Repository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /**
     * Consulta los indicadores que ya tienen valores guardados
     * para un informe, respetando el orden de los indicadores.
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
                d.id_detalle,
                d.id_informe,
                d.id_indicador,
                i.nombre,
                i.orden,
                i.nivel_desde,
                d.capellan,
                d.voluntario,
                d.capellan_calculado,
                d.voluntario_calculado,
                d.capellan_final,
                d.voluntario_final
            FROM detalle_informe_1 d
            INNER JOIN indicadores_informe_1 i
                ON i.id_indicador = d.id_indicador
            WHERE d.id_informe = :id_informe
            ORDER BY i.orden ASC
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_informe' => $idInforme,
        ]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Guarda o actualiza los valores de capellanes y voluntarios.
     *
     * Las columnas calculadas y finales no se modifican aquí.
     * La autorización para editar cada indicador se validará
     * desde el servicio antes de llamar a este repositorio.
     */
    public function guardarValores(
        int $idInforme,
        int $idIndicador,
        mixed $capellan,
        mixed $voluntario
    ): void {
        if ($idInforme < 1 || $idIndicador < 1) {
            throw new InvalidArgumentException(
                'El informe y el indicador deben tener identificadores válidos.'
            );
        }

        $capellan = $this->normalizarDecimal(
            $capellan,
            'Capellanes'
        );

        $voluntario = $this->normalizarDecimal(
            $voluntario,
            'Voluntarios'
        );

        $sql = "
            INSERT INTO detalle_informe_1 (
                id_informe,
                id_indicador,
                capellan,
                voluntario
            ) VALUES (
                :id_informe,
                :id_indicador,
                :capellan,
                :voluntario
            )
            ON DUPLICATE KEY UPDATE
                capellan = VALUES(capellan),
                voluntario = VALUES(voluntario)
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_informe' => $idInforme,
            'id_indicador' => $idIndicador,
            'capellan' => $capellan,
            'voluntario' => $voluntario,
        ]);
    }


    /**
     * Guarda los valores calculados de un indicador consolidado.
     *
     * No modifica los valores originales ni los valores finales.
     */
    public function guardarValoresCalculados(
        int $idInforme,
        int $idIndicador,
        mixed $capellanCalculado,
        mixed $voluntarioCalculado
    ): void {
        if ($idInforme < 1 || $idIndicador < 1) {
            throw new InvalidArgumentException(
                'El informe y el indicador deben tener identificadores válidos.'
            );
        }

        $capellanCalculado = $this->normalizarDecimal(
            $capellanCalculado,
            'Capellanes calculados'
        );

        $voluntarioCalculado = $this->normalizarDecimal(
            $voluntarioCalculado,
            'Voluntarios calculados'
        );

        $sql = "
        INSERT INTO detalle_informe_1 (
            id_informe,
            id_indicador,
            capellan,
            voluntario,
            capellan_calculado,
            voluntario_calculado
        ) VALUES (
            :id_informe,
            :id_indicador,
            0.00,
            0.00,
            :capellan_calculado,
            :voluntario_calculado
        )
        ON DUPLICATE KEY UPDATE
            capellan_calculado = VALUES(capellan_calculado),
            voluntario_calculado = VALUES(voluntario_calculado)
    ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_informe' => $idInforme,
            'id_indicador' => $idIndicador,
            'capellan_calculado' => $capellanCalculado,
            'voluntario_calculado' => $voluntarioCalculado,
        ]);
    }

    /**
     * Guarda exclusivamente los valores finales de un indicador.
     *
     * No modifica los valores originales ni los calculados.
     * El detalle debe existir previamente en el informe consolidado.
     */
    public function guardarValoresFinales(
        int $idInforme,
        int $idIndicador,
        mixed $capellanFinal,
        mixed $voluntarioFinal
    ): void {
        if ($idInforme < 1 || $idIndicador < 1) {
            throw new InvalidArgumentException(
                'El informe y el indicador deben tener identificadores válidos.'
            );
        }

        $capellanFinal = $this->normalizarDecimal(
            $capellanFinal,
            'Capellanes finales'
        );

        $voluntarioFinal = $this->normalizarDecimal(
            $voluntarioFinal,
            'Voluntarios finales'
        );

        $consulta = $this->conexion->prepare("
        SELECT id_detalle
        FROM detalle_informe_1
        WHERE id_informe = :id_informe
          AND id_indicador = :id_indicador
        LIMIT 1
        FOR UPDATE
    ");

        $consulta->execute([
            'id_informe' => $idInforme,
            'id_indicador' => $idIndicador,
        ]);

        if ($consulta->fetchColumn() === false) {
            throw new \DomainException(
                'No existe el detalle del indicador en el informe consolidado.'
            );
        }

        $consulta = $this->conexion->prepare("
        UPDATE detalle_informe_1
        SET
            capellan_final = :capellan_final,
            voluntario_final = :voluntario_final
        WHERE id_informe = :id_informe
          AND id_indicador = :id_indicador
    ");

        $consulta->execute([
            'capellan_final' => $capellanFinal,
            'voluntario_final' => $voluntarioFinal,
            'id_informe' => $idInforme,
            'id_indicador' => $idIndicador,
        ]);
    }

    /**
     * Normaliza valores numéricos no negativos al formato
     * decimal que acepta la columna DECIMAL(15,2).
     */
    private function normalizarDecimal(
        mixed $valor,
        string $campo
    ): string {
        if (
            !is_string($valor)
            && !is_int($valor)
            && !is_float($valor)
        ) {
            throw new InvalidArgumentException(
                "{$campo}: debes introducir un valor numérico válido."
            );
        }

        if (is_float($valor) && !is_finite($valor)) {
            throw new InvalidArgumentException(
                "{$campo}: el valor no es válido."
            );
        }

        $valor = trim((string) $valor);

        if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $valor)) {
            throw new InvalidArgumentException(
                "{$campo}: introduce un número no negativo con un máximo de dos decimales."
            );
        }

        $partes = explode('.', $valor, 2);

        $entero = ltrim($partes[0], '0');

        if ($entero === '') {
            $entero = '0';
        }

        $decimal = $partes[1] ?? '';
        $decimal = str_pad($decimal, 2, '0');

        return $entero . '.' . $decimal;
    }
}
