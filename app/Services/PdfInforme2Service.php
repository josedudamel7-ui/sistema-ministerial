<?php

declare(strict_types=1);

namespace App\Services;

/** Genera el PDF regional o nacional del Informe 2 sin dependencias externas. */
final class PdfInforme2Service
{
    private const W = 792.0; // Carta horizontal.
    private const H = 612.0;
    private const M = 22.0;
    private const AZUL = [0.04, 0.27, 0.78];

    private const SECCIONES = [
        ['titulo' => '1. ALCANCE DEL MINISTERIO', 'desde' => 1, 'hasta' => 6],
        ['titulo' => '2. MINISTERIO DENTRO DE LOS RECINTOS', 'desde' => 7, 'hasta' => 10],
        ['titulo' => '3. MINISTERIO FUERA DE LOS RECINTOS', 'desde' => 11, 'hasta' => 16],
        ['titulo' => '4. MOVILIZACIÓN COMUNITARIA', 'desde' => 17, 'hasta' => 19],
        ['titulo' => '5. PASTORAL', 'desde' => 20, 'hasta' => 22],
    ];

    /** Cuántas secciones se apilan como máximo en una misma página (la imagen muestra 2). */
    private const SECCIONES_POR_PAGINA = 2;

    // Tipografía (puntos).
    private const F_TITULO = 6.8;
    private const F_DIM = 5.6;
    private const F_TEXTO = 7.0;
    private const F_NUMERO = 8.5;
    private const F_TOTAL_ETIQUETA = 8.5;
    private const F_TOTAL_NUMERO = 9.0;

    // Alturas y espacios (puntos).
    private const INICIO = 58.0;      // Donde empieza el contenido, debajo de la línea azul.
    private const LIMITE = 578.0;     // Máximo hasta donde se dibuja (deja espacio al pie de página).
    private const ALTO_BARRA = 16.0;  // Barra gris con el título de la sección.
    private const ALTO_DIM = 13.0;    // Fila de dimensiones (Capellán / Voluntario, etc.).
    private const ALTO_FILA = 17.0;
    private const ALTO_TOTAL = 19.0;
    private const SEPARACION = 12.0;  // Espacio entre secciones.
    private const ANCHO_BARRA = 292.0;

    /** Anchos Helvetica (por 1000 em) de los caracteres 32..126. */
    private const ANCHO_NORMAL = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556,
        278, 278, 584, 584, 584, 556, 1015,
        667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
        278, 278, 278, 469, 556, 333,
        556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500,
        334, 260, 334, 584,
    ];

    /** Anchos Helvetica-Bold (por 1000 em) de los caracteres 32..126. */
    private const ANCHO_NEGRITA = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556,
        333, 333, 584, 584, 584, 611, 975,
        722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
        333, 278, 333, 584, 556, 333,
        556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500,
        389, 280, 389, 584,
    ];

    /** Letras acentuadas (Windows-1252) → letra base, solo para medir el ancho. */
    private const ACENTOS = [
        "\xC0" => 'A', "\xC1" => 'A', "\xC2" => 'A', "\xC4" => 'A', "\xC7" => 'C',
        "\xC8" => 'E', "\xC9" => 'E', "\xCA" => 'E', "\xCB" => 'E',
        "\xCC" => 'I', "\xCD" => 'I', "\xCE" => 'I', "\xCF" => 'I', "\xD1" => 'N',
        "\xD2" => 'O', "\xD3" => 'O', "\xD4" => 'O', "\xD6" => 'O',
        "\xD9" => 'U', "\xDA" => 'U', "\xDB" => 'U', "\xDC" => 'U',
        "\xE0" => 'a', "\xE1" => 'a', "\xE2" => 'a', "\xE4" => 'a', "\xE7" => 'c',
        "\xE8" => 'e', "\xE9" => 'e', "\xEA" => 'e', "\xEB" => 'e',
        "\xEC" => 'i', "\xED" => 'i', "\xEE" => 'i', "\xEF" => 'i', "\xF1" => 'n',
        "\xF2" => 'o', "\xF3" => 'o', "\xF4" => 'o', "\xF6" => 'o',
        "\xF9" => 'u', "\xFA" => 'u', "\xFB" => 'u', "\xFC" => 'u',
        "\xBA" => '*', "\xB7" => '.', "\x85" => '.',
    ];

    /** @var list<list<string>> Comandos de dibujo de cada página ya cerrada. */
    private array $paginas = [];
    /** @var list<string> Comandos de la página que se está dibujando. */
    private array $cmd = [];
    private float $y = 0.0;
    private int $seccionesEnPagina = 0;
    private string $periodoTexto = '';

    /** @param array<string,mixed> $informe @param object $periodo @param list<array<string,mixed>> $catalogo @param list<array<string,mixed>> $registros @param array<int,array<int,array<string,mixed>>> $detallesPorRegistro */
    public function generar(
        array $informe,
        object $periodo,
        array $catalogo,
        array $registros,
        array $detallesPorRegistro,
        bool $esNacional = true,
        array $modificacionesNacionales = []
    ): string
    {
        usort($catalogo, static fn(array $a, array $b): int => ((int)($a['orden'] ?? 0)) <=> ((int)($b['orden'] ?? 0)));
        $porOrden = [];
        foreach ($catalogo as $indicador) {
            $orden = (int)($indicador['orden'] ?? 0);
            if ($orden >= 1 && $orden <= 22) $porOrden[$orden] = $indicador;
        }

        $meses = [1=>'ENERO',2=>'FEBRERO',3=>'MARZO',4=>'ABRIL',5=>'MAYO',6=>'JUNIO',7=>'JULIO',8=>'AGOSTO',9=>'SEPTIEMBRE',10=>'OCTUBRE',11=>'NOVIEMBRE',12=>'DICIEMBRE'];
        $mes = $meses[(int)($periodo->mes ?? 0)] ?? (string)($periodo->mes ?? '');
        $this->periodoTexto = 'PERÍODO: ' . $mes . ' ' . (string)($periodo->anio ?? '');

        $this->paginas = [];
        $this->cmd = [];
        $this->y = 0.0;
        $this->seccionesEnPagina = 0;

        $registros = array_values($registros);
        foreach (self::SECCIONES as $seccion) {
            $indicadores = [];
            for ($orden = $seccion['desde']; $orden <= $seccion['hasta']; $orden++) {
                if (isset($porOrden[$orden])) $indicadores[] = $porOrden[$orden];
            }
            if ($indicadores === []) continue;
            $this->dibujarSeccion($seccion['titulo'], $indicadores, $registros, $detallesPorRegistro, $esNacional);
        }

        if ($this->cmd !== []) $this->paginas[] = $this->cmd;
        $this->cmd = [];
        if ($this->paginas === []) throw new \RuntimeException('No hay indicadores activos para generar el PDF del Informe 2.');

        // El PDF nacional anexa solo las correcciones nacionales justificadas,
        // sin imprimir de nuevo los informes regionales de origen.
        if ($esNacional && $modificacionesNacionales !== []) {
            $this->dibujarAnexoModificaciones($modificacionesNacionales);
        }

        // El pie "Página X de N" se agrega al final, cuando ya se conoce el total.
        $total = count($this->paginas);
        $streams = [];
        foreach ($this->paginas as $i => $cmd) {
            $this->textoCentrado($cmd, self::W / 2, self::H - 26, 'Página ' . ($i + 1) . ' de ' . $total, 8.0, false);
            $streams[] = implode("\n", $cmd) . "\n";
        }
        $this->paginas = [];
        return $this->construirPdf($streams);
    }

    /** Crea páginas al final del PDF con anotaciones de valores modificados por Nacional. */
    private function dibujarAnexoModificaciones(array $modificaciones): void
    {
        if ($modificaciones === []) {
            return;
        }

        $this->nuevaPaginaAnexo();
        $this->dibujarTextoAnexo(
            'Este anexo contiene únicamente cambios de valores realizados por la Coordinación Nacional, con su valor anterior, valor nuevo y motivo declarado.',
            8.3,
            false
        );
        $this->y += 8.0;

        foreach ($modificaciones as $modificacion) {
            $registroTexto = sprintf(
                'Registro %s · Estado: %s · Institución: %s',
                (string) ($modificacion['numero_registro'] ?? ''),
                (string) ($modificacion['nombre_estado'] ?? ''),
                (string) ($modificacion['nombre_institucion'] ?? '')
            );
            $indicadorTexto = sprintf(
                'Indicador %s: %s',
                (string) ($modificacion['orden_indicador'] ?? ''),
                (string) ($modificacion['nombre_indicador'] ?? '')
            );
            $usuarioTexto = sprintf(
                'Modificado por: %s · Fecha y hora: %s',
                (string) ($modificacion['usuario_modificador'] ?? 'Usuario no identificado'),
                (string) ($modificacion['fecha_hora'] ?? '')
            );
            $anteriorTexto = sprintf(
                'Valores anteriores: %s = %s; %s = %s',
                (string) ($modificacion['dimension_1'] ?? 'Dimensión 1'),
                (string) ($modificacion['valor_1_anterior'] ?? ''),
                (string) ($modificacion['dimension_2'] ?? 'Dimensión 2'),
                (string) ($modificacion['valor_2_anterior'] ?? '')
            );
            $nuevoTexto = sprintf(
                'Valores nuevos: %s = %s; %s = %s',
                (string) ($modificacion['dimension_1'] ?? 'Dimensión 1'),
                (string) ($modificacion['valor_1_nuevo'] ?? ''),
                (string) ($modificacion['dimension_2'] ?? 'Dimensión 2'),
                (string) ($modificacion['valor_2_nuevo'] ?? '')
            );
            $motivoTexto = 'Motivo de la modificación: ' . trim((string) ($modificacion['motivo_modificacion'] ?? ''));

            $campos = [
                [$registroTexto, true],
                [$indicadorTexto, true],
                [$usuarioTexto, false],
                [$anteriorTexto, false],
                [$nuevoTexto, false],
                [$motivoTexto, false],
            ];
            $lineasDibujadas = [];
            foreach ($campos as [$texto, $negrita]) {
                $fuente = $negrita ? 8.4 : 8.1;
                $lineas = $this->envolver(
                    $this->safe((string) $texto),
                    self::W - (self::M * 2) - 18.0,
                    $fuente,
                    (bool) $negrita
                );
                foreach ($lineas as $linea) {
                    $lineasDibujadas[] = [$linea, $fuente, (bool) $negrita];
                }
            }

            $altoLinea = 10.5;
            $altoCaja = 14.0 + (count($lineasDibujadas) * $altoLinea) + 8.0;
            if ($this->y + $altoCaja > self::LIMITE && $this->y > self::INICIO) {
                $this->nuevaPaginaAnexo();
            }

            $anchoCaja = self::W - (self::M * 2);
            $this->cmd[] = sprintf(
                '0.58 0.64 0.72 RG 0.65 w %.2F %.2F %.2F %.2F re S',
                self::M,
                self::H - $this->y - $altoCaja,
                $anchoCaja,
                $altoCaja
            );
            $topLinea = $this->y + 7.0;
            foreach ($lineasDibujadas as [$linea, $fuente, $negrita]) {
                $yPdf = self::H - $topLinea - $fuente;
                $this->cmd[] = sprintf(
                    '0.08 0.08 0.08 rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',
                    $negrita ? 'F2' : 'F1',
                    $fuente,
                    self::M + 8.0,
                    $yPdf,
                    $this->escape($linea)
                );
                $topLinea += $altoLinea;
            }
            $this->y += $altoCaja + 8.0;
        }

        if ($this->cmd !== []) {
            $this->paginas[] = $this->cmd;
            $this->cmd = [];
        }
    }

    /** Inicia una página con encabezado específico para el anexo de modificaciones. */
    private function nuevaPaginaAnexo(): void
    {
        if ($this->cmd !== []) {
            $this->paginas[] = $this->cmd;
        }
        $this->cmd = [];
        $this->imagenLogo($this->cmd, self::M, 8, 108, 36);
        $this->textoCentrado($this->cmd, self::W / 2, 12, 'ANEXO DE MODIFICACIONES NACIONALES', 13.0, true, self::AZUL);
        $this->textoCentrado($this->cmd, self::W / 2, 34, $this->periodoTexto, 8.5, false);
        $this->cmd[] = sprintf(
            '%.3F %.3F %.3F RG 1.2 w %.2F %.2F m %.2F %.2F l S',
            self::AZUL[0], self::AZUL[1], self::AZUL[2], self::M, self::H - 50, self::W - self::M, self::H - 50
        );
        $this->y = self::INICIO;
        $this->seccionesEnPagina = 0;
    }

    /** Dibuja texto del anexo con salto automático de línea. */
    private function dibujarTextoAnexo(string $texto, float $fuente, bool $negrita): void
    {
        $lineas = $this->envolver(
            $this->safe($texto),
            self::W - (self::M * 2),
            $fuente,
            $negrita
        );
        foreach ($lineas as $linea) {
            $this->cmd[] = sprintf(
                '0.08 0.08 0.08 rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',
                $negrita ? 'F2' : 'F1',
                $fuente,
                self::M,
                self::H - $this->y - $fuente,
                $this->escape($linea)
            );
            $this->y += $fuente + 2.0;
        }
    }

    /** Dibuja una sección (barra gris + tabla). Si no cabe, continúa en otra página repitiendo el encabezado. */
    private function dibujarSeccion(string $titulo, array $indicadores, array $registros, array $detalles, bool $esNacional): void
    {
        $campo1 = $esNacional ? 'valor_1_final' : 'valor_1';
        $campo2 = $esNacional ? 'valor_2_final' : 'valor_2';
        $n = count($indicadores);

        // Columnas: las de texto son más angostas cuando hay más indicadores.
        $x0 = self::M;
        $anchoTabla = self::W - (self::M * 2);
        $wLabels = $anchoTabla * max(0.18, min(0.34, 0.215 + (6 - $n) * 0.0245));
        $wEstado = $wLabels * 0.41;
        $wInstitucion = $wLabels - $wEstado;
        $wDim = ($anchoTabla - $wLabels) / ($n * 2);

        // La cabecera crece según el título de indicador que necesite más líneas.
        $maxLineas = 1;
        foreach ($indicadores as $indicador) {
            $lineas = $this->envolver($this->safe($this->tituloIndicador($indicador)), ($wDim * 2) - 6, self::F_TITULO, true);
            $maxLineas = max($maxLineas, count($lineas));
        }
        $h1 = max(34.0, $maxLineas * (self::F_TITULO + 1.4) + 8.0);
        $h2 = self::ALTO_DIM;
        $altoCabecera = self::ALTO_BARRA + 9.0 + $h1 + $h2;

        // Totales sobre todos los registros (no solo los de la página).
        $totales = [];
        foreach ($indicadores as $indicador) $totales[(int)$indicador['id_indicador_2']] = [0.0, 0.0];
        foreach ($registros as $registro) {
            $idRegistro = (int)$registro['id_registro'];
            foreach ($indicadores as $indicador) {
                $idIndicador = (int)$indicador['id_indicador_2'];
                $d = $detalles[$idRegistro][$idIndicador] ?? [];
                $totales[$idIndicador][0] += (float)($d[$campo1] ?? 0);
                $totales[$idIndicador][1] += (float)($d[$campo2] ?? 0);
            }
        }

        $total = count($registros);
        $indice = 0;
        do {
            // ¿Cabe el encabezado con al menos una fila (y los totales si es la última)?
            $primeraFila = $total > 0 ? $this->altoFila($registros[$indice], $wEstado, $wInstitucion) : 0.0;
            $esUltima = ($total - $indice) <= 1;
            $minimo = $altoCabecera + $primeraFila + ($esUltima ? self::ALTO_TOTAL : 0.0);
            $paginaLlena = $indice === 0 && $this->seccionesEnPagina >= self::SECCIONES_POR_PAGINA;
            $noCabe = $this->y + $minimo > self::LIMITE && $this->y > self::INICIO;
            if ($this->cmd === [] || $paginaLlena || $noCabe) $this->nuevaPagina();
            $this->seccionesEnPagina++;

            // Barra gris con el título de la sección.
            $tituloBarra = $this->safe($indice > 0 ? $titulo . ' (CONT.)' : $titulo);
            $wBarra = max(self::ANCHO_BARRA, $this->anchoTexto($tituloBarra, 8.5, true) + 18);
            $this->cmd[] = sprintf('0.94 0.94 0.94 rg %.2F %.2F %.2F %.2F re f', $x0, self::H - $this->y - self::ALTO_BARRA, $wBarra, self::ALTO_BARRA);
            $this->text($this->cmd, $x0 + 8, $this->y + (self::ALTO_BARRA - 8.5) / 2 - 0.8, $tituloBarra, 8.5, true);

            // Cabecera de la tabla.
            $yt = $this->y + self::ALTO_BARRA + 9.0;
            $this->cell($this->cmd, $x0, $yt, $wEstado, $h1 + $h2, 'ESTADO', self::F_TITULO, true, true);
            $this->cell($this->cmd, $x0 + $wEstado, $yt, $wInstitucion, $h1 + $h2, 'INSTITUCIÓN', self::F_TITULO, true, true);
            $x = $x0 + $wEstado + $wInstitucion;
            foreach ($indicadores as $indicador) {
                $this->cell($this->cmd, $x, $yt, $wDim * 2, $h1, $this->tituloIndicador($indicador), self::F_TITULO, true, true);
                $x += $wDim * 2;
            }
            $x = $x0 + $wEstado + $wInstitucion;
            foreach ($indicadores as $indicador) {
                $this->cell($this->cmd, $x, $yt + $h1, $wDim, $h2, $this->dimensionCorta((string)($indicador['dimension_1'] ?? 'Dimensión 1')), self::F_DIM, true, true);
                $this->cell($this->cmd, $x + $wDim, $yt + $h1, $wDim, $h2, $this->dimensionCorta((string)($indicador['dimension_2'] ?? 'Dimensión 2')), self::F_DIM, true, true);
                $x += $wDim * 2;
            }
            $this->y = $yt + $h1 + $h2;

            // Filas de datos.
            $filasBloque = 0;
            while ($indice < $total) {
                $registro = $registros[$indice];
                $alto = $this->altoFila($registro, $wEstado, $wInstitucion);
                $ultima = $indice === $total - 1;
                if ($filasBloque > 0 && $this->y + $alto + ($ultima ? self::ALTO_TOTAL : 0.0) > self::LIMITE) break;

                $x = $x0;
                $this->cell($this->cmd, $x, $this->y, $wEstado, $alto, (string)($registro['nombre_estado'] ?? ''), self::F_TEXTO, false, false);
                $x += $wEstado;
                $this->cell($this->cmd, $x, $this->y, $wInstitucion, $alto, (string)($registro['nombre_institucion'] ?? ''), self::F_TEXTO, false, false);
                $x += $wInstitucion;
                $idRegistro = (int)$registro['id_registro'];
                foreach ($indicadores as $indicador) {
                    $d = $detalles[$idRegistro][(int)$indicador['id_indicador_2']] ?? [];
                    $this->cell($this->cmd, $x, $this->y, $wDim, $alto, $this->numero($d[$campo1] ?? null), self::F_NUMERO, true, true);
                    $this->cell($this->cmd, $x + $wDim, $this->y, $wDim, $alto, $this->numero($d[$campo2] ?? null), self::F_NUMERO, true, true);
                    $x += $wDim * 2;
                }
                $this->y += $alto;
                $indice++;
                $filasBloque++;
            }

            // Fila de totales (solo cuando ya se dibujaron todas las filas).
            if ($indice >= $total) {
                $x = $x0;
                $this->cell($this->cmd, $x, $this->y, $wEstado + $wInstitucion, self::ALTO_TOTAL, 'TOTALES', self::F_TOTAL_ETIQUETA, true, false);
                $x += $wEstado + $wInstitucion;
                foreach ($indicadores as $indicador) {
                    $idIndicador = (int)$indicador['id_indicador_2'];
                    $this->cell($this->cmd, $x, $this->y, $wDim, self::ALTO_TOTAL, $this->numero($totales[$idIndicador][0]), self::F_TOTAL_NUMERO, true, true);
                    $this->cell($this->cmd, $x + $wDim, $this->y, $wDim, self::ALTO_TOTAL, $this->numero($totales[$idIndicador][1]), self::F_TOTAL_NUMERO, true, true);
                    $x += $wDim * 2;
                }
                $this->y += self::ALTO_TOTAL;
            }
        } while ($indice < $total);

        $this->y += self::SEPARACION;
    }

    /** Abre una página nueva con el encabezado: logo, título azul centrado, período y línea azul. */
    private function nuevaPagina(): void
    {
        if ($this->cmd !== []) $this->paginas[] = $this->cmd;
        $this->cmd = [];

        $this->imagenLogo($this->cmd, self::M, 8, 108, 36);
        $this->textoCentrado($this->cmd, self::W / 2, 13, 'ESTADÍSTICA REGIONAL', 16, true, self::AZUL);
        $this->textoCentrado($this->cmd, self::W / 2, 36, $this->periodoTexto, 8.5, false);
        $this->cmd[] = sprintf('%.3F %.3F %.3F RG 1.2 w %.2F %.2F m %.2F %.2F l S', self::AZUL[0], self::AZUL[1], self::AZUL[2], self::M, self::H - 50, self::W - self::M, self::H - 50);

        $this->y = self::INICIO;
        $this->seccionesEnPagina = 0;
    }

    private function tituloIndicador(array $indicador): string
    {
        return (int)$indicador['orden'] . '. ' . (string)$indicador['nombre'];
    }

    /** Alto de una fila: crece si el estado o la institución necesitan más de una línea. */
    private function altoFila(array $registro, float $wEstado, float $wInstitucion): float
    {
        $l1 = count($this->envolver(trim($this->safe((string)($registro['nombre_estado'] ?? ''))), $wEstado - 6, self::F_TEXTO, false));
        $l2 = count($this->envolver(trim($this->safe((string)($registro['nombre_institucion'] ?? ''))), $wInstitucion - 6, self::F_TEXTO, false));
        return max(self::ALTO_FILA, max($l1, $l2) * (self::F_TEXTO + 1.4) + 5.0);
    }

    private function dimensionCorta(string $dimension): string
    {
        $normal = strtoupper(trim($dimension));
        if (str_contains($normal, 'CAPELL')) return 'CAPELLÁN';
        if (str_contains($normal, 'VOLUNT')) return 'VOLUNTARIO';
        if (str_contains($normal, 'DENTRO') || str_contains($normal, 'INSTALACIONES')) {
            return str_contains($normal, 'FUERA') || str_contains($normal, 'EXTERIOR') ? 'FUERA' : 'DENTRO';
        }
        if (str_contains($normal, 'FUERA') || str_contains($normal, 'EXTERIOR')) return 'FUERA';
        return $dimension;
    }

    private function numero(mixed $valor): string
    {
        if (!is_numeric($valor)) return '';
        $n = number_format((float)$valor, 2, '.', '');
        return rtrim(rtrim($n, '0'), '.') ?: '0';
    }

    /** Celda con borde, sin relleno, con el texto ajustado a líneas y centrado vertical. */
    private function cell(array &$cmd, float $x, float $top, float $w, float $h, string $value, float $font, bool $bold, bool $center): void
    {
        $y = self::H - $top - $h;
        $cmd[] = sprintf('0.15 0.18 0.22 RG 0.5 w %.2F %.2F %.2F %.2F re S', $x, $y, $w, $h);
        $text = trim($this->safe($value));
        $altoLinea = $font + 1.4;
        $maxLineas = max(1, (int)floor(($h - 3) / $altoLinea));
        $lineas = $this->envolver($text, $w - 6, $font, $bold, $maxLineas);
        $bloqueAlto = count($lineas) * $altoLinea;
        $centroY = self::H - $top - ($h / 2);
        $inicioY = $centroY + ($bloqueAlto / 2) - $font * .78;
        foreach ($lineas as $i => $linea) {
            $tx = $center ? $x + max(2.0, ($w - $this->anchoTexto($linea, $font, $bold)) / 2) : $x + 3;
            $ty = $inicioY - ($i * $altoLinea);
            $cmd[] = sprintf('0.08 0.08 0.08 rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $bold ? 'F2' : 'F1', $font, $tx, $ty, $this->escape($linea));
        }
    }

    /** Ancho real de un texto Windows-1252 en Helvetica (normal o negrita), en puntos. */
    private function anchoTexto(string $texto, float $font, bool $bold): float
    {
        $tabla = $bold ? self::ANCHO_NEGRITA : self::ANCHO_NORMAL;
        $texto = strtr($texto, self::ACENTOS);
        $suma = 0;
        for ($i = 0, $n = strlen($texto); $i < $n; $i++) {
            $c = ord($texto[$i]);
            $suma += ($c >= 32 && $c <= 126) ? $tabla[$c - 32] : 556;
        }
        return $suma * $font / 1000;
    }

    /** Parte una palabra que no cabe sola: primero por "/" y luego letra por letra. */
    private function partirPalabra(string $palabra, float $ancho, float $font, bool $bold): array
    {
        if ($this->anchoTexto($palabra, $font, $bold) <= $ancho) return [$palabra];
        $piezas = [];
        foreach (preg_split('/(?<=\/)/', $palabra) ?: [$palabra] as $parte) {
            if ($parte === '') continue;
            $trozo = '';
            for ($i = 0, $n = strlen($parte); $i < $n; $i++) {
                if ($trozo !== '' && $this->anchoTexto($trozo . $parte[$i], $font, $bold) > $ancho) {
                    $piezas[] = $trozo;
                    $trozo = '';
                }
                $trozo .= $parte[$i];
            }
            if ($trozo !== '') $piezas[] = $trozo;
        }
        return $piezas;
    }

    /**
     * Ajusta el texto (ya en Windows-1252) a líneas que caben en $ancho puntos.
     * Solo recorta con "…" si se indica $maxLineas.
     * @return list<string>
     */
    private function envolver(string $texto, float $ancho, float $font, bool $bold, ?int $maxLineas = null): array
    {
        $texto = trim($texto);
        if ($texto === '') return [''];
        $lineas = [];
        $linea = '';
        foreach (preg_split('/\s+/', $texto) ?: [$texto] as $palabra) {
            if ($palabra === '') continue;
            foreach ($this->partirPalabra($palabra, $ancho, $font, $bold) as $k => $pieza) {
                $sep = ($linea === '' || $k > 0) ? '' : ' ';
                $prueba = $linea . $sep . $pieza;
                if ($linea !== '' && $this->anchoTexto($prueba, $font, $bold) > $ancho) {
                    $lineas[] = $linea;
                    $linea = $pieza;
                } else {
                    $linea = $prueba;
                }
            }
        }
        if ($linea !== '') $lineas[] = $linea;
        if ($maxLineas !== null && count($lineas) > $maxLineas) {
            $lineas = array_slice($lineas, 0, $maxLineas);
            $ultima = $lineas[$maxLineas - 1];
            while ($ultima !== '' && $this->anchoTexto($ultima . "\x85", $font, $bold) > $ancho) $ultima = substr($ultima, 0, -1);
            $lineas[$maxLineas - 1] = $ultima . "\x85"; // "…" en Windows-1252
        }
        return $lineas;
    }

    private function imagenLogo(array &$cmd, float $x, float $top, float $w, float $h): void
    {
        $y = self::H - $top - $h;
        $cmd[] = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q', $w, $h, $x, $y);
    }

    /** Texto centrado horizontalmente alrededor de $centroX. */
    private function textoCentrado(array &$cmd, float $centroX, float $top, string $value, float $font, bool $bold, array $rgb = [0.08, 0.08, 0.08]): void
    {
        $texto = $this->safe($value);
        $x = $centroX - $this->anchoTexto($texto, $font, $bold) / 2;
        $y = self::H - $top - $font;
        $cmd[] = sprintf('%.3F %.3F %.3F rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $rgb[0], $rgb[1], $rgb[2], $bold ? 'F2' : 'F1', $font, $x, $y, $this->escape($texto));
    }

    private function text(array &$cmd, float $x, float $top, string $value, float $font, bool $bold): void
    {
        $y = self::H - $top - $font;
        $cmd[] = sprintf('0.08 0.08 0.08 rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $bold ? 'F2' : 'F1', $font, $x, $y, $this->escape($this->safe($value)));
    }

    private function safe(string $text): string
    {
        $text = str_replace(["\r", "\n", "\t"], ' ', $text);
        if (function_exists('iconv')) {
            $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) return $converted;
        }
        return $text;
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    /** @param list<string> $streams */
    private function construirPdf(array $streams): string
    {
        $logoPath = dirname(__DIR__, 2) . '/resources/good_news_global.jpg';
        $logoBytes = is_file($logoPath) ? file_get_contents($logoPath) : false;
        $logoInfo = $logoBytes !== false ? @getimagesizefromstring($logoBytes) : false;
        $tieneLogo = is_string($logoBytes) && is_array($logoInfo) && ($logoInfo['mime'] ?? '') === 'image/jpeg';
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        if ($tieneLogo) {
            $objects[5] = '<< /Type /XObject /Subtype /Image /Width ' . (int)$logoInfo[0] . ' /Height ' . (int)$logoInfo[1] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($logoBytes) . " >>\nstream\n" . $logoBytes . "\nendstream";
        }
        $next = $tieneLogo ? 6 : 5;
        $kids = [];
        foreach ($streams as $stream) {
            $page = $next++;
            $content = $next++;
            $kids[] = $page . ' 0 R';
            $xobjects = $tieneLogo ? ' /XObject << /Im1 5 0 R >>' : '';
            $objects[$page] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>' . $xobjects . ' >> /Contents ' . $content . ' 0 R >>';
            $objects[$content] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        $max = max(array_keys($objects));
        for ($i = 1; $i <= $max; $i++) {
            $offsets[$i] = strlen($pdf);
            $pdf .= $i . " 0 obj\n" . ($objects[$i] ?? '<< >>') . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $pdf .= sprintf('%010d 00000 n ', $offsets[$i]) . "\n";
        return $pdf . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    }
}