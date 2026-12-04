<?php

declare(strict_types=1);

namespace App\Repositories;

use DomainException;
use InvalidArgumentException;
use PDO;

final class DetalleInforme2Repository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /** Devuelve los valores de todos los registros de un informe. */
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
                d.id_registro,
                d.id_indicador_2,
                i.seccion,
                i.nombre AS nombre_indicador,
                i.orden,
                i.dimension_1,
                i.dimension_2,
                d.valor_1,
                d.valor_2,
                d.valor_1_calculado,
                d.valor_2_calculado,
                d.valor_1_final,
                d.valor_2_final
            FROM detalle_informe_2 d
            INNER JOIN registros_informe_2 ri
                ON ri.id_registro = d.id_registro
            INNER JOIN indicadores_informe_2 i
                ON i.id_indicador_2 = d.id_indicador_2
            WHERE ri.id_informe = :id_informe
            ORDER BY ri.numero ASC, i.orden ASC, i.id_indicador_2 ASC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe' => $idInforme]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Devuelve los valores y las etiquetas de un registro/institución. */
    public function listarPorRegistro(int $idRegistro): array
    {
        if ($idRegistro < 1) {
            throw new InvalidArgumentException(
                'El identificador del registro no es válido.'
            );
        }

        $sql = "
            SELECT
                d.id_detalle,
                d.id_registro,
                d.id_indicador_2,
                i.seccion,
                i.nombre AS nombre_indicador,
                i.orden,
                i.dimension_1,
                i.dimension_2,
                d.valor_1,
                d.valor_2,
                d.valor_1_calculado,
                d.valor_2_calculado,
                d.valor_1_final,
                d.valor_2_final
            FROM detalle_informe_2 d
            INNER JOIN indicadores_informe_2 i
                ON i.id_indicador_2 = d.id_indicador_2
            WHERE d.id_registro = :id_registro
            ORDER BY i.orden ASC, i.id_indicador_2 ASC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_registro' => $idRegistro]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    public function buscarPorRegistroEIndicador(
        int $idRegistro,
        int $idIndicador
    ): ?array {
        if ($idRegistro < 1 || $idIndicador < 1) {
            throw new InvalidArgumentException(
                'Los identificadores del registro y del indicador deben ser válidos.'
            );
        }

        $consulta = $this->conexion->prepare("
            SELECT
                id_detalle,
                id_registro,
                id_indicador_2,
                valor_1,
                valor_2,
                valor_1_calculado,
                valor_2_calculado,
                valor_1_final,
                valor_2_final
            FROM detalle_informe_2
            WHERE id_registro = :id_registro
              AND id_indicador_2 = :id_indicador
            ORDER BY id_detalle ASC
            LIMIT 1
            FOR UPDATE
        ");
        $consulta->execute([
            'id_registro' => $idRegistro,
            'id_indicador' => $idIndicador,
        ]);

        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        return $fila !== false ? $fila : null;
    }

    /** Guarda valores fuente de la coordinación regional. */
    public function guardarValores(
        int $idRegistro,
        int $idIndicador,
        mixed $valor1,
        mixed $valor2
    ): int {
        if ($idRegistro < 1 || $idIndicador < 1) {
            throw new InvalidArgumentException(
                'El registro y el indicador deben tener identificadores válidos.'
            );
        }

        $valor1 = $this->normalizarDecimal($valor1, 'Valor 1');
        $valor2 = $this->normalizarDecimal($valor2, 'Valor 2');
        $actual = $this->buscarPorRegistroEIndicador($idRegistro, $idIndicador);

        if ($actual !== null) {
            $consulta = $this->conexion->prepare("
                UPDATE detalle_informe_2
                SET valor_1 = :valor_1,
                    valor_2 = :valor_2
                WHERE id_detalle = :id_detalle
            ");
            $consulta->execute([
                'valor_1' => $valor1,
                'valor_2' => $valor2,
                'id_detalle' => (int) $actual['id_detalle'],
            ]);

            return (int) $actual['id_detalle'];
        }

        $consulta = $this->conexion->prepare("
            INSERT INTO detalle_informe_2 (
                id_registro,
                id_indicador_2,
                valor_1,
                valor_2
            ) VALUES (
                :id_registro,
                :id_indicador,
                :valor_1,
                :valor_2
            )
        ");
        $consulta->execute([
            'id_registro' => $idRegistro,
            'id_indicador' => $idIndicador,
            'valor_1' => $valor1,
            'valor_2' => $valor2,
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    /** Importa un valor fuente para el borrador nacional, sin cerrar los valores finales. */
    public function guardarValoresImportados(
        int $idRegistroDestino,
        int $idIndicador,
        mixed $valor1,
        mixed $valor2
    ): int {
        if ($idRegistroDestino < 1 || $idIndicador < 1) {
            throw new InvalidArgumentException(
                'El registro destino y el indicador deben ser válidos.'
            );
        }

        $valor1 = $this->normalizarDecimal($valor1, 'Valor importado 1');
        $valor2 = $this->normalizarDecimal($valor2, 'Valor importado 2');

        if ($this->buscarPorRegistroEIndicador($idRegistroDestino, $idIndicador) !== null) {
            throw new DomainException(
                'El registro nacional ya contiene el indicador que se intenta importar.'
            );
        }

        $consulta = $this->conexion->prepare("
            INSERT INTO detalle_informe_2 (
                id_registro,
                id_indicador_2,
                valor_1,
                valor_2,
                valor_1_calculado,
                valor_2_calculado,
                valor_1_final,
                valor_2_final
            ) VALUES (
                :id_registro,
                :id_indicador,
                :valor_1,
                :valor_2,
                :valor_1_calculado,
                :valor_2_calculado,
                NULL,
                NULL
            )
        ");
        $consulta->execute([
            'id_registro' => $idRegistroDestino,
            'id_indicador' => $idIndicador,
            'valor_1' => $valor1,
            'valor_2' => $valor2,
            'valor_1_calculado' => $valor1,
            'valor_2_calculado' => $valor2,
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    /** Modifica exclusivamente las columnas finales en el consolidado nacional. */
    public function guardarValoresFinales(
        int $idRegistro,
        int $idIndicador,
        mixed $valor1Final,
        mixed $valor2Final
    ): int {
        if ($idRegistro < 1 || $idIndicador < 1) {
            throw new InvalidArgumentException(
                'El registro y el indicador deben tener identificadores válidos.'
            );
        }

        $valor1Final = $this->normalizarDecimal($valor1Final, 'Valor final 1');
        $valor2Final = $this->normalizarDecimal($valor2Final, 'Valor final 2');
        $actual = $this->buscarPorRegistroEIndicador($idRegistro, $idIndicador);

        if ($actual === null) {
            throw new DomainException(
                'No existe el detalle importado que se intenta revisar.'
            );
        }

        $consulta = $this->conexion->prepare("
            UPDATE detalle_informe_2
            SET valor_1_final = :valor_1_final,
                valor_2_final = :valor_2_final
            WHERE id_detalle = :id_detalle
        ");
        $consulta->execute([
            'valor_1_final' => $valor1Final,
            'valor_2_final' => $valor2Final,
            'id_detalle' => (int) $actual['id_detalle'],
        ]);

        return (int) $actual['id_detalle'];
    }

    public function eliminarPorRegistro(int $idRegistro): void
    {
        if ($idRegistro < 1) {
            throw new InvalidArgumentException(
                'El identificador del registro no es válido.'
            );
        }

        $consulta = $this->conexion->prepare("
            DELETE FROM detalle_informe_2
            WHERE id_registro = :id_registro
        ");
        $consulta->execute(['id_registro' => $idRegistro]);
    }

    private function normalizarDecimal(mixed $valor, string $campo): string
    {
        if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
            throw new InvalidArgumentException(
                "{$campo}: debes introducir un valor numérico válido."
            );
        }

        if (is_float($valor) && !is_finite($valor)) {
            throw new InvalidArgumentException("{$campo}: el valor no es válido.");
        }

        $valor = trim((string) $valor);

        if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $valor)) {
            throw new InvalidArgumentException(
                "{$campo}: introduce un número no negativo con un máximo de dos decimales."
            );
        }

        $partes = explode('.', $valor, 2);
        $entero = ltrim($partes[0], '0');
        $entero = $entero === '' ? '0' : $entero;
        $decimal = str_pad($partes[1] ?? '', 2, '0');

        return $entero . '.' . $decimal;
    }
}
