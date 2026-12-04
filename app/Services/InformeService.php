<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\AuditoriaRepository;
use App\Repositories\FlujoInformeRepository;
use App\Repositories\InformeRepository;
use App\Repositories\MovimientoInformeRepository;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

final class InformeService
{
    private AsignacionUsuarioRepository $asignaciones;
    private AuditoriaRepository $auditoria;
    private FlujoInformeRepository $flujos;
    private InformeRepository $informes;
    private MovimientoInformeRepository $movimientos;
    private FlujoInformeService $flujoService;
    private DisponibilidadConsolidacionService $disponibilidadConsolidacion;

    public function __construct(
        private PDO $conexion
    ) {
        $this->asignaciones = new AsignacionUsuarioRepository($conexion);
        $this->auditoria = new AuditoriaRepository($conexion);
        $this->flujos = new FlujoInformeRepository($conexion);
        $this->informes = new InformeRepository($conexion);
        $this->movimientos = new MovimientoInformeRepository($conexion);

        $reglasPeriodo = new ReglasPeriodoInformeService($conexion);

        $this->flujoService = new FlujoInformeService(
            $this->flujos,
            $reglasPeriodo
        );

        $this->disponibilidadConsolidacion =
            new DisponibilidadConsolidacionService($conexion);
    }

    /** Crea un informe inicial para el primer rol del flujo. */
    public function crearInforme(
        int $idTipoInforme,
        int $idPeriodo,
        int $idUsuarioActual,
        ?string $paisEquipo = null
    ): int {
        return $this->crearInformeSegunFlujo(
            $idTipoInforme,
            $idPeriodo,
            $idUsuarioActual,
            $paisEquipo,
            false
        );
    }

    /** Crea el informe propio de una coordinación que debe consolidar informes anteriores. */
    public function crearInformeConsolidado(
        int $idTipoInforme,
        int $idPeriodo,
        int $idUsuarioActual,
        ?string $paisEquipo = null
    ): int {
        return $this->crearInformeSegunFlujo(
            $idTipoInforme,
            $idPeriodo,
            $idUsuarioActual,
            $paisEquipo,
            true
        );
    }

    /** Comparte las validaciones, transacción, creación, movimiento y auditoría. */
    private function crearInformeSegunFlujo(
        int $idTipoInforme,
        int $idPeriodo,
        int $idUsuarioActual,
        ?string $paisEquipo,
        bool $esConsolidado
    ): int {
        $this->validarIdentificadores(
            $idTipoInforme,
            $idPeriodo,
            $idUsuarioActual
        );

        try {
            $this->conexion->beginTransaction();

            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if ($asignacion === null || !$asignacion->esActiva()) {
                throw new DomainException(
                    'No tienes una asignación activa para crear informes.'
                );
            }

            if (!$this->flujos->tipoInformeActivo($idTipoInforme)) {
                throw new DomainException(
                    'El tipo de informe no existe o está inactivo.'
                );
            }

            if ($esConsolidado) {
                $paso = $this->flujoService->validarConsolidacion(
                    $idTipoInforme,
                    $idPeriodo,
                    $asignacion->idRol
                );
            } else {
                $paso = $this->flujoService->validarInicio(
                    $idTipoInforme,
                    $idPeriodo,
                    $asignacion->idRol
                );
            }

            if ($esConsolidado) {
                $disponibilidad = $this->disponibilidadConsolidacion->evaluar(
                    $idTipoInforme,
                    $idPeriodo,
                    $idUsuarioActual
                );

                if (!$disponibilidad['disponible']) {
                    throw new DomainException($disponibilidad['mensaje']);
                }
            }

            if ((int) $paso['permite_edicion'] !== 1) {
                throw new DomainException(
                    'La configuración del flujo no permite crear este informe.'
                );
            }

            $existente = $this->informes->buscarPorTipoPeriodoAsignacion(
                $idTipoInforme,
                $idPeriodo,
                $asignacion->idAsignacion
            );

            if ($existente !== null) {
                throw new DomainException(
                    'Ya existe un informe de este tipo para tu asignación y el período seleccionado.'
                );
            }

            $idInforme = $this->informes->crear(
                $idTipoInforme,
                $idPeriodo,
                $asignacion->idAsignacion,
                $paisEquipo
            );

            $accion = $esConsolidado ? 'CREAR_CONSOLIDADO' : 'CREAR_INFORME';

            $descripcion = $esConsolidado
                ? 'Creación del informe propio para consolidar información recibida.'
                : 'Creación del informe inicial del flujo.';

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuarioActual,
                idFlujo: (int) $paso['id_flujo'],
                idUsuarioDestino: null,
                accion: $accion,
                estadoAnterior: null,
                estadoNuevo: 'BORRADOR',
                observacion: sprintf(
                    '%s Tipo de informe: %d. Período: %d.',
                    $descripcion,
                    $idTipoInforme,
                    $idPeriodo
                )
            );

            $this->auditoria->registrar(
                idUsuario: $idUsuarioActual,
                accion: $accion,
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: null,
                valorNuevo: [
                    'id_informe' => $idInforme,
                    'id_tipo_informe' => $idTipoInforme,
                    'id_periodo' => $idPeriodo,
                    'id_asignacion_creador' => $asignacion->idAsignacion,
                    'estado_informe' => 'BORRADOR',
                    'modo' => $esConsolidado ? 'CONSOLIDADO' : 'INICIAL',
                    'pais_equipo' => $paisEquipo,
                ],
                detalle: sprintf(
                    'El usuario %d creó el informe #%d.',
                    $idUsuarioActual,
                    $idInforme
                )
            );

            $this->conexion->commit();
            return $idInforme;
        } catch (PDOException $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException(
                    'Ya existe un informe de este tipo para tu asignación y el período seleccionado.',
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

    private function validarIdentificadores(
        int $idTipoInforme,
        int $idPeriodo,
        int $idUsuarioActual
    ): void {
        if ($idTipoInforme < 1 || $idPeriodo < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException(
                'El tipo de informe, el período y el usuario deben ser válidos.'
            );
        }
    }
}
