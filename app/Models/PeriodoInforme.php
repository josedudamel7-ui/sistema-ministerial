<?php

declare(strict_types=1);

namespace App\Models;

final class PeriodoInforme
{
    public function __construct(
        public int $mes,
        public int $anio,
        public string $fechaInicio,
        public string $fechaFin,
        public ?string $fechaLimiteSub = null,
        public ?string $fechaLimiteEstadal = null,
        public ?string $fechaLimiteRegional = null,
        public ?string $fechaLimiteNacional = null,
        public string $estadoPeriodo = 'BORRADOR',
        public ?int $idPeriodo = null
    ) {
    }

    public static function desdeArray(array $datos): self
    {
        return new self(
            mes: (int) $datos['mes'],
            anio: (int) $datos['anio'],
            fechaInicio: (string) $datos['fecha_inicio'],
            fechaFin: (string) $datos['fecha_fin'],
            fechaLimiteSub: $datos['fecha_limite_sub'] !== null
                ? (string) $datos['fecha_limite_sub'] : null,
            fechaLimiteEstadal: $datos['fecha_limite_estadal'] !== null
                ? (string) $datos['fecha_limite_estadal'] : null,
            fechaLimiteRegional: $datos['fecha_limite_regional'] !== null
                ? (string) $datos['fecha_limite_regional'] : null,
            fechaLimiteNacional: $datos['fecha_limite_nacional'] !== null
                ? (string) $datos['fecha_limite_nacional'] : null,
            estadoPeriodo: (string) $datos['estado_periodo'],
            idPeriodo: (int) $datos['id_periodo']
        );
    }
}