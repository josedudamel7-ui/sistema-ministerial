<?php
/**
 * Vista administrativa de solicitudes de usuarios.
 * Archivo: views/admin/solicitudes_usuarios.php
 * Se conserva la lógica de aprobación/rechazo y se unifica la interfaz con el dashboard.
 */

declare(strict_types=1);

$escapar = static function (mixed $valor): string {
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$nombre = trim((string) ($_SESSION['nombre'] ?? ''));
$apellido = trim((string) ($_SESSION['apellido'] ?? ''));
$nombreCompletoVista = trim($nombre . ' ' . $apellido);
if ($nombreCompletoVista === '') {
    $nombreCompletoVista = (string) ($_SESSION['usuario_login'] ?? 'Administrador');
}
$rolVista = (string) ($_SESSION['nombre_rol'] ?? 'Administrador');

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
$iniciales = $partesIniciales !== [] ? implode('', $partesIniciales) : 'AD';

$rutaLogoBuenasNuevas = __DIR__ . '/../../resources/good_news_global.jpg';
$logoBuenasNuevas = is_file($rutaLogoBuenasNuevas)
    ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($rutaLogoBuenasNuevas))
    : null;
$fechaHoy = date('d/m/Y');

$pendientes = count(array_filter($solicitudes, static fn(array $s): bool => ($s['estado_solicitud'] ?? '') === 'PENDIENTE'));
$aprobadas = count(array_filter($solicitudes, static fn(array $s): bool => ($s['estado_solicitud'] ?? '') === 'APROBADA'));
$rechazadas = count(array_filter($solicitudes, static fn(array $s): bool => ($s['estado_solicitud'] ?? '') === 'RECHAZADA'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#382080">
    <title>Solicitudes de usuarios | Sistema de Informes Ministeriales</title>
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
        button, input, textarea, select { font: inherit; }
        a { color: inherit; }
        .app { min-height: 100vh; }

        /* Menú lateral compartido con Inicio y Gestión de períodos */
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

        /* Área de trabajo */
        .main { min-height: 100vh; margin-left: 264px; padding: 0 30px 35px; }
        .topbar { position: sticky; top: 0; z-index: 15; display: flex; align-items: center; justify-content: space-between; gap: 20px; min-height: 82px; margin: 0 -30px 28px; padding: 16px 30px; background: rgba(255,255,255,.94); border-bottom: 1px solid rgba(225,230,240,.85); backdrop-filter: blur(14px); }
        .topbar-left { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .menu-toggle { display: none; width: 40px; height: 40px; place-items: center; flex: 0 0 40px; border: 1px solid var(--borde); border-radius: 12px; background: #fff; color: var(--primario); cursor: pointer; }
        .menu-toggle svg { width: 21px; height: 21px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; }
        .page-title { margin: 0; font-size: clamp(20px, 2vw, 26px); line-height: 1.2; font-weight: 600; letter-spacing: -.035em; }
        .page-kicker { display: block; margin-top: 4px; color: var(--texto-suave); font-size: 12px; }
        .topbar-user, .user-mini { display: flex; align-items: center; gap: 10px; min-width: 0; }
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
        .stats-grid { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 15px; margin: 0 0 25px; }
        .stat-card { display: flex; align-items: center; gap: 14px; min-width: 0; padding: 18px; border: 1px solid var(--borde); border-radius: 17px; background: var(--panel); box-shadow: 0 5px 22px rgba(22,31,66,.025); }
        .stat-icon { display: grid; place-items: center; width: 46px; height: 46px; flex: 0 0 46px; border-radius: 14px; color: var(--primario); background: var(--primario-claro); }
        .stat-icon svg { width: 23px; height: 23px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .stat-icon.green { color: #147851; background: #e5f6ed; }
        .stat-icon.red { color: #a13e55; background: #ffeaed; }
        .stat-icon.gold { color: #805a12; background: #fff4d7; }
        .stat-copy span { display: block; color: var(--texto-suave); font-size: 12px; }
        .stat-copy strong { display: block; margin-top: 2px; font-size: 24px; line-height: 1.1; font-weight: 600; letter-spacing: -.035em; }
        .notice { display: flex; align-items: flex-start; gap: 10px; padding: 14px 16px; margin: 0 0 20px; border: 1px solid transparent; border-radius: 14px; font-size: 13px; line-height: 1.55; }
        .notice svg { width: 19px; height: 19px; flex: 0 0 19px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
        .notice.success { color: #176545; background: #eaf8f0; border-color: #caecd9; }
        .notice.error { color: #952e42; background: #fff0f2; border-color: #f4d0d6; }
        .section-heading { display: flex; justify-content: space-between; align-items: end; gap: 18px; margin: 27px 0 14px; }
        .section-heading h2 { margin: 0; font-size: 19px; line-height: 1.3; font-weight: 600; letter-spacing: -.025em; }
        .section-heading p { margin: 4px 0 0; color: var(--texto-suave); font-size: 13px; }
        .request-card { min-width: 0; margin: 0 0 17px; padding: 23px; border: 1px solid rgba(225,230,240,.9); border-radius: var(--radio); background: var(--panel); box-shadow: 0 5px 22px rgba(22,31,66,.025); }
        .request-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 15px; flex-wrap: wrap; padding-bottom: 16px; margin-bottom: 17px; border-bottom: 1px solid var(--borde); }
        .request-person { display: flex; align-items: flex-start; gap: 12px; min-width: 0; }
        .person-icon { display: grid; place-items: center; width: 43px; height: 43px; flex: 0 0 43px; border-radius: 13px; color: var(--primario); background: var(--primario-claro); }
        .person-icon svg { width: 22px; height: 22px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .request-head h3 { margin: 0 0 4px; font-size: 17px; line-height: 1.3; font-weight: 600; overflow-wrap: anywhere; }
        .subline { margin: 0; color: var(--texto-suave); font-size: 12px; line-height: 1.55; }
        .badge { display: inline-flex; align-items: center; gap: 6px; padding: 7px 11px; border-radius: 99px; font-size: 11px; font-weight: 700; letter-spacing: .025em; white-space: nowrap; }
        .badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .badge.pending { background: #fff4d7; color: #805a12; }
        .badge.approved { background: #e4f7ed; color: #176545; }
        .badge.rejected { background: #ffeaed; color: #99394a; }
        .details { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 12px; }
        .detail { min-width: 0; padding: 13px 14px; border: 1px solid #e8ebf4; border-radius: 13px; background: #fbfcff; }
        .detail span { display: block; margin-bottom: 5px; color: var(--texto-suave); font-size: 11px; }
        .detail strong { display: block; color: #303a55; font-size: 13px; font-weight: 500; overflow-wrap: anywhere; }
        .actions { display: grid; grid-template-columns: minmax(0, .9fr) minmax(280px, 1.1fr); gap: 16px; margin-top: 18px; padding-top: 18px; border-top: 1px solid var(--borde); }
        .action-panel { min-width: 0; padding: 16px; border: 1px solid var(--borde); border-radius: 14px; background: #fbfcff; }
        .action-panel h4 { margin: 0 0 5px; font-size: 14px; font-weight: 600; }
        .action-panel p { margin: 0; color: var(--texto-suave); font-size: 12px; line-height: 1.55; }
        .action-panel form { margin: 0; }
        .action-panel label { display: block; margin: 0 0 7px; color: #303a55; font-size: 12px; font-weight: 600; }
        .action-panel textarea { display: block; width: 100%; min-height: 78px; resize: vertical; padding: 11px 12px; border: 1px solid #dbe1ed; border-radius: 11px; outline: none; color: var(--texto); background: #fff; font: 400 13px/1.5 var(--fuente); }
        .action-panel textarea:focus { border-color: #8272c7; box-shadow: 0 0 0 4px rgba(56,32,128,.09); }
        .action-panel textarea::placeholder { color: #9aa3b6; }
        .button-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 41px; padding: 10px 14px; border: 0; border-radius: 11px; font: 600 13px/1.25 var(--fuente); cursor: pointer; transition: transform .18s ease, box-shadow .18s ease; }
        .btn:hover { transform: translateY(-1px); }
        .btn:focus-visible { outline: 3px solid rgba(42,139,242,.4); outline-offset: 2px; }
        .btn svg { width: 17px; height: 17px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
        .btn-approve { color: #fff; background: linear-gradient(135deg, #17855b, #117a51); box-shadow: 0 6px 15px rgba(17,122,81,.16); }
        .btn-approve:hover { box-shadow: 0 9px 20px rgba(17,122,81,.22); }
        .btn-reject { color: #fff; background: linear-gradient(135deg, #b4495f, #982b43); box-shadow: 0 6px 15px rgba(161,62,85,.15); }
        .btn-reject:hover { box-shadow: 0 9px 20px rgba(161,62,85,.2); }
        .decision-note { margin-top: 16px; padding: 14px 16px; border: 1px solid #f0d4d9; border-radius: 13px; color: #82263a; background: #fff6f7; font-size: 12px; line-height: 1.65; overflow-wrap: anywhere; }
        .decision-note strong { font-weight: 700; }
        .empty-state { display: grid; justify-items: center; padding: 42px 20px; border: 1px dashed #c9cfe0; border-radius: var(--radio); color: var(--texto-suave); background: #fff; text-align: center; }
        .empty-state-icon { display: grid; place-items: center; width: 58px; height: 58px; margin-bottom: 14px; border-radius: 17px; color: var(--primario); background: var(--primario-claro); }
        .empty-state-icon svg { width: 27px; height: 27px; fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
        .empty-state h3 { margin: 0 0 6px; color: var(--texto); font-size: 16px; font-weight: 600; }
        .empty-state p { max-width: 460px; margin: 0; font-size: 13px; line-height: 1.65; }
        .footnote { display: flex; align-items: flex-start; gap: 8px; margin: 23px 0 0; padding: 14px 15px; border-radius: 13px; color: #5b4d80; background: #f5f2ff; font-size: 12px; line-height: 1.6; }
        .footnote svg { width: 17px; height: 17px; flex: 0 0 17px; fill: none; stroke: currentColor; stroke-width: 1.8; }
        .footer { margin: 30px 0 0; padding-top: 16px; border-top: 1px solid var(--borde); color: #8790a5; font-size: 11px; text-align: center; }
        .mobile-overlay { display: none; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }

        @media (max-width: 1120px) {
            .sidebar { width: 244px; }
            .main { margin-left: 244px; padding-right: 22px; padding-left: 22px; }
            .topbar { margin-right: -22px; margin-left: -22px; padding-right: 22px; padding-left: 22px; }
            .details { grid-template-columns: repeat(2, minmax(0,1fr)); }
            .actions { grid-template-columns: minmax(0,1fr) minmax(240px,1fr); }
        }
        @media (max-width: 820px) {
            .sidebar { width: 275px; max-width: calc(100vw - 45px); transform: translateX(-105%); border-radius: 0 22px 22px 0; }
            body.sidebar-open .sidebar { transform: translateX(0); }
            .mobile-overlay { position: fixed; z-index: 25; inset: 0; display: block; border: 0; background: rgba(18,15,45,.42); opacity: 0; pointer-events: none; transition: opacity .22s ease; }
            body.sidebar-open .mobile-overlay { opacity: 1; pointer-events: auto; }
            .main { margin-left: 0; padding-right: 18px; padding-left: 18px; }
            .topbar { margin-right: -18px; margin-left: -18px; padding-right: 18px; padding-left: 18px; }
            .menu-toggle { display: grid; }
            .actions { grid-template-columns: 1fr; }
            .section-heading { align-items: flex-start; flex-direction: column; }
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
            .request-card { padding: 17px; border-radius: 17px; }
            .request-head h3 { font-size: 16px; }
            .details { grid-template-columns: 1fr; gap: 9px; }
            .detail { padding: 12px 13px; }
            .action-panel { padding: 14px; }
            .button-row .btn { width: 100%; }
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
            <a class="nav-link" href="/periodos">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h3"></path></svg></span>
                <span>Gestión de períodos</span>
            </a>
            <a class="nav-link active" href="/admin/solicitudes-usuarios" aria-current="page">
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
                    <h1 class="page-title">Solicitudes de usuarios</h1>
                    <span class="page-kicker">Administración de accesos · Buenas Nuevas</span>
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
            <?php if (!empty($error)): ?>
                <div class="notice error" role="alert"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5M12 16h.01"></path></svg><span><?= $escapar($error) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($exito)): ?>
                <div class="notice success" role="status"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"></path></svg><span><?= $escapar($exito) ?></span></div>
            <?php endif; ?>

            <section class="intro-row" aria-labelledby="intro-title">
                <div class="intro-copy">
                    <p class="eyebrow"><span class="eyebrow-dot"></span> Panel administrativo</p>
                    <h2 class="intro-title" id="intro-title">Gestiona las solicitudes de acceso</h2>
                    <p class="intro-description">Revisa la información de cada persona y autoriza únicamente los accesos correspondientes. Las decisiones quedan registradas para mantener la trazabilidad administrativa.</p>
                </div>
                <span class="date-pill"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg><?= $escapar($fechaHoy) ?></span>
            </section>

            <section class="stats-grid" aria-label="Resumen de solicitudes">
                <article class="stat-card">
                    <div class="stat-icon gold"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg></div>
                    <div class="stat-copy"><span>Pendientes de decisión</span><strong><?= $pendientes ?></strong></div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"></path></svg></div>
                    <div class="stat-copy"><span>Aprobadas en este listado</span><strong><?= $aprobadas ?></strong></div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon red"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg></div>
                    <div class="stat-copy"><span>Rechazadas en este listado</span><strong><?= $rechazadas ?></strong></div>
                </article>
            </section>

            <section aria-labelledby="solicitudes-recibidas-title">
                <div class="section-heading">
                    <div><h2 id="solicitudes-recibidas-title">Solicitudes recibidas</h2><p>Se muestran hasta 200 solicitudes, primero las pendientes.</p></div>
                </div>

                <?php if (!$solicitudes): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M19 8v6M16 11h6"></path></svg></div>
                        <h3>No hay solicitudes registradas</h3>
                        <p>Cuando una persona utilice «Solicitar nuevo usuario» en la pantalla de inicio de sesión, su solicitud aparecerá aquí para revisión.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($solicitudes as $s): ?>
                        <?php $estadoSolicitud = (string) ($s['estado_solicitud'] ?? 'PENDIENTE'); ?>
                        <?php $estadoClase = $estadoSolicitud === 'APROBADA' ? 'approved' : ($estadoSolicitud === 'RECHAZADA' ? 'rejected' : 'pending'); ?>
                        <article class="request-card">
                            <div class="request-head">
                                <div class="request-person">
                                    <div class="person-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg></div>
                                    <div>
                                        <h3><?= $escapar((string) ($s['nombre'] ?? '') . ' ' . (string) ($s['apellido'] ?? '')) ?></h3>
                                        <p class="subline">Solicitud #<?= (int) $s['id_solicitud'] ?> · Recibida: <?= $escapar((string) ($s['fecha_solicitud'] ?? 'Sin fecha')) ?></p>
                                    </div>
                                </div>
                                <span class="badge <?= $estadoClase ?>"><?= $escapar($estadoSolicitud) ?></span>
                            </div>

                            <div class="details">
                                <div class="detail"><span>Cédula</span><strong><?= $escapar($s['cedula'] ?? '') ?></strong></div>
                                <div class="detail"><span>Correo electrónico</span><strong><?= $escapar($s['correo'] ?? '') ?></strong></div>
                                <div class="detail"><span>Teléfono</span><strong><?= $escapar(($s['telefono'] ?? '') ?: 'No indicado') ?></strong></div>
                                <div class="detail"><span>Usuario solicitado</span><strong><?= $escapar($s['usuario_solicitado'] ?? '') ?></strong></div>
                                <div class="detail"><span>Rol solicitado</span><strong><?= $escapar($s['rol_solicitado'] ?? '') ?></strong></div>
                                <div class="detail"><span>País</span><strong><?= $escapar(($s['pais'] ?? '') ?: 'No indicado') ?></strong></div>
                                <div class="detail"><span>Estado / región</span><strong><?= $escapar(trim((string) ($s['estado_nombre'] ?? '') . (((string) ($s['region_nombre'] ?? '') !== '') ? ' / ' . (string) $s['region_nombre'] : '')) ?: 'No aplica') ?></strong></div>
                                <div class="detail"><span>Municipio</span><strong><?= $escapar(($s['municipio'] ?? '') ?: 'No indicado') ?></strong></div>
                                <?php if (!empty($s['fecha_respuesta'])): ?><div class="detail"><span>Fecha de respuesta</span><strong><?= $escapar((string) $s['fecha_respuesta']) ?></strong></div><?php endif; ?>
                            </div>

                            <?php if ($estadoSolicitud === 'PENDIENTE'): ?>
                                <div class="actions">
                                    <div class="action-panel">
                                        <h4>Autorizar acceso</h4>
                                        <p>Al aprobar, se creará la cuenta y se registrará la asignación activa del rol autorizado.</p>
                                        <form action="/admin/solicitudes-usuarios/aprobar" method="POST" onsubmit="return confirm('¿Confirmas la aprobación? Se creará una cuenta activa con el rol solicitado.');">
                                            <?= \csrfField() ?>
                                            <input type="hidden" name="id_solicitud" value="<?= (int) $s['id_solicitud'] ?>">
                                            <div class="button-row"><button class="btn btn-approve" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"></path></svg>Aprobar solicitud</button></div>
                                        </form>
                                    </div>
                                    <div class="action-panel">
                                        <form action="/admin/solicitudes-usuarios/rechazar" method="POST" onsubmit="return confirm('¿Confirmas el rechazo de esta solicitud?');">
                                            <?= \csrfField() ?>
                                            <input type="hidden" name="id_solicitud" value="<?= (int) $s['id_solicitud'] ?>">
                                            <label for="motivo-<?= (int) $s['id_solicitud'] ?>">Motivo del rechazo <span aria-hidden="true">*</span></label>
                                            <textarea id="motivo-<?= (int) $s['id_solicitud'] ?>" name="motivo_rechazo" maxlength="500" required placeholder="Indica por qué no se autoriza el acceso."></textarea>
                                            <div class="button-row"><button class="btn btn-reject" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>Rechazar solicitud</button></div>
                                        </form>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="decision-note"><strong>Decisión registrada:</strong> <?= $escapar(($s['respondido_por'] ?? '') ?: 'Administrador') ?><?php if (!empty($s['motivo_rechazo'])): ?><br><strong>Motivo:</strong> <?= $escapar($s['motivo_rechazo']) ?><?php endif; ?></div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <p class="footnote"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"></path><path d="m9 12 2 2 4-4"></path></svg><span>Las decisiones quedan registradas en auditoría. Por seguridad, las contraseñas no se muestran en este panel.</span></p>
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
