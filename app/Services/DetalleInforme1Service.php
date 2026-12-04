<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\AuditoriaRepository;
use App\Repositories\DetalleInforme1Repository;
use App\Repositories\IndicadorInforme1Repository;
use App\Repositories\InformeRepository;
use App\Repositories\MovimientoInformeRepository;
use App\Repositories\RevisionInforme1Repository;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

final class DetalleInforme1Service
{
    private AsignacionUsuarioRepository $asignaciones;
    private AuditoriaRepository $auditoria;
    private DetalleInforme1Repository $detalles;
    private IndicadorInforme1Repository $indicadores;
    private InformeRepository $informes;
    private MovimientoInformeRepository $movimientos;
    private RevisionInforme1Repository $revisiones;
    private ReglasPeriodoInformeService $reglasPeriodo;

    public function __construct(
        private PDO $conexion
    ) {
        $this->asignaciones = new AsignacionUsuarioRepository($conexion);
        $this->auditoria = new AuditoriaRepository($conexion);
        $this->detalles = new DetalleInforme1Repository($conexion);
        $this->indicadores = new IndicadorInforme1Repository($conexion);
        $this->informes = new InformeRepository($conexion);
        $this->movimientos = new MovimientoInformeRepository($conexion);
        $this->revisiones = new RevisionInforme1Repository($conexion);
        $this->reglasPeriodo = new ReglasPeriodoInformeService($conexion);
    }

    /**
     * Guarda los datos generales del borrador del Informe 1 antes de capturar indicadores.
     * Solo permite modificar el informe creado por la asignación activa del usuario.
     */
    public function guardarDatosGenerales(
        int $idInforme,
        int $idUsuarioActual,
        string $paisEquipo
    ): void {
        if ($idInforme < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException('El informe o el usuario no son válidos.');
        }

        $paisEquipo = trim($paisEquipo);
        $longitud = function_exists('mb_strlen')
            ? mb_strlen($paisEquipo, 'UTF-8')
            : strlen($paisEquipo);
        if ($paisEquipo === '' || $longitud > 100) {
            throw new InvalidArgumentException('Indica el país o equipo responsable (máximo 100 caracteres).');
        }

        try {
            $this->conexion->beginTransaction();

            $asignacion = $this->asignaciones->buscarActivaPorUsuario($idUsuarioActual);
            if ($asignacion === null || !$asignacion->esActiva() || !in_array($asignacion->idRol, [2, 3, 4, 5], true)) {
                throw new DomainException('No tienes una asignación activa autorizada para completar este informe.');
            }

            $informe = $this->informes->buscarPorId($idInforme);
            if ($informe === null || (int)($informe['id_tipo_informe'] ?? 0) !== 1) {
                throw new DomainException('El Informe 1 solicitado no existe.');
            }
            if (
                (int)($informe['id_usuario_creador'] ?? 0) !== $idUsuarioActual
                || (int)($informe['id_asignacion_creador'] ?? 0) !== $asignacion->idAsignacion
            ) {
                throw new DomainException('Solo puedes completar los datos generales de un informe creado desde tu asignación activa.');
            }
            if (($informe['estado_informe'] ?? '') !== 'BORRADOR') {
                throw new DomainException('El informe ya fue enviado y sus datos generales no pueden modificarse.');
            }
            if (($informe['estado_periodo'] ?? '') !== 'ABIERTO') {
                throw new DomainException('El período está cerrado y no permite modificar el informe.');
            }

            $actualizar = $this->conexion->prepare("
                UPDATE informes
                SET pais_equipo = :pais_equipo
                WHERE id_informe = :id_informe
                  AND id_asignacion_creador = :id_asignacion
                  AND estado_informe = 'BORRADOR'
            ");
            $actualizar->execute([
                'pais_equipo' => $paisEquipo,
                'id_informe' => $idInforme,
                'id_asignacion' => $asignacion->idAsignacion,
            ]);

            $this->auditoria->registrar(
                $idUsuarioActual,
                'DATOS_GENERALES_I1',
                'informes',
                $idInforme,
                ['pais_equipo' => $informe['pais_equipo'] ?? null],
                ['pais_equipo' => $paisEquipo],
                'Se completaron los datos generales del borrador del Informe 1.'
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Guarda los valores propios del usuario para el Informe 1.
     *
     * Formato esperado:
     * [
     *     1 => ['capellan' => '10', 'voluntario' => '5'],
     *     2 => ['capellan' => '3',  'voluntario' => '8'],
     * ]
     *
     * Subcoordinación: indicadores nivel_desde SUBCOORDINADOR.
     * Regional: indicadores nivel_desde REGIONAL.
     *
     * Las operaciones de guardado y auditoría se ejecutan
     * dentro de una única transacción.
     */
    public function guardarIndicadoresPropios(
        int $idInforme,
        int $idUsuarioActual,
        array $valores
    ): void {
        if ($idInforme < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe o del usuario no es válido.'
            );
        }

        if ($valores === []) {
            throw new InvalidArgumentException(
                'Debes proporcionar al menos un indicador para guardar.'
            );
        }

        try {
            $this->conexion->beginTransaction();

            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if (
                $asignacion === null
                || !$asignacion->esActiva()
            ) {
                throw new DomainException(
                    'No tienes una asignación activa para registrar indicadores.'
                );
            }

            $nivelCaptura = match ($asignacion->idRol) {
                5 => 'SUBCOORDINADOR',
                3 => 'REGIONAL',
                default => null,
            };

            if ($nivelCaptura === null) {
                throw new DomainException(
                    'Tu rol no puede introducir valores propios en los indicadores del Informe 1. Las coordinaciones estadal y nacional deben trabajar mediante el proceso de consolidación.'
                );
            }

            $informe = $this->informes->buscarPorId($idInforme);

            if ($informe === null) {
                throw new DomainException(
                    'El informe seleccionado no existe.'
                );
            }

            if ((int) $informe['id_tipo_informe'] !== 1) {
                throw new DomainException(
                    'Este informe no corresponde al Informe Mensual del Ministerio del Equipo.'
                );
            }

            if (
                (int) $informe['id_usuario_creador'] !== $idUsuarioActual
                || (int) $informe['id_asignacion_creador']
                !== $asignacion->idAsignacion
            ) {
                throw new DomainException(
                    'Solo puedes editar un informe creado desde tu asignación activa.'
                );
            }

            if (
                (int) $informe['tipo_informe_activo'] !== 1
            ) {
                throw new DomainException(
                    'Este tipo de informe está inactivo.'
                );
            }

            if ($informe['estado_informe'] !== 'BORRADOR') {
                throw new DomainException(
                    'Solo puedes editar un informe que esté en estado BORRADOR.'
                );
            }

            $this->reglasPeriodo->validarPeriodoParaInforme(
                (int) $informe['id_periodo'],
                $asignacion->idRol
            );

            /*
             * Validar todos los indicadores antes de guardar.
             * Así no comenzamos una operación con datos que
             * no correspondan al nivel de captura.
             */
            $valoresValidados = [];

            foreach ($valores as $clave => $fila) {
                $idIndicador = filter_var(
                    (string) $clave,
                    FILTER_VALIDATE_INT
                );

                if (
                    $idIndicador === false
                    || $idIndicador < 1
                ) {
                    throw new InvalidArgumentException(
                        'Se recibió un identificador de indicador inválido.'
                    );
                }

                if (
                    !is_array($fila)
                    || !array_key_exists('capellan', $fila)
                    || !array_key_exists('voluntario', $fila)
                ) {
                    throw new InvalidArgumentException(
                        "El indicador {$idIndicador} debe contener los valores de capellán y voluntario."
                    );
                }

                $indicador = $this->indicadores
                    ->buscarDisponibleParaRol(
                        (int) $idIndicador,
                        $asignacion->idRol
                    );

                if (
                    $indicador === null
                    || $indicador['nivel_desde'] !== $nivelCaptura
                ) {
                    throw new DomainException(
                        "El indicador {$idIndicador} no está habilitado para la captura de datos propios de tu nivel."
                    );
                }

                $valoresValidados[(int) $idIndicador] = [
                    'capellan' => $fila['capellan'],
                    'voluntario' => $fila['voluntario'],
                ];
            }

            // Recuperar los datos anteriores para la auditoría.
            $anteriores = [];

            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $anteriores[(int) $detalle['id_indicador']] = $detalle;
            }

            foreach ($valoresValidados as $idIndicador => $fila) {
                $this->detalles->guardarValores(
                    $idInforme,
                    $idIndicador,
                    $fila['capellan'],
                    $fila['voluntario']
                );
            }

            // Recuperar los registros con sus identificadores reales.
            $actuales = [];

            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $actuales[(int) $detalle['id_indicador']] = $detalle;
            }

            foreach ($valoresValidados as $idIndicador => $fila) {
                $anterior = $anteriores[$idIndicador] ?? null;
                $actual = $actuales[$idIndicador] ?? null;

                if ($actual === null) {
                    throw new DomainException(
                        "No fue posible verificar el indicador {$idIndicador} después de guardarlo."
                    );
                }

                $valorAnterior = $anterior === null
                    ? null
                    : [
                        'capellan' => $anterior['capellan'],
                        'voluntario' => $anterior['voluntario'],
                    ];

                $valorNuevo = [
                    'capellan' => $actual['capellan'],
                    'voluntario' => $actual['voluntario'],
                ];

                $this->auditoria->registrar(
                    idUsuario: $idUsuarioActual,
                    accion: 'GUARDAR_DETALLE_I1',
                    tablaAfectada: 'detalle_informe_1',
                    idRegistroAfectado: (int) $actual['id_detalle'],
                    valorAnterior: $valorAnterior,
                    valorNuevo: $valorNuevo,
                    detalle: sprintf(
                        'Guardado de valores del informe #%d, indicador #%d.',
                        $idInforme,
                        $idIndicador
                    )
                );
            }

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuarioActual,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'GUARDAR_DETALLES',
                estadoAnterior: null,
                estadoNuevo: null,
                observacion: sprintf(
                    'Se guardaron %d indicador(es) del Informe 1.',
                    count($valoresValidados)
                )
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }

    /**
     * Guarda los valores finales de la consolidación estadal del Informe 1.
     *
     * Solo permite operar al rol 4 sobre su propio consolidado
     * en BORRADOR. Conserva los valores originales y calculados.
     */
    public function guardarValoresFinalesEstadal(
        int $idInforme,
        int $idUsuarioActual,
        array $valores
    ): void {
        if ($idInforme < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe o del usuario no es válido.'
            );
        }

        if ($valores === []) {
            throw new InvalidArgumentException(
                'Debes proporcionar los 19 indicadores para guardar los valores finales.'
            );
        }

        try {
            $this->conexion->beginTransaction();

            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if (
                $asignacion === null
                || !$asignacion->esActiva()
                || $asignacion->idRol !== 4
            ) {
                throw new DomainException(
                    'Solo una Coordinación Estadal con asignación activa puede guardar valores finales.'
                );
            }

            if (
                $asignacion->idEstado === null
                || $asignacion->idRegion === null
            ) {
                throw new DomainException(
                    'La asignación estadal debe tener una región y un estado.'
                );
            }

            // Verificar que la región asignada corresponda al estado
            // y que ambos territorios permanezcan activos.
            $consulta = $this->conexion->prepare("
            SELECT
                e.id_region,
                e.activo AS estado_activo,
                r.activo AS region_activa
            FROM estados e
            INNER JOIN regiones r
                ON r.id_region = e.id_region
            WHERE e.id_estado = :id_estado
              AND r.id_region = :id_region
            LIMIT 1
            FOR UPDATE
        ");

            $consulta->execute([
                'id_estado' => $asignacion->idEstado,
                'id_region' => $asignacion->idRegion,
            ]);

            $territorio = $consulta->fetch(PDO::FETCH_ASSOC);

            if (
                $territorio === false
                || (int) $territorio['estado_activo'] !== 1
                || (int) $territorio['region_activa'] !== 1
                || (int) $territorio['id_region'] !== $asignacion->idRegion
            ) {
                throw new DomainException(
                    'El estado o la región de la asignación no está habilitado.'
                );
            }

            $informe = $this->informes->buscarPorId($idInforme);

            if ($informe === null) {
                throw new DomainException(
                    'El informe seleccionado no existe.'
                );
            }

            if ((int) $informe['id_tipo_informe'] !== 1) {
                throw new DomainException(
                    'El informe no corresponde al Informe 1.'
                );
            }

            if ((int) ($informe['tipo_informe_activo'] ?? 0) !== 1) {
                throw new DomainException(
                    'El tipo de informe está inactivo.'
                );
            }

            if (
                (int) ($informe['id_usuario_creador'] ?? 0)
                !== $idUsuarioActual
                || (int) $informe['id_asignacion_creador']
                !== $asignacion->idAsignacion
            ) {
                throw new DomainException(
                    'Solo puedes modificar los valores finales de tu propio consolidado.'
                );
            }

            if (($informe['estado_informe'] ?? '') !== 'BORRADOR') {
                throw new DomainException(
                    'Solo puedes modificar los valores finales de un informe en BORRADOR.'
                );
            }

            $this->reglasPeriodo->validarPeriodoParaInforme(
                (int) $informe['id_periodo'],
                $asignacion->idRol
            );

            // Para el rol estadal, el catálogo del Informe 1 contiene
            // los indicadores del nivel SUBCOORDINADOR que se consolidan.
            $indicadoresRequeridos = array_values(array_filter(
                $this->indicadores->listarDisponiblesParaRol(4),
                static fn(array $indicador): bool =>
                    strtoupper(trim(
                        (string) ($indicador['nivel_desde'] ?? '')
                    )) === 'SUBCOORDINADOR'
                    && (int) ($indicador['activo'] ?? 0) === 1
            ));

            if (count($indicadoresRequeridos) !== 19) {
                throw new DomainException(
                    'Se esperaban 19 indicadores activos para el consolidado estadal. '
                    . 'Verifica el catálogo antes de guardar.'
                );
            }

            $idsEsperados = array_map(
                static fn(array $indicador): int =>
                    (int) $indicador['id_indicador'],
                $indicadoresRequeridos
            );

            sort($idsEsperados, SORT_NUMERIC);

            $idsEsperadosMapa = array_fill_keys($idsEsperados, true);
            $valoresValidados = [];

            foreach ($valores as $clave => $fila) {
                $idIndicador = filter_var(
                    (string) $clave,
                    FILTER_VALIDATE_INT
                );

                if (
                    $idIndicador === false
                    || $idIndicador < 1
                    || !isset($idsEsperadosMapa[(int) $idIndicador])
                ) {
                    throw new InvalidArgumentException(
                        'Se recibió un indicador no autorizado para el consolidado estadal.'
                    );
                }

                $idIndicador = (int) $idIndicador;

                if (isset($valoresValidados[$idIndicador])) {
                    throw new InvalidArgumentException(
                        'Se recibió un indicador duplicado.'
                    );
                }

                if (
                    !is_array($fila)
                    || !array_key_exists('capellan', $fila)
                    || !array_key_exists('voluntario', $fila)
                ) {
                    throw new InvalidArgumentException(
                        "El indicador {$idIndicador} debe contener capellanes y voluntarios finales."
                    );
                }

                $indicador = $this->indicadores
                    ->buscarDisponibleParaRol($idIndicador, 4);

                if (
                    $indicador === null
                    || strtoupper(trim(
                        (string) $indicador['nivel_desde']
                    )) !== 'SUBCOORDINADOR'
                ) {
                    throw new DomainException(
                        "El indicador {$idIndicador} no está disponible para el consolidado estadal."
                    );
                }

                $valoresValidados[$idIndicador] = [
                    'capellan' => $fila['capellan'],
                    'voluntario' => $fila['voluntario'],
                ];
            }

            $idsRecibidos = array_keys($valoresValidados);
            sort($idsRecibidos, SORT_NUMERIC);

            if ($idsRecibidos !== $idsEsperados) {
                throw new DomainException(
                    'Debes enviar los 19 indicadores del consolidado estadal.'
                );
            }

            // Capturar el estado anterior y comprobar que los 19 detalles
            // existen en el informe destino antes de modificarlos.
            $detallesAntes = [];

            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $detallesAntes[(int) $detalle['id_indicador']] = $detalle;
            }

            foreach ($idsEsperados as $idIndicador) {
                if (!isset($detallesAntes[$idIndicador])) {
                    throw new DomainException(
                        "Falta el detalle del indicador {$idIndicador} en el consolidado."
                    );
                }
            }

            // Sección 21: los valores finales del consolidado estadal no se
            // editan directamente; deben coincidir con los calculados.
            $this->exigirFinalesIgualesACalculados(
                $detallesAntes,
                $valoresValidados,
                $idsEsperados
            );

            // Actualizar solamente las columnas finales.
            foreach ($idsEsperados as $idIndicador) {
                $fila = $valoresValidados[$idIndicador];

                $this->detalles->guardarValoresFinales(
                    $idInforme,
                    $idIndicador,
                    $fila['capellan'],
                    $fila['voluntario']
                );
            }

            $detallesDespues = [];

            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $detallesDespues[(int) $detalle['id_indicador']] = $detalle;
            }

            // Registrar cada cambio en la auditoría dentro de la transacción.
            foreach ($idsEsperados as $idIndicador) {
                $anterior = $detallesAntes[$idIndicador];
                $actual = $detallesDespues[$idIndicador] ?? null;

                if ($actual === null) {
                    throw new DomainException(
                        "No fue posible verificar el indicador {$idIndicador} después del guardado."
                    );
                }

                $this->auditoria->registrar(
                    idUsuario: $idUsuarioActual,
                    accion: 'GUARDAR_FINALES_ESTADAL',
                    tablaAfectada: 'detalle_informe_1',
                    idRegistroAfectado: (int) $actual['id_detalle'],
                    valorAnterior: [
                        'capellan_final' => $anterior['capellan_final'],
                        'voluntario_final' => $anterior['voluntario_final'],
                    ],
                    valorNuevo: [
                        'capellan_final' => $actual['capellan_final'],
                        'voluntario_final' => $actual['voluntario_final'],
                    ],
                    detalle: sprintf(
                        'Actualización de los valores finales del informe #%d, indicador #%d.',
                        $idInforme,
                        $idIndicador
                    )
                );
            }

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuarioActual,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'GUARDAR_FINALES_ESTADAL',
                estadoAnterior: null,
                estadoNuevo: null,
                observacion: sprintf(
                    'La Coordinación Estadal guardó los valores finales de %d indicadores.',
                    count($idsEsperados)
                )
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }

    /**
     * @param array<int,array<string,mixed>> $detallesAntes
     * @param array<int,array{capellan:mixed,voluntario:mixed}> $valoresValidados
     * @param list<int> $idsEsperados
     */
    private function exigirFinalesIgualesACalculados(
        array $detallesAntes,
        array $valoresValidados,
        array $idsEsperados
    ): void {
        foreach ($idsEsperados as $idIndicador) {
            $actual = $detallesAntes[$idIndicador];

            if (
                $actual['capellan_calculado'] === null
                || $actual['voluntario_calculado'] === null
            ) {
                throw new DomainException(
                    "El indicador {$idIndicador} no tiene sus valores calculados."
                );
            }

            $fila = $valoresValidados[$idIndicador];

            $mismoCapellan = $this->decimalCanonico(
                $fila['capellan'],
                "Indicador {$idIndicador}, capellanes"
            ) === $this->decimalCanonico(
                $actual['capellan_calculado'],
                "Indicador {$idIndicador}, capellanes calculados"
            );

            $mismoVoluntario = $this->decimalCanonico(
                $fila['voluntario'],
                "Indicador {$idIndicador}, voluntarios"
            ) === $this->decimalCanonico(
                $actual['voluntario_calculado'],
                "Indicador {$idIndicador}, voluntarios calculados"
            );

            if (!$mismoCapellan || !$mismoVoluntario) {
                throw new DomainException(
                    'Los valores finales del consolidado estadal no se editan directamente. '
                    . 'Corrige el valor en la revisión del informe del subcoordinador '
                    . 'correspondiente y vuelve a generar el consolidado.'
                );
            }
        }
    }

    /**
     * Comprueba que los valores calculados guardados coincidan con la suma
     * actual de los informes revisados.
     *
     * @param array<int,array<string,mixed>> $detallesPorIndicador
     */
    private function exigirConsolidadoActualizado(
        int $idPeriodo,
        int $idUsuario,
        array $detallesPorIndicador
    ): void {
        $mensaje = 'Los informes revisados cambiaron después de generar este consolidado. '
            . 'Vuelve a generarlo desde Gestión de informes antes de enviarlo.';

        $preparacion = (new ConsolidacionInforme1Service($this->conexion))
            ->prepararConsolidacionEstadal(1, $idPeriodo, $idUsuario);

        $esperados = $preparacion['valores_calculados'];

        if (count($esperados) !== count($detallesPorIndicador)) {
            throw new DomainException($mensaje);
        }

        foreach ($esperados as $valor) {
            $guardado = $detallesPorIndicador[(int) $valor['id_indicador']] ?? null;

            if (
                $guardado === null
                || $this->decimalCanonico($guardado['capellan_calculado'], 'Capellanes')
                    !== $this->decimalCanonico($valor['capellan_calculado'], 'Capellanes')
                || $this->decimalCanonico($guardado['voluntario_calculado'], 'Voluntarios')
                    !== $this->decimalCanonico($valor['voluntario_calculado'], 'Voluntarios')
            ) {
                throw new DomainException($mensaje);
            }
        }
    }

    /**
     * Exige que todas las fuentes estén revisadas por la asignación inmediata
     * superior y bloquea sus filas de revisión hasta que termine el envío.
     *
     * @param list<int> $idsInformeOrigen
     */
    private function exigirRevisionesJerarquicas(
        array $idsInformeOrigen,
        int $idAsignacionRevisor,
        string $nivel
    ): void {
        foreach (array_values(array_unique(array_map('intval', $idsInformeOrigen))) as $idOrigen) {
            if ($idOrigen < 1) {
                throw new DomainException('Se encontró un informe de origen no válido.');
            }

            $revision = $this->revisiones->buscarRevisionPorOrigen($idOrigen, true);
            if (
                $revision === null
                || ($revision['estado_revision'] ?? '') !== 'REVISADO'
                || (int) ($revision['id_asignacion_revisor'] ?? 0) !== $idAsignacionRevisor
            ) {
                throw new DomainException(sprintf(
                    'El informe de origen #%d debe estar revisado por la asignación %s actual antes de enviar la consolidación.',
                    $idOrigen,
                    $nivel
                ));
            }
        }
    }

    /**
     * Impide enviar un consolidado obsoleto. Compara únicamente los valores
     * calculados, no los finales que el nivel actual pudo corregir manualmente.
     *
     * @param list<array<string,mixed>> $valoresActuales
     * @param array<int,array<string,mixed>> $detallesGuardados
     */
    private function exigirCalculosCoincidentes(
        array $valoresActuales,
        array $detallesGuardados,
        string $mensaje
    ): void {
        if ($valoresActuales === []) {
            throw new DomainException($mensaje);
        }

        foreach ($valoresActuales as $valor) {
            $idIndicador = (int) ($valor['id_indicador'] ?? 0);
            $guardado = $detallesGuardados[$idIndicador] ?? null;
            if (
                $idIndicador < 1
                || $guardado === null
                || !isset($guardado['capellan_calculado'], $guardado['voluntario_calculado'])
                || $this->decimalCanonico($guardado['capellan_calculado'], 'Capellanes calculados')
                    !== $this->decimalCanonico($valor['capellan_calculado'] ?? null, 'Capellanes actuales')
                || $this->decimalCanonico($guardado['voluntario_calculado'], 'Voluntarios calculados')
                    !== $this->decimalCanonico($valor['voluntario_calculado'] ?? null, 'Voluntarios actuales')
            ) {
                throw new DomainException($mensaje);
            }
        }
    }

    /** Forma canónica N.NN de un decimal no negativo (acepta coma o punto). */
    private function decimalCanonico(mixed $valor, string $campo): string
    {
        if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
            throw new InvalidArgumentException(
                "{$campo}: el valor no es numérico."
            );
        }

        $texto = str_replace(',', '.', trim((string) $valor));

        if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $texto)) {
            throw new InvalidArgumentException(
                "{$campo}: el valor no es un decimal válido."
            );
        }

        $partes = explode('.', $texto, 2);
        $entero = ltrim($partes[0], '0');

        return ($entero === '' ? '0' : $entero)
            . '.'
            . str_pad($partes[1] ?? '', 2, '0');
    }

    /**
     * Guarda únicamente los tres indicadores propios de la Coordinación Regional
     * (20–22). Los 19 heredados son sumas de los informes estadales revisados y
     * permanecen como valores calculados de solo lectura.
     *
     * $valoresFinales se conserva en la firma por compatibilidad con el controlador,
     * pero cualquier intento de enviar valores de los indicadores 1–19 se rechaza.
     *
     * @param array<int,array{capellan:mixed,voluntario:mixed}> $valoresFinales
     * @param array<int,array{capellan:mixed,voluntario:mixed}> $valoresPropios
     */
    public function guardarValoresRegionales(
        int $idInforme,
        int $idUsuarioActual,
        array $valoresFinales,
        array $valoresPropios
    ): void {
        if ($idInforme < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe o del usuario no es válido.'
            );
        }

        if ($valoresFinales !== []) {
            throw new DomainException(
                'Los indicadores 1–19 son sumas de los valores revisados y no pueden editarse en la consolidación regional. '
                . 'Solo puedes guardar los tres indicadores propios, del 20 al 22.'
            );
        }

        if ($valoresPropios === []) {
            throw new InvalidArgumentException(
                'Debes enviar los tres indicadores propios de la Coordinación Regional (20–22).'
            );
        }

        if ($this->conexion->inTransaction()) {
            throw new \RuntimeException(
                'Ya existe una transacción activa en esta conexión.'
            );
        }

        $this->conexion->beginTransaction();

        try {
            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if (
                $asignacion === null
                || !$asignacion->esActiva()
                || $asignacion->idRol !== 3
                || $asignacion->idRegion === null
                || $asignacion->idEstado !== null
            ) {
                throw new DomainException(
                    'Solo la Coordinación Regional con una asignación activa válida puede guardar estos valores.'
                );
            }

            $consultaRegion = $this->conexion->prepare("
                SELECT activo
                FROM regiones
                WHERE id_region = :id_region
                LIMIT 1
                FOR UPDATE
            ");
            $consultaRegion->execute(['id_region' => $asignacion->idRegion]);
            $region = $consultaRegion->fetch(PDO::FETCH_ASSOC);

            if ($region === false || (int) ($region['activo'] ?? 0) !== 1) {
                throw new DomainException('La región asignada no está habilitada.');
            }

            $informe = $this->informes->buscarPorId($idInforme);
            if (
                $informe === null
                || (int) ($informe['id_tipo_informe'] ?? 0) !== 1
                || (int) ($informe['tipo_informe_activo'] ?? 0) !== 1
            ) {
                throw new DomainException(
                    'El informe seleccionado debe ser un Informe 1 habilitado.'
                );
            }

            if (
                (int) ($informe['id_usuario_creador'] ?? 0) !== $idUsuarioActual
                || (int) ($informe['id_asignacion_creador'] ?? 0) !== $asignacion->idAsignacion
            ) {
                throw new DomainException(
                    'Solo puedes modificar un informe creado desde tu asignación regional activa.'
                );
            }

            if (($informe['estado_informe'] ?? '') !== 'BORRADOR') {
                throw new DomainException(
                    'Solo puedes editar un consolidado regional que esté en BORRADOR.'
                );
            }

            $this->reglasPeriodo->validarPeriodoParaInforme(
                (int) $informe['id_periodo'],
                $asignacion->idRol
            );

            $catalogo = $this->indicadores->listarDisponiblesParaRol(3);
            $heredados = array_values(array_filter(
                $catalogo,
                static fn (array $indicador): bool =>
                    strtoupper(trim((string) ($indicador['nivel_desde'] ?? ''))) === 'SUBCOORDINADOR'
                    && (int) ($indicador['activo'] ?? 0) === 1
            ));
            $propios = array_values(array_filter(
                $catalogo,
                static fn (array $indicador): bool =>
                    strtoupper(trim((string) ($indicador['nivel_desde'] ?? ''))) === 'REGIONAL'
                    && (int) ($indicador['activo'] ?? 0) === 1
            ));

            if (count($heredados) !== 19 || count($propios) !== 3) {
                throw new DomainException(
                    'El catálogo debe tener exactamente 19 indicadores heredados y 3 indicadores regionales activos.'
                );
            }

            $idsHeredados = array_map(
                static fn (array $indicador): int => (int) $indicador['id_indicador'],
                $heredados
            );
            $idsPropios = array_map(
                static fn (array $indicador): int => (int) $indicador['id_indicador'],
                $propios
            );
            sort($idsHeredados, SORT_NUMERIC);
            sort($idsPropios, SORT_NUMERIC);

            // La petición solo puede contener, exactamente, los IDs propios 20–22.
            $propiosValidados = [];
            foreach ($valoresPropios as $clave => $fila) {
                $id = filter_var((string) $clave, FILTER_VALIDATE_INT);
                if (
                    $id === false
                    || $id < 1
                    || !in_array((int) $id, $idsPropios, true)
                ) {
                    throw new InvalidArgumentException(
                        'La solicitud contiene un indicador que no puede editar la Coordinación Regional. '
                        . 'Los indicadores 1–19 son calculados y los únicos editables son 20–22.'
                    );
                }
                if (
                    !is_array($fila)
                    || !array_key_exists('capellan', $fila)
                    || !array_key_exists('voluntario', $fila)
                ) {
                    throw new InvalidArgumentException(
                        "El indicador regional {$id} debe contener sus dos valores."
                    );
                }
                $propiosValidados[(int) $id] = [
                    'capellan' => $this->decimalCanonico(
                        $fila['capellan'],
                        "Indicador {$id}, valor 1 regional"
                    ),
                    'voluntario' => $this->decimalCanonico(
                        $fila['voluntario'],
                        "Indicador {$id}, valor 2 regional"
                    ),
                ];
            }

            $idsRecibidos = array_keys($propiosValidados);
            sort($idsRecibidos, SORT_NUMERIC);
            if ($idsRecibidos !== $idsPropios) {
                throw new DomainException(
                    'Debes enviar exactamente los tres indicadores regionales (20–22).'
                );
            }

            // Bloquear y validar los 22 detalles antes de guardar.
            $detallesAntes = [];
            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $idIndicador = (int) $detalle['id_indicador'];
                if (isset($detallesAntes[$idIndicador])) {
                    throw new DomainException(
                        "El consolidado regional contiene duplicado el indicador {$idIndicador}."
                    );
                }
                $detallesAntes[$idIndicador] = $detalle;
            }

            $idsTodos = array_merge($idsHeredados, $idsPropios);
            sort($idsTodos, SORT_NUMERIC);
            $idsExistentes = array_keys($detallesAntes);
            sort($idsExistentes, SORT_NUMERIC);
            if ($idsExistentes !== $idsTodos) {
                throw new DomainException(
                    'El consolidado regional debe contener exactamente los 22 indicadores activos antes de guardar.'
                );
            }

            // Limpiar finales antiguos de pruebas/versiones anteriores. Los heredados
            // ahora dependen exclusivamente de su suma calculada, nunca de un valor final editable.
            $limpiarFinales = $this->conexion->prepare("
                UPDATE detalle_informe_1
                SET capellan_final = NULL,
                    voluntario_final = NULL
                WHERE id_informe = :id_informe
                  AND id_indicador = :id_indicador
            ");
            foreach ($idsHeredados as $idIndicador) {
                $limpiarFinales->execute([
                    'id_informe' => $idInforme,
                    'id_indicador' => $idIndicador,
                ]);
            }

            // Guardar solo los tres indicadores propios de Regional.
            foreach ($idsPropios as $idIndicador) {
                $fila = $propiosValidados[$idIndicador];
                $this->detalles->guardarValores(
                    $idInforme,
                    $idIndicador,
                    $fila['capellan'],
                    $fila['voluntario']
                );
            }

            $detallesDespues = [];
            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $detallesDespues[(int) $detalle['id_indicador']] = $detalle;
            }

            foreach ($idsHeredados as $idIndicador) {
                $anterior = $detallesAntes[$idIndicador];
                $capellanFinalAnterior = $anterior['capellan_final'] ?? null;
                $voluntarioFinalAnterior = $anterior['voluntario_final'] ?? null;
                if ($capellanFinalAnterior !== null || $voluntarioFinalAnterior !== null) {
                    $this->auditoria->registrar(
                        idUsuario: $idUsuarioActual,
                        accion: 'BLOQUEAR_FINALES_HEREDADOS_REGIONAL',
                        tablaAfectada: 'detalle_informe_1',
                        idRegistroAfectado: (int) $anterior['id_detalle'],
                        valorAnterior: [
                            'capellan_final' => $capellanFinalAnterior,
                            'voluntario_final' => $voluntarioFinalAnterior,
                        ],
                        valorNuevo: [
                            'capellan_final' => null,
                            'voluntario_final' => null,
                        ],
                        detalle: sprintf(
                            'Se retiraron valores finales heredados del indicador #%d del consolidado regional #%d. El indicador es una suma calculada e inmutable a este nivel.',
                            $idIndicador,
                            $idInforme
                        )
                    );
                }
            }

            foreach ($idsPropios as $idIndicador) {
                $anterior = $detallesAntes[$idIndicador];
                $actual = $detallesDespues[$idIndicador] ?? null;
                if ($actual === null) {
                    throw new DomainException(
                        "No fue posible verificar el indicador regional {$idIndicador} después de guardarlo."
                    );
                }

                $antesValor1 = $this->decimalCanonico($anterior['capellan'] ?? '0', 'Valor 1 anterior');
                $antesValor2 = $this->decimalCanonico($anterior['voluntario'] ?? '0', 'Valor 2 anterior');
                $despuesValor1 = $this->decimalCanonico($actual['capellan'] ?? null, 'Valor 1 guardado');
                $despuesValor2 = $this->decimalCanonico($actual['voluntario'] ?? null, 'Valor 2 guardado');

                if ($antesValor1 !== $despuesValor1 || $antesValor2 !== $despuesValor2) {
                    $this->auditoria->registrar(
                        idUsuario: $idUsuarioActual,
                        accion: 'GUARDAR_INDICADOR_REGIONAL',
                        tablaAfectada: 'detalle_informe_1',
                        idRegistroAfectado: (int) $actual['id_detalle'],
                        valorAnterior: [
                            'valor_1' => $antesValor1,
                            'valor_2' => $antesValor2,
                        ],
                        valorNuevo: [
                            'valor_1' => $despuesValor1,
                            'valor_2' => $despuesValor2,
                        ],
                        detalle: sprintf(
                            'La Coordinación Regional actualizó el indicador propio #%d del consolidado #%d.',
                            $idIndicador,
                            $idInforme
                        )
                    );
                }
            }

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuarioActual,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'GUARDAR_VALORES_REGIONALES',
                estadoAnterior: 'BORRADOR',
                estadoNuevo: 'BORRADOR',
                observacion: sprintf(
                    'Se guardaron únicamente los %d indicadores propios regionales (20–22). Los 19 indicadores heredados permanecen como sumas calculadas de los informes estadales revisados.',
                    count($idsPropios)
                )
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Valida y envía el consolidado regional del Informe 1.
     *
     * Conserva los 19 indicadores heredados y los tres indicadores regionales.
     */
    public function enviarConsolidacionRegional(
        int $idInforme,
        int $idUsuarioActual
    ): void {
        if ($idInforme < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe o del usuario no es válido.'
            );
        }

        if ($this->conexion->inTransaction()) {
            throw new \RuntimeException(
                'Ya existe una transacción activa en esta conexión.'
            );
        }

        $this->conexion->beginTransaction();

        try {
            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if (
                $asignacion === null
                || !$asignacion->esActiva()
                || $asignacion->idRol !== 3
                || $asignacion->idRegion === null
                || $asignacion->idEstado !== null
            ) {
                throw new DomainException(
                    'Solo la Coordinación Regional con una asignación activa válida puede enviar el consolidado.'
                );
            }

            // Bloquear el informe y verificar su estado actual.
            $bloqueo = $this->conexion->prepare("
            SELECT estado_informe
            FROM informes
            WHERE id_informe = :id_informe
            FOR UPDATE
        ");

            $bloqueo->execute([
                'id_informe' => $idInforme,
            ]);

            if ($bloqueo->fetchColumn() !== 'BORRADOR') {
                throw new DomainException(
                    'El consolidado regional ya fue enviado o no está en BORRADOR.'
                );
            }

            $informe = $this->informes->buscarPorId($idInforme);

            if (
                $informe === null
                || (int) ($informe['id_tipo_informe'] ?? 0) !== 1
                || (int) ($informe['tipo_informe_activo'] ?? 0) !== 1
            ) {
                throw new DomainException(
                    'El informe debe corresponder al Informe 1 y estar habilitado.'
                );
            }

            if (
                (int) ($informe['id_usuario_creador'] ?? 0) !== $idUsuarioActual
                || (int) ($informe['id_asignacion_creador'] ?? 0)
                !== $asignacion->idAsignacion
            ) {
                throw new DomainException(
                    'Solo puedes enviar un consolidado de tu propia asignación regional.'
                );
            }

            $consultaRegion = $this->conexion->prepare("
            SELECT activo
            FROM regiones
            WHERE id_region = :id_region
            LIMIT 1
            FOR UPDATE
        ");

            $consultaRegion->execute([
                'id_region' => $asignacion->idRegion,
            ]);

            if ((int) $consultaRegion->fetchColumn() !== 1) {
                throw new DomainException(
                    'La región de la asignación no está activa.'
                );
            }

            $this->reglasPeriodo->validarPeriodoParaInforme(
                (int) $informe['id_periodo'],
                $asignacion->idRol
            );

            // Verificar que todos los informes estadales requeridos estén enviados.
            $disponibilidad = (new DisponibilidadConsolidacionService(
                $this->conexion
            ))->evaluar(
                    1,
                    (int) $informe['id_periodo'],
                    $idUsuarioActual
                );

            if (
                !($disponibilidad['disponible'] ?? false)
                || (int) ($disponibilidad['rol_destino'] ?? 0) !== 3
                || (int) ($disponibilidad['rol_origen'] ?? 0) !== 4
            ) {
                throw new DomainException(
                    'No se puede enviar el consolidado regional: '
                    . ($disponibilidad['mensaje'] ?? 'la disponibilidad no está confirmada.')
                );
            }

            $participantes = $disponibilidad['participantes'] ?? [];
            $idsOrigenEsperados = [];

            foreach ($participantes as $participante) {
                if (
                    ($participante['estado_informe'] ?? null) !== 'ENVIADO'
                    || (int) ($participante['id_informe'] ?? 0) < 1
                ) {
                    throw new DomainException(
                        'Todos los informes estadales requeridos deben estar enviados.'
                    );
                }

                $idsOrigenEsperados[] = (int) $participante['id_informe'];
            }

            $idsOrigenEsperados = array_values(
                array_unique($idsOrigenEsperados)
            );
            sort($idsOrigenEsperados, SORT_NUMERIC);

            if ($idsOrigenEsperados === []) {
                throw new DomainException(
                    'No hay informes estadales de origen para enviar este consolidado.'
                );
            }

            // Las relaciones deben coincidir con los informes de origen requeridos.
            $consultaRelaciones = $this->conexion->prepare("
            SELECT id_informe_origen
            FROM relaciones_informes
            WHERE id_informe_destino = :id_destino
              AND tipo_relacion = 'CONSOLIDACION'
            ORDER BY id_informe_origen
            FOR UPDATE
        ");

            $consultaRelaciones->execute([
                'id_destino' => $idInforme,
            ]);

            $idsRelacionados = array_map(
                'intval',
                $consultaRelaciones->fetchAll(PDO::FETCH_COLUMN)
            );

            sort($idsRelacionados, SORT_NUMERIC);

            if ($idsRelacionados !== $idsOrigenEsperados) {
                throw new DomainException(
                    'Las relaciones del consolidado regional no coinciden '
                    . 'con los informes estadales enviados.'
                );
            }

            // Bloquear y verificar cada revisión de origen para evitar enviar
            // un consolidado si algún estado aún no fue revisado por esta región.
            $this->exigirRevisionesJerarquicas(
                $idsOrigenEsperados,
                $asignacion->idAsignacion,
                'regional'
            );

            // El catálogo debe tener 19 indicadores heredados y 3 regionales.
            $catalogo = $this->indicadores->listarDisponiblesParaRol(3);

            $heredados = array_values(array_filter(
                $catalogo,
                static fn(array $indicador): bool =>
                    strtoupper(trim(
                        (string) ($indicador['nivel_desde'] ?? '')
                    )) === 'SUBCOORDINADOR'
                    && (int) ($indicador['activo'] ?? 0) === 1
            ));

            $regionales = array_values(array_filter(
                $catalogo,
                static fn(array $indicador): bool =>
                    strtoupper(trim(
                        (string) ($indicador['nivel_desde'] ?? '')
                    )) === 'REGIONAL'
                    && (int) ($indicador['activo'] ?? 0) === 1
            ));

            if (count($heredados) !== 19 || count($regionales) !== 3) {
                throw new DomainException(
                    'El catálogo debe contener 19 indicadores heredados y 3 regionales activos.'
                );
            }

            $idsHeredados = array_map(
                static fn(array $indicador): int =>
                    (int) $indicador['id_indicador'],
                $heredados
            );

            $idsRegionales = array_map(
                static fn(array $indicador): int =>
                    (int) $indicador['id_indicador'],
                $regionales
            );

            $idsEsperados = array_merge($idsHeredados, $idsRegionales);
            sort($idsEsperados, SORT_NUMERIC);

            // Verificar todos los detalles del informe.
            $detalles = [];

            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $idIndicador = (int) $detalle['id_indicador'];

                if (isset($detalles[$idIndicador])) {
                    throw new DomainException(
                        "El indicador {$idIndicador} está duplicado en el consolidado."
                    );
                }

                $detalles[$idIndicador] = $detalle;
            }

            $idsGuardados = array_keys($detalles);
            sort($idsGuardados, SORT_NUMERIC);

            if ($idsGuardados !== $idsEsperados) {
                throw new DomainException(
                    'El consolidado debe contener exactamente los 22 indicadores requeridos.'
                );
            }

            // Si las revisiones de los estados cambiaron después de generar este
            // borrador, exige regenerarlo antes de enviar. Los indicadores heredados
            // no admiten valores finales manuales en el nivel regional.
            $preparacionActual = (new ConsolidacionInforme1Service($this->conexion))
                ->prepararConsolidacionRegional(
                    1,
                    (int) $informe['id_periodo'],
                    $idUsuarioActual
                );
            $this->exigirCalculosCoincidentes(
                $preparacionActual['valores_calculados'] ?? [],
                $detalles,
                'Los informes estadales o sus revisiones cambiaron después de generar este consolidado. '
                . 'Vuelve a generarlo desde Gestión de informes antes de enviarlo.'
            );

            // Los 19 heredados deben tener su suma calculada. No requieren ni
            // aceptan valores finales manuales en la consolidación regional.
            foreach ($idsHeredados as $idIndicador) {
                $detalle = $detalles[$idIndicador];
                foreach (['capellan_calculado', 'voluntario_calculado'] as $campo) {
                    if (!isset($detalle[$campo]) || !is_numeric($detalle[$campo])) {
                        throw new DomainException(
                            "El indicador {$idIndicador} tiene pendiente el valor calculado {$campo}."
                        );
                    }
                }
                if (($detalle['capellan_final'] ?? null) !== null || ($detalle['voluntario_final'] ?? null) !== null) {
                    throw new DomainException(
                        "El indicador heredado {$idIndicador} conserva valores finales antiguos. Guarda de nuevo los indicadores 20–22 para normalizar el consolidado antes de enviarlo."
                    );
                }
            }

            // Los tres indicadores propios necesitan su captura regional.
            foreach ($idsRegionales as $idIndicador) {
                $detalle = $detalles[$idIndicador];

                foreach (['capellan', 'voluntario'] as $campo) {
                    if (
                        !isset($detalle[$campo])
                        || !is_numeric($detalle[$campo])
                    ) {
                        throw new DomainException(
                            "El indicador regional {$idIndicador} necesita completar {$campo}."
                        );
                    }
                }
            }

            if (!$this->informes->marcarComoEnviado($idInforme)) {
                throw new DomainException(
                    'No se pudo enviar el consolidado regional. Verifica su estado.'
                );
            }

            $accion = 'ENVIAR_CONSOLIDADO_REGIONAL';

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuarioActual,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: $accion,
                estadoAnterior: 'BORRADOR',
                estadoNuevo: 'ENVIADO',
                observacion: 'La Coordinación Regional envió el Informe 1 consolidado.'
            );

            $this->auditoria->registrar(
                idUsuario: $idUsuarioActual,
                accion: $accion,
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: [
                    'estado_informe' => 'BORRADOR',
                ],
                valorNuevo: [
                    'estado_informe' => 'ENVIADO',
                ],
                detalle: sprintf(
                    'Envío del consolidado regional del Informe 1 #%d.',
                    $idInforme
                )
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }

    /**
     * Envía el consolidado estadal del Informe 1.
     *
     * Verifica los informes de origen, los 19 indicadores,
     * las relaciones y el período antes de cambiar el estado.
     */
    public function enviarConsolidacionEstadal(
        int $idInforme,
        int $idUsuarioActual
    ): void {
        if ($idInforme < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe o del usuario no es válido.'
            );
        }

        if ($this->conexion->inTransaction()) {
            throw new \RuntimeException(
                'Ya existe una transacción activa en esta conexión.'
            );
        }

        $this->conexion->beginTransaction();

        try {
            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if (
                $asignacion === null
                || !$asignacion->esActiva()
                || $asignacion->idRol !== 4
            ) {
                throw new DomainException(
                    'Solo la Coordinación Estadal puede enviar su consolidado.'
                );
            }

            $informe = $this->informes->buscarPorId($idInforme);

            if ($informe === null) {
                throw new DomainException(
                    'El informe seleccionado no existe.'
                );
            }

            if ((int) $informe['id_tipo_informe'] !== 1) {
                throw new DomainException(
                    'El informe no corresponde al Informe 1.'
                );
            }

            if ((int) ($informe['tipo_informe_activo'] ?? 0) !== 1) {
                throw new DomainException(
                    'El tipo de informe está inactivo.'
                );
            }

            if (
                (int) ($informe['id_usuario_creador'] ?? 0)
                !== $idUsuarioActual
                || (int) $informe['id_asignacion_creador']
                !== $asignacion->idAsignacion
            ) {
                throw new DomainException(
                    'Solo puedes enviar un consolidado de tu asignación activa.'
                );
            }

            if (($informe['estado_informe'] ?? '') !== 'BORRADOR') {
                throw new DomainException(
                    'El consolidado ya fue enviado o no está en BORRADOR.'
                );
            }

            $this->reglasPeriodo->validarPeriodoParaInforme(
                (int) $informe['id_periodo'],
                $asignacion->idRol
            );

            // Volver a comprobar la disponibilidad de las subcoordinaciones.
            $disponibilidad = (new DisponibilidadConsolidacionService(
                $this->conexion
            ))->evaluar(
                    1,
                    (int) $informe['id_periodo'],
                    $idUsuarioActual
                );

            if (
                !$disponibilidad['disponible']
                || (int) ($disponibilidad['rol_destino'] ?? 0) !== 4
                || (int) ($disponibilidad['rol_origen'] ?? 0) !== 5
            ) {
                throw new DomainException(
                    'No se puede enviar el consolidado: '
                    . ($disponibilidad['mensaje'] ?? 'la disponibilidad no está confirmada.')
                );
            }

            // Obtener los informes de origen que deben estar relacionados.
            $idsOrigenEsperados = [];

            foreach ($disponibilidad['participantes'] as $participante) {
                if (
                    ($participante['estado_informe'] ?? null) !== 'ENVIADO'
                    || (int) ($participante['id_informe'] ?? 0) < 1
                ) {
                    throw new DomainException(
                        'Todos los informes de las subcoordinaciones deben estar enviados.'
                    );
                }

                $idsOrigenEsperados[] = (int) $participante['id_informe'];
            }

            $idsOrigenEsperados = array_values(
                array_unique($idsOrigenEsperados)
            );
            sort($idsOrigenEsperados, SORT_NUMERIC);

            if ($idsOrigenEsperados === []) {
                throw new DomainException(
                    'No hay informes de origen para enviar este consolidado.'
                );
            }

            // Verificar que el consolidado tenga las relaciones correctas.
            $consulta = $this->conexion->prepare("
            SELECT id_informe_origen
            FROM relaciones_informes
            WHERE id_informe_destino = :id_destino
              AND tipo_relacion = 'CONSOLIDACION'
            ORDER BY id_informe_origen
            FOR UPDATE
        ");

            $consulta->execute([
                'id_destino' => $idInforme,
            ]);

            $idsOrigenRelacionados = array_map(
                'intval',
                $consulta->fetchAll(PDO::FETCH_COLUMN)
            );

            sort($idsOrigenRelacionados, SORT_NUMERIC);

            if ($idsOrigenRelacionados !== $idsOrigenEsperados) {
                throw new DomainException(
                    'Las relaciones del consolidado no coinciden con '
                    . 'los informes enviados de las subcoordinaciones.'
                );
            }

            // Verificar que el catálogo tenga los 19 indicadores requeridos.
            $indicadoresRequeridos = array_values(array_filter(
                $this->indicadores->listarDisponiblesParaRol(4),
                static fn(array $indicador): bool =>
                    strtoupper(trim(
                        (string) ($indicador['nivel_desde'] ?? '')
                    )) === 'SUBCOORDINADOR'
                    && (int) ($indicador['activo'] ?? 0) === 1
            ));

            if (count($indicadoresRequeridos) !== 19) {
                throw new DomainException(
                    'Se esperaban 19 indicadores activos para el consolidado estadal.'
                );
            }

            $idsRequeridos = array_map(
                static fn(array $indicador): int =>
                    (int) $indicador['id_indicador'],
                $indicadoresRequeridos
            );

            sort($idsRequeridos, SORT_NUMERIC);

            $detallesPorIndicador = [];

            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $idIndicador = (int) $detalle['id_indicador'];

                if (isset($detallesPorIndicador[$idIndicador])) {
                    throw new DomainException(
                        "El indicador {$idIndicador} está duplicado."
                    );
                }

                $detallesPorIndicador[$idIndicador] = $detalle;
            }

            $idsDetalles = array_keys($detallesPorIndicador);
            sort($idsDetalles, SORT_NUMERIC);

            if ($idsDetalles !== $idsRequeridos) {
                throw new DomainException(
                    'El consolidado debe contener exactamente los 19 indicadores requeridos.'
                );
            }

            foreach ($idsRequeridos as $idIndicador) {
                $detalle = $detallesPorIndicador[$idIndicador];

                if (
                    $detalle['capellan_calculado'] === null
                    || $detalle['voluntario_calculado'] === null
                ) {
                    throw new DomainException(
                        "El indicador {$idIndicador} no tiene sus valores calculados."
                    );
                }
            }

            // Sección 21: no se envía un consolidado si los informes revisados
            // cambiaron después de generarlo.
            $this->exigirConsolidadoActualizado(
                (int) $informe['id_periodo'],
                $idUsuarioActual,
                $detallesPorIndicador
            );

            // Cambiar de BORRADOR a ENVIADO usando el método existente.
            if (!$this->informes->marcarComoEnviado($idInforme)) {
                throw new DomainException(
                    'No se pudo enviar el consolidado. Verifica su estado.'
                );
            }

            $accion = 'ENVIAR_CONSOLIDADO_ESTADAL';

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuarioActual,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: $accion,
                estadoAnterior: 'BORRADOR',
                estadoNuevo: 'ENVIADO',
                observacion: 'La Coordinación Estadal envió el Informe 1 consolidado.'
            );

            $this->auditoria->registrar(
                idUsuario: $idUsuarioActual,
                accion: $accion,
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: [
                    'estado_informe' => 'BORRADOR',
                ],
                valorNuevo: [
                    'estado_informe' => 'ENVIADO',
                ],
                detalle: sprintf(
                    'Envío del consolidado estadal del Informe 1 #%d.',
                    $idInforme
                )
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }

    /**
     * Guarda los valores finales nacionales de los 22 indicadores.
     * No modifica los valores calculados.
     */
    public function guardarValoresFinalesNacional(
        int $idInforme,
        int $idUsuarioActual,
        array $valores
    ): void {
        // Se conserva el método para que una petición directa a la ruta antigua
        // no pueda alterar los acumulados nacionales. Los totales nacionales
        // son siempre los valores calculados a partir de informes regionales
        // previamente revisados.
        throw new DomainException(
            'La consolidación nacional es de solo lectura. Los valores se calculan a partir de las regiones revisadas y no admiten edición en este nivel.'
        );
    }

    /**
     * Finaliza y envía la consolidación nacional.
     */
    public function enviarConsolidacionNacional(
        int $idInforme,
        int $idUsuarioActual
    ): void {
        if ($idInforme < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe o del usuario no es válido.'
            );
        }

        if ($this->conexion->inTransaction()) {
            throw new \RuntimeException(
                'Ya existe una transacción activa en esta conexión.'
            );
        }

        $this->conexion->beginTransaction();

        try {
            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if (
                $asignacion === null
                || !$asignacion->esActiva()
                || $asignacion->idRol !== 2
                || $asignacion->idRegion !== null
                || $asignacion->idEstado !== null
            ) {
                throw new DomainException(
                    'Solo la Coordinación Nacional puede finalizar la consolidación.'
                );
            }

            $consulta = $this->conexion->prepare("
            SELECT estado_informe
            FROM informes
            WHERE id_informe = :id_informe
            FOR UPDATE
        ");

            $consulta->execute(['id_informe' => $idInforme]);

            if ($consulta->fetchColumn() !== 'BORRADOR') {
                throw new DomainException(
                    'El informe nacional ya fue finalizado o no está en BORRADOR.'
                );
            }

            $informe = $this->informes->buscarPorId($idInforme);

            if (
                $informe === null
                || (int) ($informe['id_tipo_informe'] ?? 0) !== 1
                || (int) ($informe['tipo_informe_activo'] ?? 0) !== 1
                || (int) ($informe['id_usuario_creador'] ?? 0) !== $idUsuarioActual
                || (int) ($informe['id_asignacion_creador'] ?? 0)
                !== $asignacion->idAsignacion
            ) {
                throw new DomainException(
                    'El informe no pertenece a tu asignación nacional activa.'
                );
            }

            $this->reglasPeriodo->validarPeriodoParaInforme(
                (int) $informe['id_periodo'],
                $asignacion->idRol
            );

            $disponibilidad = (new DisponibilidadConsolidacionService(
                $this->conexion
            ))->evaluar(
                    1,
                    (int) $informe['id_periodo'],
                    $idUsuarioActual
                );

            if (
                !($disponibilidad['disponible'] ?? false)
                || (int) ($disponibilidad['rol_destino'] ?? 0) !== 2
                || (int) ($disponibilidad['rol_origen'] ?? 0) !== 3
            ) {
                throw new DomainException(
                    'No se puede finalizar la consolidación: '
                    . ($disponibilidad['mensaje'] ?? 'la disponibilidad no está confirmada.')
                );
            }

            $idsOrigenEsperados = [];

            foreach ($disponibilidad['participantes'] ?? [] as $participante) {
                if (
                    ($participante['estado_informe'] ?? null) !== 'ENVIADO'
                    || (int) ($participante['id_informe'] ?? 0) < 1
                ) {
                    throw new DomainException(
                        'Todos los informes regionales requeridos deben estar enviados.'
                    );
                }

                $idsOrigenEsperados[] = (int) $participante['id_informe'];
            }

            $idsOrigenEsperados = array_values(
                array_unique($idsOrigenEsperados)
            );
            sort($idsOrigenEsperados, SORT_NUMERIC);

            if ($idsOrigenEsperados === []) {
                throw new DomainException(
                    'No hay informes regionales para finalizar esta consolidación.'
                );
            }

            $consulta = $this->conexion->prepare("
            SELECT id_informe_origen
            FROM relaciones_informes
            WHERE id_informe_destino = :id_destino
              AND tipo_relacion = 'CONSOLIDACION'
            ORDER BY id_informe_origen
            FOR UPDATE
        ");

            $consulta->execute(['id_destino' => $idInforme]);

            $idsRelacionados = array_map(
                'intval',
                $consulta->fetchAll(PDO::FETCH_COLUMN)
            );

            sort($idsRelacionados, SORT_NUMERIC);

            if ($idsRelacionados !== $idsOrigenEsperados) {
                throw new DomainException(
                    'Las relaciones del informe nacional no coinciden con todos los informes regionales enviados.'
                );
            }

            // Bloquear y verificar cada revisión de origen. La asignación nacional
            // debe haber revisado los informes regionales antes de consolidarlos.
            $this->exigirRevisionesJerarquicas(
                $idsOrigenEsperados,
                $asignacion->idAsignacion,
                'nacional'
            );

            $catalogo = array_values(array_filter(
                $this->indicadores->listarDisponiblesParaRol(3),
                static fn(array $indicador): bool =>
                    (int) ($indicador['activo'] ?? 0) === 1
                    && in_array(
                        strtoupper(trim(
                            (string) ($indicador['nivel_desde'] ?? '')
                        )),
                        ['SUBCOORDINADOR', 'REGIONAL'],
                        true
                    )
            ));

            $idsEsperados = array_map(
                static fn(array $indicador): int =>
                    (int) $indicador['id_indicador'],
                $catalogo
            );

            sort($idsEsperados, SORT_NUMERIC);

            if (count($idsEsperados) !== 22) {
                throw new DomainException(
                    'El catálogo debe contener 22 indicadores activos.'
                );
            }

            $detalles = [];

            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $detalles[(int) $detalle['id_indicador']] = $detalle;
            }

            $idsGuardados = array_keys($detalles);
            sort($idsGuardados, SORT_NUMERIC);

            if ($idsGuardados !== $idsEsperados) {
                throw new DomainException(
                    'El informe nacional debe contener los 22 indicadores.'
                );
            }

            // Verifica que los valores calculados del borrador sigan reflejando
            // las revisiones regionales actuales. El consolidado nacional no puede
            // establecer valores diferentes de los acumulados calculados.
            $preparacionActual = (new ConsolidacionInforme1Service($this->conexion))
                ->prepararConsolidacionNacional(
                    1,
                    (int) $informe['id_periodo'],
                    $idUsuarioActual
                );
            $this->exigirCalculosCoincidentes(
                $preparacionActual['valores_calculados'] ?? [],
                $detalles,
                'Los informes regionales o sus revisiones cambiaron después de generar este consolidado nacional. '
                . 'Vuelve a generarlo desde Gestión de informes antes de enviarlo.'
            );

            // Compatibilidad con borradores creados cuando el sistema permitía
            // modificar finales nacionales: sincroniza esos campos internos con
            // los cálculos vigentes. Ninguna entrada del formulario decide estos
            // valores. Esta operación ocurre dentro de la transacción de envío.
            $detallesAntesSincronizar = $detalles;
            $sincronizarFinales = $this->conexion->prepare("
                UPDATE detalle_informe_1
                SET capellan_final = capellan_calculado,
                    voluntario_final = voluntario_calculado
                WHERE id_informe = :id_informe
                  AND capellan_calculado IS NOT NULL
                  AND voluntario_calculado IS NOT NULL
            ");
            $sincronizarFinales->execute(['id_informe' => $idInforme]);

            $detalles = [];
            foreach ($this->detalles->listarPorInforme($idInforme) as $detalle) {
                $detalles[(int) $detalle['id_indicador']] = $detalle;
            }

            foreach ($idsEsperados as $idIndicador) {
                $detalle = $detalles[$idIndicador] ?? null;
                $anterior = $detallesAntesSincronizar[$idIndicador] ?? null;

                if ($detalle === null || $anterior === null) {
                    throw new DomainException(
                        "No se pudo verificar el indicador {$idIndicador} en el consolidado nacional."
                    );
                }

                foreach (['capellan_calculado', 'voluntario_calculado', 'capellan_final', 'voluntario_final'] as $campo) {
                    if (!isset($detalle[$campo]) || !is_numeric($detalle[$campo])) {
                        throw new DomainException(
                            "El indicador {$idIndicador} tiene pendiente el campo {$campo}."
                        );
                    }
                }

                $capellanCalculado = number_format((float) $detalle['capellan_calculado'], 2, '.', '');
                $voluntarioCalculado = number_format((float) $detalle['voluntario_calculado'], 2, '.', '');
                $capellanFinal = number_format((float) $detalle['capellan_final'], 2, '.', '');
                $voluntarioFinal = number_format((float) $detalle['voluntario_final'], 2, '.', '');

                if ($capellanFinal !== $capellanCalculado || $voluntarioFinal !== $voluntarioCalculado) {
                    throw new DomainException(
                        "El indicador {$idIndicador} no coincide con el acumulado calculado nacional. Regenera el consolidado."
                    );
                }

                $finalesAnteriores = [
                    'capellan_final' => $anterior['capellan_final'] ?? null,
                    'voluntario_final' => $anterior['voluntario_final'] ?? null,
                ];
                $finalesCalculados = [
                    'capellan_final' => $detalle['capellan_final'],
                    'voluntario_final' => $detalle['voluntario_final'],
                ];

                if (
                    ($finalesAnteriores['capellan_final'] === null
                        || !is_numeric($finalesAnteriores['capellan_final'])
                        || number_format((float) $finalesAnteriores['capellan_final'], 2, '.', '') !== $capellanFinal)
                    || ($finalesAnteriores['voluntario_final'] === null
                        || !is_numeric($finalesAnteriores['voluntario_final'])
                        || number_format((float) $finalesAnteriores['voluntario_final'], 2, '.', '') !== $voluntarioFinal)
                ) {
                    $this->auditoria->registrar(
                        idUsuario: $idUsuarioActual,
                        accion: 'SINCRONIZAR_FINALES_NACIONAL',
                        tablaAfectada: 'detalle_informe_1',
                        idRegistroAfectado: (int) $detalle['id_detalle'],
                        valorAnterior: $finalesAnteriores,
                        valorNuevo: $finalesCalculados,
                        detalle: sprintf(
                            'Sincronización automática de los valores finales con los acumulados calculados nacionales del informe #%d, indicador #%d.',
                            $idInforme,
                            $idIndicador
                        )
                    );
                }
            }

            if (!$this->informes->marcarComoEnviado($idInforme)) {
                throw new DomainException(
                    'No se pudo finalizar el informe nacional.'
                );
            }

            $accion = 'ENVIAR_CONSOLIDADO_NACIONAL';

            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuarioActual,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: $accion,
                estadoAnterior: 'BORRADOR',
                estadoNuevo: 'ENVIADO',
                observacion: 'La Coordinación Nacional finalizó y envió el Informe 1.'
            );

            $this->auditoria->registrar(
                idUsuario: $idUsuarioActual,
                accion: $accion,
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: ['estado_informe' => 'BORRADOR'],
                valorNuevo: ['estado_informe' => 'ENVIADO'],
                detalle: sprintf(
                    'Finalización de la consolidación nacional del Informe 1 #%d.',
                    $idInforme
                )
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }

    /**
     * Envía un Informe 1 inicial creado por una subcoordinación.
     *
     * Comprueba que todos los indicadores activos de ese nivel
     * tengan valores guardados antes de cambiar su estado.
     */
    public function enviarInforme1(
        int $idInforme,
        int $idUsuarioActual
    ): void {
        if ($idInforme < 1 || $idUsuarioActual < 1) {
            throw new InvalidArgumentException(
                'El identificador del informe o del usuario no es válido.'
            );
        }

        try {
            $this->conexion->beginTransaction();

            $asignacion = $this->asignaciones
                ->buscarActivaPorUsuario($idUsuarioActual);

            if (
                $asignacion === null
                || !$asignacion->esActiva()
            ) {
                throw new DomainException(
                    'No tienes una asignación activa para enviar informes.'
                );
            }

            // En esta etapa habilitamos el envío inicial de subcoordinación.
            if ($asignacion->idRol !== 5) {
                throw new DomainException(
                    'Esta operación está habilitada únicamente para informes iniciales de subcoordinación.'
                );
            }

            $informe = $this->informes->buscarPorId($idInforme);

            if ($informe === null) {
                throw new DomainException(
                    'El informe seleccionado no existe.'
                );
            }

            if ((int) $informe['id_tipo_informe'] !== 1) {
                throw new DomainException(
                    'Este proceso de envío corresponde al Informe 1.'
                );
            }

            if (
                (int) $informe['id_usuario_creador'] !== $idUsuarioActual
                || (int) $informe['id_asignacion_creador']
                !== $asignacion->idAsignacion
            ) {
                throw new DomainException(
                    'Solo puedes enviar un informe creado desde tu asignación activa.'
                );
            }

            if ((int) $informe['tipo_informe_activo'] !== 1) {
                throw new DomainException(
                    'Este tipo de informe está inactivo.'
                );
            }

            if ($informe['estado_informe'] !== 'BORRADOR') {
                throw new DomainException(
                    'El informe ya fue enviado o no se encuentra en estado BORRADOR.'
                );
            }

            // Verificar que el período esté abierto y la fecha límite vigente.
            $this->reglasPeriodo->validarPeriodoParaInforme(
                (int) $informe['id_periodo'],
                $asignacion->idRol
            );

            // Obtener todos los indicadores activos que debe completar
            // una subcoordinación.
            $indicadoresRequeridos = array_values(array_filter(
                $this->indicadores->listarDisponiblesParaRol(
                    $asignacion->idRol
                ),
                static fn(array $indicador): bool =>
                    strtoupper(trim(
                        (string) ($indicador['nivel_desde'] ?? '')
                    )) === 'SUBCOORDINADOR'
                    && (int) ($indicador['activo'] ?? 0) === 1
            ));

            if ($indicadoresRequeridos === []) {
                throw new DomainException(
                    'No hay indicadores activos configurados para la subcoordinación.'
                );
            }

            // Comprobar los valores guardados en la base de datos,
            // no confiar únicamente en los campos enviados por el navegador.
            $detallesPorIndicador = [];

            foreach (
                $this->detalles->listarPorInforme($idInforme)
                as $detalle
            ) {
                $detallesPorIndicador[
                    (int) $detalle['id_indicador']
                ] = $detalle;
            }

            $pendientes = [];

            foreach ($indicadoresRequeridos as $indicador) {
                $idIndicador = (int) $indicador['id_indicador'];
                $detalle = $detallesPorIndicador[$idIndicador] ?? null;

                $capellanCompleto = (
                    $detalle !== null
                    && isset($detalle['capellan'])
                    && trim((string) $detalle['capellan']) !== ''
                );

                $voluntarioCompleto = (
                    $detalle !== null
                    && isset($detalle['voluntario'])
                    && trim((string) $detalle['voluntario']) !== ''
                );

                if (!$capellanCompleto || !$voluntarioCompleto) {
                    $pendientes[] = (string) $indicador['nombre'];
                }
            }

            if ($pendientes !== []) {
                $totalPendientes = count($pendientes);
                $totalRequeridos = count($indicadoresRequeridos);

                $nombresPendientes = implode(
                    ', ',
                    array_slice($pendientes, 0, 5)
                );

                if ($totalPendientes > 5) {
                    $nombresPendientes .= ', entre otros';
                }

                throw new DomainException(sprintf(
                    'No puedes enviar el informe. Faltan %d de %d indicadores requeridos: %s.',
                    $totalPendientes,
                    $totalRequeridos,
                    $nombresPendientes
                ));
            }

            // Cambio condicional para impedir un segundo envío.
            if (!$this->informes->marcarComoEnviado($idInforme)) {
                throw new DomainException(
                    'No fue posible enviar el informe. Verifica su estado e inténtalo nuevamente.'
                );
            }

            // Registrar el movimiento del informe.
            $this->movimientos->registrar(
                idInforme: $idInforme,
                idUsuario: $idUsuarioActual,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'ENVIAR_INFORME',
                estadoAnterior: 'BORRADOR',
                estadoNuevo: 'ENVIADO',
                observacion: 'La subcoordinación envió el Informe 1.'
            );

            // Registrar el cambio de estado en la auditoría.
            $this->auditoria->registrar(
                idUsuario: $idUsuarioActual,
                accion: 'ENVIAR_INFORME',
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInforme,
                valorAnterior: [
                    'estado_informe' => 'BORRADOR',
                ],
                valorNuevo: [
                    'estado_informe' => 'ENVIADO',
                ],
                detalle: sprintf(
                    'Envío del Informe 1 #%d por la subcoordinación.',
                    $idInforme
                )
            );

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }

}
