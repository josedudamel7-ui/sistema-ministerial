<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\FlujoInformeRepository;
use DomainException;
use InvalidArgumentException;

final class FlujoInformeService
{
    public function __construct(
        private FlujoInformeRepository $flujos,
        private ReglasPeriodoInformeService $reglasPeriodo
    ) {
    }

    /**
     * Valida si el rol puede iniciar un informe
     * para el tipo y período seleccionados.
     *
     * Devuelve el primer paso del flujo.
     */
    public function validarInicio(
        int $idTipoInforme,
        int $idPeriodo,
        int $idRol
    ): array {
        $this->validarIdentificadores(
            $idTipoInforme,
            $idPeriodo,
            $idRol
        );

        $pasos = $this->flujos->obtenerPasosPorTipo(
            $idTipoInforme
        );

        if ($pasos === []) {
            throw new DomainException(
                'Este tipo de informe no tiene un flujo configurado.'
            );
        }

        $primerPaso = $pasos[0];

        if ((int) $primerPaso['rol_origen'] !== $idRol) {
            throw new DomainException(
                'Tu rol no está autorizado para iniciar este tipo de informe.'
            );
        }

        $this->reglasPeriodo->validarPeriodoParaInforme(
            $idPeriodo,
            $idRol
        );

        return $primerPaso;
    }

    /**
     * Valida si el rol puede recibir informes para
     * consolidarlos en el período seleccionado.
     *
     * Devuelve el paso que corresponde a ese destino.
     */
    public function validarConsolidacion(
        int $idTipoInforme,
        int $idPeriodo,
        int $idRol
    ): array {
        $this->validarIdentificadores(
            $idTipoInforme,
            $idPeriodo,
            $idRol
        );

        $pasos = $this->flujos->obtenerPasosPorTipo(
            $idTipoInforme
        );

        if ($pasos === []) {
            throw new DomainException(
                'Este tipo de informe no tiene un flujo configurado.'
            );
        }

        foreach ($pasos as $paso) {
            $rolDestino = (int) $paso['rol_destino'];
            $esConsolidacion = (int) $paso['es_consolidacion'];

            if (
                $rolDestino === $idRol
                && $esConsolidacion === 1
            ) {
                $this->reglasPeriodo->validarPeriodoParaInforme(
                    $idPeriodo,
                    $idRol
                );

                return $paso;
            }
        }

        throw new DomainException(
            'Tu rol no está autorizado para consolidar este tipo de informe.'
        );
    }

    /**
     * Permite consultar la secuencia configurada
     * sin modificar la información almacenada.
     */
    public function consultarFlujo(int $idTipoInforme): array
    {
        if ($idTipoInforme < 1) {
            throw new InvalidArgumentException(
                'El tipo de informe seleccionado no es válido.'
            );
        }

        return $this->flujos->obtenerPasosPorTipo(
            $idTipoInforme
        );
    }

    private function validarIdentificadores(
        int $idTipoInforme,
        int $idPeriodo,
        int $idRol
    ): void {
        if ($idTipoInforme < 1) {
            throw new InvalidArgumentException(
                'El tipo de informe seleccionado no es válido.'
            );
        }

        if ($idPeriodo < 1) {
            throw new InvalidArgumentException(
                'El período seleccionado no es válido.'
            );
        }

        if ($idRol < 1) {
            throw new InvalidArgumentException(
                'No se pudo identificar el rol del usuario.'
            );
        }
    }
}