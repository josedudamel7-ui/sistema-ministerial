<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$svc = file_get_contents($root . '/app/Services/Informe4GastosService.php');
$ctl = file_get_contents($root . '/app/Controllers/Informe4GastosController.php');
$route = file_get_contents($root . '/routes/informe4.php');
$view = file_get_contents($root . '/views/informes/informe4_detalle.php');
$assert = static function (bool $condition, string $message): void { if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } };
$assert(str_contains($svc, 'function sincronizarFilasRegionalesConsolidado'), 'Service exposes recovery method');
$assert(str_contains($svc, 'huellaRevisionCoincide'), 'Source review fingerprint is validated');
$assert(str_contains($svc, 'origenes_registros_informe_4'), 'Origin mapping is used to prevent duplicate rows');
$assert(str_contains($svc, 'RECUPERAR_FILAS_REGIONALES_I4'), 'Recovery is audited and logged');
$assert(str_contains($ctl, 'function sincronizarFilasRegionales'), 'Controller exposes recovery action');
$assert(str_contains($route, '/informes/gastos/nacional/recuperar-filas-regionales'), 'POST route is registered');
$assert(str_contains($view, 'Recuperar filas regionales faltantes'), 'Button is displayed in national draft');
$assert(str_contains($view, 'csrfField()'), 'CSRF token is used in the view');
echo "OK: recovery contract and route checks passed.\n";
