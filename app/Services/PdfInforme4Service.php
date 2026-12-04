<?php

declare(strict_types=1);

namespace App\Services;

/**
 * PDF institucional del Informe 4. Presenta las cuatro fuentes y las 17
 * categorías existentes en categorias_gasto como una matriz completa. Los
 * montos ausentes se imprimen como 0,00 y el PDF nacional cierra con el anexo
 * de modificaciones revisadas.
 */
final class PdfInforme4Service
{
    // A3 horizontal: permite que las 17 categorías queden visibles en una matriz.
    private const W = 1190.55;
    private const H = 841.89;
    private const M = 18.0;
    private const AZUL = [0.04, 0.27, 0.78];
    private const AZUL_OSCURO = [0.09, 0.21, 0.36];
    private const GRIS = [0.93, 0.94, 0.96];
    private const GRIS_TOTAL = [0.86, 0.90, 0.95];
    private const BORDE = [0.35, 0.39, 0.45];
    private const NEGRO = [0.08, 0.08, 0.08];
    private const LIMITE_INFERIOR = 30.0;

    private array $paginas = [];
    private array $cmd = [];
    private float $y = 0.0;
    private string $periodoTexto = '';
    private array $informe = [];
    private bool $esNacional = false;
    private string $tituloFuenteActual = '';
    private bool $logoDisponible = false;
    private array $anchosMatriz = [];

    /** @param array<string,mixed> $datos Devuelto por Informe4GastosService::datosPdf(). */
    public function generar(array $datos): string
    {
        $this->paginas = [];
        $this->cmd = [];
        $this->informe = is_array($datos['informe'] ?? null) ? $datos['informe'] : [];
        $this->esNacional = (bool)($datos['es_nacional'] ?? false);
        $rutaLogo = dirname(__DIR__, 2) . '/resources/good_news_global.jpg';
        $infoLogo = is_file($rutaLogo) ? @getimagesize($rutaLogo) : false;
        $this->logoDisponible = is_array($infoLogo) && ($infoLogo['mime'] ?? '') === 'image/jpeg';

        $meses = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
        $mes = (int)($this->informe['mes'] ?? 0);
        $anio = (int)($this->informe['anio'] ?? 0);
        $this->periodoTexto = ($meses[$mes] ?? 'Período no identificado') . ($anio > 0 ? ' ' . $anio : '');

        $fuentes = is_array($datos['fuentes'] ?? null) ? $datos['fuentes'] : [];
        ksort($fuentes);
        $this->anchosMatriz = $this->calcularAnchosMatriz();

        // No se genera carátula ni tabla de resumen: las cuatro secciones son el cuerpo del PDF.
        foreach ($fuentes as $idFuente => $fuente) {
            $this->dibujarFuente((int)$idFuente, is_array($fuente) ? $fuente : []);
        }

        $correcciones = is_array($datos['correcciones'] ?? null) ? $datos['correcciones'] : [];
        if ($this->esNacional) {
            $this->dibujarAnexoModificaciones($correcciones);
        }

        return $this->construirPdf();
    }

    private function calcularAnchosMatriz(): array
    {
        $anchoDisponible = self::W - (2 * self::M);
        $numero = 30.0;
        $procedencia = 185.0;
        $total = 75.0;
        $categoria = ($anchoDisponible - $numero - $procedencia - $total) / 17;
        $anchos = [$numero, $procedencia];
        for ($i = 0; $i < 17; $i++) $anchos[] = $categoria;
        $anchos[] = $total;
        return $anchos;
    }

    private function dibujarFuente(int $idFuente, array $fuente): void
    {
        $nombreFuente = strtoupper(trim((string)($fuente['nombre'] ?? 'FUENTE')));
        $this->tituloFuenteActual = $idFuente . '. ' . $nombreFuente;
        $this->nuevaPagina('SECCIÓN ' . $idFuente . ' · ' . $nombreFuente);
        $this->bloqueTitulo($this->tituloFuenteActual);
        $this->dibujarMetadataCompacta();
        $campos = array_values(is_array($fuente['campos'] ?? null) ? $fuente['campos'] : []);
        if (count($campos) !== 17) {
            $this->texto(self::M + 4, $this->y + 6, 'No se pudo construir la sección: el catálogo no contiene exactamente 17 categorías activas.', 8.0, true, [0.65, 0.10, 0.10]);
            $this->y += 22;
            return;
        }
        $this->encabezadoMatriz($campos);

        $totalesCategoria = array_fill_keys(array_map(static fn(array $c): int => (int)$c['id_categoria_gasto'], $campos), 0);
        $totalGeneral = 0;
        $registros = is_array($fuente['registros'] ?? null) ? $fuente['registros'] : [];
        if ($registros === []) {
            $values = ['—', 'Sin registros para esta fuente'];
            foreach ($campos as $campo) $values[] = '0,00';
            $values[] = '0,00';
            $this->dibujarFilaMatriz($values, 25, false, false, true);
        } else {
            foreach ($registros as $indice => $registro) {
                $detalles = is_array($registro['detalles'] ?? null) ? $registro['detalles'] : [];
                $porCategoria = [];
                foreach ($detalles as $detalle) {
                    $porCategoria[(int)($detalle['id_categoria_gasto'] ?? $detalle['id_campo_gasto_4'] ?? 0)] = $detalle;
                }
                $nombre = trim((string)($registro['nombre_efectivo'] ?? $registro['nombre_procedencia'] ?? ''));
                if ($nombre === '') $nombre = 'Procedencia sin nombre';
                if ((int)($registro['es_fila_nacional'] ?? 0) === 1) {
                    $nombre = 'COORDINACIÓN NACIONAL - ' . $nombre;
                } elseif (!empty($registro['region_origen'])) {
                    $nombre = 'REGIÓN: ' . (string)$registro['region_origen'] . ' - ' . $nombre;
                }
                $values = [(string)($registro['numero'] ?? ($indice + 1)), $nombre];
                $totalFila = 0;
                foreach ($campos as $campo) {
                    $idCategoria = (int)$campo['id_categoria_gasto'];
                    $detalle = $porCategoria[$idCategoria] ?? [];
                    $monto = $this->montoEfectivo($detalle);
                    $centavos = $this->centavos($monto);
                    $totalesCategoria[$idCategoria] += $centavos;
                    $totalFila += $centavos;
                    $values[] = $this->dinero($centavos);
                }
                $totalGeneral += $totalFila;
                $values[] = $this->dinero($totalFila);
                $font = 6.3;
                $nameMaxChars = max(12, (int)floor(($this->anchosMatriz[1] - 8) / ($font * .52)));
                $lineasNombre = $this->envolver($nombre, $nameMaxChars);
                $altura = max(22.0, min(55.0, count($lineasNombre) * 8.2 + 7.0));
                if ($this->y + $altura > self::H - self::LIMITE_INFERIOR) {
                    $this->paginaContinuacionMatriz($campos);
                }
                $this->dibujarFilaMatriz($values, $altura, false, false, false);
            }
        }

        $valuesTotal = ['', 'TOTALES POR CATEGORÍA'];
        foreach ($campos as $campo) {
            $valuesTotal[] = $this->dinero((int)($totalesCategoria[(int)$campo['id_categoria_gasto']] ?? 0));
        }
        $valuesTotal[] = $this->dinero($totalGeneral);
        if ($this->y + 27 > self::H - self::LIMITE_INFERIOR) $this->paginaContinuacionMatriz($campos);
        $this->dibujarFilaMatriz($valuesTotal, 27, false, true, false);
        $this->y += 10;
        $this->texto(self::M + 2, $this->y, 'Las categorías sin monto registrado se muestran como Bs 0,00. Los totales se calculan por categoría dentro de esta sección.', 7.0, false, [0.30,0.34,0.40]);
    }

    private function dibujarMetadataCompacta(): void
    {
        $region = (string)($this->informe['nombre_region'] ?? ($this->esNacional ? 'NACIONAL' : 'No especificada'));
        $pais = (string)($this->informe['pais_equipo'] ?? 'No especificado');
        $responsable = trim((string)($this->informe['nombre_persona_crea'] ?? 'No disponible'));
        $fecha = $this->fecha((string)($this->informe['fecha_creacion'] ?? ''));
        $linea = 'REGIÓN: ' . $region . '    |    PAÍS / EQUIPO: ' . $pais . '    |    RESPONSABLE: ' . $responsable . '    |    FECHA: ' . $fecha;
        $this->texto(self::M + 2, $this->y + 1, $linea, 6.7, false, [0.28,0.32,0.38]);
        $this->y += 15;
    }

    private function encabezadoMatriz(array $campos): void
    {
        $values = ['N°', 'INSTITUCIÓN / PROCEDENCIA'];
        foreach ($campos as $campo) $values[] = (string)($campo['etiqueta_ui'] ?? $campo['etiqueta'] ?? $campo['nombre'] ?? 'Categoría');
        $values[] = 'TOTAL FILA (Bs)';
        $maxLineas = 1;
        for ($i = 0; $i < count($values); $i++) {
            $font = $i >= 2 && $i < 19 ? 5.7 : 6.3;
            $maxChars = max(5, (int)floor(($this->anchosMatriz[$i] - 6) / ($font * .52)));
            $maxLineas = max($maxLineas, count($this->envolver((string)$values[$i], $maxChars)));
        }
        $alto = max(45.0, min(75.0, $maxLineas * 7.3 + 12.0));
        $this->dibujarFilaMatriz($values, $alto, true, false, false);
    }

    private function paginaContinuacionMatriz(array $campos): void
    {
        $this->nuevaPagina('CONTINUACIÓN · ' . $this->tituloFuenteActual);
        $this->bloqueTitulo($this->tituloFuenteActual . ' · CONTINUACIÓN');
        $this->dibujarMetadataCompacta();
        $this->encabezadoMatriz($campos);
    }

    private function dibujarFilaMatriz(array $values, float $alto, bool $encabezado, bool $total, bool $filaVacia): void
    {
        $x = self::M;
        foreach ($values as $i => $valor) {
            $w = $this->anchosMatriz[$i] ?? 50.0;
            $fill = $encabezado ? self::GRIS : ($total ? self::GRIS_TOTAL : [1.0,1.0,1.0]);
            if ($filaVacia) $fill = [0.98,0.98,0.99];
            $this->rect($x, $this->y, $w, $alto, $fill, self::BORDE);
            $font = $encabezado ? (($i >= 2 && $i < 19) ? 5.7 : 6.3) : (($i >= 2) ? 5.65 : 6.25);
            $bold = $encabezado || $total;
            $maxChars = max(4, (int)floor(($w - 6) / ($font * .52)));
            $lineas = $this->envolver((string)$valor, $maxChars);
            $lineHeight = $font + 1.3;
            $maxLines = max(1, (int)floor(($alto - 3) / $lineHeight));
            if (count($lineas) > $maxLines) $lineas = array_slice($lineas, 0, $maxLines);
            $startY = $this->y + max(2.5, ($alto - count($lineas) * $lineHeight) / 2);
            foreach ($lineas as $j => $line) {
                $center = $encabezado || $i === 0 || ($i >= 2);
                $right = !$encabezado && !$total && $i >= 2;
                $tx = $x + 3;
                if ($right) $tx = $x + max(2, $w - $this->anchoAprox($line, $font, $bold) - 3);
                elseif ($center) $tx = $x + max(2, ($w - $this->anchoAprox($line, $font, $bold)) / 2);
                $color = $encabezado ? self::AZUL_OSCURO : self::NEGRO;
                $this->texto($tx, $startY + $j * $lineHeight, $line, $font, $bold, $color);
            }
            $x += $w;
        }
        $this->y += $alto;
    }

    private function dibujarAnexoModificaciones(array $correcciones): void
    {
        $this->nuevaPagina('ANEXO DE MODIFICACIONES');
        $this->bloqueTitulo('ANEXO · MODIFICACIONES DE REVISIÓN Y FILAS NACIONALES');
        if ($correcciones === []) {
            $this->texto(self::M + 6, $this->y + 4, 'No se registraron correcciones de valores. Las filas adicionales nacionales, si existen, están identificadas en sus secciones.', 9.0, false, [0.30,0.34,0.40]);
            $this->y += 28;
            return;
        }
        foreach ($correcciones as $n => $c) {
            $nombreRegion = (string)($c['nombre_region'] ?? 'Región no identificada');
            $procedencia = (string)($c['nombre_procedencia'] ?? 'No disponible');
            $campo = (string)($c['campo_modificado'] ?? 'Campo');
            if ($campo === 'monto') $campo = 'Monto · ' . (string)($c['etiqueta'] ?? 'Categoría de gasto');
            if ($campo === 'nombre_procedencia') $campo = 'Institución / procedencia';
            $lineas = [
                ($n + 1) . '. REGIÓN: ' . $nombreRegion . '    |    PROCEDENCIA: ' . $procedencia,
                'CAMPO MODIFICADO: ' . $campo,
                'VALOR ANTERIOR: ' . (string)($c['valor_anterior'] ?? '') . '    |    VALOR NUEVO: ' . (string)($c['valor_nuevo'] ?? ''),
                'MOTIVO: ' . (string)($c['motivo'] ?? 'No especificado'),
                'MODIFICADO POR: ' . trim((string)($c['revisor_nombre'] ?? '') . ' ' . (string)($c['revisor_apellido'] ?? '')) . '    |    FECHA: ' . $this->fecha((string)($c['fecha_hora'] ?? '')),
            ];
            $expanded = [];
            foreach ($lineas as $line) foreach ($this->envolver($line, 170) as $wrapped) $expanded[] = $wrapped;
            $height = count($expanded) * 11.0 + 14.0;
            if ($this->y + $height > self::H - self::LIMITE_INFERIOR) {
                $this->nuevaPagina('ANEXO DE MODIFICACIONES · CONTINUACIÓN');
                $this->bloqueTitulo('ANEXO · MODIFICACIONES NACIONALES · CONTINUACIÓN');
            }
            $this->rect(self::M, $this->y, self::W - 2 * self::M, $height, [0.96,0.97,0.985], self::BORDE);
            $ty = $this->y + 6;
            foreach ($expanded as $i => $line) {
                $bold = $i === 0 || str_starts_with($line, 'CAMPO MODIFICADO:');
                $this->texto(self::M + 8, $ty, $line, 7.6, $bold, $i === 0 ? self::AZUL_OSCURO : self::NEGRO);
                $ty += 11.0;
            }
            $this->y += $height + 7;
        }
    }

    private function bloqueTitulo(string $titulo): void
    {
        $alto = 19.0;
        $this->rect(self::M, $this->y, self::W - 2 * self::M, $alto, self::GRIS, self::GRIS);
        $this->texto(self::M + 7, $this->y + 4, $titulo, 8.7, true, self::AZUL_OSCURO);
        $this->y += $alto + 6;
    }

    private function nuevaPagina(string $subtitulo = ''): void
    {
        if ($this->cmd !== []) $this->paginas[] = $this->cmd;
        $this->cmd = [];
        if ($this->logoDisponible) $this->imagenLogo(self::M, 7, 120, 40);
        $this->textoCentrado(self::W / 2, 10, 'INFORME 4 - MATRIZ DE GASTOS', 15.0, true, self::AZUL);
        $this->textoCentrado(self::W / 2, 30, $this->periodoTexto, 8.8, false, self::NEGRO);
        if ($subtitulo !== '') $this->textoCentrado(self::W / 2, 41, $subtitulo, 7.2, true, self::AZUL_OSCURO);
        $this->cmd[] = sprintf('%.3F %.3F %.3F RG 1.2 w %.2F %.2F m %.2F %.2F l S', self::AZUL[0],self::AZUL[1],self::AZUL[2], self::M,self::H-55,self::W-self::M,self::H-55);
        $this->y = 64;
    }

    private function imagenLogo(float $x, float $top, float $w, float $h): void
    {
        $this->cmd[] = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q', $w, $h, $x, self::H - $top - $h);
    }

    private function rect(float $x, float $top, float $w, float $h, array $fill, array $stroke): void
    {
        $this->cmd[] = sprintf('%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f', $fill[0],$fill[1],$fill[2], $x,self::H-$top-$h,$w,$h);
        $this->cmd[] = sprintf('%.3F %.3F %.3F RG 0.45 w %.2F %.2F %.2F %.2F re S', $stroke[0],$stroke[1],$stroke[2], $x,self::H-$top-$h,$w,$h);
    }

    private function texto(float $x, float $top, string $texto, float $font, bool $bold = false, array $color = [0.08,0.08,0.08]): void
    {
        $safe = $this->pdfTexto($texto);
        $baseline = self::H - $top - $font;
        $this->cmd[] = sprintf('%.3F %.3F %.3F rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $color[0],$color[1],$color[2], $bold ? 'F2' : 'F1',$font,$x,$baseline,$this->escape($safe));
    }

    private function textoCentrado(float $cx, float $top, string $texto, float $font, bool $bold, array $color): void
    {
        $safe = $this->pdfTexto($texto);
        $x = $cx - $this->anchoAprox($safe, $font, $bold) / 2;
        $baseline = self::H - $top - $font;
        $this->cmd[] = sprintf('%.3F %.3F %.3F rg BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $color[0],$color[1],$color[2], $bold ? 'F2' : 'F1',$font,$x,$baseline,$this->escape($safe));
    }

    private function envolver(string $texto, int $maxChars): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto);
        if ($texto === '') return [''];
        $palabras = preg_split('/\s+/u', $texto) ?: [$texto];
        $lineas = [];
        $actual = '';
        foreach ($palabras as $palabra) {
            $caracteres = preg_split('//u', $palabra, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($palabra);
            while (count($caracteres) > $maxChars) {
                $trozo = implode('', array_splice($caracteres, 0, $maxChars));
                if ($actual !== '') { $lineas[] = $actual; $actual = ''; }
                $lineas[] = $trozo;
            }
            $palabra = implode('', $caracteres);
            $test = $actual === '' ? $palabra : $actual . ' ' . $palabra;
            $length = count(preg_split('//u', $test, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($test));
            if ($actual !== '' && $length > $maxChars) { $lineas[] = $actual; $actual = $palabra; }
            else $actual = $test;
        }
        if ($actual !== '') $lineas[] = $actual;
        return $lineas ?: [''];
    }

    private function montoEfectivo(array $detalle): string
    {
        if ($this->esNacional) return (string)($detalle['monto_final'] ?? $detalle['monto_calculado'] ?? $detalle['monto_efectivo'] ?? $detalle['monto'] ?? '0.00');
        return (string)($detalle['monto_efectivo'] ?? $detalle['monto'] ?? '0.00');
    }

    private function centavos(string $valor): int
    {
        $v = str_replace(',', '.', trim($valor));
        if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $v)) return 0;
        [$whole,$decimal] = array_pad(explode('.', $v, 2), 2, '0');
        return ((int)$whole * 100) + (int)str_pad($decimal, 2, '0');
    }

    private function dinero(int $centavos): string
    {
        return number_format($centavos / 100, 2, ',', '.');
    }

    private function fecha(string $fecha): string
    {
        if ($fecha === '') return 'No disponible';
        try { return (new \DateTimeImmutable($fecha))->format('d/m/Y H:i'); }
        catch (\Throwable) { return $fecha; }
    }

    private function anchoAprox(string $texto, float $font, bool $bold): float
    {
        return strlen($this->pdfTexto($texto)) * $font * ($bold ? 0.57 : 0.53);
    }

    private function pdfTexto(string $texto): string
    {
        $texto = str_replace(["\r", "\n", "\t"], ' ', $texto);
        if (function_exists('iconv')) {
            $out = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $texto);
            if ($out !== false) return $out;
        }
        return preg_replace('/[^\x20-\x7E]/', '?', $texto) ?? $texto;
    }

    private function escape(string $texto): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $texto);
    }

    private function construirPdf(): string
    {
        if ($this->cmd !== []) $this->paginas[] = $this->cmd;
        if ($this->paginas === []) $this->paginas[] = [];
        $totalPaginas = count($this->paginas);
        foreach ($this->paginas as $i => &$pageCmd) {
            $pageCmd[] = sprintf('%.3F %.3F %.3F RG 0.5 w %.2F %.2F m %.2F %.2F l S', 0.75,0.78,0.82,self::M,20,self::W-self::M,20);
            $footer = 'Página ' . ($i + 1) . ' de ' . $totalPaginas . ' - Sistema de Informes Ministeriales';
            $safe = $this->pdfTexto($footer);
            $font = 6.8;
            $x = self::W - self::M - $this->anchoAprox($safe, $font, false);
            $baseline = self::H - (self::H - 31) - $font;
            $pageCmd[] = sprintf('%.3F %.3F %.3F rg BT /F1 %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', 0.36,0.39,0.44,$font,$x,$baseline,$this->escape($safe));
        }
        unset($pageCmd);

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
        $next = $tieneLogo ? 6 : 5;
        $kids = [];
        foreach ($this->paginas as $pageCmd) {
            $page = $next++;
            $content = $next++;
            $kids[] = $page . ' 0 R';
            $stream = implode("\n", $pageCmd) . "\n";
            $xobjects = $tieneLogo ? ' /XObject << /Im1 5 0 R >>' : '';
            $objects[$page] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>' . $xobjects . ' >> /Contents ' . $content . ' 0 R >>';
            $objects[$content] = '<< /Length ' . strlen($stream) . ">>\nstream\n" . $stream . 'endstream';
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
        return $pdf . 'trailer' . "\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    }
}
