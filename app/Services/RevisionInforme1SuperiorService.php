<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AsignacionUsuario;
use App\Repositories\AsignacionUsuarioRepository;
use App\Repositories\AuditoriaRepository;
use App\Repositories\MovimientoInformeRepository;
use App\Repositories\RevisionInforme1Repository;
use App\Repositories\RevisionInforme1SuperiorRepository;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/** Revisión jerárquica del Informe 1 en Regional (3) y Nacional (2). */
final class RevisionInforme1SuperiorService
{
    private const ROL_NACIONAL = 2;
    private const ROL_REGIONAL = 3;
    private const MAX_MOTIVO = 500;

    private AsignacionUsuarioRepository $asignaciones;
    private RevisionInforme1Repository $revisiones;
    private RevisionInforme1SuperiorRepository $fuentes;
    private AuditoriaRepository $auditoria;
    private MovimientoInformeRepository $movimientos;
    private ReglasPeriodoInformeService $reglasPeriodo;

    public function __construct(private PDO $conexion)
    {
        $this->asignaciones = new AsignacionUsuarioRepository($conexion);
        $this->revisiones = new RevisionInforme1Repository($conexion);
        $this->fuentes = new RevisionInforme1SuperiorRepository($conexion);
        $this->auditoria = new AuditoriaRepository($conexion);
        $this->movimientos = new MovimientoInformeRepository($conexion);
        $this->reglasPeriodo = new ReglasPeriodoInformeService($conexion);
    }

    /** @return array<string,mixed> */
    public function obtenerListado(int $idUsuario, ?int $idPeriodoSolicitado, int $rolRevisor): array
    {
        $asignacion = $this->contextoRevisor($idUsuario, $rolRevisor);
        $periodos = $this->fuentes->listarPeriodos();
        if ($periodos === []) {
            throw new DomainException('Todavía no hay períodos registrados.');
        }

        $periodo = null;
        if ($idPeriodoSolicitado !== null) {
            foreach ($periodos as $candidato) {
                if ((int) $candidato['id_periodo'] === $idPeriodoSolicitado) {
                    $periodo = $candidato;
                    break;
                }
            }
            if ($periodo === null) {
                throw new DomainException('El período solicitado no existe.');
            }
        } else {
            foreach ($periodos as $candidato) {
                if (($candidato['estado_periodo'] ?? '') === 'ABIERTO') {
                    $periodo = $candidato;
                    break;
                }
            }
            $periodo ??= $periodos[0];
        }

        $lista = $this->fuentes->listarFuentes(
            $rolRevisor,
            $asignacion->idRegion,
            (int) $periodo['id_periodo']
        );

        $totalEnviadas = 0;
        $totalRevisadas = 0;
        foreach ($lista as $indice => $fila) {
            $enviado = ($fila['estado_informe'] ?? null) === 'ENVIADO';
            $revisionPropia = $fila['id_revision'] !== null
                && (int) ($fila['id_asignacion_revisor'] ?? 0) === $asignacion->idAsignacion;
            $estadoRevision = $revisionPropia ? (string) $fila['estado_revision'] : 'SIN_INICIAR';
            $autor = trim((string) ($fila['nombre_usuario'] ?? '') . ' ' . (string) ($fila['apellido_usuario'] ?? ''));

            if ($enviado) {
                $totalEnviadas++;
            }
            if ($enviado && $revisionPropia && $estadoRevision === 'REVISADO') {
                $totalRevisadas++;
            }

            $lista[$indice]['enviado'] = $enviado;
            $lista[$indice]['autor'] = $autor !== '' ? $autor : 'Usuario sin nombre';
            $lista[$indice]['revision_propia'] = $revisionPropia;
            $lista[$indice]['estado_revision_mostrar'] = $revisionPropia
                ? $estadoRevision
                : (($fila['id_revision'] !== null) ? 'OTRA_ASIGNACION' : 'SIN_INICIAR');
            $lista[$indice]['total_modificados'] = $revisionPropia
                ? (int) ($fila['total_modificados'] ?? 0)
                : 0;
        }

        $total = count($lista);
        return [
            'asignacion' => $asignacion,
            'periodos' => $periodos,
            'periodo' => $periodo,
            'periodoAbierto' => ($periodo['estado_periodo'] ?? '') === 'ABIERTO',
            'fuentes' => $lista,
            'rolRevisor' => $rolRevisor,
            'nombreNivelSuperior' => $rolRevisor === self::ROL_REGIONAL ? 'Coordinación Regional' : 'Coordinación Nacional',
            'nombreNivelFuente' => $rolRevisor === self::ROL_REGIONAL ? 'Coordinación Estadal' : 'Coordinación Regional',
            'nombreTerritorio' => $rolRevisor === self::ROL_REGIONAL ? 'Estado' : 'Región',
            'urlBase' => $this->urlBase($rolRevisor),
            'resumen' => [
                'total' => $total,
                'enviadas' => $totalEnviadas,
                'revisadas' => $totalRevisadas,
                'listo_para_consolidar' => $total > 0 && $totalEnviadas === $total && $totalRevisadas === $total,
            ],
        ];
    }

    /** @return array<string,mixed> */
    public function obtenerDetalleFuente(int $idUsuario, int $idInformeOrigen, int $rolRevisor): array
    {
        $asignacion = $this->contextoRevisor($idUsuario, $rolRevisor);
        $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
        if (($fuente['estado_informe'] ?? '') !== 'ENVIADO') {
            throw new DomainException('El informe de origen debe estar enviado para iniciar la revisión.');
        }

        $revision = $this->revisiones->buscarRevisionPorOrigen($idInformeOrigen);
        $detalles = [];
        if ($revision === null) {
            $valoresOrigen = $this->fuentes->listarValoresOrigen(
                $idInformeOrigen,
                (int) $fuente['rol_origen']
            );
            foreach ($valoresOrigen as $fila) {
                $orden = (int) $fila['orden'];
                $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $capellan = $this->normalizarDecimal($fila['capellan_efectivo'], $etiquetaUno);
                $voluntario = $this->normalizarDecimal($fila['voluntario_efectivo'], $etiquetaDos);
                $detalles[] = [
                    'id_indicador' => (int) $fila['id_indicador'],
                    'nombre' => (string) $fila['nombre'],
                    'orden' => $orden,
                    'capellan_original' => $capellan,
                    'voluntario_original' => $voluntario,
                    'capellan_revisado' => $capellan,
                    'voluntario_revisado' => $voluntario,
                    'motivo' => null,
                    'modificado' => false,
                ];
            }
        } else {
            foreach ($this->revisiones->listarDetalles((int) $revision['id_revision']) as $fila) {
                $orden = (int) $fila['orden'];
                $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $originalCapellan = $this->normalizarDecimal($fila['capellan_original'], $etiquetaUno . ' originales');
                $originalVoluntario = $this->normalizarDecimal($fila['voluntario_original'], $etiquetaDos . ' originales');
                $revisadoCapellan = $this->normalizarDecimal($fila['capellan_revisado'], $etiquetaUno . ' revisados');
                $revisadoVoluntario = $this->normalizarDecimal($fila['voluntario_revisado'], $etiquetaDos . ' revisados');
                $detalles[] = [
                    'id_indicador' => (int) $fila['id_indicador'],
                    'nombre' => (string) $fila['nombre'],
                    'orden' => $orden,
                    'capellan_original' => $originalCapellan,
                    'voluntario_original' => $originalVoluntario,
                    'capellan_revisado' => $revisadoCapellan,
                    'voluntario_revisado' => $revisadoVoluntario,
                    'motivo' => $fila['motivo'] !== null ? (string) $fila['motivo'] : null,
                    'modificado' => $originalCapellan !== $revisadoCapellan || $originalVoluntario !== $revisadoVoluntario,
                ];
            }
        }

        $bloqueo = $this->motivoBloqueoEscritura($asignacion, $fuente, $rolRevisor);
        if ($bloqueo === null && $revision !== null
            && (int) $revision['id_asignacion_revisor'] !== $asignacion->idAsignacion) {
            $bloqueo = 'Esta revisión pertenece a otra asignación y solo esa asignación puede modificarla.';
        }

        $estadoRevision = $revision['estado_revision'] ?? 'SIN_INICIAR';
        $fuente['autor'] = trim((string) $fuente['nombre_usuario'] . ' ' . (string) $fuente['apellido_usuario']);
        $fuente['autor'] = $fuente['autor'] !== '' ? $fuente['autor'] : 'Usuario sin nombre';
        $totalModificados = count(array_filter($detalles, static fn(array $d): bool => $d['modificado']));
        $destinoEstado = $this->revisiones->estadoInformeDestinoConsolidacion($idInformeOrigen);

        return [
            'asignacion' => $asignacion,
            'fuente' => $fuente,
            'revision' => $revision,
            'estadoRevision' => $estadoRevision,
            'detalles' => $detalles,
            'totalModificados' => $totalModificados,
            'motivoBloqueo' => $bloqueo,
            'consolidadoEnBorrador' => $destinoEstado === 'BORRADOR',
            'puedeIniciar' => $bloqueo === null && $revision === null,
            'puedeEditar' => $bloqueo === null && $estadoRevision === 'EN_REVISION',
            'puedeMarcarRevisado' => $bloqueo === null && $estadoRevision === 'EN_REVISION',
            'puedeReabrir' => $bloqueo === null && $estadoRevision === 'REVISADO',
            'rolRevisor' => $rolRevisor,
            'nombreNivelSuperior' => $rolRevisor === self::ROL_REGIONAL ? 'Coordinación Regional' : 'Coordinación Nacional',
            'nombreNivelFuente' => $rolRevisor === self::ROL_REGIONAL ? 'Coordinación Estadal' : 'Coordinación Regional',
            'nombreTerritorio' => $rolRevisor === self::ROL_REGIONAL ? 'Estado' : 'Región',
            'urlBase' => $this->urlBase($rolRevisor),
        ];
    }

    public function iniciarRevision(int $idUsuario, int $idInformeOrigen, int $rolRevisor): void
    {
        $asignacion = $this->contextoRevisor($idUsuario, $rolRevisor);
        $this->enTransaccion(function () use ($asignacion, $idUsuario, $idInformeOrigen, $rolRevisor): void {
            $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
            $this->exigirEscritura($asignacion, $fuente, $rolRevisor);
            if (($fuente['estado_informe'] ?? '') !== 'ENVIADO') {
                throw new DomainException('No puedes revisar un informe que no esté enviado.');
            }
            if ($this->revisiones->buscarRevisionPorOrigen($idInformeOrigen, true) !== null) {
                throw new DomainException('La revisión de este informe ya fue iniciada. Recarga la pantalla.');
            }

            $valores = $this->fuentes->listarValoresOrigen($idInformeOrigen, (int) $fuente['rol_origen']);
            $idsEsperados = $this->fuentes->listarIdsEsperados((int) $fuente['rol_origen']);
            $idsRecibidos = array_map(static fn(array $f): int => (int) $f['id_indicador'], $valores);
            sort($idsEsperados, SORT_NUMERIC);
            sort($idsRecibidos, SORT_NUMERIC);
            if ($idsEsperados === [] || $idsRecibidos !== $idsEsperados) {
                throw new DomainException(sprintf(
                    'El informe fuente debe contener exactamente %d indicadores activos para su revisión.',
                    count($idsEsperados)
                ));
            }

            $idRevision = $this->revisiones->crearRevision($idInformeOrigen, $asignacion->idAsignacion);
            foreach ($valores as $fila) {
                $orden = (int) $fila['orden'];
                $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $capellan = $this->normalizarDecimal($fila['capellan_efectivo'], $etiquetaUno);
                $voluntario = $this->normalizarDecimal($fila['voluntario_efectivo'], $etiquetaDos);
                $this->fuentes->insertarDetalleRevision(
                    $idRevision,
                    (int) $fila['id_indicador'],
                    $capellan,
                    $voluntario,
                    $idUsuario
                );
            }

            $this->auditoria->registrar(
                $idUsuario,
                $this->accionAuditoria($rolRevisor, 'INICIAR'),
                'revisiones_informe',
                $idRevision,
                null,
                [
                    'id_informe_origen' => $idInformeOrigen,
                    'id_asignacion_revisor' => $asignacion->idAsignacion,
                    'rol_revisor' => $rolRevisor,
                    'estado_revision' => 'EN_REVISION',
                    'indicadores' => count($valores),
                ],
                $this->mensajeNivel($rolRevisor, 'inició la revisión del informe recibido.')
            );
            $this->movimientos->registrar(
                $idInformeOrigen,
                $idUsuario,
                null,
                null,
                $this->accionMovimiento($rolRevisor, 'INICIADA'),
                'SIN_INICIAR',
                'EN_REVISION',
                $this->mensajeNivel($rolRevisor, 'inició la revisión del informe recibido.')
            );
        });
    }

    /** @return int indicadores modificados */
    public function guardarRevision(int $idUsuario, int $idInformeOrigen, mixed $valores, mixed $motivos, int $rolRevisor): int
    {
        if (!is_array($valores)) {
            throw new InvalidArgumentException('No se recibieron los valores a guardar.');
        }
        if (!is_array($motivos)) {
            $motivos = [];
        }
        $asignacion = $this->contextoRevisor($idUsuario, $rolRevisor);

        return $this->enTransaccion(function () use ($asignacion, $idUsuario, $idInformeOrigen, $valores, $motivos, $rolRevisor): int {
            $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
            $this->exigirEscritura($asignacion, $fuente, $rolRevisor);
            $revision = $this->exigirRevisionEnCurso($asignacion, $idInformeOrigen);
            $idRevision = (int) $revision['id_revision'];
            $actuales = $this->revisiones->listarDetalles($idRevision);
            if ($actuales === []) {
                throw new DomainException('La revisión no contiene indicadores.');
            }
            $this->validarIndicadoresRecibidos($actuales, $valores);
            $cambios = 0;

            foreach ($actuales as $actual) {
                $idIndicador = (int) $actual['id_indicador'];
                $fila = $valores[$idIndicador] ?? null;
                if (!is_array($fila) || !array_key_exists('capellan', $fila) || !array_key_exists('voluntario', $fila)) {
                    throw new InvalidArgumentException("Faltan valores para el indicador {$idIndicador}.");
                }
                $orden = (int) ($actual['orden'] ?? 0);
                $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $capellanNuevo = $this->normalizarDecimal($fila['capellan'], $etiquetaUno . ' revisados');
                $voluntarioNuevo = $this->normalizarDecimal($fila['voluntario'], $etiquetaDos . ' revisados');
                $motivo = $this->normalizarMotivo($motivos[$idIndicador] ?? null);
                $capellanOriginal = $this->normalizarDecimal($actual['capellan_original'], $etiquetaUno . ' originales');
                $voluntarioOriginal = $this->normalizarDecimal($actual['voluntario_original'], $etiquetaDos . ' originales');
                $capellanActual = $this->normalizarDecimal($actual['capellan_revisado'], $etiquetaUno . ' revisados');
                $voluntarioActual = $this->normalizarDecimal($actual['voluntario_revisado'], $etiquetaDos . ' revisados');
                $difiereOriginal = $capellanNuevo !== $capellanOriginal || $voluntarioNuevo !== $voluntarioOriginal;
                if ($difiereOriginal && $motivo === null) {
                    throw new InvalidArgumentException(sprintf(
                        'El indicador %d fue modificado; debes indicar el motivo de la corrección.',
                        (int) $actual['orden']
                    ));
                }
                if (!$difiereOriginal) {
                    $motivo = null;
                }
                $motivoActual = ($actual['motivo'] ?? null) !== null && trim((string) $actual['motivo']) !== ''
                    ? (string) $actual['motivo'] : null;
                if ($capellanNuevo === $capellanActual && $voluntarioNuevo === $voluntarioActual && $motivo === $motivoActual) {
                    continue;
                }

                $this->revisiones->actualizarDetalle(
                    $idRevision,
                    $idIndicador,
                    $capellanNuevo,
                    $voluntarioNuevo,
                    $motivo,
                    $idUsuario
                );
                $this->auditoria->registrar(
                    $idUsuario,
                    $this->accionAuditoria($rolRevisor, 'VALOR'),
                    'revisiones_detalle_informe_1',
                    (int) $actual['id_revision_detalle'],
                    [
                        'id_informe_origen' => $idInformeOrigen,
                        'id_indicador' => $idIndicador,
                        'capellan_revisado' => $capellanActual,
                        'voluntario_revisado' => $voluntarioActual,
                        'motivo' => $motivoActual,
                    ],
                    [
                        'id_informe_origen' => $idInformeOrigen,
                        'id_indicador' => $idIndicador,
                        'capellan_original' => $capellanOriginal,
                        'voluntario_original' => $voluntarioOriginal,
                        'capellan_revisado' => $capellanNuevo,
                        'voluntario_revisado' => $voluntarioNuevo,
                        'motivo' => $motivo,
                    ],
                    $motivo
                );
                $cambios++;
            }

            if ($cambios > 0) {
                $this->movimientos->registrar(
                    $idInformeOrigen,
                    $idUsuario,
                    null,
                    null,
                    $this->accionMovimiento($rolRevisor, 'GUARDADA'),
                    'EN_REVISION',
                    'EN_REVISION',
                    sprintf('%s guardó correcciones en %d indicador(es).', $this->nombreNivel($rolRevisor), $cambios)
                );
            }
            return $cambios;
        });
    }

    public function marcarRevisado(int $idUsuario, int $idInformeOrigen, int $rolRevisor): void
    {
        $asignacion = $this->contextoRevisor($idUsuario, $rolRevisor);
        $this->enTransaccion(function () use ($asignacion, $idUsuario, $idInformeOrigen, $rolRevisor): void {
            $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
            $this->exigirEscritura($asignacion, $fuente, $rolRevisor);
            $revision = $this->exigirRevisionEnCurso($asignacion, $idInformeOrigen);
            $detalles = $this->revisiones->listarDetalles((int) $revision['id_revision']);
            $idsEsperados = $this->fuentes->listarIdsEsperados((int) $fuente['rol_origen']);
            $idsRevisados = array_map(static fn(array $f): int => (int) $f['id_indicador'], $detalles);
            sort($idsEsperados, SORT_NUMERIC);
            sort($idsRevisados, SORT_NUMERIC);
            if ($idsEsperados === [] || $idsRevisados !== $idsEsperados) {
                throw new DomainException('La revisión no contiene exactamente todos los indicadores requeridos.');
            }

            $modificados = 0;
            foreach ($detalles as $detalle) {
                $orden = (int) ($detalle['orden'] ?? 0);
                $etiquetaUno = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiquetaDos = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $difiere = $this->normalizarDecimal($detalle['capellan_original'], $etiquetaUno)
                        !== $this->normalizarDecimal($detalle['capellan_revisado'], $etiquetaUno)
                    || $this->normalizarDecimal($detalle['voluntario_original'], $etiquetaDos)
                        !== $this->normalizarDecimal($detalle['voluntario_revisado'], $etiquetaDos);
                if ($difiere) {
                    $modificados++;
                    if (trim((string) ($detalle['motivo'] ?? '')) === '') {
                        throw new DomainException(sprintf(
                            'El indicador %d fue modificado y no tiene motivo. Completa el motivo antes de marcar como revisado.',
                            (int) $detalle['orden']
                        ));
                    }
                }
            }

            $this->revisiones->actualizarEstado((int) $revision['id_revision'], 'REVISADO', true);
            $this->auditoria->registrar(
                $idUsuario,
                $this->accionAuditoria($rolRevisor, 'COMPLETAR'),
                'revisiones_informe',
                (int) $revision['id_revision'],
                ['estado_revision' => 'EN_REVISION'],
                ['estado_revision' => 'REVISADO', 'indicadores_modificados' => $modificados],
                $this->mensajeNivel($rolRevisor, 'marcó como revisado el informe recibido.')
            );
            $this->movimientos->registrar(
                $idInformeOrigen,
                $idUsuario,
                null,
                null,
                $this->accionMovimiento($rolRevisor, 'COMPLETADA'),
                'EN_REVISION',
                'REVISADO',
                sprintf('%s completó la revisión con %d indicador(es) modificado(s).', $this->nombreNivel($rolRevisor), $modificados)
            );
        });
    }

    public function reabrirRevision(int $idUsuario, int $idInformeOrigen, int $rolRevisor): void
    {
        $asignacion = $this->contextoRevisor($idUsuario, $rolRevisor);
        $this->enTransaccion(function () use ($asignacion, $idUsuario, $idInformeOrigen, $rolRevisor): void {
            $fuente = $this->fuenteAutorizada($asignacion, $idInformeOrigen);
            $this->exigirEscritura($asignacion, $fuente, $rolRevisor);
            $revision = $this->revisiones->buscarRevisionPorOrigen($idInformeOrigen, true);
            if ($revision === null) {
                throw new DomainException('Este informe todavía no tiene una revisión iniciada.');
            }
            if ((int) $revision['id_asignacion_revisor'] !== $asignacion->idAsignacion) {
                throw new DomainException('La revisión pertenece a otra asignación.');
            }
            if (($revision['estado_revision'] ?? '') !== 'REVISADO') {
                throw new DomainException('Solo puedes reabrir una revisión marcada como REVISADO.');
            }

            $this->revisiones->actualizarEstado((int) $revision['id_revision'], 'EN_REVISION', false);
            $this->auditoria->registrar(
                $idUsuario,
                $this->accionAuditoria($rolRevisor, 'REABRIR'),
                'revisiones_informe',
                (int) $revision['id_revision'],
                ['estado_revision' => 'REVISADO'],
                ['estado_revision' => 'EN_REVISION'],
                $this->mensajeNivel($rolRevisor, 'reabrió la revisión del informe recibido.')
            );
            $this->movimientos->registrar(
                $idInformeOrigen,
                $idUsuario,
                null,
                null,
                $this->accionMovimiento($rolRevisor, 'REABIERTA'),
                'REVISADO',
                'EN_REVISION',
                $this->mensajeNivel($rolRevisor, 'reabrió la revisión del informe recibido.')
            );
        });
    }

    /**
     * Obtiene los informes estadales revisados que deben anexarse al PDF
     * del consolidado regional, incluyendo el detalle de toda corrección.
     *
     * @return list<array<string,mixed>>
     */
    public function obtenerAnexosDeConsolidadoRegional(
        int $idUsuario,
        int $idInformeConsolidado
    ): array {
        if ($idInformeConsolidado < 1) {
            throw new InvalidArgumentException('El identificador del consolidado regional no es válido.');
        }

        $asignacion = $this->contextoRevisor($idUsuario, self::ROL_REGIONAL);
        $consolidado = $this->revisiones->buscarInformePorId($idInformeConsolidado);

        if (
            $consolidado === null
            || (int) ($consolidado['id_tipo_informe'] ?? 0) !== 1
            || (int) ($consolidado['id_asignacion_creador'] ?? 0) !== $asignacion->idAsignacion
        ) {
            throw new DomainException('El informe solicitado no es un consolidado regional de tu asignación activa.');
        }

        $fuentes = $this->revisiones->listarFuentesDeConsolidado($idInformeConsolidado);
        if ($fuentes === []) {
            throw new DomainException('El consolidado regional no tiene informes estadales relacionados para anexar.');
        }

        $idsEsperados = $this->fuentes->listarIdsEsperados(4);
        sort($idsEsperados, SORT_NUMERIC);
        if (count($idsEsperados) !== 19) {
            throw new DomainException('El catálogo del Informe 1 debe contener exactamente 19 indicadores estadales para crear los anexos.');
        }

        $anexos = [];
        foreach ($fuentes as $filaFuente) {
            $idOrigen = (int) ($filaFuente['id_informe'] ?? 0);
            if ($idOrigen < 1) {
                throw new DomainException('Una de las relaciones del consolidado tiene un identificador de informe inválido.');
            }

            $fuenteAutorizada = $this->fuentes->buscarFuente(
                $idOrigen,
                self::ROL_REGIONAL,
                $asignacion->idRegion
            );
            if (
                $fuenteAutorizada === null
                || (int) ($fuenteAutorizada['id_periodo'] ?? 0) !== (int) ($consolidado['id_periodo'] ?? 0)
                || ($fuenteAutorizada['estado_informe'] ?? '') !== 'ENVIADO'
            ) {
                throw new DomainException(sprintf(
                    'El informe estadal #%d ya no está disponible, no pertenece a esta región, no corresponde al mismo período o no está enviado.',
                    $idOrigen
                ));
            }

            $revision = $this->revisiones->buscarRevisionPorOrigen($idOrigen);
            if (
                $revision === null
                || ($revision['estado_revision'] ?? '') !== 'REVISADO'
                || (int) ($revision['id_asignacion_revisor'] ?? 0) !== $asignacion->idAsignacion
            ) {
                throw new DomainException(sprintf(
                    'El informe estadal #%d no tiene una revisión regional completa de tu asignación. No se puede anexar un detalle incompleto.',
                    $idOrigen
                ));
            }

            $detallesRevision = $this->revisiones->listarDetalles((int) $revision['id_revision']);
            $idsDetalle = array_map(
                static fn (array $detalle): int => (int) $detalle['id_indicador'],
                $detallesRevision
            );
            sort($idsDetalle, SORT_NUMERIC);
            if ($idsDetalle !== $idsEsperados || count(array_unique($idsDetalle)) !== 19) {
                throw new DomainException(sprintf(
                    'La revisión regional del informe estadal #%d no contiene exactamente los 19 indicadores requeridos.',
                    $idOrigen
                ));
            }

            $valores = [];
            $modificados = [];
            $cambios = [];
            foreach ($detallesRevision as $detalle) {
                $idIndicador = (int) $detalle['id_indicador'];
                $orden = (int) ($detalle['orden'] ?? 0);
                $etiqueta1 = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiqueta2 = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';

                $original1 = $this->normalizarDecimal($detalle['capellan_original'] ?? null, $etiqueta1 . ' originales');
                $original2 = $this->normalizarDecimal($detalle['voluntario_original'] ?? null, $etiqueta2 . ' originales');
                $revisado1 = $this->normalizarDecimal($detalle['capellan_revisado'] ?? null, $etiqueta1 . ' revisados');
                $revisado2 = $this->normalizarDecimal($detalle['voluntario_revisado'] ?? null, $etiqueta2 . ' revisados');

                $valores[$idIndicador] = [
                    'capellan' => $revisado1,
                    'voluntario' => $revisado2,
                ];

                if ($original1 !== $revisado1 || $original2 !== $revisado2) {
                    $motivo = trim((string) ($detalle['motivo'] ?? ''));
                    if ($motivo === '') {
                        throw new DomainException(sprintf(
                            'El indicador %d del informe estadal #%d cambió sin motivo registrado; no se puede generar el PDF hasta corregir la revisión.',
                            $orden,
                            $idOrigen
                        ));
                    }
                    $modificados[$idIndicador] = true;
                    $cambios[] = [
                        'id_indicador' => $idIndicador,
                        'orden' => $orden,
                        'nombre' => (string) ($detalle['nombre'] ?? ('Indicador ' . $orden)),
                        'capellan_original' => $original1,
                        'voluntario_original' => $original2,
                        'capellan_revisado' => $revisado1,
                        'voluntario_revisado' => $revisado2,
                        'motivo' => $motivo,
                    ];
                }
            }

            $autor = trim((string) ($filaFuente['nombre_usuario'] ?? '') . ' ' . (string) ($filaFuente['apellido_usuario'] ?? ''));
            $anexos[] = [
                'tipo_anexo' => 'ESTADAL',
                'id_informe' => $idOrigen,
                'autor' => $autor !== '' ? $autor : 'Coordinación Estadal',
                'nombre_estado' => (string) ($fuenteAutorizada['nombre_estado'] ?? $filaFuente['nombre_estado'] ?? 'Estado no identificado'),
                'pais_equipo' => '',
                'revisado' => true,
                'valores' => $valores,
                'modificados' => $modificados,
                'cambios' => $cambios,
            ];
        }

        return $anexos;
    }

    /**
     * Obtiene los informes regionales relacionados al consolidado nacional,
     * con valores revisados por Nacional y el historial de cada modificación.
     *
     * @return list<array<string,mixed>>
     */
    public function obtenerAnexosDeConsolidadoNacional(
        int $idUsuario,
        int $idInformeConsolidado
    ): array {
        if ($idInformeConsolidado < 1) {
            throw new InvalidArgumentException('El identificador del consolidado nacional no es válido.');
        }

        $asignacion = $this->contextoRevisor($idUsuario, self::ROL_NACIONAL);
        $consolidado = $this->revisiones->buscarInformePorId($idInformeConsolidado);
        if (
            $consolidado === null
            || (int) ($consolidado['id_tipo_informe'] ?? 0) !== 1
            || (int) ($consolidado['id_asignacion_creador'] ?? 0) !== $asignacion->idAsignacion
        ) {
            throw new DomainException('El informe solicitado no es un consolidado nacional de tu asignación activa.');
        }

        $fuentes = $this->revisiones->listarFuentesDeConsolidado($idInformeConsolidado);
        if ($fuentes === []) {
            throw new DomainException('El consolidado nacional no tiene informes regionales relacionados para anexar.');
        }

        $idsEsperados = $this->fuentes->listarIdsEsperados(self::ROL_REGIONAL);
        sort($idsEsperados, SORT_NUMERIC);
        if (count($idsEsperados) !== 22) {
            throw new DomainException('El catálogo del Informe 1 debe contener exactamente 22 indicadores para anexar los informes regionales.');
        }

        $anexos = [];
        foreach ($fuentes as $filaFuente) {
            $idOrigen = (int) ($filaFuente['id_informe'] ?? 0);
            if ($idOrigen < 1) {
                throw new DomainException('Una relación del consolidado nacional tiene un identificador regional inválido.');
            }

            $fuenteAutorizada = $this->fuentes->buscarFuente($idOrigen, self::ROL_NACIONAL, null);
            if (
                $fuenteAutorizada === null
                || (int) ($fuenteAutorizada['id_periodo'] ?? 0) !== (int) ($consolidado['id_periodo'] ?? 0)
                || ($fuenteAutorizada['estado_informe'] ?? '') !== 'ENVIADO'
                || (int) ($fuenteAutorizada['rol_origen'] ?? 0) !== self::ROL_REGIONAL
            ) {
                throw new DomainException(sprintf(
                    'El informe regional #%d no pertenece al período del consolidado, no está enviado o ya no corresponde a una región activa.',
                    $idOrigen
                ));
            }

            $revision = $this->revisiones->buscarRevisionPorOrigen($idOrigen);
            if (
                $revision === null
                || ($revision['estado_revision'] ?? '') !== 'REVISADO'
                || (int) ($revision['id_asignacion_revisor'] ?? 0) !== $asignacion->idAsignacion
            ) {
                throw new DomainException(sprintf(
                    'El informe regional #%d no tiene una revisión nacional completa de tu asignación. No se puede generar un anexo incompleto.',
                    $idOrigen
                ));
            }

            $detallesRevision = $this->revisiones->listarDetalles((int) $revision['id_revision']);
            $idsDetalle = array_map(static fn (array $detalle): int => (int) $detalle['id_indicador'], $detallesRevision);
            sort($idsDetalle, SORT_NUMERIC);
            if ($idsDetalle !== $idsEsperados || count(array_unique($idsDetalle)) !== 22) {
                throw new DomainException(sprintf(
                    'La revisión nacional del informe regional #%d no contiene exactamente los 22 indicadores requeridos.',
                    $idOrigen
                ));
            }

            $valores = [];
            $modificados = [];
            $cambios = [];
            foreach ($detallesRevision as $detalle) {
                $idIndicador = (int) $detalle['id_indicador'];
                $orden = (int) ($detalle['orden'] ?? 0);
                $etiqueta1 = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                $etiqueta2 = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                $original1 = $this->normalizarDecimal($detalle['capellan_original'] ?? null, $etiqueta1 . ' originales');
                $original2 = $this->normalizarDecimal($detalle['voluntario_original'] ?? null, $etiqueta2 . ' originales');
                $revisado1 = $this->normalizarDecimal($detalle['capellan_revisado'] ?? null, $etiqueta1 . ' revisados');
                $revisado2 = $this->normalizarDecimal($detalle['voluntario_revisado'] ?? null, $etiqueta2 . ' revisados');

                $valores[$idIndicador] = ['capellan' => $revisado1, 'voluntario' => $revisado2];
                if ($original1 !== $revisado1 || $original2 !== $revisado2) {
                    $motivo = trim((string) ($detalle['motivo'] ?? ''));
                    if ($motivo === '') {
                        throw new DomainException(sprintf(
                            'El indicador %d del informe regional #%d cambió sin motivo registrado; no se puede generar el PDF hasta corregir la revisión.',
                            $orden,
                            $idOrigen
                        ));
                    }
                    $modificados[$idIndicador] = true;
                    $cambios[] = [
                        'id_indicador' => $idIndicador,
                        'orden' => $orden,
                        'nombre' => (string) ($detalle['nombre'] ?? ('Indicador ' . $orden)),
                        'capellan_original' => $original1,
                        'voluntario_original' => $original2,
                        'capellan_revisado' => $revisado1,
                        'voluntario_revisado' => $revisado2,
                        'motivo' => $motivo,
                    ];
                }
            }

            $autor = trim((string) ($filaFuente['nombre_usuario'] ?? '') . ' ' . (string) ($filaFuente['apellido_usuario'] ?? ''));
            $anexos[] = [
                'tipo_anexo' => 'REGIONAL',
                'id_informe' => $idOrigen,
                'autor' => $autor !== '' ? $autor : 'Coordinación Regional',
                'nombre_region' => (string) ($fuenteAutorizada['nombre_region'] ?? $filaFuente['nombre_region'] ?? 'Región no identificada'),
                'nombre_estado' => '',
                'pais_equipo' => (string) ($filaFuente['pais_equipo'] ?? ''),
                'revisado' => true,
                'valores' => $valores,
                'modificados' => $modificados,
                'cambios' => $cambios,
            ];
        }
        return $anexos;
    }

    private function contextoRevisor(int $idUsuario, int $rolRevisor): AsignacionUsuario
    {
        if ($idUsuario < 1 || !in_array($rolRevisor, [self::ROL_NACIONAL, self::ROL_REGIONAL], true)) {
            throw new InvalidArgumentException('El usuario o nivel de revisión no es válido.');
        }
        $asignacion = $this->asignaciones->buscarActivaPorUsuario($idUsuario);
        if ($asignacion === null || !$asignacion->esActiva() || $asignacion->idRol !== $rolRevisor) {
            throw new DomainException($rolRevisor === self::ROL_REGIONAL
                ? 'Solo la Coordinación Regional con asignación activa puede revisar informes estadales.'
                : 'Solo la Coordinación Nacional con asignación activa puede revisar informes regionales.');
        }
        if ($rolRevisor === self::ROL_REGIONAL) {
            if ($asignacion->idRegion === null || $asignacion->idEstado !== null || !$this->fuentes->regionActiva($asignacion->idRegion)) {
                throw new DomainException('La asignación regional debe tener una región activa y no un estado específico.');
            }
        } elseif ($asignacion->idRegion !== null || $asignacion->idEstado !== null) {
            throw new DomainException('La asignación nacional no debe estar limitada a una región o estado.');
        }
        return $asignacion;
    }

    private function fuenteAutorizada(AsignacionUsuario $asignacion, int $idInformeOrigen): array
    {
        if ($idInformeOrigen < 1) {
            throw new InvalidArgumentException('El identificador del informe no es válido.');
        }
        $fuente = $this->fuentes->buscarFuente($idInformeOrigen, $asignacion->idRol, $asignacion->idRegion);
        if ($fuente === null) {
            throw new DomainException('El informe solicitado no existe o no pertenece al ámbito territorial que tienes autorizado.');
        }
        return $fuente;
    }

    private function motivoBloqueoEscritura(AsignacionUsuario $asignacion, array $fuente, int $rolRevisor): ?string
    {
        try {
            $this->reglasPeriodo->validarPeriodoParaInforme((int) $fuente['id_periodo'], $rolRevisor);
        } catch (DomainException $error) {
            return $error->getMessage();
        }

        if (($fuente['estado_informe'] ?? '') !== 'ENVIADO') {
            return 'El informe de origen todavía no ha sido enviado.';
        }
        $propio = $this->fuentes->buscarInformePropio((int) $fuente['id_periodo'], $asignacion->idAsignacion);
        if ($propio !== null && ($propio['estado_informe'] ?? '') !== 'BORRADOR') {
            return 'Ya enviaste la consolidación de este período; las revisiones anteriores quedaron bloqueadas.';
        }
        $estadoDestino = $this->revisiones->estadoInformeDestinoConsolidacion((int) $fuente['id_informe']);
        if ($estadoDestino !== null && $estadoDestino !== 'BORRADOR') {
            return 'Este informe ya forma parte de una consolidación enviada; su revisión quedó bloqueada.';
        }
        return null;
    }

    private function exigirEscritura(AsignacionUsuario $asignacion, array $fuente, int $rolRevisor): void
    {
        $motivo = $this->motivoBloqueoEscritura($asignacion, $fuente, $rolRevisor);
        if ($motivo !== null) {
            throw new DomainException($motivo);
        }
    }

    private function exigirRevisionEnCurso(AsignacionUsuario $asignacion, int $idInformeOrigen): array
    {
        $revision = $this->revisiones->buscarRevisionPorOrigen($idInformeOrigen, true);
        if ($revision === null) {
            throw new DomainException('Primero debes iniciar la revisión de este informe.');
        }
        if ((int) $revision['id_asignacion_revisor'] !== $asignacion->idAsignacion) {
            throw new DomainException('La revisión fue iniciada desde otra asignación; no puedes modificarla.');
        }
        if (($revision['estado_revision'] ?? '') !== 'EN_REVISION') {
            throw new DomainException('La revisión ya está cerrada. Reábrela antes de modificar valores.');
        }
        return $revision;
    }

    private function validarIndicadoresRecibidos(array $actuales, array $valores): void
    {
        $esperados = array_map(static fn(array $fila): int => (int) $fila['id_indicador'], $actuales);
        $recibidos = [];
        foreach (array_keys($valores) as $clave) {
            $id = filter_var((string) $clave, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new InvalidArgumentException('Se recibió un identificador de indicador no válido.');
            }
            $recibidos[] = (int) $id;
        }
        sort($esperados, SORT_NUMERIC);
        sort($recibidos, SORT_NUMERIC);
        if ($esperados !== $recibidos) {
            throw new InvalidArgumentException('La solicitud no contiene exactamente todos los indicadores de esta revisión.');
        }
    }

    private function normalizarDecimal(mixed $valor, string $campo): string
    {
        if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
            throw new InvalidArgumentException($campo . ': el valor no es numérico.');
        }
        $texto = str_replace(',', '.', trim((string) $valor));
        if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $texto)) {
            throw new InvalidArgumentException($campo . ': ingresa un decimal no negativo con hasta dos decimales.');
        }
        $partes = explode('.', $texto, 2);
        $entero = ltrim($partes[0], '0');
        return ($entero === '' ? '0' : $entero) . '.' . str_pad($partes[1] ?? '', 2, '0');
    }

    private function normalizarMotivo(mixed $motivo): ?string
    {
        if ($motivo === null) {
            return null;
        }
        if (!is_string($motivo) && !is_int($motivo)) {
            throw new InvalidArgumentException('El motivo de la corrección no es válido.');
        }
        $motivo = trim((string) $motivo);
        if ($motivo === '') {
            return null;
        }
        if (strlen($motivo) > self::MAX_MOTIVO) {
            throw new InvalidArgumentException('El motivo no puede superar 500 caracteres.');
        }
        return $motivo;
    }

    private function enTransaccion(callable $operacion): mixed
    {
        if ($this->conexion->inTransaction()) {
            throw new \RuntimeException('Ya existe una transacción activa en esta conexión.');
        }
        $this->conexion->beginTransaction();
        try {
            $resultado = $operacion();
            $this->conexion->commit();
            return $resultado;
        } catch (PDOException $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            if ((string) $error->getCode() === '23000') {
                throw new DomainException('Ya existe una revisión para este informe o se detectó un detalle duplicado. Recarga la pantalla.', 0, $error);
            }
            throw $error;
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        }
    }

    private function urlBase(int $rol): string
    {
        return $rol === self::ROL_REGIONAL
            ? '/informes/revision-informe-1-regional'
            : '/informes/revision-informe-1-nacional';
    }

    private function nombreNivel(int $rol): string
    {
        return $rol === self::ROL_REGIONAL ? 'La Coordinación Regional' : 'La Coordinación Nacional';
    }

    private function mensajeNivel(int $rol, string $mensaje): string
    {
        return $this->nombreNivel($rol) . ' ' . $mensaje;
    }

    private function accionAuditoria(int $rol, string $accion): string
    {
        $prefijo = $rol === self::ROL_REGIONAL ? 'REVISION_REGIONAL_I1_' : 'REVISION_NACIONAL_I1_';
        return $prefijo . $accion;
    }

    private function accionMovimiento(int $rol, string $accion): string
    {
        $prefijo = $rol === self::ROL_REGIONAL ? 'REV_REGIONAL_I1_' : 'REV_NACIONAL_I1_';
        return $prefijo . $accion;
    }
}
