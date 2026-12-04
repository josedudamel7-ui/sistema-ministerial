<?php

// Rutas aisladas del Informe 4. Este archivo se incluye desde routes/web.php
// antes de `return $router;`; no reemplaza ni reescribe las rutas existentes.
use App\Controllers\Informe4GastosController;

$mostrarI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->index(); };
$detalleI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->detalle(); };
$revisionI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->revision(); };
$pdfI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->pdf(); };
$crearI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->crear(); };
$guardarDatosGeneralesI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->guardarDatosGenerales(); };
$guardarI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->guardar(); };
$enviarI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->enviarRegional(); };
$guardarRevisionI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->guardarRevision(); };
$marcarRevisadoI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->marcarRevisado(); };
$consolidarI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->consolidarNacional(); };
$enviarNacionalI4 = static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->enviarNacional(); };

$router->get('/informes/gastos', $mostrarI4);
$router->get('/informes/gastos/detalle', $detalleI4);
$router->get('/informes/gastos/revision', $revisionI4);
$router->get('/informes/gastos/pdf', $pdfI4);
$router->post('/informes/gastos/crear', $crearI4);
$router->post('/informes/gastos/datos-generales', $guardarDatosGeneralesI4);
$router->post('/informes/gastos/guardar', $guardarI4);
$router->post('/informes/gastos/nacional/guardar-filas', static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->guardarFilasNacionales(); });
$router->post('/informes/gastos/nacional/recuperar-filas-regionales', static function () use ($conexionActual): void { (new Informe4GastosController($conexionActual))->sincronizarFilasRegionales(); });
$router->post('/informes/gastos/enviar', $enviarI4);
$router->post('/informes/gastos/revision/guardar', $guardarRevisionI4);
$router->post('/informes/gastos/revisar', $marcarRevisadoI4);
$router->post('/informes/gastos/consolidar', $consolidarI4);
$router->post('/informes/gastos/enviar-nacional', $enviarNacionalI4);
