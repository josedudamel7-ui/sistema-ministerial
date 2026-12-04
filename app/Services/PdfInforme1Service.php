<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Genera el PDF del Informe 1 siguiendo el formulario de Good News Global.
 * No usa librerías externas ni modifica datos de la base de datos.
 */
final class PdfInforme1Service
{
    private const ANCHO_PAGINA = 612.0; // Carta vertical, en puntos PDF.
    private const ALTO_PAGINA = 792.0;
    private const MARGEN = 40.0;
    private const ANCHO_ETIQUETA = 360.0;
    private const ANCHO_VALOR = 86.0;
    private const ALTO_ENCABEZADO_SECCION = 20.0;

    /**
     * @param array<string,mixed> $metadata
     * @param list<array<string,mixed>> $indicadores
     * @param list<array<string,mixed>> $detalles
     */
    public function generar(
        array $metadata,
        array $indicadores,
        array $detalles,
        int $rol,
        array $anexos = []
    ): string {
        // El nivel determina expresamente si el formulario lleva 19 o 22 filas.
        $nivelesPermitidos = in_array($rol, [2, 3], true)
            ? ['SUBCOORDINADOR', 'REGIONAL']
            : ['SUBCOORDINADOR'];

        $indicadores = array_values(array_filter(
            $indicadores,
            static function (array $indicador) use ($nivelesPermitidos): bool {
                if ((int) ($indicador['activo'] ?? 1) !== 1) {
                    return false;
                }
                $nivel = strtoupper(trim((string) ($indicador['nivel_desde'] ?? '')));
                return $nivel === '' || in_array($nivel, $nivelesPermitidos, true);
            }
        ));

        usort(
            $indicadores,
            static fn (array $a, array $b): int =>
                ((int) ($a['id_indicador'] ?? 0)) <=> ((int) ($b['id_indicador'] ?? 0))
        );

        // El controlador ya filtra por nivel. Este límite adicional evita mostrar
        // accidentalmente indicadores 20-22 en los informes de Sub/Estadal.
        if (in_array($rol, [4, 5], true)) {
            $indicadores = array_values(array_filter(
                $indicadores,
                static fn (array $indicador): bool =>
                    strtoupper(trim((string) ($indicador['nivel_desde'] ?? 'SUBCOORDINADOR'))) === 'SUBCOORDINADOR'
            ));
            $indicadores = array_slice($indicadores, 0, 19);
        } else {
            $indicadores = array_slice($indicadores, 0, 22);
        }

        $detallesPorIndicador = [];
        foreach ($detalles as $detalle) {
            $detallesPorIndicador[(int) ($detalle['id_indicador'] ?? 0)] = $detalle;
        }

        $comandos = [];
        $this->dibujarCabecera($comandos, $metadata, $rol);
        $y = 132.0;

        $grupos = [
            [
                'inicio' => 1,
                'fin' => 5,
                'titulo' => 'Ámbito del Ministerio:',
                'tipo' => 'capellan_voluntario',
            ],
            [
                'inicio' => 6,
                'fin' => 10,
                'titulo' => 'Ministerio en la instalación:',
                'tipo' => 'capellan_voluntario',
            ],
            [
                'inicio' => 11,
                'fin' => 16,
                'titulo' => 'Ministerio fuera de la instalación:',
                'tipo' => 'capellan_voluntario',
            ],
            [
                'inicio' => 17,
                'fin' => 19,
                'titulo' => 'Movilización Comunitaria:',
                'tipo' => 'dentro_fuera',
            ],
            [
                'inicio' => 20,
                'fin' => 22,
                'titulo' => 'Pastoral:',
                'tipo' => 'dentro_fuera',
            ],
        ];

        foreach ($grupos as $grupo) {
            $indicadoresGrupo = array_values(array_filter(
                $indicadores,
                static function (array $indicador) use ($grupo): bool {
                    $id = (int) ($indicador['id_indicador'] ?? 0);
                    return $id >= $grupo['inicio'] && $id <= $grupo['fin'];
                }
            ));

            // Los IDs 20-22 no deben dejar una sección vacía en los niveles de 19.
            if ($indicadoresGrupo === []) {
                continue;
            }

            $y = $this->dibujarTituloSeccion($comandos, $y, $grupo['titulo'], $grupo['tipo']);

            foreach ($indicadoresGrupo as $indicador) {
                $id = (int) ($indicador['id_indicador'] ?? 0);
                $detalle = $detallesPorIndicador[$id] ?? [];
                $nombre = trim((string) ($indicador['nombre'] ?? ''));
                if ($nombre === '') {
                    $nombre = $this->nombreIndicadorPlantilla($id);
                }

                $capellan = $this->valor($detalle['capellan'] ?? null);
                $voluntario = $this->valor($detalle['voluntario'] ?? null);
                $capellanCalculado = $this->valor($detalle['capellan_calculado'] ?? null);
                $voluntarioCalculado = $this->valor($detalle['voluntario_calculado'] ?? null);
                $capellanFinal = $this->valor(
                    $detalle['capellan_final'] ?? ($detalle['capellan_calculado'] ?? null)
                );
                $voluntarioFinal = $this->valor(
                    $detalle['voluntario_final'] ?? ($detalle['voluntario_calculado'] ?? null)
                );

                if ($rol === 5) {
                    $valorCapellan = $capellan;
                    $valorVoluntario = $voluntario;
                } elseif ($rol === 4) {
                    $valorCapellan = $capellanFinal;
                    $valorVoluntario = $voluntarioFinal;
                } elseif ($rol === 3 && strtoupper(trim((string) ($indicador['nivel_desde'] ?? ''))) === 'REGIONAL') {
                    $valorCapellan = $capellan;
                    $valorVoluntario = $voluntario;
                } elseif ($rol === 3) {
                    // Los indicadores 1-19 del consolidado regional son sumas de
                    // las revisiones estadales y no deben tomar valores finales antiguos.
                    $valorCapellan = $capellanCalculado;
                    $valorVoluntario = $voluntarioCalculado;
                } else { // Coordinación Nacional (rol 2): solo acumulados calculados.
                    $valorCapellan = $capellanCalculado;
                    $valorVoluntario = $voluntarioCalculado;
                }

                $y = $this->dibujarFilaIndicador(
                    $comandos,
                    $y,
                    $id > 0 ? $id : (int) (array_search($indicador, $indicadores, true) + 1),
                    $nombre,
                    $valorCapellan,
                    $valorVoluntario
                );
            }
        }

        $y += 4.0;
        $y = $this->dibujarAreaObservaciones($comandos, $y);

        $nombreNivel = (string) ($metadata['nivel'] ?? 'Nivel no definido');
        $idInforme = (string) ($metadata['id_informe'] ?? '');

        // Página 1: el formulario consolidado. Luego, un anexo por cada informe
        // de origen (valores revisados) y, si hubo cambios, su detalle.
        $paginas = [$comandos];
        $totalAnexos = count($anexos);

        foreach (array_values($anexos) as $posicion => $anexo) {
            $paginas[] = $this->construirPaginaAnexo(
                $anexo,
                $posicion + 1,
                $totalAnexos,
                $indicadores,
                $metadata
            );

            foreach ($this->construirPaginasCambios($anexo, $posicion + 1, $totalAnexos) as $paginaCambios) {
                $paginas[] = $paginaCambios;
            }
        }

        $totalPaginas = count($paginas);
        $streams = [];

        foreach ($paginas as $indicePagina => $comandosPagina) {
            $this->dibujarPie($comandosPagina, $nombreNivel, $idInforme, $indicePagina + 1, $totalPaginas);
            $streams[] = implode("\n", $comandosPagina) . "\n";
        }

        return $this->construirPdf($streams);
    }

    /** @param list<string> $comandos */
    private function dibujarPie(
        array &$comandos,
        string $nombreNivel,
        string $idInforme,
        int $pagina,
        int $total
    ): void {
        $this->linea($comandos, self::MARGEN, 761, self::ANCHO_PAGINA - self::MARGEN, 761, 0.70, 0.72, 0.74);
        $this->texto(
            $comandos,
            self::MARGEN,
            766,
            'Sistema de Informes Ministeriales | ' . $nombreNivel . ' | Informe #' . $idInforme,
            6.2,
            0.38,
            0.40,
            0.42
        );

        if ($total > 1) {
            $etiqueta = sprintf('Página %d de %d', $pagina, $total);
            $x = self::ANCHO_PAGINA - self::MARGEN - $this->anchoTexto($etiqueta, 6.2);
        } else {
            $etiqueta = 'Página ' . $pagina;
            $x = 520.0;
        }

        $this->texto($comandos, $x, 766, $etiqueta, 6.2, 0.38, 0.40, 0.42);
    }

    /**
     * Página de anexo: el informe de un subcoordinador con los valores
     * revisados. Los indicadores modificados llevan un asterisco.
     *
     * @param array<string,mixed> $anexo
     * @param list<array<string,mixed>> $indicadores
     * @param array<string,mixed> $metadataBase
     * @return list<string>
     */
    private function construirPaginaAnexo(
        array $anexo,
        int $numero,
        int $total,
        array $indicadores,
        array $metadataBase
    ): array {
        $comandos = [];
        $tipoAnexo = strtoupper(trim((string) ($anexo['tipo_anexo'] ?? 'SUBCOORDINADOR')));
        $esAnexoEstadal = $tipoAnexo === 'ESTADAL';
        $esAnexoRegional = $tipoAnexo === 'REGIONAL';
        $estadoAnexo = trim((string) ($anexo['nombre_estado'] ?? ''));
        $regionAnexo = trim((string) ($anexo['nombre_region'] ?? ''));
        $tipoCabecera = $esAnexoEstadal ? 'ESTADAL' : ($esAnexoRegional ? 'REGIONAL' : 'SUBCOORDINADOR');
        $rolAnexo = $esAnexoEstadal ? 4 : ($esAnexoRegional ? 3 : 5);

        $this->dibujarCabecera($comandos, [
            'tipo_anexo' => $tipoCabecera,
            'persona_completa' => (string) ($anexo['autor'] ?? ''),
            'nombre_estado' => $estadoAnexo,
            'nombre_region' => $regionAnexo,
            'pais_equipo' => (string) ($anexo['pais_equipo'] ?? ''),
            'periodo' => (string) ($metadataBase['periodo'] ?? ''),
        ], $rolAnexo);

        if ($esAnexoEstadal) {
            $tituloAnexo = sprintf('ANEXO %d de %d - Informe estadal del estado %s (informe #%d)', $numero, $total, $estadoAnexo, (int) ($anexo['id_informe'] ?? 0));
        } elseif ($esAnexoRegional) {
            $tituloAnexo = sprintf('ANEXO %d de %d - Informe regional de %s (informe #%d)', $numero, $total, $regionAnexo !== '' ? $regionAnexo : 'región no identificada', (int) ($anexo['id_informe'] ?? 0));
        } else {
            $tituloAnexo = sprintf('ANEXO %d de %d - Informe de subcoordinador (informe #%d)', $numero, $total, (int) ($anexo['id_informe'] ?? 0));
        }

        $this->texto(
            $comandos,
            184.0,
            24.0,
            $tituloAnexo,
            7.0,
            0.30,
            0.30,
            0.30,
            'F2'
        );

        $grupos = [
            ['inicio' => 1, 'fin' => 5, 'titulo' => 'Ámbito del Ministerio:', 'tipo' => 'capellan_voluntario'],
            ['inicio' => 6, 'fin' => 10, 'titulo' => 'Ministerio en la instalación:', 'tipo' => 'capellan_voluntario'],
            ['inicio' => 11, 'fin' => 16, 'titulo' => 'Ministerio fuera de la instalación:', 'tipo' => 'capellan_voluntario'],
            ['inicio' => 17, 'fin' => 19, 'titulo' => 'Movilización Comunitaria:', 'tipo' => 'dentro_fuera'],
        ];
        if ($esAnexoRegional) {
            $grupos[] = ['inicio' => 20, 'fin' => 22, 'titulo' => 'Pastoral:', 'tipo' => 'dentro_fuera'];
        }

        $valores = is_array($anexo['valores'] ?? null) ? $anexo['valores'] : [];
        $modificados = is_array($anexo['modificados'] ?? null) ? $anexo['modificados'] : [];
        $y = 132.0;

        foreach ($grupos as $grupo) {
            $indicadoresGrupo = array_values(array_filter(
                $indicadores,
                static function (array $indicador) use ($grupo): bool {
                    $id = (int) ($indicador['id_indicador'] ?? 0);
                    return $id >= $grupo['inicio'] && $id <= $grupo['fin'];
                }
            ));

            if ($indicadoresGrupo === []) {
                continue;
            }

            $y = $this->dibujarTituloSeccion($comandos, $y, $grupo['titulo'], $grupo['tipo']);

            foreach ($indicadoresGrupo as $indicador) {
                $id = (int) ($indicador['id_indicador'] ?? 0);
                $nombre = trim((string) ($indicador['nombre'] ?? ''));

                if ($nombre === '') {
                    $nombre = $this->nombreIndicadorPlantilla($id);
                }

                if (isset($modificados[$id])) {
                    $nombre .= ' *';
                }

                $fila = is_array($valores[$id] ?? null) ? $valores[$id] : [];

                $y = $this->dibujarFilaIndicador(
                    $comandos,
                    $y,
                    $id,
                    $nombre,
                    $this->valor($fila['capellan'] ?? null),
                    $this->valor($fila['voluntario'] ?? null)
                );
            }
        }

        if ($modificados !== []) {
            $responsable = $esAnexoRegional
                ? 'Coordinación Nacional'
                : ($esAnexoEstadal ? 'Coordinación Regional' : 'Coordinación Estadal');
            $nota = '* Valor modificado por la ' . $responsable . ' durante la revisión. El detalle de los cambios y su motivo está en las páginas siguientes.';
        } elseif (!empty($anexo['revisado'])) {
            $responsable = $esAnexoRegional
                ? 'Coordinación Nacional'
                : ($esAnexoEstadal ? 'Coordinación Regional' : 'Coordinación Estadal');
            $nota = 'Revisado por la ' . $responsable . ' sin modificaciones.';
        } else {
            $nota = $esAnexoEstadal
                ? 'Valores recibidos de la Coordinación Estadal sin una revisión regional registrada.'
                : ($esAnexoRegional
                    ? 'Valores recibidos de la Coordinación Regional sin una revisión nacional registrada.'
                    : 'Valores originales enviados por el subcoordinador (este informe no tiene una revisión registrada).');
        }

        $y += 8.0;

        foreach ($this->envolver($nota, 125) as $linea) {
            $this->texto($comandos, self::MARGEN, $y, $linea, 7.0, 0.20, 0.20, 0.20, 'F1');
            $y += 9.0;
        }

        return $comandos;
    }

    /**
     * Páginas con el detalle de los cambios hechos en la revisión de un
     * informe de origen: valor original, valor revisado y motivo.
     *
     * @param array<string,mixed> $anexo
     * @return list<list<string>>
     */
    private function construirPaginasCambios(array $anexo, int $numero, int $total): array
    {
        $cambios = is_array($anexo['cambios'] ?? null) ? $anexo['cambios'] : [];

        if ($cambios === []) {
            return [];
        }

        $paginas = [];
        $comandos = [];
        $y = $this->cabeceraCambios($comandos, $anexo, $numero, $total, false);

        foreach ($cambios as $cambio) {
            $lineasNombre = $this->envolver(
                sprintf('%d. %s', (int) ($cambio['orden'] ?? 0), (string) ($cambio['nombre'] ?? '')),
                105
            );
            $esDentroExterior = (int) ($cambio['orden'] ?? 0) >= 17;
            $etiquetaUno = $esDentroExterior ? 'Dentro de la instalación' : 'Capellanes';
            $etiquetaDos = $esDentroExterior ? 'Exterior de la instalación' : 'Voluntarios';
            $lineaValores = sprintf(
                '%s: %s -> %s    %s: %s -> %s',
                $etiquetaUno,
                $this->valor($cambio['capellan_original'] ?? null),
                $this->valor($cambio['capellan_revisado'] ?? null),
                $etiquetaDos,
                $this->valor($cambio['voluntario_original'] ?? null),
                $this->valor($cambio['voluntario_revisado'] ?? null)
            );
            $lineasMotivo = $this->envolver('Motivo: ' . (string) ($cambio['motivo'] ?? ''), 115);

            $alto = ((count($lineasNombre) + 1 + count($lineasMotivo)) * 9.0) + 10.0;

            if ($y + $alto > 735.0) {
                $paginas[] = $comandos;
                $comandos = [];
                $y = $this->cabeceraCambios($comandos, $anexo, $numero, $total, true);
            }

            $yLinea = $y;

            foreach ($lineasNombre as $linea) {
                $this->texto($comandos, self::MARGEN, $yLinea, $linea, 7.6, 0.05, 0.05, 0.05, 'F2');
                $yLinea += 9.0;
            }

            $this->texto($comandos, self::MARGEN + 8.0, $yLinea, $lineaValores, 7.4, 0.10, 0.10, 0.10, 'F1');
            $yLinea += 9.0;

            foreach ($lineasMotivo as $linea) {
                $this->texto($comandos, self::MARGEN + 8.0, $yLinea, $linea, 7.2, 0.25, 0.25, 0.25, 'F3');
                $yLinea += 9.0;
            }

            $y += $alto;
            $this->linea($comandos, self::MARGEN, $y - 4.0, self::ANCHO_PAGINA - self::MARGEN, $y - 4.0, 0.80, 0.82, 0.84);
        }

        $paginas[] = $comandos;

        return $paginas;
    }

    /**
     * @param list<string> $comandos
     * @param array<string,mixed> $anexo
     * @return float posición vertical donde comienza el contenido
     */
    private function cabeceraCambios(
        array &$comandos,
        array $anexo,
        int $numero,
        int $total,
        bool $continuacion
    ): float {
        $tipoAnexo = strtoupper(trim((string) ($anexo['tipo_anexo'] ?? 'SUBCOORDINADOR')));
        $esAnexoEstadal = $tipoAnexo === 'ESTADAL';
        $esAnexoRegional = $tipoAnexo === 'REGIONAL';
        $tituloRevision = $esAnexoRegional
            ? 'Cambios realizados en la revisión nacional'
            : ($esAnexoEstadal
                ? 'Cambios realizados en la revisión regional'
                : 'Cambios realizados en la revisión estadal');

        $this->texto(
            $comandos,
            self::MARGEN,
            36.0,
            $tituloRevision . ($continuacion ? ' (continuación)' : ''),
            12.0,
            0.18,
            0.67,
            0.85,
            'F2'
        );
        $this->texto(
            $comandos,
            self::MARGEN,
            56.0,
            sprintf(
                $esAnexoEstadal
                    ? 'Anexo %d de %d - Estado %s / %s (informe #%d)'
                    : 'Anexo %d de %d - %s (informe #%d)',
                ...($esAnexoEstadal
                    ? [$numero, $total, (string) ($anexo['nombre_estado'] ?? 'no identificado'), (string) ($anexo['autor'] ?? 'Coordinación Estadal'), (int) ($anexo['id_informe'] ?? 0)]
                    : [$numero, $total, (string) ($anexo['autor'] ?? ''), (int) ($anexo['id_informe'] ?? 0)])
            ),
            8.0,
            0.05,
            0.05,
            0.05,
            'F2'
        );
        $textoConservacion = $esAnexoRegional
            ? 'Los valores originales entregados por la Coordinación Regional se conservan sin modificación en el sistema.'
            : ($esAnexoEstadal
                ? 'Los valores originales entregados por la Coordinación Estadal se conservan sin modificación en el sistema.'
                : 'Los valores originales enviados por el subcoordinador se conservan sin modificación en el sistema.');
        $this->texto(
            $comandos,
            self::MARGEN,
            68.0,
            $textoConservacion,
            6.8,
            0.30,
            0.30,
            0.30,
            'F3'
        );
        $this->linea($comandos, self::MARGEN, 82.0, self::ANCHO_PAGINA - self::MARGEN, 82.0, 0.45, 0.45, 0.45);

        return 92.0;
    }

    /** @param list<string> $comandos @param array<string,mixed> $metadata */
    private function dibujarCabecera(array &$comandos, array $metadata, int $rol): void
    {
        $logo = __DIR__ . '/../../resources/good_news_global.jpg';
        if (is_file($logo) && is_readable($logo)) {
            $this->imagen($comandos, 43.0, 15.0, 113.0, 44.7, '/Im1');
        }

        $this->texto(
            $comandos,
            184.0,
            42.0,
            'Informe Mensual del Ministerio del Equipo',
            12.0,
            0.18,
            0.67,
            0.85,
            'F2'
        );

        $descripcion = 'Este informe es una compilación mensual de las actividades del personal de varios ministerios en un equipo en particular';
        $this->rectanguloConBorde($comandos, self::MARGEN, 66.0, self::ANCHO_PAGINA - (self::MARGEN * 2), 21.0, true);
        $tamDescripcion = 7.4;
        $xDescripcion = (self::ANCHO_PAGINA - ($this->anchoTexto($descripcion, $tamDescripcion) + 8.0)) / 2.0;
        $this->texto($comandos, max(self::MARGEN + 3, $xDescripcion), 72.5, $descripcion, $tamDescripcion, 0.05, 0.05, 0.05, 'F4');

        $tipoAnexo = strtoupper(trim((string) ($metadata['tipo_anexo'] ?? '')));
        $esAnexoEstadal = $tipoAnexo === 'ESTADAL';
        $esAnexoRegional = $tipoAnexo === 'REGIONAL';
        $nombrePersona = trim((string) ($metadata['persona_completa'] ?? ''));
        $paisEquipo = trim((string) ($metadata['pais_equipo'] ?? ''));
        if ($paisEquipo === '' && !$esAnexoEstadal && !$esAnexoRegional) {
            $paisEquipo = 'Venezuela / Pastoral Penitenciaria';
        }
        $etiquetaPersona = $esAnexoEstadal
            ? 'Coordinador estadal:'
            : ($esAnexoRegional ? 'Coordinador regional:' : 'Persona que completa el formulario:');
        $etiquetaLugar = $esAnexoEstadal ? 'Estado:' : ($esAnexoRegional ? 'Región:' : 'País/Equipo:');
        $valorLugar = $esAnexoEstadal
            ? trim((string) ($metadata['nombre_estado'] ?? 'Estado no identificado'))
            : ($esAnexoRegional
                ? trim((string) ($metadata['nombre_region'] ?? 'Región no identificada'))
                : $paisEquipo);
        $mes = trim((string) ($metadata['periodo'] ?? ''));
        $x = self::MARGEN;
        $ancho = self::ANCHO_PAGINA - (self::MARGEN * 2);
        $c1 = 123.0;
        $c2 = 183.0;
        $c3 = 70.0;
        $c4 = $ancho - $c1 - $c2 - $c3;
        $h1 = 26.0;
        $h2 = 18.0;

        $this->celda($comandos, $x, 87.0, $c1, $h1, $etiquetaPersona, true);
        $this->celda($comandos, $x + $c1, 87.0, $c2, $h1, $nombrePersona, false);
        $this->celda($comandos, $x + $c1 + $c2, 87.0, $c3, $h1, $etiquetaLugar, true);
        $this->celda($comandos, $x + $c1 + $c2 + $c3, 87.0, $c4, $h1, $valorLugar, false);

        $this->celda($comandos, $x, 113.0, $c1, $h2, 'Mes de informe:', true);
        $this->celda($comandos, $x + $c1, 113.0, $c2, $h2, $mes, false);
        $this->rectanguloConBorde($comandos, $x + $c1 + $c2, 113.0, $c3 + $c4, $h2, true);
    }

    /** @param list<string> $comandos */
    private function dibujarTituloSeccion(array &$comandos, float $y, string $titulo, string $tipo): float
    {
        $alto = self::ALTO_ENCABEZADO_SECCION;
        $x = self::MARGEN;
        $anchoTotal = self::ANCHO_PAGINA - (self::MARGEN * 2);
        $this->rectangulo($comandos, $x, $y, $anchoTotal, $alto, 0.91, 0.91, 0.91);
        $this->rectanguloConBorde($comandos, $x, $y, $anchoTotal, $alto, true);
        $this->texto($comandos, $x + 5.0, $y + 5.5, $titulo, 8.1, 0.05, 0.05, 0.05, 'F2');

        if ($tipo !== 'pastoreo') {
            if ($tipo === 'dentro_fuera') {
                $texto1 = 'Dentro de la instalación';
                $texto2 = 'Exterior de la instalación';
            } else {
                $texto1 = 'Dirigido por el capellán';
                $texto2 = 'Dirigido por voluntarios';
            }
            $this->textoCentradoMultilinea($comandos, self::MARGEN + self::ANCHO_ETIQUETA, $y + 2.3, self::ANCHO_VALOR, $texto1, 6.3, 'F1');
            $this->textoCentradoMultilinea($comandos, self::MARGEN + self::ANCHO_ETIQUETA + self::ANCHO_VALOR, $y + 2.3, self::ANCHO_VALOR, $texto2, 6.3, 'F1');
        }

        $x1 = $x + self::ANCHO_ETIQUETA;
        $x2 = $x1 + self::ANCHO_VALOR;
        $this->linea($comandos, $x1, $y, $x1, $y + $alto, 0.12, 0.12, 0.12, true);
        $this->linea($comandos, $x2, $y, $x2, $y + $alto, 0.12, 0.12, 0.12, true);
        return $y + $alto;
    }

    /** @param list<string> $comandos */
    private function dibujarFilaIndicador(
        array &$comandos,
        float $y,
        int $numero,
        string $nombre,
        string $valorCapellan,
        string $valorVoluntario
    ): float {
        $x = self::MARGEN;
        $anchoTotal = self::ANCHO_PAGINA - (self::MARGEN * 2);
        $altoEtiqueta = max(1, (int) floor((self::ANCHO_ETIQUETA - 35) / (7.2 * 0.50)));
        $lineasEtiqueta = $this->envolver($numero . '. ' . $nombre, $altoEtiqueta);
        $lineasCapellan = $this->envolver($valorCapellan, 22);
        $lineasVoluntario = $this->envolver($valorVoluntario, 22);
        $maxLineas = max(count($lineasEtiqueta), count($lineasCapellan), count($lineasVoluntario));
        $alto = max(18.0, ($maxLineas * 8.0) + 4.5);

        $this->rectanguloConBorde($comandos, $x, $y, $anchoTotal, $alto, true);
        $this->linea($comandos, $x + self::ANCHO_ETIQUETA, $y, $x + self::ANCHO_ETIQUETA, $y + $alto, 0.12, 0.12, 0.12, true);
        $this->linea($comandos, $x + self::ANCHO_ETIQUETA + self::ANCHO_VALOR, $y, $x + self::ANCHO_ETIQUETA + self::ANCHO_VALOR, $y + $alto, 0.12, 0.12, 0.12, true);

        $this->textoMultilinea($comandos, $x + 6.0, $y + 4.0, $lineasEtiqueta, 7.6, 0.05, 0.05, 0.05, 'F1', 8.0);

        // Los valores finales se muestran centrados vertical y horizontalmente,
        // con mayor tamaño y en negrita para facilitar su lectura.
        $tamValor = 9.2;
        $xCeldaCapellan = $x + self::ANCHO_ETIQUETA;
        $xCeldaVoluntario = $xCeldaCapellan + self::ANCHO_VALOR;
        $topValor = $y + (($alto - $tamValor) / 2.0);
        $xValorCapellan = $xCeldaCapellan + ((self::ANCHO_VALOR - $this->anchoTexto($valorCapellan, $tamValor)) / 2.0);
        $xValorVoluntario = $xCeldaVoluntario + ((self::ANCHO_VALOR - $this->anchoTexto($valorVoluntario, $tamValor)) / 2.0);
        $this->texto($comandos, $xValorCapellan, $topValor, $valorCapellan, $tamValor, 0.05, 0.05, 0.05, 'F2');
        $this->texto($comandos, $xValorVoluntario, $topValor, $valorVoluntario, $tamValor, 0.05, 0.05, 0.05, 'F2');

        return $y + $alto;
    }

    /** @param list<string> $comandos */
    private function dibujarAreaObservaciones(array &$comandos, float $y): float
    {
        $x = self::MARGEN;
        $ancho = self::ANCHO_PAGINA - (self::MARGEN * 2);
        $altoTitulo = 18.0;
        $altoNotas = 28.0;
        $this->rectangulo($comandos, $x, $y, $ancho, $altoTitulo, 0.91, 0.91, 0.91);
        $this->rectanguloConBorde($comandos, $x, $y, $ancho, $altoTitulo, true);
        $this->texto(
            $comandos,
            $x + 5.0,
            $y + 4.0,
            'Preocupaciones / Solicitudes de oración y Testimonios / Historia para compartir:',
            7.5,
            0.05,
            0.05,
            0.05,
            'F2'
        );
        $this->rectanguloConBorde($comandos, $x, $y + $altoTitulo, $ancho, $altoNotas, false);
        $lineasVoluntariado = [
            'POR EL VOLUNTARIADO PROVISION Y SE MANTENGA SANO/',
            'PARA QUE LAS PUERTASE MANTENGA ABIERTA/',
            'POR NUEVOS VOLUNTARIOS',
        ];
        $tamVoluntariado = 6.5;
        $interlineadoVoluntariado = 7.0;
        $topVoluntariado = $y + $altoTitulo + (($altoNotas - (count($lineasVoluntariado) * $interlineadoVoluntariado)) / 2.0);
        foreach ($lineasVoluntariado as $indice => $lineaVoluntariado) {
            $xVoluntariado = $x + (($ancho - $this->anchoTexto($lineaVoluntariado, $tamVoluntariado)) / 2.0);
            $this->texto(
                $comandos,
                $xVoluntariado,
                $topVoluntariado + ($indice * $interlineadoVoluntariado),
                $lineaVoluntariado,
                $tamVoluntariado,
                0.05,
                0.05,
                0.05,
                'F2'
            );
        }
        return $y + $altoTitulo + $altoNotas;
    }

    /** @param list<string> $comandos */
    private function celda(array &$comandos, float $x, float $y, float $ancho, float $alto, string $contenido, bool $negrita): void
    {
        $this->rectanguloConBorde($comandos, $x, $y, $ancho, $alto, true);
        $tam = $negrita ? 7.0 : 7.5;
        $lineas = $this->envolver($contenido, max(8, (int) floor(($ancho - 8) / ($tam * 0.50))));
        $lineas = array_slice($lineas, 0, 3);
        $this->textoMultilinea($comandos, $x + 4.0, $y + 4.0, $lineas, $tam, 0.05, 0.05, 0.05, $negrita ? 'F2' : 'F1', 8.0);
    }

    /** @param list<string> $comandos */
    private function textoCentradoMultilinea(array &$comandos, float $x, float $y, float $ancho, string $texto, float $tam, string $fuente): void
    {
        $lineas = $this->envolver($texto, 17);
        $lineas = array_slice($lineas, 0, 3);
        $altoTexto = count($lineas) * 7.0;
        $top = $y + ((self::ALTO_ENCABEZADO_SECCION - $altoTexto) / 2.0);
        foreach ($lineas as $linea) {
            $xx = $x + (($ancho - $this->anchoTexto($linea, $tam)) / 2.0);
            $this->texto($comandos, $xx, $top, $linea, $tam, 0.05, 0.05, 0.05, $fuente);
            $top += 7.0;
        }
    }

    /** @param list<string> $comandos @param list<string> $lineas */
    private function textoMultilinea(
        array &$comandos,
        float $x,
        float $y,
        array $lineas,
        float $tam,
        float $r,
        float $g,
        float $b,
        string $fuente,
        float $interlineado
    ): void {
        foreach ($lineas as $linea) {
            $this->texto($comandos, $x, $y, $linea, $tam, $r, $g, $b, $fuente);
            $y += $interlineado;
        }
    }

    /** @param list<string> $comandos */
    private function texto(
        array &$comandos,
        float $x,
        float $top,
        string $texto,
        float $tam,
        float $r = 0.1,
        float $g = 0.1,
        float $b = 0.1,
        string $fuente = 'F1'
    ): void {
        $y = self::ALTO_PAGINA - $top - $tam;
        $textoPdf = $this->escaparTexto($texto);
        $comandos[] = sprintf(
            '%.3F %.3F %.3F rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',
            $r,
            $g,
            $b,
            $fuente,
            $tam,
            $x,
            $y,
            $textoPdf
        );
    }

    /** @param list<string> $comandos */
    private function imagen(array &$comandos, float $x, float $top, float $ancho, float $alto, string $nombre): void
    {
        $y = self::ALTO_PAGINA - $top - $alto;
        $comandos[] = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm %s Do Q', $ancho, $alto, $x, $y, $nombre);
    }

    /** @param list<string> $comandos */
    private function rectangulo(array &$comandos, float $x, float $top, float $ancho, float $alto, float $r, float $g, float $b): void
    {
        $y = self::ALTO_PAGINA - $top - $alto;
        $comandos[] = sprintf('%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f', $r, $g, $b, $x, $y, $ancho, $alto);
    }

    /** @param list<string> $comandos */
    private function rectanguloConBorde(array &$comandos, float $x, float $top, float $ancho, float $alto, bool $discontinuo = false): void
    {
        $y = self::ALTO_PAGINA - $top - $alto;
        $patron = '[] 0 d';
        $comandos[] = sprintf('0.12 0.12 0.12 RG 0.45 w %s %.2F %.2F %.2F %.2F re S [] 0 d', $patron, $x, $y, $ancho, $alto);
    }

    /** @param list<string> $comandos */
    private function linea(array &$comandos, float $x1, float $top1, float $x2, float $top2, float $r, float $g, float $b, bool $discontinua = false): void
    {
        $y1 = self::ALTO_PAGINA - $top1;
        $y2 = self::ALTO_PAGINA - $top2;
        $patron = '[] 0 d';
        $comandos[] = sprintf('%.3F %.3F %.3F RG 0.45 w %s %.2F %.2F m %.2F %.2F l S [] 0 d', $r, $g, $b, $patron, $x1, $y1, $x2, $y2);
    }

    /** @return list<string> */
    private function envolver(string $texto, int $maxCaracteres): array
    {
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $segmentos = explode("\n", $texto);
        $lineas = [];
        foreach ($segmentos as $segmento) {
            $segmento = trim(preg_replace('/[ \t]+/u', ' ', $segmento) ?? $segmento);
            if ($segmento === '') {
                $lineas[] = '';
                continue;
            }
            foreach (explode("\n", wordwrap($segmento, max(4, $maxCaracteres), "\n", true)) as $linea) {
                $lineas[] = $linea;
            }
        }
        while (count($lineas) > 1 && end($lineas) === '') {
            array_pop($lineas);
        }
        return $lineas === [] ? ['-'] : $lineas;
    }

    private function valor(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '-';
        }
        if (is_numeric($valor)) {
            $normalizado = (string) $valor;
            if (str_contains($normalizado, '.')) {
                $normalizado = rtrim(rtrim($normalizado, '0'), '.');
            }
            return $normalizado === '' ? '0' : $normalizado;
        }
        $texto = trim((string) $valor);
        return $texto !== '' ? $texto : '-';
    }

    private function nombreIndicadorPlantilla(int $id): string
    {
        $nombres = [
            1 => 'Decisiones totales por Cristo este mes:',
            2 => 'Instalaciones que reciben el ministerio:',
            3 => 'Visitas a las instalaciones',
            4 => 'Personas que sirven en las instalaciones:',
            5 => 'Horario en la instalación:',
            6 => 'Servicios / Reuniones:',
            7 => 'Asistencia a Servicios / Reuniones:',
            8 => 'Reclusos Asesorados:',
            9 => 'Personal Penitenciario Atendido:',
            10 => 'Número Total de Bautismos',
            11 => 'Servicios / Reuniones con Familias de Reclusos:',
            12 => 'Asistencia de Miembros de la Familia a Servicios / Reuniones:',
            13 => 'Visitas a Familias de Reclusos:',
            14 => 'Miembros de la Familia de Reclusos Asesorados:',
            15 => 'Familias del Personal Penitenciario Visitadas:',
            16 => 'Horas Fuera de la Instalación en el Ministerio:',
            17 => 'Iglesias/Organizaciones involucradas en el Ministerio:',
            18 => 'Visitas y presentaciones del Ministerio en',
            19 => 'Horas dedicadas a movilizar comunidades:',
            20 => 'Reuniones del equipo de capellanes:',
            21 => 'Visitas al sitio / capellanes por el Director Nacional:',
            22 => 'Horas dedicadas a guiar a los capellanes:',
        ];
        return $nombres[$id] ?? ('Indicador ' . $id);
    }

    private function anchoTexto(string $texto, float $tam): float
    {
        $texto = $this->convertirTexto($texto);
        return strlen($texto) * $tam * 0.48;
    }

    private function convertirTexto(string $texto): string
    {
        $texto = str_replace(["\r", "\n", "\t"], ' ', $texto);
        if (function_exists('iconv')) {
            $convertido = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $texto);
            if ($convertido !== false) {
                return $convertido;
            }
        }
        return $texto;
    }

    private function escaparTexto(string $texto): string
    {
        $texto = $this->convertirTexto($texto);
        $texto = str_replace('\\', '\\\\', $texto);
        $texto = str_replace('(', '\\(', $texto);
        $texto = str_replace(')', '\\)', $texto);
        return $texto;
    }

    /** @param list<string> $streams */
    private function construirPdf(array $streams): string
    {
        $objetos = [];
        $objetos[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objetos[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objetos[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objetos[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>';
        $objetos[6] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-BoldOblique /Encoding /WinAnsiEncoding >>';

        $numeroImagen = 7;
        $rutaLogo = __DIR__ . '/../../resources/good_news_global.jpg';
        $logo = is_file($rutaLogo) && is_readable($rutaLogo) ? file_get_contents($rutaLogo) : false;
        $hayLogo = is_string($logo) && $logo !== '';
        if ($hayLogo) {
            $dimensiones = @getimagesize($rutaLogo);
            if (!is_array($dimensiones)) {
                $hayLogo = false;
            } else {
                $objetos[$numeroImagen] = "<< /Type /XObject /Subtype /Image /Width " . (int) $dimensiones[0]
                    . " /Height " . (int) $dimensiones[1]
                    . " /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($logo)
                    . " >>\nstream\n" . $logo . "\nendstream";
            }
        }

        $siguienteObjeto = $hayLogo ? 8 : 7;
        $referenciasPaginas = [];
        foreach ($streams as $stream) {
            $numeroPagina = $siguienteObjeto++;
            $numeroContenido = $siguienteObjeto++;
            $referenciasPaginas[] = $numeroPagina . ' 0 R';
            $xObject = $hayLogo ? ' /XObject << /Im1 ' . $numeroImagen . ' 0 R >>' : '';
            $objetos[$numeroPagina] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '
                . self::ANCHO_PAGINA . ' ' . self::ALTO_PAGINA
                . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R /F4 6 0 R >>'
                . $xObject . ' >> /Contents ' . $numeroContenido . ' 0 R >>';
            $objetos[$numeroContenido] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }
        $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $referenciasPaginas) . '] /Count ' . count($streams) . ' >>';
        ksort($objetos);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        $maxObjeto = max(array_keys($objetos));
        for ($i = 1; $i <= $maxObjeto; $i++) {
            $offsets[$i] = strlen($pdf);
            $pdf .= $i . " 0 obj\n" . ($objetos[$i] ?? '<< >>') . "\nendobj\n";
        }

        $inicioXref = strlen($pdf);
        $pdf .= "xref\n0 " . ($maxObjeto + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxObjeto; $i++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$i]) . "\n";
        }
        $pdf .= "trailer\n<< /Size " . ($maxObjeto + 1) . " /Root 1 0 R >>\nstartxref\n" . $inicioXref . "\n%%EOF";
        return $pdf;
    }
}
