<?php

namespace App\Models;

class Usuario
{
    public int $idUsuario;
    public string $cedula;
    public string $nombre;
    public string $apellido;
    public string $correo;
    public string $usuarioLogin;
    public string $passwordHash;
    public string $estadoUsuario;
    public ?string $ultimoAcceso;

    public function __construct(
        int $idUsuario,
        string $cedula,
        string $nombre,
        string $apellido,
        string $correo,
        string $usuarioLogin,
        string $passwordHash,
        string $estadoUsuario,
        ?string $ultimoAcceso = null
    ) {
        $this->idUsuario = $idUsuario;
        $this->cedula = $cedula;
        $this->nombre = $nombre;
        $this->apellido = $apellido;
        $this->correo = $correo;
        $this->usuarioLogin = $usuarioLogin;
        $this->passwordHash = $passwordHash;
        $this->estadoUsuario = $estadoUsuario;
        $this->ultimoAcceso = $ultimoAcceso;
    }

    public function estaActivo(): bool
    {
        return $this->estadoUsuario === 'ACTIVO';
    }
}