<?php
$meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo',
    4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
    7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
];

$esNacional = (int) ($asignacion->idRol ?? 0) === 2;
$informes = is_array($informes ?? null) ? $informes : [];
$mensaje = $mensaje ?? null;
$claseMensaje = match ($tipoMensaje ?? 'info') {
    'exito' => 'exito',
    'error' => 'error',
    default => 'info',
};

$totalInformes = count($informes);
$totalEnviados = 0;
$totalBorradores = 0;
$totalRegistros = 0;
foreach ($informes as $informeResumen) {
    $estadoResumen = strtoupper((string) ($informeResumen['estado_informe'] ?? ''));
    if ($estadoResumen === 'ENVIADO') {
        $totalEnviados++;
    } elseif ($estadoResumen === 'BORRADOR') {
        $totalBorradores++;
    }
    $totalRegistros += (int) ($informeResumen['total_registros'] ?? 0);
}

// Datos de presentación compartidos con las demás vistas del sistema.
$nombreUsuarioVista = trim((string) ($_SESSION['nombre'] ?? '') . ' ' . (string) ($_SESSION['apellido'] ?? ''));
if ($nombreUsuarioVista === '') {
    $nombreUsuarioVista = (string) ($_SESSION['usuario_login'] ?? 'Usuario');
}
$rolUsuarioVista = (string) ($_SESSION['nombre_rol'] ?? 'Usuario');
$inicialesUsuarioVista = '';
foreach (preg_split('/\s+/', trim($nombreUsuarioVista)) ?: [] as $parteNombreVista) {
    if ($parteNombreVista === '') {
        continue;
    }
    $inicialesUsuarioVista .= function_exists('mb_substr')
        ? mb_strtoupper(mb_substr($parteNombreVista, 0, 1, 'UTF-8'), 'UTF-8')
        : strtoupper(substr($parteNombreVista, 0, 1));
    if (strlen($inicialesUsuarioVista) >= 2) {
        break;
    }
}
$inicialesUsuarioVista = $inicialesUsuarioVista !== '' ? $inicialesUsuarioVista : 'U';
$rutaLogoBuenasNuevas = __DIR__ . '/../../resources/good_news_global.jpg';
$logoBuenasNuevasVista = is_file($rutaLogoBuenasNuevas)
    ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($rutaLogoBuenasNuevas))
    : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#382080">
    <title>Estadística Regional | Sistema de Informes Ministeriales</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{
            --fondo:#f3f5fb;--panel:#fff;--texto:#17213c;--suave:#68738c;--borde:#e1e6f0;
            --primario:#382080;--primario-oscuro:#25135c;--primario-claro:#eeeaff;
            --verde:#117a51;--verde-fondo:#e8f7ef;--rojo:#a52c36;--rojo-fondo:#fff0f1;
            --ambar:#8a5a0a;--ambar-fondo:#fff5df;--fuente:"Outfit",system-ui,-apple-system,"Segoe UI",sans-serif;
            --sombra:0 12px 35px rgba(26,23,72,.07)
        }
        *{box-sizing:border-box}
        html{scroll-behavior:smooth}
        body{margin:0;min-height:100vh;background:var(--fondo);color:var(--texto);font:400 14px/1.55 var(--fuente)}
        a{color:var(--primario)}button{font:inherit}
        .sidebar{position:fixed;z-index:30;inset:0 auto 0 0;width:264px;display:flex;flex-direction:column;padding:25px 16px 18px;overflow-x:hidden;overflow-y:auto;overscroll-behavior-y:contain;-webkit-overflow-scrolling:touch;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.42) transparent;color:#fff;background:linear-gradient(180deg,#382080 0%,#302070 58%,#25135c 100%);border-radius:0 0 28px 0;box-shadow:10px 0 35px rgba(30,17,82,.10)}
        .sidebar>*{flex-shrink:0}.sidebar::-webkit-scrollbar{width:7px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,.34);border:2px solid transparent;border-radius:99px;background-clip:padding-box}
        .brand{display:flex;align-items:center;gap:13px;padding:0 10px 25px;border-bottom:1px solid rgba(255,255,255,.15)}
        .brand-mark{width:54px;height:54px;display:grid;place-items:center;flex:0 0 54px;overflow:hidden;border-radius:14px;background:#fff}
        .brand-mark img{display:block;width:100%;height:100%;object-fit:contain;padding:5px}
        .brand-name{margin:0;color:#fff;font-size:16px;font-weight:700;letter-spacing:.15px}.brand-subtitle{margin:4px 0 0;color:rgba(255,255,255,.72);font-size:12px;line-height:1.5}
        .nav-title{margin:26px 14px 12px;color:rgba(255,255,255,.55);font-size:11px;font-weight:700;letter-spacing:1.15px;text-transform:uppercase}
        .nav-menu{display:grid;gap:7px}.nav-link{width:100%;display:flex;align-items:center;gap:13px;min-height:52px;padding:12px 14px;border:0;border-radius:15px;background:transparent;color:rgba(255,255,255,.82);font-size:14px;font-weight:500;text-align:left;text-decoration:none;cursor:pointer;transition:background .16s,color .16s}
        .nav-link:hover{background:rgba(255,255,255,.11);color:#fff}.nav-link.active{background:#fff;color:var(--primario);font-weight:700;box-shadow:0 5px 16px rgba(19,10,55,.10)}
        .nav-icon{width:22px;height:22px;display:grid;place-items:center;flex:0 0 22px}.nav-icon svg{width:21px;height:21px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
        .sidebar-spacer{flex:1;min-height:24px}.sidebar-note{display:flex;align-items:flex-start;gap:10px;margin:18px 0 15px;padding:14px 12px;border:1px solid rgba(255,255,255,.13);border-radius:15px;background:rgba(255,255,255,.035);color:rgba(255,255,255,.76);font-size:11px;line-height:1.55}
        .sidebar-note strong{display:block;margin-bottom:3px;color:#fff;font-size:11px}.sidebar-footer{padding-top:12px;border-top:1px solid rgba(255,255,255,.14)}.logout-form{margin:0}.logout-button{font:inherit}
        .mobile-overlay{display:none}
        .main{min-height:100vh;margin-left:264px;padding:0 38px 28px;min-width:0}
        .topbar{min-height:94px;display:flex;align-items:center;justify-content:space-between;gap:20px;margin:0 -38px 28px;padding:17px 38px;background:#fff;border-bottom:1px solid var(--borde)}
        .topbar-left{display:flex;align-items:center;gap:13px;min-width:0}.page-title{margin:0;color:#17213c;font-size:25px;font-weight:700;letter-spacing:-.65px;line-height:1.2}.page-kicker{display:block;margin-top:6px;color:var(--suave);font-size:12px}
        .topbar-user{display:flex;align-items:center;gap:11px;flex:0 0 auto}.avatar{width:46px;height:46px;display:grid;place-items:center;border-radius:50%;background:linear-gradient(135deg,#6250c8,#2f80df);color:#fff;font-size:13px;font-weight:700}.user-copy{display:grid;gap:1px}.user-mini-name{color:#17213c;font-size:13px;font-weight:650}.user-mini-role{color:var(--suave);font-size:11px;text-transform:uppercase;letter-spacing:.2px}
        .menu-toggle{display:none;width:40px;height:40px;place-items:center;border:1px solid var(--borde);border-radius:11px;background:#fff;color:var(--primario);cursor:pointer}
        .content{width:100%;max-width:1500px;margin:0 auto}.page-hero{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin:0 0 22px}.page-hero h2{margin:0;color:#17213c;font-size:27px;font-weight:650;letter-spacing:-.65px;line-height:1.2}.page-hero p{margin:9px 0 0;color:var(--suave);font-size:13px;line-height:1.6}.hero-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
        .panel{margin:0 0 20px;padding:26px 27px;border:1px solid var(--borde);border-radius:20px;background:#fff;box-shadow:var(--sombra)}.panel h3{margin:0 0 12px;color:#17213c;font-size:18px;font-weight:650;letter-spacing:-.2px}.descripcion{margin:0;color:var(--suave);font-size:13px;line-height:1.7}
        .mensaje{margin:0 0 20px;padding:13px 16px;border:1px solid transparent;border-radius:12px;font-size:13px;line-height:1.55}.mensaje.exito{background:var(--verde-fondo);border-color:#ccebd9;color:#176b49}.mensaje.error{background:var(--rojo-fondo);border-color:#f1cdd1;color:#96323b}.mensaje.info{background:#edf2ff;border-color:#d8e0fc;color:#344b90}
        .boton{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:42px;padding:10px 16px;border:1px solid var(--primario);border-radius:11px;background:var(--primario);color:#fff;font-size:13px;font-weight:650;text-decoration:none;cursor:pointer;transition:background .16s,border-color .16s,transform .16s}.boton:hover{background:var(--primario-oscuro);border-color:var(--primario-oscuro);color:#fff;transform:translateY(-1px)}.boton-secundario{background:#fff;color:var(--primario);border-color:#dcd5f6}.boton-secundario:hover{background:#f5f2ff;border-color:#cfc4f2;color:var(--primario)}
        .resumen{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:22px}.resumen-card{min-height:102px;padding:17px 18px;border:1px solid var(--borde);border-radius:16px;background:#fafbff}.resumen-valor{display:block;color:var(--primario);font-size:28px;font-weight:700;line-height:1.1;font-variant-numeric:tabular-nums}.resumen-etiqueta{display:block;margin-top:9px;color:#5f6d89;font-size:12px}
        .tabla-panel{padding:26px 27px}.tabla-contenedor{width:100%;overflow-x:auto;border:1px solid var(--borde);border-radius:15px}table{width:100%;min-width:930px;border-collapse:separate;border-spacing:0}th,td{padding:14px 13px;border-bottom:1px solid #edf0f6;text-align:left;vertical-align:middle}th{background:#f7f6fc;color:#514b70;font-size:12px;font-weight:650;white-space:nowrap}td{color:#26314e;font-size:13px}tbody tr:last-child td{border-bottom:0}tbody tr:hover{background:#fbfaff}.celda-principal{display:block;color:#17213c;font-weight:650}.celda-secundaria{display:block;margin-top:3px;color:var(--suave);font-size:11px}.estado{display:inline-flex;align-items:center;gap:5px;padding:6px 10px;border-radius:999px;background:#edf0f7;color:#53617b;font-size:11px;font-weight:700;white-space:nowrap}.estado.enviado{background:#e6f6ed;color:#147348}.estado.borrador{background:#fff2d9;color:#885a0b}.estado.otro{background:#eeeaff;color:#4c3a91}.acciones{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.acciones .boton{min-height:36px;padding:8px 13px;font-size:12px}
        .vacio{display:flex;align-items:flex-start;gap:13px;padding:18px;border:1px dashed #d8ddec;border-radius:14px;background:#fafbfe;color:var(--suave);font-size:13px;line-height:1.65}.vacio-icono{width:36px;height:36px;display:grid;place-items:center;flex:0 0 36px;border-radius:11px;background:var(--primario-claro);color:var(--primario)}.vacio-icono svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
        .bottom-navigation{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:24px 0 8px}.bottom-navigation a{text-decoration:none}
        @media(max-width:1180px){.main{padding-right:24px;padding-left:24px}.topbar{margin-right:-24px;margin-left:-24px;padding-right:24px;padding-left:24px}.panel{padding:22px}.page-hero{align-items:flex-start;flex-direction:column}.hero-actions{width:100%}}
        @media(max-width:820px){.sidebar{width:275px;transform:translateX(-105%);transition:transform .22s ease;border-radius:0 22px 22px 0}.sidebar-open .sidebar{transform:translateX(0)}.mobile-overlay{position:fixed;z-index:25;inset:0;display:block;width:100%;height:100%;padding:0;border:0;background:rgba(18,15,45,.42);opacity:0;pointer-events:none;transition:opacity .22s}.sidebar-open .mobile-overlay{opacity:1;pointer-events:auto}.main{margin-left:0;padding:0 18px 22px}.topbar{min-height:76px;gap:10px;margin-right:-18px;margin-left:-18px;margin-bottom:20px;padding:12px 18px}.menu-toggle{display:grid}.user-copy{display:none}.panel{padding:18px}.page-hero h2{font-size:23px}.resumen{grid-template-columns:repeat(3,minmax(0,1fr))}.tabla-panel{padding:18px}}
        @media(max-width:560px){.main{padding-right:13px;padding-left:13px}.topbar{margin-right:-13px;margin-left:-13px;padding-right:13px;padding-left:13px}.page-title{font-size:20px}.page-hero h2{font-size:21px}.panel{padding:15px}.resumen{grid-template-columns:1fr;gap:9px}.hero-actions,.hero-actions .boton{width:100%}.bottom-navigation{flex-direction:column;align-items:stretch}.bottom-navigation .boton{width:100%}.acciones{flex-direction:column;align-items:stretch}.acciones .boton{width:100%}}
        @media(prefers-reduced-motion:reduce){*,*::before,*::after{scroll-behavior:auto!important;transition-duration:.01ms!important}}
    </style>
</head>
<body>
<div class="app" id="appShell">
    <aside class="sidebar" id="sidebar" aria-label="Menú principal">
        <div class="brand">
            <div class="brand-mark">
                <?php if ($logoBuenasNuevasVista !== null): ?>
                    <img src="<?= $escapar($logoBuenasNuevasVista) ?>" alt="Logo de Buenas Nuevas Global">
                <?php else: ?><span style="color:#382080;font-weight:700">BN</span><?php endif; ?>
            </div>
            <div><p class="brand-name">BUENAS NUEVAS</p><p class="brand-subtitle">Sistema de Informes Ministeriales</p></div>
        </div>
        <div class="nav-title">Menú principal</div>
        <nav class="nav-menu" aria-label="Secciones">
            <a class="nav-link" href="/dashboard"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7M5 9v11h14V9M9 20v-6h6v6"/></svg></span><span>Inicio</span></a>
            <a class="nav-link" href="/dashboard#mi-informacion"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span><span>Mi información</span></a>
            <a class="nav-link active" href="/informes" aria-current="page"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z M14 2v6h6M8 13h8M8 17h8"/></svg></span><span>Informes ministeriales</span></a>
        </nav>
        <div class="sidebar-spacer"></div>
        <div class="sidebar-note"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/></svg></span><div><strong>Acceso seguro</strong>Tu sesión y tus permisos se gestionan de acuerdo con tu rol.</div></div>
        <div class="sidebar-footer">
            <form class="logout-form" action="/logout" method="POST">
                <?= csrfField() ?>
                <button class="nav-link logout-button" type="submit"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg></span><span>Cerrar sesión</span></button>
            </form>
        </div>
    </aside>
    <button class="mobile-overlay" id="mobileOverlay" type="button" aria-label="Cerrar menú"></button>

    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="sidebar"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
                <div><h1 class="page-title">Estadística Regional</h1><span class="page-kicker">Sistema de Informes Ministeriales · Informe 2</span></div>
            </div>
            <div class="topbar-user"><div class="avatar" aria-hidden="true"><?= $escapar($inicialesUsuarioVista) ?></div><div class="user-copy"><span class="user-mini-name"><?= $escapar($nombreUsuarioVista) ?></span><span class="user-mini-role"><?= $escapar($rolUsuarioVista) ?></span></div></div>
        </header>

        <div class="content">
            <section class="page-hero">
                <div>
                    <h2><?= $esNacional ? 'Consolidados nacionales de Estadística Regional' : 'Mis informes de Estadística Regional' ?></h2>
                    <p><?= $esNacional
                        ? 'Consulta los consolidados nacionales creados desde tu asignación y continúa la revisión de los informes regionales relacionados.'
                        : 'Consulta los informes regionales creados desde tu asignación, revisa su período y continúa la captura o consulta de sus registros.' ?></p>
                </div>
                <div class="hero-actions">
                    <a class="boton" href="/informes">Crear o consultar operaciones por período</a>
                </div>
            </section>

            <?php if ($mensaje !== null && $mensaje !== ''): ?>
                <div class="mensaje <?= $escapar($claseMensaje) ?>" role="status"><?= $escapar($mensaje) ?></div>
            <?php endif; ?>

            <section class="panel">
                <h3>Resumen de Estadística Regional</h3>
                <p class="descripcion">
                    <?php if ($esNacional): ?>
                        Aquí aparecen los borradores nacionales creados desde tu asignación. Para consolidar, abre el informe y utiliza la opción de importar cuando todas las coordinaciones regionales activas hayan enviado sus informes.
                    <?php else: ?>
                        Aquí aparecen los informes regionales creados desde tu asignación. Abre un borrador para registrar estados, instituciones y los 22 indicadores. Los informes enviados quedan bloqueados para edición.
                    <?php endif; ?>
                </p>
                <div class="resumen" aria-label="Indicadores de informes">
                    <div class="resumen-card"><span class="resumen-valor"><?= $totalInformes ?></span><span class="resumen-etiqueta">Informes registrados</span></div>
                    <div class="resumen-card"><span class="resumen-valor"><?= $totalEnviados ?></span><span class="resumen-etiqueta">Informes enviados</span></div>
                    <div class="resumen-card"><span class="resumen-valor"><?= $totalBorradores ?></span><span class="resumen-etiqueta">Borradores pendientes</span></div>
                </div>
            </section>

            <section class="panel tabla-panel">
                <h3><?= $esNacional ? 'Consolidados nacionales registrados' : 'Informes regionales registrados' ?></h3>
                <p class="descripcion" style="margin-bottom:17px">
                    <?= $esNacional
                        ? 'Abre cada consolidado para consultar las regiones relacionadas, importar los datos y completar la revisión nacional.'
                        : 'Abre cada informe para continuar su captura mientras esté en borrador o consultar la información una vez enviado.' ?>
                </p>

                <?php if ($informes === []): ?>
                    <div class="vacio">
                        <span class="vacio-icono" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z M14 2v6h6M8 13h8M8 17h5"/></svg></span>
                        <div><strong style="display:block;color:#26314e;margin-bottom:3px">Todavía no hay informes registrados</strong>No hay informes de Estadística Regional asociados a tu asignación. Utiliza «Crear o consultar operaciones por período» para iniciar un informe o crear una consolidación disponible.</div>
                    </div>
                <?php else: ?>
                    <div class="tabla-contenedor">
                        <table>
                            <thead>
                            <tr>
                                <th>Informe</th>
                                <th>Período</th>
                                <?php if (!$esNacional): ?><th>Región</th><?php else: ?><th>Informes regionales relacionados</th><?php endif; ?>
                                <th>Registros</th>
                                <th>Estado</th>
                                <th>Creación / envío</th>
                                <th>Acción</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($informes as $informe): ?>
                                <?php
                                $nombreMes = $meses[(int) ($informe['mes'] ?? 0)] ?? (string) ($informe['mes'] ?? '');
                                $estado = strtoupper((string) ($informe['estado_informe'] ?? 'DESCONOCIDO'));
                                $estadoClase = match ($estado) {
                                    'ENVIADO' => 'enviado',
                                    'BORRADOR' => 'borrador',
                                    default => 'otro',
                                };
                                ?>
                                <tr>
                                    <td><span class="celda-principal">Informe #<?= (int) ($informe['id_informe'] ?? 0) ?></span><span class="celda-secundaria">Estadística Regional</span></td>
                                    <td><span class="celda-principal"><?= $escapar($nombreMes) ?> <?= $escapar($informe['anio'] ?? '') ?></span><span class="celda-secundaria">Período #<?= (int) ($informe['id_periodo'] ?? 0) ?></span></td>
                                    <td>
                                        <?php if ($esNacional): ?>
                                            <span class="celda-principal"><?= (int) ($informe['total_regionales_relacionadas'] ?? 0) ?></span><span class="celda-secundaria">Regiones relacionadas</span>
                                        <?php else: ?>
                                            <span class="celda-principal"><?= $escapar($informe['nombre_region'] ?? 'Región no definida') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="celda-principal"><?= (int) ($informe['total_registros'] ?? 0) ?></span><span class="celda-secundaria">Registros de institución</span></td>
                                    <td><span class="estado <?= $estadoClase ?>"><?= $escapar($estado) ?></span></td>
                                    <td>
                                        <span class="celda-principal"><?= $escapar($informe['fecha_creacion'] ?? '—') ?></span>
                                        <?php if (!empty($informe['fecha_envio'])): ?><span class="celda-secundaria">Enviado: <?= $escapar($informe['fecha_envio']) ?></span><?php else: ?><span class="celda-secundaria">Pendiente de envío</span><?php endif; ?>
                                    </td>
                                    <td><div class="acciones"><a class="boton" href="/informes/estadistica-regional/detalle?id=<?= (int) ($informe['id_informe'] ?? 0) ?>"><?= $estado === 'BORRADOR' ? 'Abrir informe' : 'Consultar informe' ?></a></div></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <nav class="bottom-navigation" aria-label="Navegación inferior">
                <a class="boton boton-secundario" href="/informes">← Volver a gestión de informes</a>
                <a class="boton boton-secundario" href="/dashboard">Panel principal</a>
            </nav>
        </div>
    </main>
</div>
<script>
(function(){
    const shell=document.getElementById('appShell');
    const toggle=document.getElementById('menuToggle');
    const overlay=document.getElementById('mobileOverlay');
    if(!shell||!toggle||!overlay)return;
    function setOpen(open){
        shell.classList.toggle('sidebar-open',open);
        toggle.setAttribute('aria-expanded',open?'true':'false');
        toggle.setAttribute('aria-label',open?'Cerrar menú':'Abrir menú');
    }
    toggle.addEventListener('click',function(){setOpen(!shell.classList.contains('sidebar-open'));});
    overlay.addEventListener('click',function(){setOpen(false);});
    document.addEventListener('keydown',function(event){if(event.key==='Escape')setOpen(false);});
    window.addEventListener('resize',function(){if(window.innerWidth>820)setOpen(false);});
})();
</script>
</body>
</html>
