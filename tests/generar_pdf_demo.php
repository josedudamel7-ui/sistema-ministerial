<?php
declare(strict_types=1);

// Prueba visual aislada. Usa datos ficticios y no conecta ni modifica la BD.
require dirname(__DIR__) . '/app/Services/PdfInforme4Service.php';

$pdf = new App\Services\PdfInforme4Service();
$categorias = [
    1 => 'Transporte',
    2 => 'Alimentos',
    3 => 'Medicinas',
    4 => 'Insumos médicos',
    5 => 'Material bíblico',
    6 => 'Impresión de documentos',
    7 => 'Artículos de aseo',
    8 => 'Artículos de aseo personal',
    9 => 'Papelería',
    10 => 'Internet y telefonía',
    11 => 'Artículos de oficina',
    12 => 'Utensilios de cocina',
    13 => 'Productos químicos para elaboración de artículos de limpieza',
    14 => 'Lencería',
    15 => 'Fotocopia',
    16 => 'Ropa',
    17 => 'Otros',
];
$fuenteNames = [1 => 'IGLESIA', 2 => 'EMPRESA', 3 => 'PERSONAS NATURALES', 4 => 'BUENAS NUEVA'];
$fuentes = [];
foreach ($fuenteNames as $idFuente => $nombreFuente) {
    $campos = [];
    foreach ($categorias as $idCategoria => $etiqueta) {
        $campos[$idCategoria] = [
            'id_categoria_gasto' => $idCategoria,
            'id_campo_gasto_4' => $idCategoria, // Alias visual compatible con la vista previa del módulo.
            'etiqueta' => $etiqueta,
            'etiqueta_ui' => $etiqueta,
            'clave' => 'categoria_' . $idCategoria,
            'orden' => $idCategoria,
        ];
    }

    // Una fuente muestra dos procedencias; otra queda vacía para verificar ceros automáticos.
    $registros = [];
    if ($idFuente !== 4) {
        $cuantasFilas = $idFuente === 1 ? 2 : 1;
        for ($fila = 1; $fila <= $cuantasFilas; $fila++) {
            $detalles = [];
            foreach ($categorias as $idCategoria => $etiqueta) {
                $monto = '0.00';
                if (($idFuente === 1 && $fila === 1 && in_array($idCategoria, [1, 5, 13], true))
                    || ($idFuente === 2 && in_array($idCategoria, [2, 10], true))
                    || ($idFuente === 3 && $idCategoria === 17)) {
                    $monto = number_format(120.00 + ($idFuente * 17) + ($idCategoria * 8.45) + ($fila * 3), 2, '.', '');
                }
                $detalles[] = [
                    'id_detalle_gasto' => ($idFuente * 1000) + ($fila * 100) + $idCategoria,
                    'id_registro' => ($idFuente * 100) + $fila,
                    'id_categoria_gasto' => $idCategoria,
                    'id_campo_gasto_4' => $idCategoria,
                    'monto' => $monto,
                    'monto_calculado' => null,
                    'monto_final' => null,
                    'monto_efectivo' => $monto,
                    'etiqueta' => $etiqueta,
                ];
            }
            $nombre = match ($idFuente) {
                1 => $fila === 1 ? 'Iglesia Buen Samaritano' : 'Comunidad Cristiana Esperanza',
                2 => 'Empresa de ejemplo S.A.',
                default => 'Aporte de persona natural',
            };
            $registros[] = [
                'id_registro' => ($idFuente * 100) + $fila,
                'numero' => $fila,
                'nombre_procedencia' => $nombre,
                'nombre_efectivo' => $nombre,
                'region_origen' => 'CENTRO OCCIDENTAL',
                'detalles' => $detalles,
            ];
        }
    }
    $fuentes[$idFuente] = [
        'id_fuente_4' => $idFuente,
        'nombre' => $nombreFuente,
        'campos' => $campos,
        'registros' => $registros,
    ];
}

$data = [
    'informe' => [
        'id_informe' => 17,
        'mes' => 10,
        'anio' => 2026,
        'nombre_region' => 'CENTRO OCCIDENTAL',
        'pais_equipo' => 'Venezuela / Equipo Regional',
        'nombre_persona_crea' => 'Coordinación Nacional de prueba',
        'estado_informe' => 'ENVIADO',
        'fecha_creacion' => '2026-10-27 08:35:00',
    ],
    'periodo' => ['mes' => 10, 'anio' => 2026],
    'contexto' => ['nombre_region' => 'NACIONAL'],
    'es_nacional' => true,
    'fuentes' => $fuentes,
    'correcciones' => [[
        'id_informe_origen' => 42,
        'nombre_region' => 'CENTRO OCCIDENTAL',
        'revisor_nombre' => 'Ana',
        'revisor_apellido' => 'Lugo',
        'campo_modificado' => 'monto',
        'valor_anterior' => '0.00',
        'valor_nuevo' => '250.00',
        'motivo' => 'Se corrigió el importe luego de cotejar el comprobante de gasto.',
        'fecha_hora' => '2026-10-27 10:30:00',
        'nombre_procedencia' => 'Iglesia Buen Samaritano',
        'etiqueta' => 'Transporte',
    ]],
];

$destination = dirname(__DIR__, 2) . '/informe4_demo_corregido.pdf';
file_put_contents($destination, $pdf->generar($data));
echo $destination . PHP_EOL . filesize($destination) . " bytes\n";
