<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use PDO;

final class ReglasPeriodoInformeService
{
    private const ZONA_HORARIA = 'America/Caracas';

    private const FECHAS_LIMITE_POR_ROL = [
        5 => 'fecha_limite_sub',
        4 => 'fecha_limite_estadal',
        3 => 'fecha_limite_regional',
        2 => 'fecha_limite_nacional',
    ];

    public function __construct(
        private PDO $conexion
    ) {
    }

    public function validarPeriodoParaInforme(
        int $idPeriodo,
        int $idRol
    ): void {
        if ($idPeriodo < 1) {
            throw new InvalidArgumentException(
                'El período seleccionado no es válido.'
            );
        }

        if (!isset(self::FECHAS_LIMITE_POR_ROL[$idRol])) {
            throw new InvalidArgumentException(
                'El rol no está autorizado para gestionar informes.'
            );
        }

        $sql = "
            SELECT
                estado_periodo,
                fecha_limite_sub,
                fecha_limite_estadal,
                fecha_limite_regional,
                fecha_limite_nacional
            FROM periodos_informes
            WHERE id_periodo = :id_periodo
            LIMIT 1
        ";

        $consulta = $this->conexion->prepare($sql);

        $consulta->execute([
            'id_periodo' => $idPeriodo,
        ]);

        $periodo = $consulta->fetch(PDO::FETCH_ASSOC);

        if ($periodo === false) {
            throw new DomainException(
                'El período seleccionado no existe.'
            );
        }

        if ($periodo['estado_periodo'] !== 'ABIERTO') {
            throw new DomainException(
                'El período no está abierto. No se pueden registrar ni modificar informes.'
            );
        }

        $campoFechaLimite = self::FECHAS_LIMITE_POR_ROL[$idRol];
        $fechaLimite = $periodo[$campoFechaLimite];

        // Una fecha límite nula significa que no se ha definido
        // un vencimiento específico para ese nivel.
        if ($fechaLimite === null) {
            return;
        }

        $hoy = new DateTimeImmutable(
            'today',
            new DateTimeZone(self::ZONA_HORARIA)
        );

        $limite = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            (string) $fechaLimite,
            new DateTimeZone(self::ZONA_HORARIA)
        );

        if (
            $limite === false
            || $limite->format('Y-m-d') !== $fechaLimite
        ) {
            throw new DomainException(
                'La fecha límite del período no es válida. Contacta al administrador.'
            );
        }

        if ($hoy > $limite) {
            throw new DomainException(
                'Ha vencido el plazo de entrega correspondiente a tu nivel de coordinación.'
            );
        }
    }
}