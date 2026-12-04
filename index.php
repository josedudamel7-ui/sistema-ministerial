<?php
/**
 * Integración aditiva y reversible de la ruta del Informe 4.
 * Ejecutar desde la raíz del proyecto: php integrar_ruta_informe4.php
 * No reemplaza routes/web.php ni views/informes/index.php: agrega solo una línea en cada uno.
 */
declare(strict_types=1);

$raiz = __DIR__;
$rutaWeb = $raiz . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'web.php';
$rutaModulo = $raiz . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'informe4.php';
$vistaIndice = $raiz . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'informes' . DIRECTORY_SEPARATOR . 'index.php';
$vistaEnlace = $raiz . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'informes' . DIRECTORY_SEPARATOR . 'informe4_enlace.php';

foreach ([$rutaWeb, $rutaModulo, $vistaIndice, $vistaEnlace] as $archivo) {
    if (!is_file($archivo)) {
        fwrite(STDERR, "ERROR: No se encontró el archivo requerido:\n{$archivo}\nNo se modificó ningún archivo. Verifica que extrajiste el parche en la raíz del proyecto.\n");
        exit(1);
    }
}

$contenidoRutas = file_get_contents($rutaWeb);
$contenidoVista = file_get_contents($vistaIndice);
if ($contenidoRutas === false || $contenidoVista === false) {
    fwrite(STDERR, "ERROR: No se pudo leer routes/web.php o views/informes/index.php.\n");
    exit(1);
}

$lineaRuta = "require_once __DIR__ . '/informe4.php';";
$lineaEnlace = "<?php require __DIR__ . '/informe4_enlace.php'; ?>";
$necesitaRuta = strpos($contenidoRutas, "'/informe4.php'") === false
    && strpos($contenidoRutas, '"/informe4.php"') === false;
$necesitaEnlace = strpos($contenidoVista, 'informe4_enlace.php') === false;

if (!$necesitaRuta && !$necesitaEnlace) {
    echo "La integración del Informe 4 ya aparece registrada. No se cambió ningún archivo.\n";
    exit(0);
}

if ($necesitaRuta && !preg_match('/^\s*return\s+\$router\s*;/m', $contenidoRutas)) {
    fwrite(STDERR, "ERROR: No se encontró 'return \$router;' en routes/web.php. No se modificó ningún archivo para evitar una inserción en un lugar incorrecto.\n");
    exit(1);
}
if ($necesitaEnlace && strpos($contenidoVista, '</nav>') === false) {
    fwrite(STDERR, "ERROR: No se encontró el cierre </nav> en views/informes/index.php. No se modificó ningún archivo para evitar una inserción incorrecta.\n");
    exit(1);
}

$marcaTiempo = date('Ymd_His');
$archivosCopia = [];
if ($necesitaRuta) $archivosCopia[] = $rutaWeb;
if ($necesitaEnlace) $archivosCopia[] = $vistaIndice;
foreach ($archivosCopia as $archivo) {
    $copia = $archivo . '.bak-informe4-' . $marcaTiempo;
    if (!copy($archivo, $copia)) {
        fwrite(STDERR, "ERROR: No se pudo crear la copia de seguridad de {$archivo}. No se modificó ningún archivo.\n");
        exit(1);
    }
    echo "Copia de seguridad creada: {$copia}\n";
}

if ($necesitaRuta) {
    $nuevo = preg_replace('/^(\s*)return\s+\$router\s*;/m', "    // Rutas adicionales del Informe 4.\n    {$lineaRuta}\n\n$1return \$router;", $contenidoRutas, 1, $reemplazos);
    if (!is_string($nuevo) || $reemplazos !== 1) {
        fwrite(STDERR, "ERROR: No se pudo insertar la ruta. No continúes; restaura las copias de seguridad si fuera necesario.\n");
        exit(1);
    }
    if (file_put_contents($rutaWeb, $nuevo) === false) {
        fwrite(STDERR, "ERROR: No se pudo escribir routes/web.php.\n");
        exit(1);
    }
    echo "Ruta del módulo incluida en routes/web.php.\n";
}

if ($necesitaEnlace) {
    $nuevo = preg_replace('/<\/nav>/i', "</nav>\n\n    {$lineaEnlace}", $contenidoVista, 1, $reemplazos);
    if (!is_string($nuevo) || $reemplazos !== 1) {
        fwrite(STDERR, "ERROR: No se pudo insertar el enlace de acceso.\n");
        exit(1);
    }
    if (file_put_contents($vistaIndice, $nuevo) === false) {
        fwrite(STDERR, "ERROR: No se pudo escribir views/informes/index.php.\n");
        exit(1);
    }
    echo "Enlace del Informe 4 agregado a Gestión de informes.\n";
}

echo "\nIntegración terminada. No se reemplazaron los archivos existentes; solo se añadieron las referencias del Informe 4.\n";
echo "Ruta que debe abrirse: http://127.0.0.1:8000/informes/gastos\n";
echo "Ahora ejecuta las comprobaciones indicadas en LEEME-INTEGRACION-INFORME4.txt.\n";
