<?php
/**
 * Vista principal del Sistema de Informes Ministeriales.
 * Archivo: views/dashboard/index.php
 * Mantiene la autenticación y las rutas existentes; solo reorganiza la interfaz.
 */

declare(strict_types=1);

$escapar = static function (mixed $valor): string {
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$esAdministrador = (int) ($_SESSION['id_rol'] ?? 0) === 1;
$nombre = trim((string) ($_SESSION['nombre'] ?? ''));
$apellido = trim((string) ($_SESSION['apellido'] ?? ''));
$nombreCompletoVista = trim($nombre . ' ' . $apellido);
if ($nombreCompletoVista === '') {
    $nombreCompletoVista = (string) ($nombreCompleto ?? 'Usuario');
}

$usuarioVista = (string) ($_SESSION['usuario_login'] ?? ($usuarioLogin ?? ''));
$cedulaVista = (string) ($_SESSION['cedula'] ?? 'No registrada');
$correoVista = (string) ($_SESSION['correo'] ?? 'No registrado');
$rolVista = (string) ($rol ?? ($_SESSION['nombre_rol'] ?? 'Sin rol asignado'));
$regionVista = (string) ($region ?? ($_SESSION['nombre_region'] ?? 'No asignada'));
$estadoVista = (string) ($estado ?? ($_SESSION['nombre_estado'] ?? 'No asignado'));
$idUsuarioVista = (int) ($idUsuario ?? ($_SESSION['id_usuario'] ?? 0));

$partesIniciales = [];
foreach (preg_split('/\s+/', trim($nombreCompletoVista)) ?: [] as $parteNombre) {
    if ($parteNombre !== '') {
        preg_match('/^./u', $parteNombre, $coincidenciaInicial);
        $inicial = $coincidenciaInicial[0] ?? substr($parteNombre, 0, 1);
        $partesIniciales[] = function_exists('mb_strtoupper')
            ? mb_strtoupper($inicial, 'UTF-8')
            : strtoupper($inicial);
    }
    if (count($partesIniciales) >= 2) {
        break;
    }
}
$iniciales = $partesIniciales !== [] ? implode('', $partesIniciales) : 'U';

// El recurso está fuera del directorio público; se incrusta para no crear ni mover archivos.
$rutaLogoBuenasNuevas = __DIR__ . '/../../resources/good_news_global.jpg';
$logoBuenasNuevas = is_file($rutaLogoBuenasNuevas)
    ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($rutaLogoBuenasNuevas))
    : null;

$fechaHoy = date('d/m/Y');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#382080">
    <title>Inicio | Sistema de Informes Ministeriales</title>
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
        button, input { font: inherit; }
        a { color: inherit; }
        .app { min-height: 100vh; }

        /* Navegación lateral */
        .sidebar {
            position: fixed; z-index: 30; inset: 0 auto 0 0; width: 264px;
            display: flex; flex-direction: column; padding: 25px 16px 18px;
            /* El menú tiene su propio scroll cuando las opciones no caben en la pantalla. */
            overflow-x: hidden; overflow-y: auto; overscroll-behavior-y: contain;
            -webkit-overflow-scrolling: touch; scrollbar-width: thin;
            scrollbar-color: rgba(255,255,255,.42) transparent;
            color: #fff; background: linear-gradient(180deg, #382080 0%, #302070 58%, #25135c 100%);
            border-radius: 0 0 28px 0; box-shadow: 10px 0 35px rgba(30, 17, 82, .10);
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
        .nav-count { margin-left: auto; min-width: 22px; min-height: 22px; display: inline-grid; place-items: center; padding: 0 6px; border-radius: 99px; color: #31205e; background: var(--dorado); font-size: 11px; font-weight: 700; }
        .sidebar-spacer { flex: 1; min-height: 25px; }
        .sidebar-note { display: flex; gap: 10px; align-items: flex-start; padding: 13px 12px; border: 1px solid rgba(255,255,255,.14); border-radius: 14px; color: rgba(255,255,255,.76); font-size: 11px; line-height: 1.45; }
        .sidebar-note strong { display: block; color: #fff; font-size: 12px; margin-bottom: 3px; }
        .sidebar-footer { margin-top: 14px; padding-top: 13px; border-top: 1px solid rgba(255,255,255,.16); }
        .logout-form { margin: 0; }
        .logout-button { color: rgba(255,255,255,.9); }
        .logout-button:hover { color: #fff; background: rgba(255,255,255,.1); }

        /* Área de contenido */
        .main { min-height: 100vh; margin-left: 264px; padding: 0 30px 35px; }
        .topbar { position: sticky; top: 0; z-index: 15; display: flex; align-items: center; justify-content: space-between; gap: 20px; min-height: 82px; margin: 0 -30px 28px; padding: 16px 30px; background: rgba(255,255,255,.94); border-bottom: 1px solid rgba(225,230,240,.85); backdrop-filter: blur(14px); }
        .topbar-left { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .menu-toggle { display: none; width: 40px; height: 40px; place-items: center; border: 1px solid var(--borde); border-radius: 12px; background: #fff; color: var(--primario); cursor: pointer; }
        .page-title { margin: 0; font-size: clamp(20px, 2vw, 26px); line-height: 1.2; font-weight: 600; letter-spacing: -.035em; }
        .page-kicker { display: block; margin-top: 4px; color: var(--texto-suave); font-size: 12px; }
        .topbar-user { display: flex; align-items: center; gap: 11px; }
        .user-mini { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .avatar { display: grid; place-items: center; width: 42px; height: 42px; flex: 0 0 42px; border: 2px solid #fff; border-radius: 50%; color: #fff; background: linear-gradient(145deg, #5d48b0, #2a8bf2); box-shadow: 0 0 0 1px #e5e3f4; font-size: 13px; font-weight: 700; }
        .user-mini-name { display: block; max-width: 210px; overflow: hidden; color: var(--texto); font-size: 13px; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
        .user-mini-role { display: block; margin-top: 1px; color: var(--texto-suave); font-size: 11px; }
        .content { width: min(100%, 1360px); margin: 0 auto; }
        .view { display: none; animation: appear .22s ease both; }
        .view.active { display: block; }
        @keyframes appear { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .welcome { position: relative; display: grid; grid-template-columns: minmax(0,1.3fr) minmax(220px,.7fr); gap: 25px; align-items: center; overflow: hidden; min-height: 244px; padding: clamp(24px, 4vw, 38px); border-radius: 24px; color: #fff; background: linear-gradient(112deg, #21174f 0%, #382080 57%, #22618d 100%); box-shadow: 0 16px 38px rgba(46,30,113,.16); }
        .welcome::before, .welcome::after { content: ""; position: absolute; pointer-events: none; border-radius: 50%; border: 1px solid rgba(255,255,255,.11); }
        .welcome::before { width: 340px; height: 340px; top: -205px; right: 12%; }
        .welcome::after { width: 260px; height: 260px; bottom: -190px; right: 26%; }
        .welcome-copy, .welcome-brand { position: relative; z-index: 1; }
        .eyebrow { display: inline-flex; align-items: center; gap: 8px; margin: 0 0 13px; color: #e2dbff; font-size: 11px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
        .eyebrow-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--dorado); box-shadow: 0 0 0 5px rgba(237,198,108,.14); }
        .welcome h2 { max-width: 650px; margin: 0; font-size: clamp(26px, 3.5vw, 38px); line-height: 1.13; font-weight: 600; letter-spacing: -.04em; }
        .welcome p { max-width: 620px; margin: 13px 0 0; color: rgba(255,255,255,.78); font-size: 14px; line-height: 1.7; }
        .welcome-brand { justify-self: end; display: grid; place-items: center; width: min(100%, 285px); min-height: 145px; padding: 17px; border: 1px solid rgba(255,255,255,.36); border-radius: 19px; background: rgba(255,255,255,.96); box-shadow: 0 18px 36px rgba(6,9,46,.17); transform: rotate(1.5deg); }
        .welcome-brand img { display: block; width: 100%; max-height: 112px; object-fit: contain; }
        .welcome-brand .brand-fallback { color: var(--primario); }
        .section-heading { display: flex; justify-content: space-between; align-items: end; gap: 18px; margin: 29px 0 14px; }
        .section-heading h3 { margin: 0; font-size: 19px; line-height: 1.3; font-weight: 600; letter-spacing: -.025em; }
        .section-heading p { margin: 4px 0 0; color: var(--texto-suave); font-size: 13px; }
        .date-pill { display: inline-flex; align-items: center; gap: 8px; padding: 9px 12px; border: 1px solid var(--borde); border-radius: 12px; color: var(--texto-suave); background: #fff; font-size: 12px; white-space: nowrap; }
        .date-pill svg { width: 16px; height: 16px; stroke: var(--primario); fill: none; stroke-width: 1.8; }
        .quick-grid { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 16px; }
        .quick-grid.user-quick-grid { grid-template-columns: repeat(2, minmax(0,1fr)); }
        .quick-card { display: flex; flex-direction: column; align-items: flex-start; min-height: 175px; padding: 21px; border: 1px solid var(--borde); border-radius: 18px; background: var(--panel); box-shadow: 0 5px 22px rgba(22,31,66,.025); text-decoration: none; transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease; }
        .quick-card:hover { transform: translateY(-3px); border-color: #d0c8f1; box-shadow: var(--sombra); }
        .quick-icon { width: 43px; height: 43px; display: grid; place-items: center; border-radius: 13px; color: var(--primario); background: var(--primario-claro); }
        .quick-icon.blue { color: #1766a8; background: #e7f3ff; }
        .quick-icon.gold { color: #8c6513; background: #fff5da; }
        .quick-icon svg { width: 22px; height: 22px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .quick-card h4 { margin: 15px 0 5px; font-size: 15px; font-weight: 600; }
        .quick-card p { margin: 0; color: var(--texto-suave); font-size: 12px; line-height: 1.55; }
        .quick-bottom { display: flex; align-items: center; gap: 6px; margin-top: auto; padding-top: 15px; color: var(--primario); font-size: 12px; font-weight: 600; }
        .quick-bottom svg { width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 1.8; }
        .content-grid { display: grid; grid-template-columns: minmax(0,1.2fr) minmax(260px,.8fr); gap: 16px; margin-top: 18px; }
        .card { min-width: 0; padding: 23px; border: 1px solid var(--borde); border-radius: 18px; background: var(--panel); box-shadow: 0 5px 22px rgba(22,31,66,.025); }
        .card-title { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 0 0 17px; font-size: 16px; font-weight: 600; }
        .card-title small { color: var(--texto-suave); font-size: 11px; font-weight: 400; }
        .summary-list { display: grid; gap: 0; }
        .summary-row { display: flex; justify-content: space-between; gap: 18px; padding: 12px 0; border-bottom: 1px solid #edf0f6; font-size: 13px; }
        .summary-row:first-child { padding-top: 0; }
        .summary-row:last-child { padding-bottom: 0; border-bottom: 0; }
        .summary-row span { color: var(--texto-suave); }
        .summary-row strong { text-align: right; font-weight: 500; overflow-wrap: anywhere; }
        .account-banner { display: flex; align-items: center; gap: 12px; padding: 14px; border-radius: 14px; background: #f5f2ff; }
        .account-banner .avatar { width: 48px; height: 48px; flex-basis: 48px; }
        .account-banner strong { display: block; font-size: 14px; }
        .account-banner span { display: block; margin-top: 2px; color: var(--texto-suave); font-size: 12px; }
        .security-note { margin-top: 14px; padding: 12px 13px; border-radius: 12px; color: #5b4d80; background: #faf8ff; font-size: 12px; line-height: 1.6; }
        .profile-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .profile-field { padding: 16px; border: 1px solid var(--borde); border-radius: 14px; background: #fff; min-width: 0; }
        .profile-field span { display: block; margin-bottom: 6px; color: var(--texto-suave); font-size: 12px; }
        .profile-field strong { display: block; font-size: 14px; font-weight: 500; overflow-wrap: anywhere; }
        .profile-field.locked { background: #f8f9fc; }
        .locked-tag { display: inline-flex; align-items: center; gap: 4px; margin-top: 8px; color: #68738c; font-size: 10px; }
        .locked-tag svg { width: 12px; height: 12px; fill: none; stroke: currentColor; stroke-width: 1.8; }
        .not-ready { padding: 23px; border: 1px dashed #c9cfe0; border-radius: 16px; color: var(--texto-suave); background: #fff; }
        .not-ready h4 { margin: 0 0 7px; color: var(--texto); font-size: 16px; }
        .not-ready p { margin: 0; font-size: 13px; line-height: 1.7; }
        .footer { margin: 30px 0 0; padding-top: 16px; border-top: 1px solid var(--borde); color: #8790a5; font-size: 11px; text-align: center; }
        .mobile-overlay { display: none; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }

        @media (max-width: 1120px) {
            .sidebar { width: 244px; }
            .main { margin-left: 244px; padding-right: 22px; padding-left: 22px; }
            .topbar { margin-right: -22px; margin-left: -22px; padding-right: 22px; padding-left: 22px; }
            .quick-grid { grid-template-columns: repeat(2, minmax(0,1fr)); }
            .quick-grid.user-quick-grid { grid-template-columns: repeat(2, minmax(0,1fr)); }
            .welcome { grid-template-columns: minmax(0,1fr) 220px; }
        }
        @media (max-width: 820px) {
            .sidebar { width: 275px; transform: translateX(-105%); transition: transform .22s ease; border-radius: 0 22px 22px 0; }
            body.sidebar-open .sidebar { transform: translateX(0); }
            .mobile-overlay { position: fixed; z-index: 25; inset: 0; display: block; background: rgba(18,15,45,.42); opacity: 0; pointer-events: none; transition: opacity .22s ease; }
            body.sidebar-open .mobile-overlay { opacity: 1; pointer-events: auto; }
            .main { margin-left: 0; padding-right: 18px; padding-left: 18px; }
            .topbar { margin-right: -18px; margin-left: -18px; padding-right: 18px; padding-left: 18px; }
            .menu-toggle { display: grid; }
            .welcome { grid-template-columns: minmax(0,1fr) 180px; gap: 18px; }
            .welcome-brand { min-height: 110px; padding: 12px; }
            .welcome-brand img { max-height: 82px; }
            .content-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 560px) {
            .topbar { min-height: 72px; gap: 10px; margin-bottom: 18px; }
            .page-title { font-size: 20px; }
            .page-kicker { display: none; }
            .user-mini-copy { display: none; }
            .welcome { grid-template-columns: 1fr; padding: 24px; }
            .welcome h2 { font-size: 28px; }
            .welcome-brand { justify-self: start; width: 190px; min-height: 86px; transform: none; }
            .welcome-brand img { max-height: 62px; }
            .quick-grid { grid-template-columns: 1fr; gap: 11px; }
            .quick-grid.user-quick-grid { grid-template-columns: 1fr; }
            .quick-card { min-height: 150px; }
            .section-heading { align-items: flex-start; flex-direction: column; }
            .profile-grid { grid-template-columns: 1fr; }
            .card { padding: 17px; }
            .user-mini .avatar { width: 38px; height: 38px; flex-basis: 38px; }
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
            <button class="nav-link active" type="button" data-view="inicio" data-title="Inicio" aria-current="page">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7"></path><path d="M5 9v11h14V9M9 20v-6h6v6"></path></svg></span>
                <span>Inicio</span>
            </button>
            <button class="nav-link" type="button" data-view="mi-informacion" data-title="Mi información">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg></span>
                <span>Mi información</span>
            </button>

            <?php if ($esAdministrador): ?>
                <a class="nav-link" href="/periodos">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h3"></path></svg></span>
                    <span>Gestión de períodos</span>
                </a>
                <a class="nav-link" href="/admin/solicitudes-usuarios">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M19 8v6M16 11h6"></path></svg></span>
                    <span>Solicitudes de usuarios</span>
                </a>
            <?php else: ?>
                <a class="nav-link" href="/informes">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"></path><path d="M14 2v6h6M8 13h8M8 17h8"></path></svg></span>
                    <span>Informes ministeriales</span>
                </a>
            <?php endif; ?>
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
                    <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="page-title" id="pageTitle">Inicio</h1>
                    <span class="page-kicker">Sistema de Informes Ministeriales · Buenas Nuevas</span>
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
            <section class="view active" id="view-inicio" data-view-panel="inicio" aria-labelledby="welcome-title">
                <div class="welcome">
                    <div class="welcome-copy">
                        <p class="eyebrow"><span class="eyebrow-dot"></span> Plataforma ministerial</p>
                        <h2 id="welcome-title">¡Te damos la bienvenida, <?= $escapar($nombre !== '' ? $nombre : 'al Sistema') ?>!</h2>
                        <p>Te damos la bienvenida al Sistema de Informes Ministeriales de Buenas Nuevas. Desde este espacio podrás consultar tu información y acceder a las herramientas autorizadas para tu función.</p>
                    </div>
                    <div class="welcome-brand">
                        <?php if ($logoBuenasNuevas !== null): ?>
                            <img src="<?= $escapar($logoBuenasNuevas) ?>" alt="Buenas Nuevas Global">
                        <?php else: ?>
                            <span class="brand-fallback">BUENAS NUEVAS</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="section-heading">
                    <div><h3>Accesos rápidos</h3><p>Entra directamente a las secciones principales.</p></div>
                    <span class="date-pill"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg><?= $escapar($fechaHoy) ?></span>
                </div>

                <div class="quick-grid <?= $esAdministrador ? 'admin-quick-grid' : 'user-quick-grid' ?>">
                    <?php if ($esAdministrador): ?>
                        <a class="quick-card" href="/periodos">
                            <span class="quick-icon"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h3"></path></svg></span>
                            <h4>Gestión de períodos</h4>
                            <p>Crea períodos y administra su disponibilidad para los informes.</p>
                            <span class="quick-bottom">Ir a períodos <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span>
                        </a>
                        <a class="quick-card" href="/admin/solicitudes-usuarios">
                            <span class="quick-icon gold"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M19 8v6M16 11h6"></path></svg></span>
                            <h4>Solicitudes de usuarios</h4>
                            <p>Revisa las peticiones de acceso y decide si se aprueban o se rechazan.</p>
                            <span class="quick-bottom">Revisar solicitudes <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span>
                        </a>
                    <?php else: ?>
                        <a class="quick-card" href="/informes">
                            <span class="quick-icon"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"></path><path d="M14 2v6h6M8 13h8M8 17h8"></path></svg></span>
                            <h4>Informes ministeriales</h4>
                            <p>Accede a los informes y operaciones disponibles para tu rol.</p>
                            <span class="quick-bottom">Ver informes <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span>
                        </a>
                    <?php endif; ?>
                    <button class="quick-card" type="button" data-open-view="mi-informacion" style="text-align:left;color:inherit;cursor:pointer;">
                        <span class="quick-icon blue"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg></span>
                        <h4>Mi información</h4>
                        <p>Consulta los datos de tu cuenta, rol y asignación actual.</p>
                        <span class="quick-bottom">Consultar perfil <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span>
                    </button>
                </div>

                <div class="content-grid">
                    <article class="card">
                        <h3 class="card-title">Resumen de mi cuenta <small>Información actual</small></h3>
                        <div class="summary-list">
                            <div class="summary-row"><span>Usuario</span><strong><?= $escapar($usuarioVista !== '' ? $usuarioVista : 'No disponible') ?></strong></div>
                            <div class="summary-row"><span>Rol asignado</span><strong><?= $escapar($rolVista) ?></strong></div>
                            <div class="summary-row"><span>Región</span><strong><?= $escapar($regionVista) ?></strong></div>
                            <div class="summary-row"><span>Estado</span><strong><?= $escapar($estadoVista) ?></strong></div>
                        </div>
                    </article>
                    <article class="card">
                        <h3 class="card-title">Sesión activa</h3>
                        <div class="account-banner">
                            <div class="avatar" aria-hidden="true"><?= $escapar($iniciales) ?></div>
                            <div><strong><?= $escapar($nombreCompletoVista) ?></strong><span><?= $escapar($rolVista) ?></span></div>
                        </div>
                        <div class="security-note">Recuerda cerrar tu sesión al terminar, especialmente si utilizas un equipo compartido.</div>
                    </article>
                </div>
            </section>

            <section class="view" id="view-mi-informacion" data-view-panel="mi-informacion" aria-labelledby="profile-title" hidden>
                <div class="card">
                    <div class="section-heading" style="margin-top:0;">
                        <div><h3 id="profile-title">Mi información personal</h3><p>Datos asociados a tu cuenta y a tu asignación en el sistema.</p></div>
                    </div>
                    <div class="account-banner" style="margin-bottom:20px;">
                        <div class="avatar" aria-hidden="true" style="width:58px;height:58px;flex-basis:58px;font-size:17px;"><?= $escapar($iniciales) ?></div>
                        <div><strong style="font-size:17px;"><?= $escapar($nombreCompletoVista) ?></strong><span><?= $escapar($rolVista) ?></span></div>
                    </div>
                    <div class="profile-grid">
                        <div class="profile-field locked"><span>Nombres</span><strong><?= $escapar($nombre !== '' ? $nombre : 'No registrado') ?></strong><small class="locked-tag"><svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path></svg> No modificable</small></div>
                        <div class="profile-field locked"><span>Apellidos</span><strong><?= $escapar($apellido !== '' ? $apellido : 'No registrado') ?></strong><small class="locked-tag"><svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path></svg> No modificable</small></div>
                        <div class="profile-field locked"><span>Número de cédula</span><strong><?= $escapar($cedulaVista) ?></strong><small class="locked-tag"><svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path></svg> No modificable</small></div>
                        <div class="profile-field"><span>Nombre de usuario</span><strong><?= $escapar($usuarioVista !== '' ? $usuarioVista : 'No disponible') ?></strong></div>
                        <div class="profile-field"><span>Correo electrónico</span><strong><?= $escapar($correoVista) ?></strong></div>
                        <div class="profile-field"><span>ID de usuario</span><strong><?= $idUsuarioVista > 0 ? '#' . $idUsuarioVista : 'No disponible' ?></strong></div>
                        <div class="profile-field"><span>Rol</span><strong><?= $escapar($rolVista) ?></strong></div>
                        <div class="profile-field"><span>Región asignada</span><strong><?= $escapar($regionVista) ?></strong></div>
                        <div class="profile-field"><span>Estado asignado</span><strong><?= $escapar($estadoVista) ?></strong></div>
                    </div>
                </div>
            </section>


            <footer class="footer">Sistema de Informes Ministeriales · Buenas Nuevas Global</footer>
        </div>
    </main>
</div>

<script>
(() => {
    'use strict';

    const navButtons = Array.from(document.querySelectorAll('[data-view]'));
    const viewPanels = Array.from(document.querySelectorAll('[data-view-panel]'));
    const pageTitle = document.getElementById('pageTitle');
    const menuToggle = document.getElementById('menuToggle');
    const mobileOverlay = document.getElementById('mobileOverlay');

    const titles = {
        'inicio': 'Inicio',
        'mi-informacion': 'Mi información'
    };

    function openView(name) {
        const validPanel = viewPanels.find((panel) => panel.dataset.viewPanel === name);
        if (!validPanel) return;

        viewPanels.forEach((panel) => {
            const isActive = panel.dataset.viewPanel === name;
            panel.classList.toggle('active', isActive);
            panel.hidden = !isActive;
        });

        navButtons.forEach((button) => {
            const isActive = button.dataset.view === name;
            button.classList.toggle('active', isActive);
            if (isActive) {
                button.setAttribute('aria-current', 'page');
            } else {
                button.removeAttribute('aria-current');
            }
        });

        pageTitle.textContent = titles[name] || 'Sistema de Informes';
        closeMobileMenu();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    navButtons.forEach((button) => {
        button.addEventListener('click', () => openView(button.dataset.view));
    });

    document.querySelectorAll('[data-open-view]').forEach((button) => {
        button.addEventListener('click', () => openView(button.dataset.openView));
    });

    function openMobileMenu() {
        document.body.classList.add('sidebar-open');
        menuToggle?.setAttribute('aria-expanded', 'true');
    }

    function closeMobileMenu() {
        document.body.classList.remove('sidebar-open');
        menuToggle?.setAttribute('aria-expanded', 'false');
    }

    menuToggle?.addEventListener('click', () => {
        if (document.body.classList.contains('sidebar-open')) closeMobileMenu();
        else openMobileMenu();
    });

    mobileOverlay?.addEventListener('click', closeMobileMenu);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeMobileMenu();
    });

    // Permite que los enlaces del menú de otros módulos abran directamente
    // la pestaña de información personal dentro del dashboard.
    const requestedView = window.location.hash.replace(/^#/, '');
    if (requestedView === 'mi-informacion' || requestedView === 'inicio') {
        openView(requestedView);
    }
})();
</script>
</body>
</html>
