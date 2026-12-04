<?php

namespace App\Models;

class AsignacionUsuario
{
    public int $idAsignacion;
    public int $idUsuario;

    public int $idRol;
    public string $nombreRol;

    public ?int $idRegion;
    public ?string $nombreRegion;

    public ?int $idEstado;
    public ?string $nombreEstado;

    public string $fechaInicio;
    public ?string $fechaFin;

    public bool $activo;

    public function __construct(
        int $idAsignacion,
        int $idUsuario,
        int $idRol,
        string $nombreRol,
        ?int $idRegion,
        ?string $nombreRegion,
        ?int $idEstado,
        ?string $nombreEstado,
        string $fechaInicio,
        ?string $fechaFin,
        bool $activo
    ) {
        $this->idAsignacion = $idAsignacion;
        $this->idUsuario = $idUsuario;

        $this->idRol = $idRol;
        $this->nombreRol = $nombreRol;

        $this->idRegion = $idRegion;
        $this->nombreRegion = $nombreRegion;

        $this->idEstado = $idEstado;
        $this->nombreEstado = $nombreEstado;

        $this->fechaInicio = $fechaInicio;
        $this->fechaFin = $fechaFin;

        $this->activo = $activo;
    }

    public function esActiva(): bool
    {
        return $this->activo;
    }
}