<?php

declare(strict_types=1);

namespace App\Services;

/**
 * PDF del Informe 3 (Finanzas), con presentación alineada al Informe 2.
 * PDF vectorial autónomo: incluye el logo Good News Global y no depende de librerías externas.
 */
final class PdfInforme3Service
{
    private const W = 792.0; // Carta horizontal, igual al Informe 2.
    private const H = 612.0;
    private const M = 22.0;
    private const AZUL = [0.04, 0.27, 0.78];
    private const AZUL_OSCURO = [0.10, 0.19, 0.31];
    private const GRIS_BARRA = [0.93, 0.94, 0.95];
    private const GRIS_BORDE = [0.15, 0.18, 0.22];
    private const GRIS_TEXTO = [0.32, 0.36, 0.41];
    private const VERDE_SUAVE = [0.91, 0.96, 0.92];
    private const ROJO_SUAVE = [0.99, 0.92, 0.92];
    private const LIMITE = 578.0;
    private const FUENTES = [
        1 => 'EMPRESAS',
        2 => 'IGLESIAS',
        3 => 'PERSONAS NATURALES',
        4 => 'PASTORAL EVANGÉLICA PENITENCIARIA',
    ];

    private array $paginas = [];
    private array $cmd = [];
    private float $y = 0.0;
    private string $periodoTexto = '';
    private string $tituloDocumento = 'REPORTE DE INFORME MENSUAL DE FINANZAS';

    /* Width tables match the Helvetica metrics used in the Informe 2 PDF. */
    private const ANCHO_NORMAL = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556,
        278, 278, 584, 584, 584, 556, 1015,
        667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
        278, 278, 278, 469, 556, 333,
        556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500,
        334, 260, 334, 584,
    ];
    private const ANCHO_NEGRITA = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556,
        333, 333, 584, 584, 584, 611, 975,
        722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
        333, 278, 333, 584, 556, 333,
        556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500,
        389, 280, 389, 584,
    ];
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

    /** @param array<string,mixed> $datos */
    public function generar(array $datos): string
    {
        $informe = is_array($datos['informe'] ?? null) ? $datos['informe'] : [];
        $secciones = is_array($datos['secciones'] ?? null) ? $datos['secciones'] : [];
        $mes = $this->nombreMes((int)($informe['mes'] ?? 0));
        $anio = (string)($informe['anio'] ?? '');
        $this->periodoTexto = 'PERÍODO: ' . strtoupper($mes) . ($anio !== '' ? ' ' . $anio : '');
        $this->paginas = [];
        $this->cmd = [];
        $this->y = 0.0;
        $this->nuevaPagina(false);
        $this->dibujarFichaInforme($informe, $datos);
        $this->dibujarResumenGeneral($datos);

        foreach (self::FUENTES as $idFuente => $nombreFuente) {
            $sec = $secciones[$idFuente] ?? null;
            if (!is_array($sec)) {
                $sec = ['nombre' => $nombreFuente, 'aportes' => [], 'gastos' => [], 'total_aportes' => '0.00', 'total_gastos' => '0.00', 'diferencia' => '0.00'];
            }
            $this->dibujarFuente($idFuente, (string)($sec['nombre'] ?? $nombreFuente), $sec);
        }

        $historial = is_array($datos['historial'] ?? null) ? $datos['historial'] : [];
        $this->dibujarAnexoCorrecciones($historial);

        if ($this->cmd !== []) $this->paginas[] = $this->cmd;
        $this->cmd = [];
        if ($this->paginas === []) throw new \RuntimeException('No fue posible construir páginas para el Informe 3.');

        $total = count($this->paginas);
        $streams = [];
        foreach ($this->paginas as $i => $cmd) {
            $this->textoCentrado($cmd, self::W / 2, self::H - 20, 'Página ' . ($i + 1) . ' de ' . $total, 8.0, false, self::GRIS_TEXTO);
            // Pie de página fino, igual de discreto que en el Informe 2.
            $cmd[] = sprintf('%.3F %.3F %.3F RG 0.45 w %.2F %.2F m %.2F %.2F l S', self::GRIS_BORDE[0], self::GRIS_BORDE[1], self::GRIS_BORDE[2], self::M, 27.0, self::W - self::M, 27.0);
            $streams[] = implode("\n", $cmd) . "\n";
        }
        $this->paginas = [];
        return $this->construirPdf($streams);
    }

    /** Cabecera visual basada en el PDF del Informe 2. */
    private function nuevaPagina(bool $continuacion): void
    {
        if ($this->cmd !== []) $this->paginas[] = $this->cmd;
        $this->cmd = [];
        $this->imagenLogo($this->cmd, self::M, 8.0, 108.0, 36.0);
        $titulo = $continuacion ? $this->tituloDocumento . ' (CONTINUACIÓN)' : $this->tituloDocumento;
        $this->textoCentrado($this->cmd, self::W / 2, 12.0, $titulo, $continuacion ? 11.2 : 13.4, true, self::AZUL);
        $this->textoCentrado($this->cmd, self::W / 2, 34.0, $this->periodoTexto, 8.5, false, [0.08, 0.08, 0.08]);
        $this->cmd[] = sprintf('%.3F %.3F %.3F RG 1.2 w %.2F %.2F m %.2F %.2F l S', self::AZUL[0], self::AZUL[1], self::AZUL[2], self::M, self::H - 50, self::W - self::M, self::H - 50);
        $this->y = 60.0;
        if ($continuacion) {
            $this->textoCentrado($this->cmd, self::W / 2, 53.0, 'DETALLE CONTINUADO', 7.2, true, self::GRIS_TEXTO);
            $this->y = 66.0;
        }
    }

    private function dibujarFichaInforme(array $informe, array $datos): void
    {
        $x = self::M;
        $w = self::W - self::M * 2;
        $h = 39.0;
        $this->rect($x, $this->y, $w, $h, [1,1,1], [0.82,0.85,0.89], 0.7);
        $col1 = 0.34 * $w;
        $col2 = 0.33 * $w;
        $col3 = $w - $col1 - $col2;
        $this->textoCeldaSimple($x + 7, $this->y + 5, 'CENTRO', 6.8, true, self::GRIS_TEXTO);
        $this->textoCeldaSimple($x + 7, $this->y + 16, (string)($informe['nombre_centro'] ?? 'No especificado'), 9.0, true, [0.08,0.08,0.08], $col1 - 14, 2);
        $this->linea($x + $col1, $this->y + 4, $x + $col1, $this->y + $h - 4, [0.84,0.86,0.89], 0.5);
        $this->textoCeldaSimple($x + $col1 + 7, $this->y + 5, 'PERSONA QUE COMPLETA', 6.8, true, self::GRIS_TEXTO);
        $persona = trim((string)($informe['nombre_persona_crea'] ?? ''));
        $this->textoCeldaSimple($x + $col1 + 7, $this->y + 16, $persona !== '' ? $persona : 'No disponible', 8.4, true, [0.08,0.08,0.08], $col2 - 14, 2);
        $this->linea($x + $col1 + $col2, $this->y + 4, $x + $col1 + $col2, $this->y + $h - 4, [0.84,0.86,0.89], 0.5);
        $this->textoCeldaSimple($x + $col1 + $col2 + 7, $this->y + 5, 'PAÍS / EQUIPO', 6.8, true, self::GRIS_TEXTO);
        $pais = trim((string)($informe['pais_equipo'] ?? ''));
        $this->textoCeldaSimple($x + $col1 + $col2 + 7, $this->y + 16, $pais !== '' ? $pais : 'No especificado', 8.4, true, [0.08,0.08,0.08], $col3 - 14, 2);
        $this->y += $h + 4;

        $h2 = 21.0;
        $this->rect($x, $this->y, $w, $h2, [0.97,0.98,0.99], [0.82,0.85,0.89], 0.6);
        $datosMeta = [
            ['FECHA DEL INFORME', $this->formatearFecha((string)($informe['fecha_creacion'] ?? ''))],
            ['ESTADO', strtoupper((string)($informe['estado_informe'] ?? 'BORRADOR'))],
            ['PDF GENERADO', (string)($datos['fecha_pdf'] ?? date('d/m/Y H:i'))],
        ];
        $ancho = $w / 3;
        foreach ($datosMeta as $i => [$label,$value]) {
            $cx = $x + $i * $ancho;
            if ($i > 0) $this->linea($cx, $this->y + 3, $cx, $this->y + $h2 - 3, [0.84,0.86,0.89], 0.5);
            $this->textoCeldaSimple($cx + 7, $this->y + 3, $label, 6.1, true, self::GRIS_TEXTO);
            $this->textoCeldaSimple($cx + 7, $this->y + 11, $value, 7.7, true, [0.08,0.08,0.08], $ancho - 14, 1);
        }
        $this->y += $h2 + 7;
    }

    private function dibujarResumenGeneral(array $datos): void
    {
        $x = self::M;
        $w = self::W - self::M * 2;
        $labels = [
            ['TOTAL RECIBIDO', 'Bs ' . $this->monto((string)($datos['total_aportes'] ?? '0.00'))],
            ['TOTAL UTILIZADO', 'Bs ' . $this->monto((string)($datos['total_gastos'] ?? '0.00'))],
            ['SALDO GENERAL', 'Bs ' . $this->monto((string)($datos['saldo'] ?? '0.00'))],
        ];
        $bw = $w / 3;
        foreach ($labels as $i => [$label,$value]) {
            $cx = $x + $i * $bw;
            $fill = $i === 2 ? ((float)($datos['saldo'] ?? 0) < 0 ? self::ROJO_SUAVE : self::VERDE_SUAVE) : [0.95,0.96,0.98];
            $this->rect($cx, $this->y, $bw, 30, $fill, [0.80,0.84,0.89], 0.7);
            $this->textoCentrado($this->cmd, $cx + $bw / 2, $this->y + 4, $label, 7.0, true, self::GRIS_TEXTO);
            $this->textoCentrado($this->cmd, $cx + $bw / 2, $this->y + 15, $value, 11.1, true, self::AZUL_OSCURO);
        }
        $this->y += 38;
    }

    private function dibujarFuente(int $idFuente, string $nombre, array $sec): void
    {
        $aportes = is_array($sec['aportes'] ?? null) ? array_values($sec['aportes']) : [];
        $gastos = is_array($sec['gastos'] ?? null) ? array_values($sec['gastos']) : [];
        $totalA = (string)($sec['total_aportes'] ?? '0.00');
        $totalG = (string)($sec['total_gastos'] ?? '0.00');
        $diferencia = (string)($sec['diferencia'] ?? '0.00');
        if ($this->y + 180 > self::LIMITE) $this->nuevaPagina(true);

        $this->barraSeccion($idFuente . '. ' . strtoupper($nombre));
        $this->y += 3;
        $this->dibujarSubtitulo('APORTES RECIBIDOS', 'TOTAL: Bs ' . $this->monto($totalA));
        $this->dibujarCabeceraAportes();

        if ($aportes === []) {
            $this->dibujarFilaSimple(['Sin aportes registrados.', '', 'Bs 0,00'], [85.0, self::W - self::M*2 - 85.0 - 122.0, 122.0], true);
        } else {
            foreach ($aportes as $aporte) {
                $fila = [
                    $this->formatearFecha((string)($aporte['fecha_recepcion'] ?? '')),
                    (string)($aporte['nombre_aportante'] ?? ''),
                    'Bs ' . $this->monto((string)($aporte['monto'] ?? '0.00')),
                ];
                $origen = trim((string)($aporte['ruta_origen'] ?? ''));
                $h = $this->altoFilaConOrigen($fila, [85.0, self::W - self::M*2 - 85.0 - 122.0, 122.0], $origen, [7.1, 7.3, 7.4]);
                if ($this->y + $h > self::LIMITE) {
                    $this->nuevaPagina(true);
                    $this->barraSeccion(strtoupper($nombre) . ' (CONTINUACIÓN)');
                    $this->dibujarSubtitulo('APORTES RECIBIDOS', 'CONTINUACIÓN');
                    $this->dibujarCabeceraAportes();
                }
                $this->dibujarFilaAporte($aporte);
            }
        }
        $this->y += 5;
        if ($this->y + 30 > self::LIMITE) {
            $this->nuevaPagina(true);
            $this->barraSeccion(strtoupper($nombre) . ' (CONTINUACIÓN)');
        }
        $this->dibujarSubtitulo('USO DE FONDOS', 'TOTAL: Bs ' . $this->monto($totalG));
        $this->dibujarCabeceraGastos();

        if ($gastos === []) {
            $this->dibujarFilaSimple(['Sin usos de fondos registrados.', 'Bs 0,00'], [self::W - self::M*2 - 122.0, 122.0], true);
        } else {
            foreach ($gastos as $gasto) {
                $fila = [(string)($gasto['descripcion'] ?? ''), 'Bs ' . $this->monto((string)($gasto['monto'] ?? '0.00'))];
                $origen = trim((string)($gasto['ruta_origen'] ?? ''));
                $h = $this->altoFilaConOrigen($fila, [self::W - self::M*2 - 122.0, 122.0], $origen, [7.3, 7.4]);
                if ($this->y + $h > self::LIMITE) {
                    $this->nuevaPagina(true);
                    $this->barraSeccion(strtoupper($nombre) . ' (CONTINUACIÓN)');
                    $this->dibujarSubtitulo('USO DE FONDOS', 'CONTINUACIÓN');
                    $this->dibujarCabeceraGastos();
                }
                $this->dibujarFilaGasto($gasto);
            }
        }

        $this->y += 3;
        if ($this->y + 25 > self::LIMITE) {
            $this->nuevaPagina(true);
            $this->barraSeccion(strtoupper($nombre) . ' (CONTINUACIÓN)');
        }
        $w = self::W - self::M*2;
        $this->rect(self::M, $this->y, $w, 20, [0.96,0.97,0.98], [0.80,0.83,0.87], 0.55);
        $txt = 'TOTAL RECIBIDO: Bs ' . $this->monto($totalA) . '     TOTAL UTILIZADO: Bs ' . $this->monto($totalG) . '     DIFERENCIA: Bs ' . $this->monto($diferencia);
        $this->textoCentrado($this->cmd, self::W/2, $this->y + 5, $txt, 8.0, true, ((float)$diferencia < 0 ? [0.60,0.12,0.12] : self::AZUL_OSCURO));
        $this->y += 26;
    }

    private function dibujarCabeceraAportes(): void
    {
        $w = [85.0, self::W - self::M*2 - 85.0 - 122.0, 122.0];
        $this->dibujarCabeceraTabla(['FECHA', 'NOMBRE DEL APORTANTE', 'MONTO (Bs)'], $w);
    }

    private function dibujarCabeceraGastos(): void
    {
        $w = [self::W - self::M*2 - 122.0, 122.0];
        $this->dibujarCabeceraTabla(['DESCRIPCIÓN DEL GASTO', 'MONTO (Bs)'], $w);
    }

    private function dibujarCabeceraTabla(array $titulos, array $anchos): void
    {
        $x = self::M;
        $h = 17.0;
        foreach ($titulos as $i => $titulo) {
            $this->rect($x, $this->y, $anchos[$i], $h, [0.94,0.96,0.98], self::GRIS_BORDE, 0.45);
            $this->textoCeldaCentrada($x, $this->y, $anchos[$i], $h, $titulo, 6.9, true);
            $x += $anchos[$i];
        }
        $this->y += $h;
    }

    private function dibujarFilaAporte(array $aporte): void
    {
        $anchos = [85.0, self::W - self::M*2 - 85.0 - 122.0, 122.0];
        $valores = [
            $this->formatearFecha((string)($aporte['fecha_recepcion'] ?? '')),
            (string)($aporte['nombre_aportante'] ?? ''),
            'Bs ' . $this->monto((string)($aporte['monto'] ?? '0.00')),
        ];
        $origen = trim((string)($aporte['ruta_origen'] ?? ''));
        $this->dibujarFilaConOrigen($valores, $anchos, $origen, [7.1,7.3,7.4], 23.0);
    }

    private function dibujarFilaGasto(array $gasto): void
    {
        $anchos = [self::W - self::M*2 - 122.0, 122.0];
        $valores = [(string)($gasto['descripcion'] ?? ''), 'Bs ' . $this->monto((string)($gasto['monto'] ?? '0.00'))];
        $origen = trim((string)($gasto['ruta_origen'] ?? ''));
        $this->dibujarFilaConOrigen($valores, $anchos, $origen, [7.3,7.4], 23.0);
    }

    private function dibujarFilaConOrigen(array $valores, array $anchos, string $origen, array $fuentes, float $altoBase): void
    {
        $altoTexto = 0.0;
        foreach ($valores as $i => $valor) {
            $lineas = $this->envolver($this->safe(trim((string)$valor)), $anchos[$i]-8, $fuentes[$i], false);
            $altoTexto = max($altoTexto, count($lineas) * ($fuentes[$i] + 1.5) + 5.0);
        }
        $altoPrincipal = max($altoBase, $altoTexto);
        $lineasOrigen = $origen !== '' ? $this->envolver($this->safe('Procedencia: ' . $origen), self::W - self::M*2 - 12, 6.2, false) : [];
        $altoOrigen = count($lineasOrigen) > 0 ? count($lineasOrigen) * 7.6 + 3.0 : 0.0;
        $x = self::M;
        foreach ($valores as $i => $valor) {
            $this->dibujarCelda($x, $this->y, $anchos[$i], $altoPrincipal, (string)$valor, $fuentes[$i], false, $i === count($valores)-1);
            $x += $anchos[$i];
        }
        if ($lineasOrigen !== []) {
            $originTop = $this->y + $altoPrincipal;
            $this->rect(self::M, $originTop, self::W - self::M*2, $altoOrigen, [0.985,0.988,0.992], [0.15,0.18,0.22], 0.45);
            foreach ($lineasOrigen as $idx => $linea) {
                $this->texto($this->cmd, self::M + 6, $originTop + 0.6 + ($idx * 7.6), $linea, 6.2, false, self::GRIS_TEXTO);
            }
        }
        $this->y += $altoPrincipal + $altoOrigen;
    }

    private function dibujarFilaSimple(array $valores, array $anchos, bool $cursiva): void
    {
        $h = 19.0;
        $x = self::M;
        foreach ($valores as $i => $valor) {
            $this->rect($x, $this->y, $anchos[$i], $h, [1,1,1], self::GRIS_BORDE, 0.45);
            if ($i === 0 && count($valores) > 2) {
                $this->textoCeldaSimple($x + 4, $this->y + 5, (string)$valor, 7.1, false, self::GRIS_TEXTO, $anchos[$i]-8, 1);
            } else {
                $this->textoCeldaCentrada($x, $this->y, $anchos[$i], $h, (string)$valor, 7.2, false);
            }
            $x += $anchos[$i];
        }
        $this->y += $h;
    }

    private function dibujarCelda(float $x, float $top, float $w, float $h, string $value, float $font, bool $bold, bool $derecha, bool $alinearArriba = false): void
    {
        $this->rect($x, $top, $w, $h, [1,1,1], self::GRIS_BORDE, 0.45);
        $lineas = $this->envolver($this->safe(trim($value)), $w - 8, $font, $bold);
        $lineHeight = $font + 1.5;
        $blockHeight = count($lineas) * $lineHeight;
        $textTop = $alinearArriba ? $top + 4.0 : $top + max(2.0, ($h - $blockHeight) / 2.0);
        foreach ($lineas as $j => $linea) {
            if ($derecha) {
                $tx = $x + $w - $this->anchoTexto($linea, $font, $bold) - 5;
            } else {
                $tx = $x + 4;
            }
            $baseline = self::H - $textTop - $font - ($j * $lineHeight);
            $this->cmd[] = sprintf('0.08 0.08 0.08 rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $bold ? 'F2' : 'F1', $font, $tx, $baseline, $this->escape($linea));
        }
    }

    private function dibujarSubtitulo(string $titulo, string $derecha): void
    {
        $w = self::W - self::M*2;
        $this->texto($this->cmd, self::M + 2, $this->y + 1.5, $titulo, 7.4, true, self::AZUL_OSCURO);
        $txt = $this->safe($derecha);
        $this->texto($this->cmd, self::W - self::M - $this->anchoTexto($txt, 7.0, true) - 3, $this->y + 1.5, $txt, 7.0, true, self::GRIS_TEXTO);
        $this->y += 14.0;
    }

    private function barraSeccion(string $titulo): void
    {
        $h = 15.0;
        $this->rect(self::M, $this->y, self::W - self::M*2, $h, self::GRIS_BARRA, [0.86,0.87,0.89], 0.35);
        $this->texto($this->cmd, self::M + 7, $this->y + 1.5, $titulo, 8.0, true, [0.08,0.08,0.08]);
        $this->y += $h;
    }

    private function dibujarAnexoCorrecciones(array $historial): void
    {
        if ($this->y + 34 > self::LIMITE) $this->nuevaPagina(true);
        $this->barraSeccion('ANEXO · HISTORIAL DE CORRECCIONES');
        $this->y += 4;
        if ($historial === []) {
            $this->textoCeldaSimple(self::M + 3, $this->y + 2, 'No se registraron correcciones de revisión en este informe.', 7.6, false, self::GRIS_TEXTO, self::W - self::M*2 - 6, 2);
            $this->y += 19;
            return;
        }
        foreach ($historial as $i => $cambio) {
            $tipoFila = !empty($cambio['id_aporte']) ? 'Aporte #' . (int)$cambio['id_aporte'] : 'Gasto #' . (int)($cambio['id_gasto'] ?? 0);
            $lineas = [
                'Registro ' . ($i + 1) . ' · Informe de origen #' . (int)($cambio['id_informe_origen'] ?? 0) . ' · ' . $tipoFila,
                'Campo: ' . $this->nombreCampo((string)($cambio['campo_modificado'] ?? '')),
                'Valor anterior: ' . (string)($cambio['valor_anterior'] ?? ''),
                'Valor corregido: ' . (string)($cambio['valor_nuevo'] ?? ''),
                'Motivo: ' . (string)($cambio['motivo'] ?? ''),
                'Revisó: ' . (string)($cambio['nombre_revisor'] ?? 'No disponible') . ' · Fecha: ' . $this->formatearFecha((string)($cambio['fecha_modificacion'] ?? '')),
                'Origen: ' . (string)($cambio['usuario_origen'] ?? 'No disponible') . ((string)($cambio['centro_origen'] ?? '') !== '' ? ' · Centro: ' . (string)$cambio['centro_origen'] : ''),
            ];
            $wrapped = [];
            foreach ($lineas as $j => $linea) {
                $wlineas = $this->envolver($this->safe($linea), self::W - self::M*2 - 18, 7.1, $j === 0);
                foreach ($wlineas as $l) $wrapped[] = [$l, $j === 0];
            }
            $h = count($wrapped) * 9.0 + 8;
            if ($this->y + $h > self::LIMITE) {
                $this->nuevaPagina(true);
                $this->barraSeccion('ANEXO · HISTORIAL DE CORRECCIONES (CONTINUACIÓN)');
            }
            $this->rect(self::M, $this->y, self::W - self::M*2, $h, [1,1,1], [0.84,0.86,0.89], 0.55);
            $ty = $this->y + 4;
            foreach ($wrapped as [$linea,$bold]) {
                $this->texto($this->cmd, self::M + 8, $ty + 1.0, $linea, 7.1, $bold, $bold ? self::AZUL_OSCURO : [0.10,0.10,0.10]);
                $ty += 9.0;
            }
            $this->y += $h + 4;
        }
    }

    private function altoFilaConOrigen(array $valores, array $anchos, string $origen, array $fuentes): float
    {
        $altoTexto = 0.0;
        foreach ($valores as $i => $valor) {
            $altoTexto = max($altoTexto, count($this->envolver($this->safe(trim((string)$valor)), $anchos[$i]-8, $fuentes[$i], false)) * ($fuentes[$i]+1.5) + 5.0);
        }
        $lineasOrigen = $origen !== '' ? $this->envolver($this->safe('Procedencia: ' . $origen), self::W-self::M*2-12, 6.2, false) : [];
        return max(23.0, $altoTexto) + (count($lineasOrigen) ? count($lineasOrigen)*7.6 + 4 : 0);
    }

    private function rect(float $x, float $top, float $w, float $h, array $fill, array $stroke, float $lineWidth): void
    {
        $y = self::H - $top - $h;
        $this->cmd[] = sprintf('%.3F %.3F %.3F rg %.3F %.3F %.3F RG %.2F w %.2F %.2F %.2F %.2F re B', $fill[0], $fill[1], $fill[2], $stroke[0], $stroke[1], $stroke[2], $lineWidth, $x, $y, $w, $h);
    }

    private function linea(float $x1, float $top1, float $x2, float $top2, array $rgb, float $lineWidth): void
    {
        $this->cmd[] = sprintf('%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S', $rgb[0],$rgb[1],$rgb[2],$lineWidth,$x1,self::H-$top1,$x2,self::H-$top2);
    }

    private function textoCeldaCentrada(float $x, float $top, float $w, float $h, string $value, float $font, bool $bold): void
    {
        $value = $this->safe($value);
        $tx = $x + max(3.0, ($w - $this->anchoTexto($value, $font, $bold)) / 2.0);
        $baseline = self::H - $top - ($h/2) - ($font*0.32);
        $this->cmd[] = sprintf('0.08 0.08 0.08 rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $bold?'F2':'F1',$font,$tx,$baseline,$this->escape($value));
    }

    private function textoCeldaSimple(float $x, float $top, string $value, float $font, bool $bold, array $rgb, ?float $maxWidth = null, int $maxLines = 1): void
    {
        $safe = $this->safe(trim($value));
        $lineas = $maxWidth !== null ? $this->envolver($safe, $maxWidth, $font, $bold, $maxLines) : [$safe];
        $lineHeight = $font+1.5;
        foreach ($lineas as $i => $linea) {
            $baseline = self::H - ($top + $font) - ($i*$lineHeight);
            $this->cmd[] = sprintf('%.3F %.3F %.3F rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $rgb[0],$rgb[1],$rgb[2],$bold?'F2':'F1',$font,$x,$baseline,$this->escape($linea));
        }
    }

    private function texto(array &$cmd, float $x, float $top, string $value, float $font, bool $bold, array $rgb = [0.08,0.08,0.08]): void
    {
        // $top is the distance from page top to the top of the text line.
        $cmd[] = sprintf('%.3F %.3F %.3F rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $rgb[0],$rgb[1],$rgb[2],$bold?'F2':'F1',$font,$x,self::H-$top-$font,$this->escape($this->safe($value))); 
    }

    private function textoCentrado(array &$cmd, float $centroX, float $top, string $value, float $font, bool $bold, array $rgb = [0.08,0.08,0.08]): void
    {
        $texto = $this->safe($value);
        $x = $centroX - $this->anchoTexto($texto, $font, $bold) / 2;
        $y = self::H - $top - $font;
        $cmd[] = sprintf('%.3F %.3F %.3F rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $rgb[0],$rgb[1],$rgb[2],$bold?'F2':'F1',$font,$x,$y,$this->escape($texto));
    }

    private function imagenLogo(array &$cmd, float $x, float $top, float $w, float $h): void
    {
        $y = self::H - $top - $h;
        $cmd[] = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q', $w, $h, $x, $y);
    }

    private function anchoTexto(string $texto, float $font, bool $bold): float
    {
        $tabla = $bold ? self::ANCHO_NEGRITA : self::ANCHO_NORMAL;
        $texto = strtr($texto, self::ACENTOS);
        $suma = 0;
        for ($i=0,$n=strlen($texto); $i<$n; $i++) {
            $c = ord($texto[$i]);
            $suma += ($c >= 32 && $c <= 126) ? $tabla[$c-32] : 556;
        }
        return $suma*$font/1000;
    }

    private function partirPalabra(string $palabra, float $ancho, float $font, bool $bold): array
    {
        if ($this->anchoTexto($palabra,$font,$bold) <= $ancho) return [$palabra];
        $piezas=[];
        foreach (preg_split('/(?<=\/)/',$palabra) ?: [$palabra] as $parte) {
            if ($parte==='') continue;
            $trozo='';
            for ($i=0,$n=strlen($parte);$i<$n;$i++) {
                if ($trozo!=='' && $this->anchoTexto($trozo.$parte[$i],$font,$bold)>$ancho) { $piezas[]=$trozo; $trozo=''; }
                $trozo.=$parte[$i];
            }
            if ($trozo!=='') $piezas[]=$trozo;
        }
        return $piezas;
    }

    /** @return list<string> */
    private function envolver(string $texto, float $ancho, float $font, bool $bold, ?int $maxLineas = null): array
    {
        $texto=trim($texto); if ($texto==='') return [''];
        $lineas=[]; $linea='';
        foreach (preg_split('/\s+/',$texto) ?: [$texto] as $palabra) {
            if ($palabra==='') continue;
            foreach ($this->partirPalabra($palabra,$ancho,$font,$bold) as $k=>$pieza) {
                $sep=($linea==='' || $k>0) ? '' : ' ';
                $prueba=$linea.$sep.$pieza;
                if ($linea!=='' && $this->anchoTexto($prueba,$font,$bold)>$ancho) { $lineas[]=$linea; $linea=$pieza; }
                else $linea=$prueba;
            }
        }
        if ($linea!=='') $lineas[]=$linea;
        if ($maxLineas!==null && count($lineas)>$maxLineas) {
            $lineas=array_slice($lineas,0,$maxLineas); $ultima=$lineas[$maxLineas-1];
            while ($ultima!=='' && $this->anchoTexto($ultima."\x85",$font,$bold)>$ancho) $ultima=substr($ultima,0,-1);
            $lineas[$maxLineas-1]=$ultima."\x85";
        }
        return $lineas;
    }

    private function safe(string $text): string
    {
        $text=str_replace(["\r","\n","\t"],' ',$text);
        if (function_exists('iconv')) { $converted=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$text); if ($converted!==false) return $converted; }
        return $text;
    }

    private function escape(string $text): string
    {
        return str_replace(['\\','(',')'],['\\\\','\\(', '\\)'],$text);
    }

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
        if ($tieneLogo) $objects[5] = '<< /Type /XObject /Subtype /Image /Width ' . (int)$logoInfo[0] . ' /Height ' . (int)$logoInfo[1] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($logoBytes) . " >>\nstream\n" . $logoBytes . "\nendstream";
        $next = $tieneLogo ? 6 : 5; $kids=[];
        foreach ($streams as $stream) {
            $page=$next++; $content=$next++; $kids[]=$page.' 0 R';
            $xobjects=$tieneLogo ? ' /XObject << /Im1 5 0 R >>' : '';
            $objects[$page]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::W.' '.self::H.'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>'.$xobjects.' >> /Contents '.$content.' 0 R >>';
            $objects[$content]="<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream";
        }
        $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';
        ksort($objects); $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets=[0]; $max=max(array_keys($objects));
        for($i=1;$i<=$max;$i++){ $offsets[$i]=strlen($pdf); $pdf.=$i." 0 obj\n".($objects[$i]??'<< >>')."\nendobj\n"; }
        $xref=strlen($pdf); $pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";
        for($i=1;$i<=$max;$i++) $pdf.=sprintf('%010d 00000 n ',$offsets[$i])."\n";
        return $pdf."trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
    }

    private function monto(string $monto): string { return number_format((float)$monto, 2, ',', '.'); }

    private function nombreMes(int $mes): string
    {
        return [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'][$mes] ?? 'No especificado';
    }

    private function formatearFecha(string $fecha): string
    {
        if($fecha==='') return 'No disponible';
        try { $dt=new \DateTimeImmutable($fecha); return $dt->format(strlen($fecha)>10?'d/m/Y H:i':'d/m/Y'); }
        catch(\Throwable) { return $fecha; }
    }

    private function nombreCampo(string $campo): string
    {
        return ['fecha_recepcion'=>'Fecha de recepción','nombre_aportante'=>'Nombre del aportante','monto'=>'Monto','descripcion'=>'Descripción del gasto'][$campo] ?? $campo;
    }
}
