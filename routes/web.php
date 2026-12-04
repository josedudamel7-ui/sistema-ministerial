<?php

declare(strict_types=1);

use App\Core\Router;
use App\Controllers\AuthController;
use App\Controllers\RecuperarContrasenaController;
use App\Controllers\SolicitudUsuarioController;
use App\Controllers\DashboardController;
use App\Controllers\LogoutController;
use App\Controllers\PeriodoInformeController;
use App\Controllers\InformeController;
use App\Controllers\DetalleInforme1Controller;
use App\Controllers\EstadisticaRegionalInforme2Controller;
use App\Controllers\RevisionInforme1Controller;
use App\Controllers\Informe3FinanzasController;

$router = new Router();
$conexionActual = $conexion;

$mostrarInformes = static function () use ($conexionActual): void {
    $controller = new InformeController($conexionActual);
    $controller->index();
};

$crearInforme = static function () use ($conexionActual): void {
    $controller = new InformeController($conexionActual);
    $controller->crear();
};

$mostrarDetalleInforme1 = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->mostrar();
};

$generarPdfInforme1 = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->generarPdf();
};

$guardarDatosGeneralesInforme1 = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->guardarDatosGenerales();
};

$guardarDetalleInforme1 = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->guardar();
};

$guardarFinalesInforme1 = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->guardarFinalesEstadales();
};

$guardarRegionalInforme1 = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->guardarValoresRegionales();
};

$guardarFinalesNacionales = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->guardarFinalesNacionales();
};

$enviarConsolidadoNacional = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->enviarConsolidadoNacional();
};

$mostrarPeriodos = static function () use ($conexionActual): void {
    $controller = new PeriodoInformeController($conexionActual);
    $controller->index();
};

$crearPeriodo = static function () use ($conexionActual): void {
    $controller = new PeriodoInformeController($conexionActual);
    $controller->crear();
};

$abrirPeriodo = static function () use ($conexionActual): void {
    $controller = new PeriodoInformeController($conexionActual);
    $controller->abrir();
};

$cerrarPeriodo = static function () use ($conexionActual): void {
    $controller = new PeriodoInformeController($conexionActual);
    $controller->cerrar();
};

$enviarDetalleInforme1 = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->enviar();
};

$enviarConsolidadoEstadal = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->enviarConsolidadoEstadal();
};

$enviarConsolidadoRegional = static function () use ($conexionActual): void {
    $controller = new DetalleInforme1Controller($conexionActual);
    $controller->enviarConsolidadoRegional();
};

// Informe 2: Estadística Regional.
$listarEstadisticaRegional = static function () use ($conexionActual): void {
    $controller = new EstadisticaRegionalInforme2Controller($conexionActual);
    $controller->listar();
};

$mostrarDetalleEstadisticaRegional = static function () use ($conexionActual): void {
    $controller = new EstadisticaRegionalInforme2Controller($conexionActual);
    $controller->mostrar();
};

$generarPdfEstadisticaRegional = static function () use ($conexionActual): void {
    $controller = new EstadisticaRegionalInforme2Controller($conexionActual);
    $controller->generarPdf();
};

$guardarEstadisticaRegional = static function () use ($conexionActual): void {
    $controller = new EstadisticaRegionalInforme2Controller($conexionActual);
    $controller->guardar();
};

$enviarEstadisticaRegional = static function () use ($conexionActual): void {
    $controller = new EstadisticaRegionalInforme2Controller($conexionActual);
    $controller->enviar();
};

$importarEstadisticaRegionalNacional = static function () use ($conexionActual): void {
    $controller = new EstadisticaRegionalInforme2Controller($conexionActual);
    $controller->importar();
};

$guardarFinalesEstadisticaRegionalNacional = static function () use ($conexionActual): void {
    $controller = new EstadisticaRegionalInforme2Controller($conexionActual);
    $controller->guardarFinales();
};

$enviarEstadisticaRegionalNacional = static function () use ($conexionActual): void {
    $controller = new EstadisticaRegionalInforme2Controller($conexionActual);
    $controller->enviarNacional();
};

// Informe 3: reporte mensual de finanzas con aportes, gastos y revisión por nivel.
$listarFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->listar();
};
$mostrarDetalleFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->detalle();
};
$generarPdfFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->pdf();
};
$crearFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->crear();
};
$crearConsolidadoFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->consolidar();
};
$guardarDatosGeneralesFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->guardarDatosGenerales();
};
$guardarFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->guardar();
};
$enviarFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->enviar();
};
$marcarRevisadoFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->marcarRevisado();
};
$reabrirRevisionFinanzas = static function () use ($conexionActual): void {
    (new Informe3FinanzasController($conexionActual))->reabrir();
};

$router->get('/informes/finanzas', $listarFinanzas);
$router->get('/informes/finanzas/detalle', $mostrarDetalleFinanzas);
$router->get('/informes/finanzas/pdf', $generarPdfFinanzas);
$router->post('/informes/finanzas/crear', $crearFinanzas);
$router->post('/informes/finanzas/consolidar', $crearConsolidadoFinanzas);
$router->post('/informes/finanzas/datos-generales', $guardarDatosGeneralesFinanzas);
$router->post('/informes/finanzas/guardar', $guardarFinanzas);
$router->post('/informes/finanzas/enviar', $enviarFinanzas);
$router->post('/informes/finanzas/revisar', $marcarRevisadoFinanzas);
$router->post('/informes/finanzas/reabrir', $reabrirRevisionFinanzas);

// Revisión estadal del Informe 1 (sección 21).
$listarRevisionInforme1 = static function () use ($conexionActual): void {
    $controller = new RevisionInforme1Controller($conexionActual);
    $controller->listar();
};

$detalleRevisionInforme1 = static function () use ($conexionActual): void {
    $controller = new RevisionInforme1Controller($conexionActual);
    $controller->detalle();
};

$iniciarRevisionInforme1 = static function () use ($conexionActual): void {
    $controller = new RevisionInforme1Controller($conexionActual);
    $controller->iniciar();
};

$guardarRevisionInforme1 = static function () use ($conexionActual): void {
    $controller = new RevisionInforme1Controller($conexionActual);
    $controller->guardar();
};

$marcarRevisadoInforme1 = static function () use ($conexionActual): void {
    $controller = new RevisionInforme1Controller($conexionActual);
    $controller->marcarRevisado();
};

$reabrirRevisionInforme1 = static function () use ($conexionActual): void {
    $controller = new RevisionInforme1Controller($conexionActual);
    $controller->reabrir();
};

// Períodos.
$router->get('/periodos', $mostrarPeriodos);
$router->post('/periodos/crear', $crearPeriodo);
$router->post('/periodos/abrir', $abrirPeriodo);
$router->post('/periodos/cerrar', $cerrarPeriodo);

// Informes generales.
$router->get('/informes', $mostrarInformes);
$router->post('/informes/crear', $crearInforme);

// Detalle del Informe 1.
$router->get('/informes/detalle', $mostrarDetalleInforme1);
$router->get('/informes/detalle/pdf', $generarPdfInforme1);
$router->post('/informes/detalle/datos-generales', $guardarDatosGeneralesInforme1);
$router->post('/informes/detalle/guardar', $guardarDetalleInforme1);
$router->post('/informes/detalle/enviar', $enviarDetalleInforme1);
$router->post('/informes/detalle/guardar-finales', $guardarFinalesInforme1);
$router->post('/informes/detalle/guardar-regional', $guardarRegionalInforme1);
$router->post('/informes/detalle/enviar-estadal', $enviarConsolidadoEstadal);
$router->post('/informes/detalle/enviar-regional', $enviarConsolidadoRegional);
$router->post('/informes/detalle/guardar-finales-nacional', $guardarFinalesNacionales);
$router->post('/informes/detalle/enviar-nacional', $enviarConsolidadoNacional);

// Detalle, borrador, envío y consolidación del Informe 2.
$router->get('/informes/estadistica-regional', $listarEstadisticaRegional);
$router->get('/informes/estadistica-regional/detalle', $mostrarDetalleEstadisticaRegional);
$router->get('/informes/estadistica-regional/pdf', $generarPdfEstadisticaRegional);
$router->post('/informes/estadistica-regional/guardar', $guardarEstadisticaRegional);
$router->post('/informes/estadistica-regional/enviar', $enviarEstadisticaRegional);
$router->post('/informes/estadistica-regional/importar', $importarEstadisticaRegionalNacional);
$router->post('/informes/estadistica-regional/guardar-finales', $guardarFinalesEstadisticaRegionalNacional);
$router->post('/informes/estadistica-regional/enviar-nacional', $enviarEstadisticaRegionalNacional);

// Revisión estadal del Informe 1.
$router->get('/informes/revision-informe-1', $listarRevisionInforme1);
$router->get('/informes/revision-informe-1/detalle', $detalleRevisionInforme1);
$router->post('/informes/revision-informe-1/iniciar', $iniciarRevisionInforme1);
$router->post('/informes/revision-informe-1/guardar', $guardarRevisionInforme1);
$router->post('/informes/revision-informe-1/marcar-revisado', $marcarRevisadoInforme1);
$router->post('/informes/revision-informe-1/reabrir', $reabrirRevisionInforme1);

// Inicio.
$inicio = static function (): void {
    header('Location: /login', true, 303);
    exit;
};
$router->get('/', $inicio);

// Login.
$mostrarLogin = static function () use ($conexionActual): void {
    $controller = new AuthController($conexionActual);
    $controller->mostrarFormulario();
};
$procesarLogin = static function () use ($conexionActual): void {
    $controller = new AuthController($conexionActual);
    $controller->procesarLogin();
};
$router->get('/login', $mostrarLogin);
$router->post('/login', $procesarLogin);

// Solicitud pública de creación de usuario, pendiente de aprobación administrativa.
$mostrarSolicitudUsuario = static function () use ($conexionActual): void {
    (new SolicitudUsuarioController($conexionActual))->mostrarFormulario();
};
$guardarSolicitudUsuario = static function () use ($conexionActual): void {
    (new SolicitudUsuarioController($conexionActual))->guardarSolicitud();
};
$router->get('/solicitar-usuario', $mostrarSolicitudUsuario);
$router->post('/solicitar-usuario', $guardarSolicitudUsuario);

// Recuperación pública de contraseña mediante correo/usuario y dos preguntas de seguridad.
$mostrarRecuperarContrasena = static function () use ($conexionActual): void {
    (new RecuperarContrasenaController($conexionActual))->mostrarFormulario();
};
$validarIdentidadRecuperacion = static function () use ($conexionActual): void {
    (new RecuperarContrasenaController($conexionActual))->validarIdentidad();
};
$restablecerContrasena = static function () use ($conexionActual): void {
    (new RecuperarContrasenaController($conexionActual))->restablecerContrasena();
};
$router->get('/recuperar-contrasena', $mostrarRecuperarContrasena);
$router->post('/recuperar-contrasena/validar', $validarIdentidadRecuperacion);
$router->post('/recuperar-contrasena/restablecer', $restablecerContrasena);

// Gestión administrativa de solicitudes de usuarios.
$panelSolicitudesUsuarios = static function () use ($conexionActual): void {
    (new SolicitudUsuarioController($conexionActual))->panelAdministrador();
};
$aprobarSolicitudUsuario = static function () use ($conexionActual): void {
    (new SolicitudUsuarioController($conexionActual))->aprobar();
};
$rechazarSolicitudUsuario = static function () use ($conexionActual): void {
    (new SolicitudUsuarioController($conexionActual))->rechazar();
};
$router->get('/admin/solicitudes-usuarios', $panelSolicitudesUsuarios);
$router->post('/admin/solicitudes-usuarios/aprobar', $aprobarSolicitudUsuario);
$router->post('/admin/solicitudes-usuarios/rechazar', $rechazarSolicitudUsuario);

// Dashboard.
$mostrarDashboard = static function (): void {
    $controller = new DashboardController();
    $controller->index();
};
$router->get('/dashboard', $mostrarDashboard);

// Logout.
$cerrarSesion = static function (): void {
    $controller = new LogoutController();
    $controller->cerrarSesion();
};
$router->post('/logout', $cerrarSesion);

// Alias temporales para las URLs anteriores.
$router->get('/login.php', $mostrarLogin);
$router->post('/verificar_login.php', $procesarLogin);
$router->get('/dashboard.php', $mostrarDashboard);
$router->post('/logout.php', $cerrarSesion);
    // Rutas adicionales del Informe 4.
    require_once __DIR__ . '/informe4.php';


return $router;
