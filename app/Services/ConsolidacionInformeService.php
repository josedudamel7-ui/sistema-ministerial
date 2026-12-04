<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditoriaRepository;
use App\Repositories\FlujoInformeRepository;
use App\Repositories\MovimientoInformeRepository;
use App\Repositories\RelacionInformeRepository;
use App\Repositories\AsignacionUsuarioRepository;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

final class ConsolidacionInformeService
{
    private RelacionInformeRepository $relaciones;
    private FlujoInformeRepository $flujos;
    private MovimientoInformeRepository $movimientos;
    private AuditoriaRepository $auditoria;
    private ReglasPeriodoInformeService $reglasPeriodo;
    private AsignacionUsuarioRepository $asignaciones;

    public function __construct(
        private PDO $conexion
    ) {
        $this->relaciones = new RelacionInformeRepository($conexion);
        $this->flujos = new FlujoInformeRepository($conexion);
        $this->movimientos = new MovimientoInformeRepository($conexion);
        $this->auditoria = new AuditoriaRepository($conexion);
        $this->reglasPeriodo = new ReglasPeriodoInformeService($conexion);
        $this->asignaciones = new AsignacionUsuarioRepository($conexion);
    }

    /**
     * Incorpora un informe enviado a un informe consolidado
     * creado por el usuario que realiza la operación.
     *
     * Registra la relación, el movimiento y la auditoría
     * en una única transacción.
     */
    public function vincularInformeOrigen(
        int $idInformeOrigen,
        int $idInformeDestino,
        int $idUsuarioActual,
        int $idRolActual
    ): int {
        $this->validarIdentificadores(
            $idInformeOrigen,
            $idInformeDestino,
            $idUsuarioActual,
            $idRolActual
        );

        try {
            $this->conexion->beginTransaction();

            $asignacionActual = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if (
                $asignacionActual === null
                || !$asignacionActual->esActiva()
            ) {
                throw new DomainException(
                    'No tienes una asignación activa para realizar esta operación.'
                );
            }

            if ($asignacionActual->idRol !== $idRolActual) {
                throw new DomainException(
                    'El rol de tu sesión no coincide con tu asignación activa.'
                );
            }

            $origen = $this->relaciones->buscarInforme(
                $idInformeOrigen
            );

            $destino = $this->relaciones->buscarInforme(
                $idInformeDestino
            );

            if ($origen === null || $destino === null) {
                throw new DomainException(
                    'El informe de origen o el informe consolidado no existe.'
                );
            }

            if ($idInformeOrigen === $idInformeDestino) {
                throw new DomainException(
                    'Un informe no puede consolidarse consigo mismo.'
                );
            }

            if (
                (int) $origen['id_tipo_informe']
                !== (int) $destino['id_tipo_informe']
            ) {
                throw new DomainException(
                    'Los informes deben pertenecer al mismo tipo de informe.'
                );
            }

            if (
                (int) $origen['id_periodo']
                !== (int) $destino['id_periodo']
            ) {
                throw new DomainException(
                    'No se pueden consolidar informes de períodos diferentes.'
                );
            }

            if (
                (int) $destino['id_asignacion_creador']
                !== $asignacionActual->idAsignacion
            ) {
                throw new DomainException(
                    'Solo puedes incorporar informes a una consolidación creada desde tu asignación activa.'
                );
            }

            $rolDestino = (int) $destino['rol_creador'];
            $rolOrigen = (int) $origen['rol_creador'];

            if ($rolDestino !== $idRolActual) {
                throw new DomainException(
                    'El rol de tu sesión no coincide con el rol creador del informe consolidado.'
                );
            }

            if (!in_array($rolDestino, [2, 3, 4], true)) {
                throw new DomainException(
                    'Este rol no está autorizado para recibir informes en consolidación.'
                );
            }

            if ($destino['estado_informe'] !== 'BORRADOR') {
                throw new DomainException(
                    'El informe consolidado debe permanecer en BORRADOR mientras incorporas sus informes de origen.'
                );
            }

            if ($origen['estado_informe'] !== 'ENVIADO') {
                throw new DomainException(
                    'Solo se pueden incorporar informes que hayan sido enviados.'
                );
            }

            $paso = $this->buscarPasoPermitido(
                (int) $origen['id_tipo_informe'],
                $rolOrigen,
                $rolDestino
            );

            $this->validarAlcanceTerritorial(
                $origen,
                $destino,
                $rolOrigen,
                $rolDestino
            );

            $this->reglasPeriodo->validarPeriodoParaInforme(
                (int) $destino['id_periodo'],
                $rolDestino
            );

            if (
                $this->relaciones->existeRelacion(
                    $idInformeOrigen,
                    $idInformeDestino,
                    'CONSOLIDACION'
                )
            ) {
                throw new DomainException(
                    'Este informe ya forma parte de esa consolidación.'
                );
            }

            $idRelacion = $this->relaciones->crearRelacion(
                $idInformeOrigen,
                $idInformeDestino,
                'CONSOLIDACION'
            );

            $this->movimientos->registrar(
                idInforme: $idInformeDestino,
                idUsuario: $idUsuarioActual,
                idFlujo: (int) $paso['id_flujo'],
                idUsuarioDestino: null,
                accion: 'INCORPORAR_ORIGEN',
                estadoAnterior: null,
                estadoNuevo: null,
                observacion: sprintf(
                    'Se incorporó el informe de origen #%d a la consolidación #%d.',
                    $idInformeOrigen,
                    $idInformeDestino
                )
            );

            $this->auditoria->registrar(
                idUsuario: $idUsuarioActual,
                accion: 'RELACIONAR_INFORME',
                tablaAfectada: 'relaciones_informes',
                idRegistroAfectado: $idRelacion,
                valorAnterior: null,
                valorNuevo: [
                    'id_informe_origen' => $idInformeOrigen,
                    'id_informe_destino' => $idInformeDestino,
                    'tipo_relacion' => 'CONSOLIDACION',
                ],
                detalle: sprintf(
                    'Informe #%d incorporado a la consolidación #%d.',
                    $idInformeOrigen,
                    $idInformeDestino
                )
            );

            $this->conexion->commit();

            return $idRelacion;
        } catch (PDOException $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            // Protege ante inserciones duplicadas simultáneas.
            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException(
                    'La relación entre estos informes ya existe.',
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


    private function buscarPasoPermitido(
        int $idTipoInforme,
        int $rolOrigen,
        int $rolDestino
    ): array {


        if (!$this->flujos->tipoInformeActivo($idTipoInforme)) {
            throw new DomainException(
                'El tipo de informe no existe o está inactivo y no puede utilizarse para consolidar.'
            );
        }

        $pasos = $this->flujos->obtenerPasosPorTipo(
            $idTipoInforme
        );

        foreach ($pasos as $paso) {
            $coincideOrigen =
                (int) $paso['rol_origen'] === $rolOrigen;

            $coincideDestino =
                (int) $paso['rol_destino'] === $rolDestino;

            $esConsolidacion =
                (int) $paso['es_consolidacion'] === 1;

            if (
                $coincideOrigen
                && $coincideDestino
                && $esConsolidacion
            ) {
                if ((int) $paso['permite_edicion'] !== 1) {
                    throw new DomainException(
                        'La configuración del flujo no permite incorporar informes en este paso.'
                    );
                }

                return $paso;
            }
        }

        throw new DomainException(
            'La consolidación no corresponde a una transición autorizada del flujo de este informe.'
        );
    }


    private function validarAlcanceTerritorial(
        array $origen,
        array $destino,
        int $rolOrigen,
        int $rolDestino
    ): void {
        $regionOrigen = $origen['region_creador'] !== null
            ? (int) $origen['region_creador']
            : null;

        $regionDestino = $destino['region_creador'] !== null
            ? (int) $destino['region_creador']
            : null;

        $estadoOrigen = $origen['estado_creador'] !== null
            ? (int) $origen['estado_creador']
            : null;

        $estadoDestino = $destino['estado_creador'] !== null
            ? (int) $destino['estado_creador']
            : null;

        if ($rolDestino === 4) {
            if (
                $regionOrigen === null
                || $regionDestino === null
                || $estadoOrigen === null
                || $estadoDestino === null
                || $regionOrigen !== $regionDestino
                || $estadoOrigen !== $estadoDestino
            ) {
                throw new DomainException(
                    'La coordinación estadal solo puede consolidar informes correspondientes a su estado y región.'
                );
            }

            return;
        }

        if ($rolDestino === 3) {
            if (
                $regionOrigen === null
                || $regionDestino === null
                || $regionOrigen !== $regionDestino
            ) {
                throw new DomainException(
                    'La coordinación regional solo puede consolidar informes de su región.'
                );
            }

            return;
        }

        if ($rolDestino === 2) {
            if (
                $rolOrigen !== 3
                || $regionOrigen === null
            ) {
                throw new DomainException(
                    'La coordinación nacional solo puede recibir informes de coordinaciones regionales con una región válida asignada.'
                );
            }

            return;
        }

        throw new DomainException(
            'El rol destinatario no está autorizado para consolidar informes.'
        );
    }

    private function validarIdentificadores(
        int $idInformeOrigen,
        int $idInformeDestino,
        int $idUsuarioActual,
        int $idRolActual
    ): void {
        if (
            $idInformeOrigen < 1
            || $idInformeDestino < 1
            || $idUsuarioActual < 1
            || $idRolActual < 1
        ) {
            throw new InvalidArgumentException(
                'Los identificadores del informe, usuario o rol no son válidos.'
            );
        }
    }
}