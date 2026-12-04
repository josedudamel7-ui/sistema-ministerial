<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

final class RegistroInforme2Repository
{
    public function __construct(
        private PDO $conexion
    ) {
    }

    /** Lista los registros (estado e institución) de un informe. */
    public function listarPorInforme(int $idInforme): array
    {
        if ($idInforme < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe no es válido.'
            );
        }

        $sql = "
            SELECT
                ri.id_registro,
                ri.id_informe,
                ri.id_estado,
                ri.numero,
                ri.nombre_institucion,
                e.nombre AS nombre_estado,
                e.id_region,
                r.nombre AS nombre_region
            FROM registros_informe_2 ri
            INNER JOIN estados e
                ON e.id_estado = ri.id_estado
            INNER JOIN regiones r
                ON r.id_region = e.id_region
            WHERE ri.id_informe = :id_informe
            ORDER BY ri.numero ASC, ri.id_registro ASC
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute(['id_informe' => $idInforme]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Busca un registro únicamente dentro del informe indicado. */
    public function buscarPorIdEInforme(
        int $idRegistro,
        int $idInforme
    ): ?array {
        if ($idRegistro < 1 || $idInforme < 1) {
            throw new InvalidArgumentException(
                'Los identificadores del registro y del informe deben ser válidos.'
            );
        }

        $sql = "
            SELECT
                ri.id_registro,
                ri.id_informe,
                ri.id_estado,
                ri.numero,
                ri.nombre_institucion,
                e.nombre AS nombre_estado,
                e.id_region,
                r.nombre AS nombre_region
            FROM registros_informe_2 ri
            INNER JOIN estados e
                ON e.id_estado = ri.id_estado
            INNER JOIN regiones r
                ON r.id_region = e.id_region
            WHERE ri.id_registro = :id_registro
              AND ri.id_informe = :id_informe
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_registro' => $idRegistro,
            'id_informe' => $idInforme,
        ]);

        $fila = $consulta->fetch(PDO::FETCH_ASSOC);

        return $fila !== false ? $fila : null;
    }

    public function contarPorInforme(int $idInforme): int
    {
        if ($idInforme < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe no es válido.'
            );
        }

        $consulta = $this->conexion->prepare("
            SELECT COUNT(*)
            FROM registros_informe_2
            WHERE id_informe = :id_informe
        ");
        $consulta->execute(['id_informe' => $idInforme]);

        return (int) $consulta->fetchColumn();
    }

    public function siguienteNumero(int $idInforme): int
    {
        if ($idInforme < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe no es válido.'
            );
        }

        $consulta = $this->conexion->prepare("
            SELECT COALESCE(MAX(numero), 0) + 1
            FROM registros_informe_2
            WHERE id_informe = :id_informe
        ");
        $consulta->execute(['id_informe' => $idInforme]);

        return (int) $consulta->fetchColumn();
    }

    public function crear(
        int $idInforme,
        int $idEstado,
        int $numero,
        string $nombreInstitucion
    ): int {
        $this->validarDatos($idInforme, $idEstado, $numero, $nombreInstitucion);

        $sql = "
            INSERT INTO registros_informe_2 (
                id_informe,
                id_estado,
                numero,
                nombre_institucion
            ) VALUES (
                :id_informe,
                :id_estado,
                :numero,
                :nombre_institucion
            )
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_informe' => $idInforme,
            'id_estado' => $idEstado,
            'numero' => $numero,
            'nombre_institucion' => trim($nombreInstitucion),
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    public function actualizar(
        int $idRegistro,
        int $idInforme,
        int $idEstado,
        int $numero,
        string $nombreInstitucion
    ): void {
        if ($idRegistro < 1) {
            throw new InvalidArgumentException(
                'El identificador del registro no es válido.'
            );
        }

        $this->validarDatos($idInforme, $idEstado, $numero, $nombreInstitucion);

        $sql = "
            UPDATE registros_informe_2
            SET
                id_estado = :id_estado,
                numero = :numero,
                nombre_institucion = :nombre_institucion
            WHERE id_registro = :id_registro
              AND id_informe = :id_informe
        ";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            'id_estado' => $idEstado,
            'numero' => $numero,
            'nombre_institucion' => trim($nombreInstitucion),
            'id_registro' => $idRegistro,
            'id_informe' => $idInforme,
        ]);

        if ($consulta->rowCount() === 0
            && $this->buscarPorIdEInforme($idRegistro, $idInforme) === null) {
            throw new InvalidArgumentException(
                'El registro no pertenece al informe indicado.'
            );
        }
    }

    public function eliminar(int $idRegistro, int $idInforme): void
    {
        if ($idRegistro < 1 || $idInforme < 1) {
            throw new InvalidArgumentException(
                'Los identificadores del registro y del informe deben ser válidos.'
            );
        }

        $consulta = $this->conexion->prepare("
            DELETE FROM registros_informe_2
            WHERE id_registro = :id_registro
              AND id_informe = :id_informe
        ");
        $consulta->execute([
            'id_registro' => $idRegistro,
            'id_informe' => $idInforme,
        ]);

        if ($consulta->rowCount() !== 1) {
            throw new InvalidArgumentException(
                'No se pudo eliminar el registro seleccionado.'
            );
        }
    }

    private function validarDatos(
        int $idInforme,
        int $idEstado,
        int $numero,
        string $nombreInstitucion
    ): void {
        $nombreInstitucion = trim($nombreInstitucion);

        if ($idInforme < 1 || $idEstado < 1 || $numero < 1) {
            throw new InvalidArgumentException(
                'El informe, el estado y el número del registro deben ser válidos.'
            );
        }

        if ($nombreInstitucion === '' || mb_strlen($nombreInstitucion, 'UTF-8') > 255) {
            throw new InvalidArgumentException(
                'El nombre de la institución es obligatorio y no puede superar los 255 caracteres.'
            );
        }
    }
}
