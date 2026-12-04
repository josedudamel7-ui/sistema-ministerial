<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PeriodoInforme;
use App\Repositories\AuditoriaRepository;
use App\Repositories\PeriodoInformeRepository;
use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

final class PeriodoInformeService
{
    public function __construct(
        private PeriodoInformeRepository $repositorio,
        private AuditoriaRepository $auditoria,
        private PDO $conexion
    ) {
    }

    public function crearPeriodo(array $datos, int $idUsuario): int
    {
        $this->validarIdUsuario($idUsuario);

        $mes = $this->validarEntero(
            $datos['mes'] ?? null,
            'Mes',
            1,
            12
        );

        $anio = $this->validarEntero(
            $datos['anio'] ?? null,
            'Año',
            1000,
            9999
        );

        $fechaInicio = $this->normalizarFecha(
            $datos['fecha_inicio'] ?? null,
            'Fecha de inicio'
        );

        $fechaFin = $this->normalizarFecha(
            $datos['fecha_fin'] ?? null,
            'Fecha de fin'
        );

        if ($fechaInicio === null || $fechaFin === null) {
            throw new InvalidArgumentException(
                'Las fechas de inicio y fin son obligatorias.'
            );
        }

        if ($fechaInicio > $fechaFin) {
            throw new InvalidArgumentException(
                'La fecha de inicio no puede ser posterior a la fecha de fin.'
            );
        }

        $fechaLimiteSub = $this->normalizarFecha(
            $datos['fecha_limite_sub'] ?? null,
            'Fecha límite de subcoordinadores'
        );

        $fechaLimiteEstadal = $this->normalizarFecha(
            $datos['fecha_limite_estadal'] ?? null,
            'Fecha límite de coordinadores estadales'
        );

        $fechaLimiteRegional = $this->normalizarFecha(
            $datos['fecha_limite_regional'] ?? null,
            'Fecha límite de coordinadores regionales'
        );

        $fechaLimiteNacional = $this->normalizarFecha(
            $datos['fecha_limite_nacional'] ?? null,
            'Fecha límite de coordinación nacional'
        );

        $this->validarOrdenDePlazos([
            $fechaLimiteSub,
            $fechaLimiteEstadal,
            $fechaLimiteRegional,
            $fechaLimiteNacional,
        ]);

        $periodo = new PeriodoInforme(
            mes: $mes,
            anio: $anio,
            fechaInicio: $fechaInicio,
            fechaFin: $fechaFin,
            fechaLimiteSub: $fechaLimiteSub,
            fechaLimiteEstadal: $fechaLimiteEstadal,
            fechaLimiteRegional: $fechaLimiteRegional,
            fechaLimiteNacional: $fechaLimiteNacional,
            estadoPeriodo: 'BORRADOR'
        );

        try {
            $this->conexion->beginTransaction();

            if ($this->repositorio->existeMesYAnio($mes, $anio)) {
                throw new DomainException(
                    'Ya existe un período registrado para ese mes y año.'
                );
            }

            $idPeriodo = $this->repositorio->crear($periodo);

            $this->auditoria->registrar(
                $idUsuario,
                'CREAR_PERIODO',
                'periodos_informes',
                $idPeriodo,
                null,
                $this->datosAuditoria($periodo),
                sprintf(
                    'Creación del período %02d/%d en estado BORRADOR.',
                    $mes,
                    $anio
                )
            );

            $this->conexion->commit();

            return $idPeriodo;
        } catch (PDOException $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            // MySQL 1062 identifica una entrada duplicada.
            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException(
                    'Ya existe un período registrado para ese mes y año.',
                    0,
                    $error
                );
            }

            throw $error;
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }

    public function listarPeriodos(): array
    {
        return $this->repositorio->listarTodos();
    }

    public function obtenerPeriodo(int $idPeriodo): ?PeriodoInforme
    {
        if ($idPeriodo < 1) {
            throw new InvalidArgumentException(
                'El identificador del período no es válido.'
            );
        }

        return $this->repositorio->buscarPorId($idPeriodo);
    }

    public function abrirPeriodo(int $idPeriodo, int $idUsuario): void
    {
        $this->cambiarEstado(
            $idPeriodo,
            $idUsuario,
            'BORRADOR',
            'ABIERTO',
            'ABRIR_PERIODO',
            'Apertura del período de informes.'
        );
    }

    public function cerrarPeriodo(int $idPeriodo, int $idUsuario): void
    {
        $this->cambiarEstado(
            $idPeriodo,
            $idUsuario,
            'ABIERTO',
            'CERRADO',
            'CERRAR_PERIODO',
            'Cierre del período de informes.'
        );
    }

    private function cambiarEstado(
        int $idPeriodo,
        int $idUsuario,
        string $estadoAnterior,
        string $estadoNuevo,
        string $accion,
        string $detalle
    ): void {
        $this->validarIdUsuario($idUsuario);

        if ($idPeriodo < 1) {
            throw new InvalidArgumentException(
                'El identificador del período no es válido.'
            );
        }

        try {
            $this->conexion->beginTransaction();

            $periodo = $this->repositorio->buscarPorId($idPeriodo);

            if ($periodo === null) {
                throw new DomainException(
                    'El período solicitado no existe.'
                );
            }

            if ($periodo->estadoPeriodo !== $estadoAnterior) {
                throw new DomainException(
                    "Solo se puede cambiar un período de {$estadoAnterior} a {$estadoNuevo}."
                );
            }

            $actualizado = $this->repositorio->cambiarEstado(
                $idPeriodo,
                $estadoAnterior,
                $estadoNuevo
            );

            if (!$actualizado) {
                throw new DomainException(
                    'El período cambió de estado. Actualiza la información e inténtalo nuevamente.'
                );
            }

            $this->auditoria->registrar(
                $idUsuario,
                $accion,
                'periodos_informes',
                $idPeriodo,
                ['estado_periodo' => $estadoAnterior],
                ['estado_periodo' => $estadoNuevo],
                $detalle
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }

    private function datosAuditoria(PeriodoInforme $periodo): array
    {
        return [
            'mes' => $periodo->mes,
            'anio' => $periodo->anio,
            'fecha_inicio' => $periodo->fechaInicio,
            'fecha_fin' => $periodo->fechaFin,
            'fecha_limite_sub' => $periodo->fechaLimiteSub,
            'fecha_limite_estadal' => $periodo->fechaLimiteEstadal,
            'fecha_limite_regional' => $periodo->fechaLimiteRegional,
            'fecha_limite_nacional' => $periodo->fechaLimiteNacional,
            'estado_periodo' => $periodo->estadoPeriodo,
        ];
    }

    private function validarIdUsuario(int $idUsuario): void
    {
        if ($idUsuario < 1) {
            throw new InvalidArgumentException(
                'No se pudo identificar al usuario que realiza la operación.'
            );
        }
    }

    private function validarEntero(
        mixed $valor,
        string $campo,
        int $minimo,
        int $maximo
    ): int {
        if (!is_string($valor) && !is_int($valor)) {
            throw new InvalidArgumentException(
                "{$campo}: debes introducir un número válido."
            );
        }

        $numero = filter_var(
            trim((string) $valor),
            FILTER_VALIDATE_INT
        );

        if (
            $numero === false
            || $numero < $minimo
            || $numero > $maximo
        ) {
            throw new InvalidArgumentException(
                "{$campo}: el valor está fuera del rango permitido."
            );
        }

        return $numero;
    }

    private function normalizarFecha(
        mixed $valor,
        string $campo
    ): ?string {
        if (
            $valor === null
            || (is_string($valor) && trim($valor) === '')
        ) {
            return null;
        }

        if (!is_string($valor)) {
            throw new InvalidArgumentException(
                "{$campo}: la fecha no es válida."
            );
        }

        $valor = trim($valor);
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        $errores = DateTimeImmutable::getLastErrors();

        if (
            $fecha === false
            || (
                $errores !== false
                && (
                    $errores['warning_count'] > 0
                    || $errores['error_count'] > 0
                )
            )
            || $fecha->format('Y-m-d') !== $valor
        ) {
            throw new InvalidArgumentException(
                "{$campo}: introduce una fecha válida en formato AAAA-MM-DD."
            );
        }

        return $valor;
    }

    private function validarOrdenDePlazos(array $plazos): void
    {
        $plazosDefinidos = array_values(
            array_filter(
                $plazos,
                static fn (?string $fecha): bool => $fecha !== null
            )
        );

        for (
            $i = 1, $total = count($plazosDefinidos);
            $i < $total;
            $i++
        ) {
            if ($plazosDefinidos[$i] < $plazosDefinidos[$i - 1]) {
                throw new InvalidArgumentException(
                    'Los plazos deben respetar el orden: subcoordinación, coordinación estadal, regional y nacional.'
                );
            }
        }
    }
}