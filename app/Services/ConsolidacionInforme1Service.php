<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\DetalleInforme1Repository;
use App\Repositories\IndicadorInforme1Repository;
use App\Repositories\RevisionInforme1Repository;

use DomainException;

use InvalidArgumentException;

use RuntimeException;

use PDO;

use Throwable;

final class ConsolidacionInforme1Service

{

    private DisponibilidadConsolidacionService $disponibilidad;

    private AsignacionUsuarioRepository $asignaciones;

    private DetalleInforme1Repository $detalles;
    private IndicadorInforme1Repository $indicadores;

    private RevisionInforme1Repository $revisiones;

    public function __construct(

        private PDO $conexion

    ) {

        $this->disponibilidad =

            new DisponibilidadConsolidacionService($conexion);

        $this->asignaciones = new AsignacionUsuarioRepository($conexion);

        $this->detalles =
            new DetalleInforme1Repository($conexion);

        $this->indicadores = new IndicadorInforme1Repository($conexion);

        $this->revisiones = new RevisionInforme1Repository($conexion);
    }

    /**

     * Prepara la consolidación estadal del Informe 1.

     *

     * No escribe en la base de datos.

     * Solo calcula y devuelve los valores que se consolidarían.

     */

    public function prepararConsolidacionEstadal(

        int $idTipoInforme,

        int $idPeriodo,

        int $idUsuario

    ): array {

        if (

            $idTipoInforme < 1

            || $idPeriodo < 1

            || $idUsuario < 1

        ) {

            throw new InvalidArgumentException(

                'Los identificadores deben ser válidos.'

            );

        }

        $disponibilidad = $this->disponibilidad->evaluar(

            $idTipoInforme,

            $idPeriodo,

            $idUsuario

        );

        if (!$disponibilidad['disponible']) {

            throw new DomainException(

                $disponibilidad['mensaje']

            );

        }

        // Este método prepara exclusivamente el nivel estadal.

        if (

            (int) $disponibilidad['rol_destino'] !== 4

            || (int) $disponibilidad['rol_origen'] !== 5

        ) {

            throw new DomainException(

                'La operación requiere una coordinación estadal '

                . 'y sus informes de origen deben corresponder '

                . 'a subcoordinadores.'

            );

        }

        $participantes = $disponibilidad['participantes'];

        if ($participantes === []) {

            throw new DomainException(

                'No existen informes de origen para consolidar.'

            );

        }

        $totales = [];

        $indicadoresEsperados = null;

        $idsInformesOrigen = [];

        foreach ($participantes as $participante) {

            if (

                ($participante['estado_informe'] ?? null)

                !== 'ENVIADO'

            ) {

                throw new DomainException(

                    'Todos los informes de origen deben estar enviados.'

                );

            }

            $idInformeOrigen = (int) (

                $participante['id_informe'] ?? 0

            );

            if ($idInformeOrigen < 1) {

                throw new RuntimeException(

                    'Un participante no tiene un informe válido '

                    . 'para consolidar.'

                );

            }

            $idsInformesOrigen[] = $idInformeOrigen;

            $detalles = $this->detalles->listarPorInforme(

                $idInformeOrigen

            );

            if ($detalles === []) {

                throw new DomainException(

                    sprintf(

                        'El informe %d no contiene detalles '

                        . 'para consolidar.',

                        $idInformeOrigen

                    )

                );

            }

            // Sección 21: se consolidan los valores REVISADOS por la Coordinación Estadal,
            // no los originales del subcoordinador.
            $detalles = $this->aplicarRevisionEstadal(
                $idInformeOrigen,
                $detalles
            );

            $idsIndicadoresActuales = [];

            foreach ($detalles as $detalle) {

                $idIndicador = (int) $detalle['id_indicador'];

                if ($idIndicador < 1) {

                    throw new RuntimeException(

                        'Se encontró un indicador inválido.'

                    );

                }

                if (isset($idsIndicadoresActuales[$idIndicador])) {

                    throw new DomainException(

                        sprintf(

                            'El informe %d contiene indicadores duplicados.',

                            $idInformeOrigen

                        )

                    );

                }

                $idsIndicadoresActuales[$idIndicador] = true;

                $capellan = $this->obtenerValorEfectivo(

                    $detalle,

                    'capellan'

                );

                $voluntario = $this->obtenerValorEfectivo(

                    $detalle,

                    'voluntario'

                );

                $capellanCentavos = $this->aCentavos(

                    $capellan,

                    'Capellanes'

                );

                $voluntarioCentavos = $this->aCentavos(

                    $voluntario,

                    'Voluntarios'

                );

                if (!isset($totales[$idIndicador])) {

                    $totales[$idIndicador] = [

                        'id_indicador' => $idIndicador,

                        'nombre' => $detalle['nombre'],

                        'orden' => (int) $detalle['orden'],

                        'capellan_centavos' => 0,

                        'voluntario_centavos' => 0,

                    ];

                }

                $totales[$idIndicador]['capellan_centavos']

                    += $capellanCentavos;

                $totales[$idIndicador]['voluntario_centavos']

                    += $voluntarioCentavos;

            }

            $idsActuales = array_keys($idsIndicadoresActuales);

            sort($idsActuales, SORT_NUMERIC);

            if ($indicadoresEsperados === null) {

                $indicadoresEsperados = $idsActuales;

            } elseif ($indicadoresEsperados !== $idsActuales) {

                throw new DomainException(

                    'Los informes de origen no contienen '

                    . 'el mismo conjunto de indicadores.'

                );

            }

        }

        usort(

            $totales,

            static fn(array $a, array $b): int =>

                $a['orden'] <=> $b['orden']

        );

        $valoresCalculados = [];

        foreach ($totales as $total) {

            $valoresCalculados[] = [

                'id_indicador' => $total['id_indicador'],

                'nombre' => $total['nombre'],

                'capellan_calculado' => $this->formatearCentavos(

                    $total['capellan_centavos']

                ),

                'voluntario_calculado' => $this->formatearCentavos(

                    $total['voluntario_centavos']

                ),

            ];

        }

        return [

            'disponible' => true,

            'modo' => 'PREVISUALIZACION',

            'id_tipo_informe' => $idTipoInforme,

            'id_periodo' => $idPeriodo,

            'rol_destino' => 4,

            'rol_origen' => 5,

            'total_informes_origen' => count($idsInformesOrigen),

            'ids_informes_origen' => $idsInformesOrigen,

            'total_indicadores' => count($valoresCalculados),

            'valores_calculados' => $valoresCalculados,

            'mensaje' => 'La preparación de la consolidación '

                . 'estadal finalizó correctamente. '

                . 'No se guardaron cambios en la base de datos.',

        ];

    }

    /**

     * Prepara la consolidación regional del Informe 1.

     *

     * Suma los 19 indicadores de los informes estadales enviados.

     * Usa el valor FINAL cuando existe y el CALCULADO como respaldo.

     *

     * Esta operación es de solo lectura.

     */

    public function prepararConsolidacionRegional(

        int $idTipoInforme,

        int $idPeriodo,

        int $idUsuario

    ): array {

        if (

            $idTipoInforme < 1

            || $idPeriodo < 1

            || $idUsuario < 1

        ) {

            throw new InvalidArgumentException(

                'Los identificadores deben ser válidos.'

            );

        }

        $disponibilidad = $this->disponibilidad->evaluar(

            $idTipoInforme,

            $idPeriodo,

            $idUsuario

        );

        if (!$disponibilidad['disponible']) {

            throw new DomainException(

                $disponibilidad['mensaje']

            );

        }

        if (

            (int) ($disponibilidad['rol_destino'] ?? 0) !== 3

            || (int) ($disponibilidad['rol_origen'] ?? 0) !== 4

        ) {

            throw new DomainException(

                'La operación requiere una Coordinación Regional '

                . 'y sus informes de origen deben corresponder '

                . 'a coordinaciones estadales.'

            );

        }

        $participantes = $disponibilidad['participantes'] ?? [];

        if ($participantes === []) {

            throw new DomainException(

                'No hay informes estadales para consolidar.'

            );

        }

        /*

         * Consultar el catálogo de los 19 indicadores originales.

         */

        $consulta = $this->conexion->query("

        SELECT id_indicador, nombre, orden

        FROM indicadores_informe_1

        WHERE activo = 1

          AND nivel_desde = 'SUBCOORDINADOR'

        ORDER BY orden ASC, id_indicador ASC

    ");

        $catalogoBase = $consulta->fetchAll(PDO::FETCH_ASSOC);

        if (count($catalogoBase) !== 19) {

            throw new DomainException(

                'Se esperaban exactamente 19 indicadores activos '

                . 'de subcoordinación para consolidar regionalmente.'

            );

        }

        $idsEsperados = array_map(

            static fn(array $indicador): int =>

                (int) $indicador['id_indicador'],

            $catalogoBase

        );

        sort($idsEsperados, SORT_NUMERIC);

        $totales = [];

        foreach ($catalogoBase as $indicador) {

            $idIndicador = (int) $indicador['id_indicador'];

            $totales[$idIndicador] = [

                'id_indicador' => $idIndicador,

                'nombre' => $indicador['nombre'],

                'orden' => (int) $indicador['orden'],

                'capellan_centavos' => 0,

                'voluntario_centavos' => 0,

            ];

        }

        $idsInformesOrigen = [];

        foreach ($participantes as $participante) {

            if (

                ($participante['estado_informe'] ?? null) !== 'ENVIADO'

            ) {

                throw new DomainException(

                    'Todos los informes estadales de origen deben estar enviados.'

                );

            }

            $idInformeOrigen = (int) (

                $participante['id_informe'] ?? 0

            );

            if ($idInformeOrigen < 1) {

                throw new DomainException(

                    'Una coordinación estadal no tiene un informe válido '

                    . 'para el período solicitado.'

                );

            }

            $idsInformesOrigen[] = $idInformeOrigen;

            $detalles = $this->detalles->listarPorInforme(

                $idInformeOrigen

            );

            // La Coordinación Regional solo consolida el valor recibido después de revisar
            // individualmente el informe estadal de origen.
            $detalles = $this->aplicarRevisionNivelSuperior(
                $idInformeOrigen,
                $detalles,
                $idUsuario,
                3
            );

            $detallesPorIndicador = [];

            foreach ($detalles as $detalle) {

                $idIndicador = (int) $detalle['id_indicador'];

                if (isset($detallesPorIndicador[$idIndicador])) {

                    throw new DomainException(

                        sprintf(

                            'El informe estadal %d contiene indicadores duplicados.',

                            $idInformeOrigen

                        )

                    );

                }

                $detallesPorIndicador[$idIndicador] = $detalle;

            }

            $idsActuales = array_map(

                'intval',

                array_keys($detallesPorIndicador)

            );

            sort($idsActuales, SORT_NUMERIC);

            if ($idsActuales !== $idsEsperados) {

                throw new DomainException(

                    sprintf(

                        'El informe estadal %d no contiene exactamente '

                        . 'los 19 indicadores requeridos.',

                        $idInformeOrigen

                    )

                );

            }

            foreach ($idsEsperados as $idIndicador) {

                $detalle = $detallesPorIndicador[$idIndicador];

                // Prioridad: valor final; si no existe, valor calculado.

                $capellanEfectivo = $this->obtenerValorConsolidadoRegional(

                    $detalle,

                    'capellan'

                );

                $voluntarioEfectivo = $this->obtenerValorConsolidadoRegional(

                    $detalle,

                    'voluntario'

                );

                $totales[$idIndicador]['capellan_centavos']

                    += $this->aCentavos(

                        $capellanEfectivo,

                        'Capellanes'

                    );

                $totales[$idIndicador]['voluntario_centavos']

                    += $this->aCentavos(

                        $voluntarioEfectivo,

                        'Voluntarios'

                    );

            }

        }

        /*

         * Preparar los resultados de los 19 indicadores heredados.

         */

        $valoresCalculados = [];

        foreach ($totales as $total) {

            $valoresCalculados[] = [

                'id_indicador' => $total['id_indicador'],

                'nombre' => $total['nombre'],

                'capellan_calculado' => $this->formatearCentavos(

                    $total['capellan_centavos']

                ),

                'voluntario_calculado' => $this->formatearCentavos(

                    $total['voluntario_centavos']

                ),

            ];

        }

        /*

         * Obtener los tres indicadores adicionales del nivel regional.

         */

        $consultaRegional = $this->conexion->query("

        SELECT id_indicador, nombre, orden

        FROM indicadores_informe_1

        WHERE activo = 1

          AND nivel_desde = 'REGIONAL'

        ORDER BY orden ASC, id_indicador ASC

    ");

        $indicadoresRegionales = $consultaRegional->fetchAll(

            PDO::FETCH_ASSOC

        );

        if (count($indicadoresRegionales) !== 3) {

            throw new DomainException(

                'Se esperaban exactamente tres indicadores adicionales '

                . 'activos para la Coordinación Regional.'

            );

        }

        return [

            'disponible' => true,

            'modo' => 'PREVISUALIZACION_REGIONAL',

            'id_tipo_informe' => $idTipoInforme,

            'id_periodo' => $idPeriodo,

            'rol_destino' => 3,

            'rol_origen' => 4,

            'total_informes_origen' => count($idsInformesOrigen),

            'ids_informes_origen' => $idsInformesOrigen,

            'total_indicadores_consolidados' => count($valoresCalculados),

            'total_indicadores_regionales' => count($indicadoresRegionales),

            'valores_calculados' => $valoresCalculados,

            'indicadores_regionales_adicionales' => $indicadoresRegionales,

            'mensaje' =>

                'La previsualización regional terminó correctamente. '

                . 'Se utilizaron los valores finales disponibles y, '

                . 'en su ausencia, los valores calculados. '

                . 'No se guardaron cambios en la base de datos.',

        ];

    }

    /**

     * Guarda la consolidación regional del Informe 1.

     *

     * Conserva los valores originales y finales existentes.

     * Actualiza los 19 indicadores calculados y garantiza

     * que existan los tres indicadores propios del nivel regional.

     */

    public function consolidarRegional(

        int $idTipoInforme,

        int $idPeriodo,

        int $idUsuario

    ): array {

        if (

            $idTipoInforme < 1

            || $idPeriodo < 1

            || $idUsuario < 1

        ) {

            throw new InvalidArgumentException(

                'Los identificadores deben ser válidos.'

            );

        }

        if ($this->conexion->inTransaction()) {

            throw new RuntimeException(

                'Ya existe una transacción activa en esta conexión.'

            );

        }

        $this->conexion->beginTransaction();

        try {

            // Recalcular la consolidación dentro de la operación.

            $preparacion = $this->prepararConsolidacionRegional(

                $idTipoInforme,

                $idPeriodo,

                $idUsuario

            );

            // Verificar y bloquear la asignación regional del usuario.

            $consulta = $this->conexion->prepare("

            SELECT id_asignacion, id_region

            FROM asignaciones_usuarios

            WHERE id_usuario = :id_usuario

              AND id_rol = 3

              AND activo = 1

            FOR UPDATE

        ");

            $consulta->execute([

                'id_usuario' => $idUsuario,

            ]);

            $asignaciones = $consulta->fetchAll(PDO::FETCH_ASSOC);

            if (count($asignaciones) !== 1) {

                throw new DomainException(

                    'El usuario debe tener exactamente una asignación regional activa.'

                );

            }

            $idAsignacion = (int) $asignaciones[0]['id_asignacion'];

            $idRegion = (int) ($asignaciones[0]['id_region'] ?? 0);

            if ($idRegion < 1) {

                throw new DomainException(

                    'La asignación regional no tiene una región válida.'

                );

            }

            $consulta = $this->conexion->prepare("

            SELECT activo

            FROM regiones

            WHERE id_region = :id_region

            LIMIT 1

        ");

            $consulta->execute([

                'id_region' => $idRegion,

            ]);

            if ((int) $consulta->fetchColumn() !== 1) {

                throw new DomainException(

                    'La región de la asignación no está activa.'

                );

            }

            // Buscar el informe regional de este tipo, período y asignación.

            $consulta = $this->conexion->prepare("

            SELECT id_informe, estado_informe

            FROM informes

            WHERE id_tipo_informe = :id_tipo

              AND id_periodo = :id_periodo

              AND id_asignacion_creador = :id_asignacion

            LIMIT 1

            FOR UPDATE

        ");

            $consulta->execute([

                'id_tipo' => $idTipoInforme,

                'id_periodo' => $idPeriodo,

                'id_asignacion' => $idAsignacion,

            ]);

            $destino = $consulta->fetch(PDO::FETCH_ASSOC);

            if ($destino === false) {

                $consulta = $this->conexion->prepare("

                INSERT INTO informes (

                    id_tipo_informe,

                    id_periodo,

                    id_asignacion_creador,

                    estado_informe

                ) VALUES (

                    :id_tipo,

                    :id_periodo,

                    :id_asignacion,

                    'BORRADOR'

                )

            ");

                $consulta->execute([

                    'id_tipo' => $idTipoInforme,

                    'id_periodo' => $idPeriodo,

                    'id_asignacion' => $idAsignacion,

                ]);

                $idInformeDestino = (int) $this->conexion->lastInsertId();

            } else {

                if ($destino['estado_informe'] !== 'BORRADOR') {

                    throw new DomainException(

                        'El informe regional ya existe y no está en BORRADOR. '

                        . 'No se modificarán sus valores.'

                    );

                }

                $idInformeDestino = (int) $destino['id_informe'];

            }

            /*

             * Verificar los informes de origen y registrar sus relaciones.

             */

            $relacionesCreadas = 0;

            foreach ($preparacion['ids_informes_origen'] as $idOrigen) {

                $idOrigen = (int) $idOrigen;

                $consulta = $this->conexion->prepare("

                SELECT estado_informe

                FROM informes

                WHERE id_informe = :id_informe

                  AND id_tipo_informe = :id_tipo

                  AND id_periodo = :id_periodo

                FOR UPDATE

            ");

                $consulta->execute([

                    'id_informe' => $idOrigen,

                    'id_tipo' => $idTipoInforme,

                    'id_periodo' => $idPeriodo,

                ]);

                if ($consulta->fetchColumn() !== 'ENVIADO') {

                    throw new DomainException(

                        sprintf(

                            'El informe estadal %d ya no está enviado.',

                            $idOrigen

                        )

                    );

                }

                $consulta = $this->conexion->prepare("

                SELECT id_informe_destino

                FROM relaciones_informes

                WHERE id_informe_origen = :id_origen

                  AND tipo_relacion = 'CONSOLIDACION'

                LIMIT 1

                FOR UPDATE

            ");

                $consulta->execute([

                    'id_origen' => $idOrigen,

                ]);

                $destinoExistente = $consulta->fetchColumn();

                if ($destinoExistente !== false) {

                    if ((int) $destinoExistente !== $idInformeDestino) {

                        throw new DomainException(

                            sprintf(

                                'El informe estadal %d ya está relacionado '

                                . 'con otro consolidado.',

                                $idOrigen

                            )

                        );

                    }

                    continue;

                }

                $consulta = $this->conexion->prepare("

                INSERT INTO relaciones_informes (

                    id_informe_origen,

                    id_informe_destino,

                    tipo_relacion

                ) VALUES (

                    :id_origen,

                    :id_destino,

                    'CONSOLIDACION'

                )

            ");

                $consulta->execute([

                    'id_origen' => $idOrigen,

                    'id_destino' => $idInformeDestino,

                ]);

                $relacionesCreadas++;

            }

            /*

             * Actualizar los valores calculados de los 19 indicadores.

             * El repositorio no modifica los valores finales existentes.

             */

            foreach ($preparacion['valores_calculados'] as $valor) {

                $this->detalles->guardarValoresCalculados(

                    $idInformeDestino,

                    (int) $valor['id_indicador'],

                    $valor['capellan_calculado'],

                    $valor['voluntario_calculado']

                );

            }

            /*

             * Inicializar los tres indicadores propios de Regional

             * únicamente si todavía no existen en el informe destino.

             *

             * Nunca sobrescribir datos regionales que ya se hayan capturado.

             */

            $detallesExistentes = $this->detalles->listarPorInforme(

                $idInformeDestino

            );

            $idsExistentes = [];

            foreach ($detallesExistentes as $detalle) {

                $idsExistentes[(int) $detalle['id_indicador']] = true;

            }

            foreach (

                $preparacion['indicadores_regionales_adicionales']

                as $indicador

            ) {

                $idIndicador = (int) $indicador['id_indicador'];

                if (!isset($idsExistentes[$idIndicador])) {

                    $this->detalles->guardarValores(

                        $idInformeDestino,

                        $idIndicador,

                        '0.00',

                        '0.00'

                    );

                }

            }

            // Verificación final: deben existir 22 indicadores distintos.

            $detallesFinales = $this->detalles->listarPorInforme(

                $idInformeDestino

            );

            $idsFinales = [];

            foreach ($detallesFinales as $detalle) {

                $idsFinales[] = (int) $detalle['id_indicador'];

            }

            sort($idsFinales, SORT_NUMERIC);

            if (

                count($idsFinales) !== 22

                || count(array_unique($idsFinales)) !== 22

            ) {

                throw new DomainException(

                    'El informe regional debe contener exactamente 22 indicadores.'

                );

            }

            $this->conexion->commit();

            return array_merge(

                $preparacion,

                [

                    'modo' => 'CONSOLIDACION_REGIONAL_GUARDADA',

                    'id_informe_destino' => $idInformeDestino,

                    'estado_informe' => 'BORRADOR',

                    'total_detalles_destino' => count($idsFinales),

                    'relaciones_creadas' => $relacionesCreadas,

                    'mensaje' =>

                        'La consolidación regional fue guardada correctamente. '

                        . 'Los 19 indicadores calculados y los tres indicadores '

                        . 'regionales están registrados. El informe permanece '

                        . 'en BORRADOR.',

                ]

            );

        } catch (Throwable $error) {

            if ($this->conexion->inTransaction()) {

                $this->conexion->rollBack();

            }

            throw $error;

        }

    }

    /**

     * Prepara los totales nacionales del Informe 1 sin guardar cambios.

     */

    public function prepararConsolidacionNacional(

        int $idTipoInforme,

        int $idPeriodo,

        int $idUsuario

    ): array {

        if (

            $idTipoInforme !== 1

            || $idPeriodo < 1

            || $idUsuario < 1

        ) {

            throw new InvalidArgumentException(

                'Los identificadores de la consolidación nacional no son válidos.'

            );

        }

        $disponibilidad = $this->disponibilidad->evaluar(

            $idTipoInforme,

            $idPeriodo,

            $idUsuario

        );

        if (

            !($disponibilidad['disponible'] ?? false)

            || (int) ($disponibilidad['rol_destino'] ?? 0) !== 2

            || (int) ($disponibilidad['rol_origen'] ?? 0) !== 3

        ) {

            throw new DomainException(

                'No se puede consolidar nacionalmente: '

                . ($disponibilidad['mensaje'] ?? 'la disponibilidad no está confirmada.')

            );

        }

        $participantes = $disponibilidad['participantes'] ?? [];

        if ($participantes === []) {

            throw new DomainException(

                'No hay informes regionales disponibles para la consolidación nacional.'

            );

        }

        // El catálogo regional contiene los 19 indicadores heredados

        // y los tres indicadores adicionales.

        $catalogo = array_values(array_filter(

            $this->indicadores->listarDisponiblesParaRol(3),

            static function (array $indicador): bool {

                return (int) ($indicador['activo'] ?? 0) === 1

                    && in_array(

                        strtoupper(trim(

                            (string) ($indicador['nivel_desde'] ?? '')

                        )),

                        ['SUBCOORDINADOR', 'REGIONAL'],

                        true

                    );

            }

        ));

        $heredados = array_values(array_filter(

            $catalogo,

            static fn(array $indicador): bool =>

                strtoupper(trim(

                    (string) ($indicador['nivel_desde'] ?? '')

                )) === 'SUBCOORDINADOR'

        ));

        $regionales = array_values(array_filter(

            $catalogo,

            static fn(array $indicador): bool =>

                strtoupper(trim(

                    (string) ($indicador['nivel_desde'] ?? '')

                )) === 'REGIONAL'

        ));

        if (

            count($heredados) !== 19

            || count($regionales) !== 3

            || count($catalogo) !== 22

        ) {

            throw new DomainException(

                'El catálogo debe contener exactamente 19 indicadores heredados y 3 regionales activos.'

            );

        }

        $idsEsperados = array_map(

            static fn(array $indicador): int =>

                (int) $indicador['id_indicador'],

            $catalogo

        );

        sort($idsEsperados, SORT_NUMERIC);

        $totales = [];

        foreach ($catalogo as $indicador) {

            $id = (int) $indicador['id_indicador'];

            $totales[$id] = [

                'id_indicador' => $id,

                'nombre' => $indicador['nombre'] ?? '',

                'capellan_centavos' => 0,

                'voluntario_centavos' => 0,

            ];

        }

        $idsInformesOrigen = [];

        foreach ($participantes as $participante) {

            $idOrigen = (int) ($participante['id_informe'] ?? 0);

            if (

                $idOrigen < 1

                || ($participante['estado_informe'] ?? null) !== 'ENVIADO'

            ) {

                throw new DomainException(

                    'Todos los informes regionales requeridos deben estar enviados.'

                );

            }

            if (in_array($idOrigen, $idsInformesOrigen, true)) {

                throw new DomainException(

                    "El informe regional {$idOrigen} aparece duplicado."

                );

            }

            $idsInformesOrigen[] = $idOrigen;

            $detallesPorIndicador = [];

            // Nacional revisa primero los 22 valores de cada informe regional.
            // La consolidación solo puede utilizar los valores revisados por esta asignación nacional.
            $detallesOrigen = $this->detalles->listarPorInforme($idOrigen);
            $detallesOrigen = $this->aplicarRevisionNivelSuperior(
                $idOrigen,
                $detallesOrigen,
                $idUsuario,
                2
            );

            foreach ($detallesOrigen as $detalle) {

                $idIndicador = (int) $detalle['id_indicador'];

                if (isset($detallesPorIndicador[$idIndicador])) {

                    throw new DomainException(

                        "El informe regional {$idOrigen} contiene un indicador duplicado."

                    );

                }

                $detallesPorIndicador[$idIndicador] = $detalle;

            }

            $idsDetalle = array_keys($detallesPorIndicador);

            sort($idsDetalle, SORT_NUMERIC);

            if ($idsDetalle !== $idsEsperados) {

                throw new DomainException(

                    "El informe regional {$idOrigen} debe contener los 22 indicadores requeridos."

                );

            }

            foreach ($catalogo as $indicador) {

                $idIndicador = (int) $indicador['id_indicador'];

                $detalle = $detallesPorIndicador[$idIndicador];

                $nivel = strtoupper(trim(

                    (string) ($indicador['nivel_desde'] ?? '')

                ));

                if ($nivel === 'SUBCOORDINADOR') {

                    // Indicadores 1–19: prioridad al valor final regional.

                    $capellan = $this->obtenerValorConsolidadoRegional(

                        $detalle,

                        'capellan'

                    );

                    $voluntario = $this->obtenerValorConsolidadoRegional(

                        $detalle,

                        'voluntario'

                    );

                } else {

                    // Indicadores 20–22: captura propia de cada región.

                    $capellan = $detalle['capellan'] ?? null;

                    $voluntario = $detalle['voluntario'] ?? null;

                }

                if (!is_numeric($capellan) || !is_numeric($voluntario)) {

                    throw new DomainException(

                        "El indicador {$idIndicador} del informe regional {$idOrigen} contiene valores inválidos."

                    );

                }

                $totales[$idIndicador]['capellan_centavos'] +=

                    $this->aCentavos($capellan, 'Capellanes');

                $totales[$idIndicador]['voluntario_centavos'] +=

                    $this->aCentavos($voluntario, 'Voluntarios');

            }

        }

        sort($idsInformesOrigen, SORT_NUMERIC);

        $valoresCalculados = [];

        foreach ($catalogo as $indicador) {

            $idIndicador = (int) $indicador['id_indicador'];

            $total = $totales[$idIndicador];

            $valoresCalculados[] = [

                'id_indicador' => $idIndicador,

                'nombre' => $total['nombre'],

                'capellan_calculado' => number_format(

                    $total['capellan_centavos'] / 100,

                    2,

                    '.',

                    ''

                ),

                'voluntario_calculado' => number_format(

                    $total['voluntario_centavos'] / 100,

                    2,

                    '.',

                    ''

                ),

            ];

        }

        return [

            'disponible' => true,

            'modo' => 'PREVISUALIZACION_NACIONAL',

            'id_tipo_informe' => $idTipoInforme,

            'id_periodo' => $idPeriodo,

            'rol_destino' => 2,

            'rol_origen' => 3,

            'total_informes_origen' => count($idsInformesOrigen),

            'ids_informes_origen' => $idsInformesOrigen,

            'total_indicadores_consolidados' => count($valoresCalculados),

            'valores_calculados' => $valoresCalculados,

            'participantes' => $participantes,

            'mensaje' => 'La previsualización nacional se completó correctamente.',

        ];

    }

    /**

     * Guarda los cálculos nacionales y registra las relaciones con las regiones.

     */

    public function consolidarNacional(

        int $idTipoInforme,

        int $idPeriodo,

        int $idUsuario,

        ?string $paisEquipo = null

    ): array {

        if ($paisEquipo !== null) {
            $paisEquipo = trim($paisEquipo);
            if ($paisEquipo === '') {
                $paisEquipo = null;
            }
            if ($paisEquipo !== null && mb_strlen($paisEquipo, 'UTF-8') > 100) {
                throw new InvalidArgumentException(
                    'El campo País/Equipo no puede superar los 100 caracteres.'
                );
            }
        }

        if ($this->conexion->inTransaction()) {

            throw new RuntimeException(

                'Ya existe una transacción activa en esta conexión.'

            );

        }

        $this->conexion->beginTransaction();

        try {

            $preparacion = $this->prepararConsolidacionNacional(

                $idTipoInforme,

                $idPeriodo,

                $idUsuario

            );

            // Verificar que el usuario tenga una sola asignación nacional activa.

            $consulta = $this->conexion->prepare("

            SELECT id_asignacion, id_region, id_estado

            FROM asignaciones_usuarios

            WHERE id_usuario = :id_usuario

              AND id_rol = 2

              AND activo = 1

            FOR UPDATE

        ");

            $consulta->execute([

                'id_usuario' => $idUsuario,

            ]);

            $asignaciones = $consulta->fetchAll(PDO::FETCH_ASSOC);

            if (count($asignaciones) !== 1) {

                throw new DomainException(

                    'El usuario debe tener exactamente una asignación nacional activa.'

                );

            }

            $asignacion = $asignaciones[0];

            if (

                $asignacion['id_region'] !== null

                || $asignacion['id_estado'] !== null

            ) {

                throw new DomainException(

                    'La asignación nacional no debe tener una región ni un estado específicos.'

                );

            }

            $idAsignacion = (int) $asignacion['id_asignacion'];

            // Buscar el borrador nacional existente o crear uno.

            $consulta = $this->conexion->prepare("

            SELECT id_informe, estado_informe, pais_equipo

            FROM informes

            WHERE id_tipo_informe = :id_tipo

              AND id_periodo = :id_periodo

              AND id_asignacion_creador = :id_asignacion

            LIMIT 1

            FOR UPDATE

        ");

            $consulta->execute([

                'id_tipo' => $idTipoInforme,

                'id_periodo' => $idPeriodo,

                'id_asignacion' => $idAsignacion,

            ]);

            $destino = $consulta->fetch(PDO::FETCH_ASSOC);

            $esNuevo = $destino === false;

            if ($esNuevo) {

                $consulta = $this->conexion->prepare("

                INSERT INTO informes (

                    id_tipo_informe,

                    id_periodo,

                    id_asignacion_creador,

                    estado_informe,

                    pais_equipo

                ) VALUES (

                    :id_tipo,

                    :id_periodo,

                    :id_asignacion,

                    'BORRADOR',

                    :pais_equipo

                )

            ");

                $consulta->execute([

                    'id_tipo' => $idTipoInforme,

                    'id_periodo' => $idPeriodo,

                    'id_asignacion' => $idAsignacion,
                    'pais_equipo' => $paisEquipo,

                ]);

                $idInformeDestino = (int) $this->conexion->lastInsertId();

            } else {

                if (($destino['estado_informe'] ?? '') !== 'BORRADOR') {

                    throw new DomainException(

                        'El informe nacional ya existe y no está en BORRADOR.'

                    );

                }

                $idInformeDestino = (int) $destino['id_informe'];

                // Actualizar el metadato en borradores existentes cuando se proporciona.
                // Si el campo opcional llega vacío, se conserva el valor que ya estuviera guardado.
                $paisEquipoAnterior = trim((string) ($destino['pais_equipo'] ?? ''));
                if ($paisEquipo !== null && $paisEquipo !== $paisEquipoAnterior) {
                    $actualizarPaisEquipo = $this->conexion->prepare("
                        UPDATE informes
                        SET pais_equipo = :pais_equipo
                        WHERE id_informe = :id_informe
                          AND estado_informe = 'BORRADOR'
                    ");
                    $actualizarPaisEquipo->execute([
                        'pais_equipo' => $paisEquipo,
                        'id_informe' => $idInformeDestino,
                    ]);

                    (new \App\Repositories\AuditoriaRepository($this->conexion))->registrar(
                        idUsuario: $idUsuario,
                        accion: 'ACTUALIZAR_PAIS_EQUIPO_NACIONAL',
                        tablaAfectada: 'informes',
                        idRegistroAfectado: $idInformeDestino,
                        valorAnterior: ['pais_equipo' => $paisEquipoAnterior !== '' ? $paisEquipoAnterior : null],
                        valorNuevo: ['pais_equipo' => $paisEquipo],
                        detalle: 'Actualización del campo País/Equipo del consolidado nacional en borrador.'
                    );
                }

            }

            $relacionesCreadas = 0;

            foreach ($preparacion['ids_informes_origen'] as $idOrigen) {

                $consulta = $this->conexion->prepare("

                SELECT id_tipo_informe, id_periodo, estado_informe

                FROM informes

                WHERE id_informe = :id_informe

                FOR UPDATE

            ");

                $consulta->execute([

                    'id_informe' => $idOrigen,

                ]);

                $origen = $consulta->fetch(PDO::FETCH_ASSOC);

                if (

                    $origen === false

                    || (int) $origen['id_tipo_informe'] !== $idTipoInforme

                    || (int) $origen['id_periodo'] !== $idPeriodo

                    || $origen['estado_informe'] !== 'ENVIADO'

                ) {

                    throw new DomainException(

                        "El informe regional {$idOrigen} ya no está enviado o no corresponde al período seleccionado."

                    );

                }

                $consulta = $this->conexion->prepare("

                SELECT id_informe_destino

                FROM relaciones_informes

                WHERE id_informe_origen = :id_origen

                  AND tipo_relacion = 'CONSOLIDACION'

                LIMIT 1

                FOR UPDATE

            ");

                $consulta->execute([

                    'id_origen' => $idOrigen,

                ]);

                $destinoExistente = $consulta->fetchColumn();

                if ($destinoExistente !== false) {

                    if ((int) $destinoExistente !== $idInformeDestino) {

                        throw new DomainException(

                            "El informe regional {$idOrigen} ya pertenece a otra consolidación."

                        );

                    }

                    continue;

                }

                $consulta = $this->conexion->prepare("

                INSERT INTO relaciones_informes (

                    id_informe_origen,

                    id_informe_destino,

                    tipo_relacion

                ) VALUES (

                    :id_origen,

                    :id_destino,

                    'CONSOLIDACION'

                )

            ");

                $consulta->execute([

                    'id_origen' => $idOrigen,

                    'id_destino' => $idInformeDestino,

                ]);

                $relacionesCreadas++;

            }

            // Guardar los 22 totales calculados. En el nivel nacional no hay
            // edición manual: los campos finales internos deben reflejar siempre
            // los acumulados resultantes de las regiones previamente revisadas.

            foreach ($preparacion['valores_calculados'] as $valor) {

                $this->detalles->guardarValoresCalculados(

                    $idInformeDestino,

                    (int) $valor['id_indicador'],

                    $valor['capellan_calculado'],

                    $valor['voluntario_calculado']

                );

            }

            $sincronizarFinalesNacionales = $this->conexion->prepare("
                UPDATE detalle_informe_1
                SET capellan_final = capellan_calculado,
                    voluntario_final = voluntario_calculado
                WHERE id_informe = :id_informe
                  AND capellan_calculado IS NOT NULL
                  AND voluntario_calculado IS NOT NULL
            ");
            $sincronizarFinalesNacionales->execute([
                'id_informe' => $idInformeDestino,
            ]);

            $detallesFinales = $this->detalles->listarPorInforme(

                $idInformeDestino

            );

            $idsFinales = array_map(

                static fn(array $detalle): int =>

                    (int) $detalle['id_indicador'],

                $detallesFinales

            );

            $idsEsperados = array_map(

                static fn(array $valor): int =>

                    (int) $valor['id_indicador'],

                $preparacion['valores_calculados']

            );

            sort($idsFinales, SORT_NUMERIC);

            sort($idsEsperados, SORT_NUMERIC);

            if (

                count($idsFinales) !== 22

                || count(array_unique($idsFinales)) !== 22

                || $idsFinales !== $idsEsperados

            ) {

                throw new DomainException(

                    'El informe nacional debe contener exactamente los 22 indicadores.'

                );

            }

            // Registrar la operación en el historial y la auditoría.

            $movimientos = new \App\Repositories\MovimientoInformeRepository(

                $this->conexion

            );

            $auditoria = new \App\Repositories\AuditoriaRepository(

                $this->conexion

            );

            $movimientos->registrar(

                idInforme: $idInformeDestino,

                idUsuario: $idUsuario,

                idFlujo: null,

                idUsuarioDestino: null,

                accion: 'CONSOLIDAR_NACIONAL',

                estadoAnterior: $esNuevo ? null : 'BORRADOR',

                estadoNuevo: 'BORRADOR',

                observacion: sprintf(

                    'Se consolidaron %d informes regionales y %d indicadores del Informe 1.',

                    count($preparacion['ids_informes_origen']),

                    count($preparacion['valores_calculados'])

                )

            );

            $auditoria->registrar(

                idUsuario: $idUsuario,

                accion: 'CONSOLIDAR_NACIONAL',

                tablaAfectada: 'informes',

                idRegistroAfectado: $idInformeDestino,

                valorAnterior: $esNuevo

                ? null

                : ['estado_informe' => 'BORRADOR'],

                valorNuevo: [

                    'estado_informe' => 'BORRADOR',

                    'total_indicadores' => count($idsFinales),

                    'total_informes_regionales' =>

                        count($preparacion['ids_informes_origen']),

                ],

                detalle: sprintf(

                    'Consolidación nacional del Informe 1 #%d.',

                    $idInformeDestino

                )

            );

            $this->conexion->commit();

            return array_merge(

                $preparacion,

                [

                    'modo' => 'CONSOLIDACION_NACIONAL_GUARDADA',

                    'id_informe_destino' => $idInformeDestino,

                    'estado_informe' => 'BORRADOR',

                    'relaciones_creadas' => $relacionesCreadas,

                    'total_detalles_destino' => count($idsFinales),

                    'mensaje' =>

                        'La consolidación nacional se guardó correctamente. '

                        . 'El informe permanece en BORRADOR para su revisión.',

                ]

            );

        } catch (Throwable $error) {

            if ($this->conexion->inTransaction()) {

                $this->conexion->rollBack();

            }

            throw $error;

        }

    }

    /**

     * Obtiene el valor efectivo recibido de un consolidado estadal.

     *

     * No utiliza los valores originales del subcoordinador.

     * Primero considera el valor final del estadal; después,

     * utiliza el valor calculado si el final es NULL.

     */

    private function obtenerValorConsolidadoRegional(

        array $detalle,

        string $campo

    ): string {

        if (!in_array($campo, ['capellan', 'voluntario'], true)) {

            throw new InvalidArgumentException(

                'El campo del indicador no es válido.'

            );

        }

        $campoFinal = $campo . '_final';

        $campoCalculado = $campo . '_calculado';

        if (

            array_key_exists($campoFinal, $detalle)

            && $detalle[$campoFinal] !== null

            && $detalle[$campoFinal] !== ''

        ) {

            return (string) $detalle[$campoFinal];

        }

        if (

            array_key_exists($campoCalculado, $detalle)

            && $detalle[$campoCalculado] !== null

            && $detalle[$campoCalculado] !== ''

        ) {

            return (string) $detalle[$campoCalculado];

        }

        throw new DomainException(

            sprintf(

                'El indicador no contiene un valor final ni calculado válido para %s.',

                $campo

            )

        );

    }

    /**

     * Obtiene el valor original del informe de un subcoordinador.

     *

     * La consolidación estadal suma los valores reportados.

     * No debe utilizar columnas calculadas o finales de otros niveles.

     */

    private function obtenerValorEfectivo(

        array $detalle,

        string $campo

    ): string {

        if (!in_array($campo, ['capellan', 'voluntario'], true)) {

            throw new InvalidArgumentException(

                'El campo solicitado no corresponde a un valor original válido.'

            );

        }

        if (

            !array_key_exists($campo, $detalle)

            || $detalle[$campo] === null

            || $detalle[$campo] === ''

        ) {

            throw new DomainException(

                sprintf(

                    'El indicador no contiene un valor original válido para %s.',

                    $campo

                )

            );

        }

        return (string) $detalle[$campo];

    }

    /**

     * Convierte un decimal no negativo a centavos enteros,

     * evitando sumar cantidades monetarias o decimales con float.

     */

    private function aCentavos(

        string $valor,

        string $campo

    ): int {

        $valor = trim($valor);

        if (

            !preg_match(

                '/^\d{1,13}(?:\.\d{1,2})?$/D',

                $valor

            )

        ) {

            throw new DomainException(

                sprintf(

                    'El valor de %s no es un decimal válido: %s.',

                    $campo,

                    $valor

                )

            );

        }

        $partes = explode('.', $valor, 2);

        $entero = (int) $partes[0];

        $decimal = str_pad(

            $partes[1] ?? '',

            2,

            '0'

        );

        return ($entero * 100) + (int) $decimal;

    }

    /**

     * Convierte centavos enteros al formato DECIMAL de dos posiciones.

     */

    private function formatearCentavos(int $centavos): string

    {

        return intdiv($centavos, 100)

            . '.'

            . str_pad(

                (string) ($centavos % 100),

                2,

                '0',

                STR_PAD_LEFT

            );

    }

    /**

     * Guarda la consolidación estadal del Informe 1.

     *

     * La operación:

     * - Revalida la disponibilidad.

     * - Crea el informe destino o reutiliza un borrador.

     * - Actualiza los valores calculados.

     * - Registra las relaciones con los informes de origen.

     * - Revierte todos los cambios si ocurre un error.

     */

    public function consolidarEstadal(

        int $idTipoInforme,

        int $idPeriodo,

        int $idUsuario

    ): array {

        if ($this->conexion->inTransaction()) {

            throw new RuntimeException(

                'Ya existe una transacción activa en esta conexión.'

            );

        }

        $this->conexion->beginTransaction();

        try {

            // La disponibilidad y los cálculos se vuelven a validar.

            $preparacion = $this->prepararConsolidacionEstadal(

                $idTipoInforme,

                $idPeriodo,

                $idUsuario

            );

            // Identificamos la asignación activa que será propietaria

            // del informe estadal consolidado.

            $consulta = $this->conexion->prepare("

            SELECT id_asignacion

            FROM asignaciones_usuarios

            WHERE id_usuario = :id_usuario

              AND activo = 1

            FOR UPDATE

        ");

            $consulta->execute([

                'id_usuario' => $idUsuario,

            ]);

            $asignaciones = $consulta->fetchAll(PDO::FETCH_COLUMN);

            if (count($asignaciones) !== 1) {

                throw new DomainException(

                    'El usuario debe tener exactamente una asignación activa.'

                );

            }

            $idAsignacion = (int) $asignaciones[0];

            // Buscamos el informe destino utilizando la clave única

            // existente: tipo, período y asignación creadora.

            $consulta = $this->conexion->prepare("

            SELECT id_informe, estado_informe

            FROM informes

            WHERE id_tipo_informe = :id_tipo

              AND id_periodo = :id_periodo

              AND id_asignacion_creador = :id_asignacion

            LIMIT 1

            FOR UPDATE

        ");

            $consulta->execute([

                'id_tipo' => $idTipoInforme,

                'id_periodo' => $idPeriodo,

                'id_asignacion' => $idAsignacion,

            ]);

            $destino = $consulta->fetch(PDO::FETCH_ASSOC);

            if ($destino === false) {

                // El informe comienza como borrador.

                $consulta = $this->conexion->prepare("

                INSERT INTO informes (

                    id_tipo_informe,

                    id_periodo,

                    id_asignacion_creador,

                    estado_informe

                ) VALUES (

                    :id_tipo,

                    :id_periodo,

                    :id_asignacion,

                    'BORRADOR'

                )

            ");

                $consulta->execute([

                    'id_tipo' => $idTipoInforme,

                    'id_periodo' => $idPeriodo,

                    'id_asignacion' => $idAsignacion,

                ]);

                $idInformeDestino = (int) $this->conexion->lastInsertId();

            } else {

                if ($destino['estado_informe'] !== 'BORRADOR') {

                    throw new DomainException(

                        'El informe destino ya existe y no está en estado BORRADOR. '

                        . 'No se modificarán sus valores.'

                    );

                }

                $idInformeDestino = (int) $destino['id_informe'];

            }

            $relacionesCreadas = 0;

            $tipoRelacion = 'CONSOLIDACION';

            // Verificamos cada informe de origen y registramos su relación.

            foreach ($preparacion['ids_informes_origen'] as $idOrigen) {

                $idOrigen = (int) $idOrigen;

                $consulta = $this->conexion->prepare("

                SELECT estado_informe

                FROM informes

                WHERE id_informe = :id_informe

                FOR UPDATE

            ");

                $consulta->execute([

                    'id_informe' => $idOrigen,

                ]);

                if ($consulta->fetchColumn() !== 'ENVIADO') {

                    throw new DomainException(

                        sprintf(

                            'El informe de origen %d ya no está ENVIADO. '

                            . 'La consolidación será cancelada.',

                            $idOrigen

                        )

                    );

                }

                $consulta = $this->conexion->prepare("

                SELECT id_informe_destino

                FROM relaciones_informes

                WHERE id_informe_origen = :id_origen

                  AND tipo_relacion = :tipo

                LIMIT 1

                FOR UPDATE

            ");

                $consulta->execute([

                    'id_origen' => $idOrigen,

                    'tipo' => $tipoRelacion,

                ]);

                $destinoExistente = $consulta->fetchColumn();

                if ($destinoExistente !== false) {

                    if ((int) $destinoExistente !== $idInformeDestino) {

                        throw new DomainException(

                            sprintf(

                                'El informe de origen %d ya pertenece '

                                . 'a otra consolidación del mismo tipo.',

                                $idOrigen

                            )

                        );

                    }

                    // La relación ya existe y apunta al mismo destino.

                    continue;

                }

                $consulta = $this->conexion->prepare("

                INSERT INTO relaciones_informes (

                    id_informe_origen,

                    id_informe_destino,

                    tipo_relacion

                ) VALUES (

                    :id_origen,

                    :id_destino,

                    :tipo

                )

            ");

                $consulta->execute([

                    'id_origen' => $idOrigen,

                    'id_destino' => $idInformeDestino,

                    'tipo' => $tipoRelacion,

                ]);

                $relacionesCreadas++;

            }

            // Guardamos los resultados calculados sin sobrescribir

            // los valores originales ni los valores finales.

            foreach ($preparacion['valores_calculados'] as $valor) {

                $this->detalles->guardarValoresCalculados(

                    $idInformeDestino,

                    (int) $valor['id_indicador'],

                    $valor['capellan_calculado'],

                    $valor['voluntario_calculado']

                );

            }

            // Al regenerar el consolidado, los valores finales vuelven a ser
            // los calculados (se editan revisando cada informe de origen).
            $consulta = $this->conexion->prepare("
                UPDATE detalle_informe_1
                SET capellan_final = NULL,
                    voluntario_final = NULL
                WHERE id_informe = :id_informe
            ");

            $consulta->execute([
                'id_informe' => $idInformeDestino,
            ]);

            // Bitácora del consolidado (igual que la consolidación nacional).
            $movimientos = new \App\Repositories\MovimientoInformeRepository(
                $this->conexion
            );

            $auditoria = new \App\Repositories\AuditoriaRepository(
                $this->conexion
            );

            $movimientos->registrar(
                idInforme: $idInformeDestino,
                idUsuario: $idUsuario,
                idFlujo: null,
                idUsuarioDestino: null,
                accion: 'CONSOLIDAR_ESTADAL',
                estadoAnterior: 'BORRADOR',
                estadoNuevo: 'BORRADOR',
                observacion: sprintf(
                    'Se consolidaron %d informes de subcoordinadores revisados y %d indicadores del Informe 1.',
                    count($preparacion['ids_informes_origen']),
                    count($preparacion['valores_calculados'])
                )
            );

            $auditoria->registrar(
                idUsuario: $idUsuario,
                accion: 'CONSOLIDAR_ESTADAL',
                tablaAfectada: 'informes',
                idRegistroAfectado: $idInformeDestino,
                valorAnterior: null,
                valorNuevo: [
                    'estado_informe' => 'BORRADOR',
                    'total_indicadores' => count($preparacion['valores_calculados']),
                    'total_informes_subcoordinadores' => count($preparacion['ids_informes_origen']),
                    'relaciones_creadas' => $relacionesCreadas,
                ],
                detalle: sprintf(
                    'Consolidación estadal del Informe 1 #%d con valores revisados.',
                    $idInformeDestino
                )
            );

            $this->conexion->commit();

            return array_merge(

                $preparacion,

                [

                    'modo' => 'CONSOLIDACION_GUARDADA',

                    'id_informe_destino' => $idInformeDestino,

                    'estado_informe' => 'BORRADOR',

                    'relaciones_creadas' => $relacionesCreadas,

                    'mensaje' =>

                        'La consolidación estadal fue guardada correctamente. '

                        . 'El informe permanece en estado BORRADOR.',

                ]

            );

        } catch (Throwable $error) {

            if ($this->conexion->inTransaction()) {

                $this->conexion->rollBack();

            }

            throw $error;

        }

    }

    /**
     * Aplica una revisión jerárquica previa a la consolidación del siguiente nivel.
     * Rol revisor 3 revisa un informe estadal con 19 indicadores; rol 2 revisa
     * un informe regional con 22. Los datos originales de detalle_informe_1 no se escriben.
     *
     * @param list<array<string,mixed>> $detalles
     * @return list<array<string,mixed>>
     */
    private function aplicarRevisionNivelSuperior(
        int $idInformeOrigen,
        array $detalles,
        int $idUsuarioActual,
        int $rolRevisor
    ): array {
        if (!in_array($rolRevisor, [2, 3], true)) {
            throw new InvalidArgumentException('El rol que revisa la consolidación no es válido.');
        }

        $asignacion = $this->asignaciones->buscarActivaPorUsuario($idUsuarioActual);
        if (
            $asignacion === null
            || !$asignacion->esActiva()
            || $asignacion->idRol !== $rolRevisor
        ) {
            throw new DomainException('No se pudo confirmar la asignación activa del revisor de la consolidación.');
        }

        $bloquearRevision = $this->conexion->inTransaction();
        $revision = $this->revisiones->buscarRevisionPorOrigen(
            $idInformeOrigen,
            $bloquearRevision
        );
        if ($revision === null || ($revision['estado_revision'] ?? '') !== 'REVISADO') {
            $nivel = $rolRevisor === 3 ? 'regional' : 'nacional';
            throw new DomainException(sprintf(
                'El informe de origen #%d todavía no ha sido revisado y marcado como REVISADO por la Coordinación %s.',
                $idInformeOrigen,
                $nivel
            ));
        }
        if ((int) $revision['id_asignacion_revisor'] !== $asignacion->idAsignacion) {
            throw new DomainException(sprintf(
                'La revisión del informe #%d no pertenece a la asignación que está realizando la consolidación.',
                $idInformeOrigen
            ));
        }

        $revisionDetalles = $this->revisiones->listarDetalles((int) $revision['id_revision']);
        $porIndicador = [];
        foreach ($revisionDetalles as $fila) {
            $idIndicador = (int) $fila['id_indicador'];
            if (isset($porIndicador[$idIndicador])) {
                throw new DomainException(sprintf(
                    'La revisión del informe #%d contiene indicadores duplicados.',
                    $idInformeOrigen
                ));
            }
            $porIndicador[$idIndicador] = $fila;
        }

        $idsOrigen = array_map(static fn(array $fila): int => (int) $fila['id_indicador'], $detalles);
        $idsRevision = array_keys($porIndicador);
        sort($idsOrigen, SORT_NUMERIC);
        sort($idsRevision, SORT_NUMERIC);
        $cantidadEsperada = $rolRevisor === 3 ? 19 : 22;
        if (
            count($idsOrigen) !== $cantidadEsperada
            || count($idsRevision) !== $cantidadEsperada
            || $idsOrigen !== $idsRevision
        ) {
            throw new DomainException(sprintf(
                'La revisión del informe #%d no coincide exactamente con los %d indicadores esperados.',
                $idInformeOrigen,
                $cantidadEsperada
            ));
        }

        foreach ($detalles as $indice => $detalle) {
            $idIndicador = (int) $detalle['id_indicador'];
            $revisado = $porIndicador[$idIndicador];
            $capellan = (string) $revisado['capellan_revisado'];
            $voluntario = (string) $revisado['voluntario_revisado'];
            $nivelIndicador = strtoupper(trim((string) ($detalle['nivel_desde'] ?? 'SUBCOORDINADOR')));

            if ($nivelIndicador === 'REGIONAL') {
                // Los indicadores 20–22 son captura propia regional.
                $detalles[$indice]['capellan'] = $capellan;
                $detalles[$indice]['voluntario'] = $voluntario;
            } else {
                // Los indicadores heredados son el valor final que el nivel remitió.
                // Se sustituye solo en memoria para el cálculo posterior; no se altera el original.
                $detalles[$indice]['capellan_final'] = $capellan;
                $detalles[$indice]['voluntario_final'] = $voluntario;
            }
        }

        return $detalles;
    }

    /**
     * Sustituye los valores originales de cada indicador por los valores
     * revisados por la Coordinación Estadal.
     *
     * Exige que el informe de origen esté REVISADO y que la revisión
     * contenga exactamente los mismos indicadores que el informe.
     *
     * @param list<array<string,mixed>> $detalles
     * @return list<array<string,mixed>>
     */
    private function aplicarRevisionEstadal(
        int $idInformeOrigen,
        array $detalles
    ): array {
        $revision = $this->revisiones->buscarRevisionPorOrigen($idInformeOrigen);

        if ($revision === null || $revision['estado_revision'] !== 'REVISADO') {
            throw new DomainException(sprintf(
                'El informe %d todavía no fue marcado como revisado por la Coordinación Estadal.',
                $idInformeOrigen
            ));
        }

        $revisados = [];

        foreach ($this->revisiones->listarDetalles((int) $revision['id_revision']) as $fila) {
            $revisados[(int) $fila['id_indicador']] = $fila;
        }

        if (count($revisados) !== count($detalles)) {
            throw new DomainException(sprintf(
                'La revisión del informe %d no coincide con los indicadores del informe.',
                $idInformeOrigen
            ));
        }

        foreach ($detalles as $indice => $detalle) {
            $idIndicador = (int) $detalle['id_indicador'];

            if (!isset($revisados[$idIndicador])) {
                throw new DomainException(sprintf(
                    'Falta el indicador %d en la revisión del informe %d.',
                    $idIndicador,
                    $idInformeOrigen
                ));
            }

            $detalles[$indice]['capellan'] = (string) $revisados[$idIndicador]['capellan_revisado'];
            $detalles[$indice]['voluntario'] = (string) $revisados[$idIndicador]['voluntario_revisado'];
        }

        return $detalles;
    }
}
