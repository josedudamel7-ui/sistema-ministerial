<?php

declare(strict_types=1);

/**
 * Vista de gestión de períodos de informes.
 * Archivo: views/periodos/index.php
 * Se conserva toda la lógica de formularios y acciones; se actualiza la interfaz.
 *
 * @var \App\Models\PeriodoInforme[] $periodos
 * @var string|null $mensaje
 * @var string $tipoMensaje
 */

$meses = [
    1 => 'Enero',
    2 => 'Febrero',
    3 => 'Marzo',
    4 => 'Abril',
    5 => 'Mayo',
    6 => 'Junio',
    7 => 'Julio',
    8 => 'Agosto',
    9 => 'Septiembre',
    10 => 'Octubre',
    11 => 'Noviembre',
    12 => 'Diciembre',
];

$escapar = static function (mixed $valor): string {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

$mostrarFecha = static function (?string $fecha): string {
    return $fecha !== null && $fecha !== '' ? $fecha : 'Sin definir';
};

$nombre = trim((string) ($_SESSION['nombre'] ?? ''));
$apellido = trim((string) ($_SESSION['apellido'] ?? ''));
$nombreCompletoVista = trim($nombre . ' ' . $apellido);
if ($nombreCompletoVista === '') {
    $nombreCompletoVista = (string) ($_SESSION['usuario_login'] ?? 'Administrador');
}
$usuarioVista = (string) ($_SESSION['usuario_login'] ?? '');
$rolVista = (string) ($_SESSION['nombre_rol'] ?? 'Administrador');

$inicialesNombre = [];
foreach (preg_split('/\s+/', trim($nombreCompletoVista)) ?: [] as $parteNombre) {
    if ($parteNombre !== '') {
        preg_match('/^./u', $parteNombre, $coincidenciaInicial);
        $inicial = $coincidenciaInicial[0] ?? substr($parteNombre, 0, 1);
        $inicialesNombre[] = function_exists('mb_strtoupper')
            ? mb_strtoupper($inicial, 'UTF-8')
            : strtoupper($inicial);
    }
    if (count($inicialesNombre) >= 2) {
        break;
    }
}
$iniciales = $inicialesNombre !== [] ? implode('', $inicialesNombre) : 'AD';

$rutaLogoBuenasNuevas = __DIR__ . '/../../resources/good_news_global.jpg';
$logoBuenasNuevas = is_file($rutaLogoBuenasNuevas)
    ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($rutaLogoBuenasNuevas))
    : null;

$conteoEstados = ['BORRADOR' => 0, 'ABIERTO' => 0, 'CERRADO' => 0];
foreach ($periodos as $periodoContado) {
    $estadoContado = (string) ($periodoContado->estadoPeriodo ?? 'BORRADOR');
    if (array_key_exists($estadoContado, $conteoEstados)) {
        $conteoEstados[$estadoContado]++;
    }
}
$fechaHoy = date('d/m/Y');

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#382080">
    <title>Gestión de períodos | Sistema de Informes Ministeriales</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --fondo: #f3f5fb;
            --panel: #ffffff;
            --texto: #17213c;
            --texto-suave: #68738c;
            --borde: #e1e6f0;
            --primario: #382080;
            --primario-oscuro: #25135c;
            --primario-claro: #eeeaff;
            --acento: #2a8bf2;
            --verde: #117a51;
            --dorado: #edc66c;
            --fuente: "Outfit", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            --sombra: 0 12px 35px rgba(26, 23, 72, .07);
            --radio: 20px;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; min-height: 100vh; background: var(--fondo); color: var(--texto); font: 400 15px/1.55 var(--fuente); }
        button, input, select { font: inherit; }
        a { color: inherit; }
        .app { min-height: 100vh; }

        /* Menú lateral compartido visualmente con el dashboard */
        .sidebar {
            position: fixed; z-index: 30; inset: 0 auto 0 0; width: 264px; height: 100vh; height: 100dvh;
            display: flex; flex-direction: column; padding: 25px 16px 18px;
            overflow-x: hidden; overflow-y: auto; overscroll-behavior-y: contain;
            -webkit-overflow-scrolling: touch; scrollbar-width: thin;
            scrollbar-color: rgba(255,255,255,.42) transparent;
            color: #fff; background: linear-gradient(180deg, #382080 0%, #302070 58%, #25135c 100%);
            border-radius: 0 0 28px 0; box-shadow: 10px 0 35px rgba(30, 17, 82, .10);
            transition: transform .22s ease;
        }
        .sidebar > * { flex-shrink: 0; }
        .sidebar::-webkit-scrollbar { width: 7px; }
        .sidebar::-webkit-scrollbar-track { background: transparent; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.34); border: 2px solid transparent; border-radius: 99px; background-clip: padding-box; }
        .sidebar::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,.58); border: 2px solid transparent; background-clip: padding-box; }
        .brand { display: flex; align-items: center; gap: 12px; padding: 0 11px 25px; border-bottom: 1px solid rgba(255,255,255,.16); }
        .brand-mark { width: 48px; height: 48px; flex: 0 0 48px; display: grid; place-items: center; overflow: hidden; border-radius: 13px; background: #fff; box-shadow: 0 6px 15px rgba(0,0,0,.12); }
        .brand-mark img { display: block; width: 100%; height: 100%; object-fit: contain; }
        .brand-fallback { color: var(--primario); font-size: 20px; font-weight: 700; letter-spacing: -1px; }
        .brand-name { margin: 0; font-size: 14px; line-height: 1.3; font-weight: 700; letter-spacing: .055em; }
        .brand-subtitle { margin: 4px 0 0; color: rgba(255,255,255,.72); font-size: 11px; line-height: 1.35; }
        .nav-title { padding: 24px 13px 9px; color: rgba(255,255,255,.56); font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
        .nav-menu { display: grid; gap: 6px; }
        .nav-link { display: flex; align-items: center; gap: 13px; width: 100%; min-height: 47px; padding: 11px 13px; border: 0; border-radius: 13px; background: transparent; color: rgba(255,255,255,.84); font: 500 14px/1.25 var(--fuente); text-align: left; text-decoration: none; cursor: pointer; transition: background .18s ease, color .18s ease, transform .18s ease; }
        .nav-link:hover { background: rgba(255,255,255,.10); color: #fff; transform: translateX(2px); }
        .nav-link.active { color: var(--primario-oscuro); background: #fff; box-shadow: 0 5px 16px rgba(16, 9, 52, .12); font-weight: 600; }
        .nav-link.active .nav-icon { color: var(--primario); }
        .nav-icon { width: 20px; height: 20px; display: inline-grid; place-items: center; flex: 0 0 20px; color: currentColor; }
        .nav-icon svg { width: 20px; height: 20px; fill: none; stroke: currentColor; stroke-width: 1.75; stroke-linecap: round; stroke-linejoin: round; }
        .sidebar-spacer { flex: 1; min-height: 25px; }
        .sidebar-note { display: flex; gap: 10px; align-items: flex-start; padding: 13px 12px; border: 1px solid rgba(255,255,255,.14); border-radius: 14px; color: rgba(255,255,255,.76); font-size: 11px; line-height: 1.45; }
        .sidebar-note strong { display: block; color: #fff; font-size: 12px; margin-bottom: 3px; }
        .sidebar-footer { margin-top: 14px; padding-top: 13px; border-top: 1px solid rgba(255,255,255,.16); }
        .logout-form { margin: 0; }
        .logout-button { color: rgba(255,255,255,.9); }
        .logout-button:hover { color: #fff; background: rgba(255,255,255,.1); }

        /* Contenido principal */
        .main { min-height: 100vh; margin-left: 264px; padding: 0 30px 35px; }
        .topbar { position: sticky; top: 0; z-index: 15; display: flex; align-items: center; justify-content: space-between; gap: 20px; min-height: 82px; margin: 0 -30px 28px; padding: 16px 30px; background: rgba(255,255,255,.94); border-bottom: 1px solid rgba(225,230,240,.85); backdrop-filter: blur(14px); }
        .topbar-left { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .menu-toggle { display: none; width: 40px; height: 40px; place-items: center; flex: 0 0 40px; border: 1px solid var(--borde); border-radius: 12px; background: #fff; color: var(--primario); cursor: pointer; }
        .menu-toggle svg { width: 21px; height: 21px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; }
        .page-title { margin: 0; font-size: clamp(20px, 2vw, 26px); line-height: 1.2; font-weight: 600; letter-spacing: -.035em; }
        .page-kicker { display: block; margin-top: 4px; color: var(--texto-suave); font-size: 12px; }
        .topbar-user { display: flex; align-items: center; gap: 11px; min-width: 0; }
        .user-mini { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .avatar { display: grid; place-items: center; width: 42px; height: 42px; flex: 0 0 42px; border: 2px solid #fff; border-radius: 50%; color: #fff; background: linear-gradient(145deg, #5d48b0, #2a8bf2); box-shadow: 0 0 0 1px #e5e3f4; font-size: 13px; font-weight: 700; }
        .user-mini-name { display: block; max-width: 210px; overflow: hidden; color: var(--texto); font-size: 13px; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
        .user-mini-role { display: block; margin-top: 1px; color: var(--texto-suave); font-size: 11px; }
        .content { width: min(100%, 1360px); margin: 0 auto; }
        .intro-row { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; margin: 0 0 21px; }
        .intro-copy { min-width: 0; }
        .eyebrow { display: inline-flex; align-items: center; gap: 8px; margin: 0 0 8px; color: var(--primario); font-size: 11px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
        .eyebrow-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--dorado); box-shadow: 0 0 0 5px rgba(237,198,108,.16); }
        .intro-title { margin: 0; font-size: clamp(23px, 2.6vw, 31px); line-height: 1.2; font-weight: 600; letter-spacing: -.04em; }
        .intro-description { max-width: 760px; margin: 8px 0 0; color: var(--texto-suave); font-size: 14px; line-height: 1.65; }
        .date-pill { display: inline-flex; align-items: center; gap: 8px; flex: 0 0 auto; padding: 9px 12px; border: 1px solid var(--borde); border-radius: 12px; color: var(--texto-suave); background: #fff; font-size: 12px; white-space: nowrap; }
        .date-pill svg { width: 16px; height: 16px; stroke: var(--primario); fill: none; stroke-width: 1.8; }
        .stats-grid { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 15px; margin: 0 0 22px; }
        .stat-card { display: flex; align-items: center; gap: 14px; min-width: 0; padding: 18px; border: 1px solid var(--borde); border-radius: 17px; background: var(--panel); box-shadow: 0 5px 22px rgba(22,31,66,.025); }
        .stat-icon { display: grid; place-items: center; width: 46px; height: 46px; flex: 0 0 46px; border-radius: 14px; color: var(--primario); background: var(--primario-claro); }
        .stat-icon svg { width: 23px; height: 23px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .stat-icon.green { color: #147851; background: #e5f6ed; }
        .stat-icon.gold { color: #805a12; background: #fff4d7; }
        .stat-copy span { display: block; color: var(--texto-suave); font-size: 12px; }
        .stat-copy strong { display: block; margin-top: 2px; font-size: 24px; line-height: 1.1; font-weight: 600; letter-spacing: -.035em; }
        .card { min-width: 0; margin: 0 0 22px; padding: 25px; border: 1px solid rgba(225,230,240,.9); border-radius: var(--radio); background: var(--panel); box-shadow: var(--sombra); }
        .card-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin: 0 0 18px; }
        .card-heading h2 { margin: 0; font-size: 19px; font-weight: 600; letter-spacing: -.025em; }
        .card-heading p { margin: 5px 0 0; color: var(--texto-suave); font-size: 13px; line-height: 1.6; }
        .card-heading-icon { display: grid; place-items: center; width: 43px; height: 43px; flex: 0 0 43px; border-radius: 13px; color: var(--primario); background: var(--primario-claro); }
        .card-heading-icon svg { width: 22px; height: 22px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .formulario { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 17px; }
        .campo { display: flex; flex-direction: column; gap: 7px; min-width: 0; }
        .campo label { color: #303a55; font-size: 13px; font-weight: 600; }
        .campo input, .campo select { width: 100%; min-height: 45px; padding: 10px 12px; border: 1px solid #dbe1ed; border-radius: 11px; outline: none; color: var(--texto); background: #fbfcff; font: 400 14px/1.4 var(--fuente); transition: border-color .18s ease, box-shadow .18s ease, background .18s ease; }
        .campo input:focus, .campo select:focus { border-color: #8272c7; background: #fff; box-shadow: 0 0 0 4px rgba(56,32,128,.09); }
        .campo input::placeholder { color: #9aa3b6; }
        .ancho-completo { grid-column: 1 / -1; }
        .form-help { margin: 0; color: var(--texto-suave); font-size: 12px; line-height: 1.55; }
        .form-actions { display: flex; justify-content: flex-start; align-items: center; gap: 12px; flex-wrap: wrap; padding-top: 2px; }
        .boton { display: inline-flex; justify-content: center; align-items: center; gap: 8px; min-height: 42px; padding: 10px 16px; border: 0; border-radius: 11px; font: 600 13px/1.25 var(--fuente); cursor: pointer; text-decoration: none; transition: transform .18s ease, box-shadow .18s ease, background .18s ease; }
        .boton:hover { transform: translateY(-1px); }
        .boton:focus-visible { outline: 3px solid rgba(42,139,242,.4); outline-offset: 2px; }
        .boton-principal { color: #fff; background: linear-gradient(135deg, #49319a, #382080); box-shadow: 0 6px 15px rgba(56,32,128,.18); }
        .boton-principal:hover { box-shadow: 0 9px 20px rgba(56,32,128,.24); }
        .boton-abrir { min-height: 35px; padding: 8px 12px; color: #fff; background: #147851; }
        .boton-cerrar { min-height: 35px; padding: 8px 12px; color: #fff; background: #a13e55; }
        .mensaje { display: flex; align-items: flex-start; gap: 11px; padding: 14px 16px; margin: 0 0 20px; border: 1px solid transparent; border-radius: 14px; font-size: 13px; line-height: 1.55; }
        .mensaje svg { width: 19px; height: 19px; flex: 0 0 19px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
        .mensaje.exito { color: #176545; background: #eaf8f0; border-color: #caecd9; }
        .mensaje.error { color: #952e42; background: #fff0f2; border-color: #f4d0d6; }
        .mensaje.info { color: #493b81; background: #f0edff; border-color: #dcd5ff; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid var(--borde); border-radius: 15px; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 820px; background: #fff; }
        th, td { padding: 14px 15px; border-bottom: 1px solid #edf0f6; text-align: left; vertical-align: top; }
        th { color: #65708a; background: #f8f9fd; font-size: 11px; font-weight: 700; letter-spacing: .055em; text-transform: uppercase; white-space: nowrap; }
        td { color: #303a55; font-size: 13px; }
        tbody tr:last-child td { border-bottom: 0; }
        tbody tr:hover { background: #fcfbff; }
        .periodo-nombre { display: block; color: var(--texto); font-size: 14px; font-weight: 600; }
        .texto-secundario { display: block; margin-top: 4px; color: var(--texto-suave); font-size: 12px; line-height: 1.55; }
        .estado { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 99px; font-size: 11px; font-weight: 700; white-space: nowrap; }
        .estado::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .borrador { color: #59627a; background: #edf0f6; }
        .abierto { color: #176545; background: #e4f7ed; }
        .cerrado { color: #99394a; background: #ffeaed; }
        .acciones { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .acciones form { margin: 0; }
        details summary { cursor: pointer; color: var(--primario); font-size: 12px; font-weight: 600; }
        details ul { padding-left: 18px; margin: 9px 0 4px; color: var(--texto-suave); font-size: 12px; line-height: 1.8; }
        .empty-state { display: grid; justify-items: center; padding: 38px 18px; color: var(--texto-suave); text-align: center; }
        .empty-state-icon { display: grid; place-items: center; width: 54px; height: 54px; margin-bottom: 13px; border-radius: 17px; color: var(--primario); background: var(--primario-claro); }
        .empty-state-icon svg { width: 27px; height: 27px; fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
        .empty-state h3 { margin: 0 0 5px; color: var(--texto); font-size: 16px; font-weight: 600; }
        .empty-state p { max-width: 420px; margin: 0; font-size: 13px; line-height: 1.6; }
        .footer { margin: 30px 0 0; padding-top: 16px; border-top: 1px solid var(--borde); color: #8790a5; font-size: 11px; text-align: center; }
        .mobile-overlay { display: none; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }

        @media (max-width: 1120px) {
            .sidebar { width: 244px; }
            .main { margin-left: 244px; padding-right: 22px; padding-left: 22px; }
            .topbar { margin-right: -22px; margin-left: -22px; padding-right: 22px; padding-left: 22px; }
            .stats-grid { gap: 11px; }
            .stat-card { padding: 15px; }
        }
        @media (max-width: 820px) {
            .sidebar { width: 275px; max-width: calc(100vw - 45px); transform: translateX(-105%); border-radius: 0 22px 22px 0; }
            body.sidebar-open .sidebar { transform: translateX(0); }
            .mobile-overlay { position: fixed; z-index: 25; inset: 0; display: block; border: 0; background: rgba(18,15,45,.42); opacity: 0; pointer-events: none; transition: opacity .22s ease; }
            body.sidebar-open .mobile-overlay { opacity: 1; pointer-events: auto; }
            .main { margin-left: 0; padding-right: 18px; padding-left: 18px; }
            .topbar { margin-right: -18px; margin-left: -18px; padding-right: 18px; padding-left: 18px; }
            .menu-toggle { display: grid; }
            .formulario { grid-template-columns: repeat(2, minmax(0,1fr)); }
        }
        @media (max-width: 620px) {
            .topbar { min-height: 72px; gap: 10px; margin-bottom: 20px; }
            .page-title { font-size: 20px; }
            .page-kicker { display: none; }
            .user-mini-copy { display: none; }
            .intro-row { flex-direction: column; gap: 13px; }
            .intro-title { font-size: 25px; }
            .stats-grid { grid-template-columns: 1fr; gap: 10px; }
            .stat-card { padding: 14px 16px; }
            .stat-copy strong { font-size: 21px; }
            .formulario { grid-template-columns: 1fr; gap: 14px; }
            .ancho-completo { grid-column: auto; }
            .card { padding: 18px; border-radius: 17px; }
            .card-heading { gap: 10px; }
            .card-heading h2 { font-size: 17px; }
            .form-actions, .boton-principal { width: 100%; }
            .footer { margin-top: 22px; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; transition-duration: .01ms !important; }
        }
    </style>
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Menú principal">
        <div class="brand">
            <div class="brand-mark">
                <?php if ($logoBuenasNuevas !== null): ?>
                    <img src="<?= $escapar($logoBuenasNuevas) ?>" alt="Logo de Buenas Nuevas Global">
                <?php else: ?>
                    <span class="brand-fallback" aria-hidden="true">BN</span>
                <?php endif; ?>
            </div>
            <div>
                <p class="brand-name">BUENAS NUEVAS</p>
                <p class="brand-subtitle">Sistema de Informes Ministeriales</p>
            </div>
        </div>

        <div class="nav-title">Menú principal</div>
        <nav class="nav-menu" aria-label="Secciones">
            <a class="nav-link" href="/dashboard">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7"></path><path d="M5 9v11h14V9M9 20v-6h6v6"></path></svg></span>
                <span>Inicio</span>
            </a>
            <a class="nav-link" href="/dashboard#mi-informacion">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg></span>
                <span>Mi información</span>
            </a>
            <a class="nav-link active" href="/periodos" aria-current="page">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h3"></path></svg></span>
                <span>Gestión de períodos</span>
            </a>
            <a class="nav-link" href="/admin/solicitudes-usuarios">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M19 8v6M16 11h6"></path></svg></span>
                <span>Solicitudes de usuarios</span>
            </a>
        </nav>

        <div class="sidebar-spacer"></div>
        <div class="sidebar-note">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"></path><path d="m9 12 2 2 4-4"></path></svg></span>
            <div><strong>Acceso seguro</strong>Tu sesión y tus permisos se gestionan de acuerdo con tu rol.</div>
        </div>
        <div class="sidebar-footer">
            <form class="logout-form" action="/logout" method="POST">
                <?= \csrfField() ?>
                <button class="nav-link logout-button" type="submit">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3"></path><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg></span>
                    <span>Cerrar sesión</span>
                </button>
            </form>
        </div>
    </aside>

    <button class="mobile-overlay" id="mobileOverlay" type="button" aria-label="Cerrar menú"></button>

    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="sidebar">
                    <svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="page-title">Gestión de períodos</h1>
                    <span class="page-kicker">Administración del calendario de informes ministeriales</span>
                </div>
            </div>
            <div class="topbar-user">
                <div class="user-mini">
                    <div class="avatar" aria-hidden="true"><?= $escapar($iniciales) ?></div>
                    <div class="user-mini-copy">
                        <span class="user-mini-name"><?= $escapar($nombreCompletoVista) ?></span>
                        <span class="user-mini-role"><?= $escapar($rolVista) ?></span>
                    </div>
                </div>
            </div>
        </header>

        <div class="content">
            <?php if ($mensaje !== null): ?>
                <div class="mensaje <?= $escapar(in_array($tipoMensaje, ['exito', 'error', 'info'], true) ? $tipoMensaje : 'info') ?>" role="status" aria-live="polite">
                    <?php if ($tipoMensaje === 'exito'): ?>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"></path></svg>
                    <?php elseif ($tipoMensaje === 'error'): ?>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5M12 16h.01"></path></svg>
                    <?php else: ?>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 7h.01"></path></svg>
                    <?php endif; ?>
                    <span><?= $escapar($mensaje) ?></span>
                </div>
            <?php endif; ?>

            <section class="intro-row" aria-labelledby="intro-title">
                <div class="intro-copy">
                    <p class="eyebrow"><span class="eyebrow-dot"></span> Panel administrativo</p>
                    <h2 class="intro-title" id="intro-title">Administra los períodos de informes</h2>
                    <p class="intro-description">Organiza cada período mensual, define sus fechas de vigencia y establece los plazos de entrega para los distintos niveles de coordinación.</p>
                </div>
                <span class="date-pill"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg><?= $escapar($fechaHoy) ?></span>
            </section>

            <section class="stats-grid" aria-label="Resumen de períodos">
                <article class="stat-card">
                    <div class="stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg></div>
                    <div class="stat-copy"><span>Total de períodos</span><strong><?= count($periodos) ?></strong></div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon green"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="m8 12 2.5 2.5L16 9"></path></svg></div>
                    <div class="stat-copy"><span>Períodos abiertos</span><strong><?= $conteoEstados['ABIERTO'] ?></strong></div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon gold"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg></div>
                    <div class="stat-copy"><span>Pendientes de apertura</span><strong><?= $conteoEstados['BORRADOR'] ?></strong></div>
                </article>
            </section>

            <section class="card" aria-labelledby="crear-periodo-title">
                <div class="card-heading">
                    <div>
                        <h2 id="crear-periodo-title">Crear un período mensual</h2>
                        <p>El período nuevo se registra inicialmente como borrador. Los plazos de entrega por nivel son opcionales.</p>
                    </div>
                    <div class="card-heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M12 14v4M10 16h4"></path></svg></div>
                </div>

                <form action="/periodos/crear" method="POST" class="formulario">
                    <?= \csrfField() ?>

                    <div class="campo">
                        <label for="mes">Mes</label>
                        <select id="mes" name="mes" required>
                            <option value="">Selecciona un mes</option>
                            <?php foreach ($meses as $numero => $nombreMes): ?>
                                <option value="<?= $numero ?>"><?= $escapar($nombreMes) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="campo">
                        <label for="anio">Año</label>
                        <input type="number" id="anio" name="anio" min="1000" max="9999" placeholder="Ej. <?= date('Y') ?>" required>
                    </div>

                    <div class="campo">
                        <label for="fecha_inicio">Fecha de inicio</label>
                        <input type="date" id="fecha_inicio" name="fecha_inicio" required>
                    </div>

                    <div class="campo">
                        <label for="fecha_fin">Fecha de fin</label>
                        <input type="date" id="fecha_fin" name="fecha_fin" required>
                    </div>

                    <div class="campo">
                        <label for="fecha_limite_sub">Límite: subcoordinadores</label>
                        <input type="date" id="fecha_limite_sub" name="fecha_limite_sub">
                    </div>

                    <div class="campo">
                        <label for="fecha_limite_estadal">Límite: coordinación estadal</label>
                        <input type="date" id="fecha_limite_estadal" name="fecha_limite_estadal">
                    </div>

                    <div class="campo">
                        <label for="fecha_limite_regional">Límite: coordinación regional</label>
                        <input type="date" id="fecha_limite_regional" name="fecha_limite_regional">
                    </div>

                    <div class="campo">
                        <label for="fecha_limite_nacional">Límite: coordinación nacional</label>
                        <input type="date" id="fecha_limite_nacional" name="fecha_limite_nacional">
                    </div>

                    <div class="ancho-completo form-actions">
                        <button type="submit" class="boton boton-principal">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg>
                            Crear período
                        </button>
                        <p class="form-help">Puedes completar los plazos de entrega ahora o definirlos según el proceso administrativo establecido.</p>
                    </div>
                </form>
            </section>

            <section class="card" aria-labelledby="periodos-registrados-title">
                <div class="card-heading">
                    <div>
                        <h2 id="periodos-registrados-title">Períodos registrados</h2>
                        <p>Consulta las fechas, los plazos de entrega y el estado de cada período.</p>
                    </div>
                </div>

                <?php if ($periodos === []): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h8"></path></svg></div>
                        <h3>Aún no hay períodos registrados</h3>
                        <p>Cuando crees el primer período mensual, aparecerá aquí para que puedas administrar su apertura y cierre.</p>
                    </div>
                <?php else: ?>
                    <div class="tabla-contenedor">
                        <table>
                            <thead>
                                <tr>
                                    <th>Período</th>
                                    <th>Vigencia</th>
                                    <th>Plazos de entrega</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($periodos as $periodo): ?>
                                <?php
                                $claseEstado = match ($periodo->estadoPeriodo) {
                                    'ABIERTO' => 'abierto',
                                    'CERRADO' => 'cerrado',
                                    default => 'borrador',
                                };
                                ?>
                                <tr>
                                    <td>
                                        <span class="periodo-nombre"><?= $escapar($meses[$periodo->mes] ?? (string) $periodo->mes) ?> <?= $escapar($periodo->anio) ?></span>
                                        <span class="texto-secundario">Identificador: #<?= $escapar($periodo->idPeriodo) ?></span>
                                    </td>
                                    <td>
                                        <strong><?= $escapar($periodo->fechaInicio) ?></strong>
                                        <span class="texto-secundario">hasta <?= $escapar($periodo->fechaFin) ?></span>
                                    </td>
                                    <td>
                                        <details>
                                            <summary>Consultar plazos</summary>
                                            <ul>
                                                <li>Subcoordinación: <?= $escapar($mostrarFecha($periodo->fechaLimiteSub)) ?></li>
                                                <li>Estadal: <?= $escapar($mostrarFecha($periodo->fechaLimiteEstadal)) ?></li>
                                                <li>Regional: <?= $escapar($mostrarFecha($periodo->fechaLimiteRegional)) ?></li>
                                                <li>Nacional: <?= $escapar($mostrarFecha($periodo->fechaLimiteNacional)) ?></li>
                                            </ul>
                                        </details>
                                    </td>
                                    <td><span class="estado <?= $escapar($claseEstado) ?>"><?= $escapar($periodo->estadoPeriodo) ?></span></td>
                                    <td>
                                        <div class="acciones">
                                            <?php if ($periodo->estadoPeriodo === 'BORRADOR'): ?>
                                                <form action="/periodos/abrir" method="POST">
                                                    <?= \csrfField() ?>
                                                    <input type="hidden" name="id_periodo" value="<?= $escapar($periodo->idPeriodo) ?>">
                                                    <button type="submit" class="boton boton-abrir">Abrir</button>
                                                </form>
                                            <?php elseif ($periodo->estadoPeriodo === 'ABIERTO'): ?>
                                                <form action="/periodos/cerrar" method="POST" onsubmit="return confirm('¿Confirmas que deseas cerrar este período?');">
                                                    <?= \csrfField() ?>
                                                    <input type="hidden" name="id_periodo" value="<?= $escapar($periodo->idPeriodo) ?>">
                                                    <button type="submit" class="boton boton-cerrar">Cerrar</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="texto-secundario">Sin acciones disponibles</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <footer class="footer">Sistema de Informes Ministeriales · Buenas Nuevas Global</footer>
        </div>
    </main>
</div>

<script>
(() => {
    'use strict';
    const menuToggle = document.getElementById('menuToggle');
    const mobileOverlay = document.getElementById('mobileOverlay');

    function openMobileMenu() {
        document.body.classList.add('sidebar-open');
        menuToggle?.setAttribute('aria-expanded', 'true');
    }

    function closeMobileMenu() {
        document.body.classList.remove('sidebar-open');
        menuToggle?.setAttribute('aria-expanded', 'false');
    }

    menuToggle?.addEventListener('click', () => {
        document.body.classList.contains('sidebar-open') ? closeMobileMenu() : openMobileMenu();
    });
    mobileOverlay?.addEventListener('click', closeMobileMenu);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeMobileMenu();
    });
})();
</script>
</body>
</html>
