<?php
$meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
];
$claseMensaje = match ($tipoMensaje ?? 'info') {
    'exito' => 'exito', 'error' => 'error', default => 'info',
};
$esNacional = (bool) ($esNacional ?? false);
$idInformeVista = (int) ($informe['id_informe'] ?? 0);
$nombreMes = $periodo !== null ? ($meses[(int) $periodo->mes] ?? (string) $periodo->mes) : 'No disponible';
$anioPeriodo = $periodo !== null ? $periodo->anio : 'No disponible';
$grupos = [];
foreach ($catalogo as $indicador) {
    $grupos[(string) $indicador['seccion']][] = $indicador;
}
$estadoInforme = (string) ($informe['estado_informe'] ?? 'DESCONOCIDO');
$pdfInforme2Disponible = $registros !== [];
if ($pdfInforme2Disponible) {
    foreach ($registros as $registroPdf) {
        $idRegistroPdf = (int) ($registroPdf['id_registro'] ?? 0);
        $detallesPdf = $detallesPorRegistro[$idRegistroPdf] ?? [];
        foreach ($catalogo as $indicadorPdf) {
            $idIndicadorPdf = (int) ($indicadorPdf['id_indicador_2'] ?? 0);
            $detallePdf = $detallesPdf[$idIndicadorPdf] ?? [];
            $campoPdf1 = $esNacional ? 'valor_1_final' : 'valor_1';
            $campoPdf2 = $esNacional ? 'valor_2_final' : 'valor_2';
            if (!is_numeric($detallePdf[$campoPdf1] ?? null) || !is_numeric($detallePdf[$campoPdf2] ?? null)) {
                $pdfInforme2Disponible = false;
                break 2;
            }
        }
    }
}
$editableActual = !$esNacional && (bool) ($puedeEditar ?? false);
$puedeGuardarFinalesActual = $esNacional && (bool) ($puedeGuardarFinales ?? false);

// Datos de presentación: no modifican las reglas ni los datos del informe.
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
    <title>Estadística Regional #<?= $idInformeVista ?> | Sistema de Informes Ministeriales</title>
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
        a{color:var(--primario)}button,input,select,textarea{font:inherit}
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
        .sidebar-note strong{display:block;margin-bottom:3px;color:#fff;font-size:11px}.sidebar-footer{padding-top:11px;border-top:1px solid rgba(255,255,255,.15)}.logout-form{margin:0}.logout-button{font:500 14px var(--fuente)}
        .main{min-height:100vh;min-width:0;margin-left:264px;padding:0 32px 26px}.topbar{min-height:104px;display:flex;align-items:center;justify-content:space-between;gap:18px;margin:0 -32px 28px;padding:18px 32px;background:#fff;border-bottom:1px solid var(--borde)}
        .topbar-left{display:flex;align-items:center;gap:13px;min-width:0}.page-title{margin:0;color:#192440;font-size:25px;font-weight:700;letter-spacing:-.45px;line-height:1.2}.page-kicker{display:block;margin-top:6px;color:var(--suave);font-size:12px}
        .topbar-user{display:flex;align-items:center;gap:11px;flex:0 0 auto}.avatar{width:46px;height:46px;display:grid;place-items:center;border-radius:50%;background:linear-gradient(145deg,#6253c9,#2f80e7);color:#fff;font-size:13px;font-weight:700}.user-mini-name{display:block;color:#192440;font-size:13px;font-weight:700}.user-mini-role{display:block;margin-top:2px;color:var(--suave);font-size:11px;text-transform:uppercase;letter-spacing:.25px}
        .menu-toggle{display:none;width:40px;height:40px;place-items:center;border:1px solid var(--borde);border-radius:11px;background:#fff;color:var(--primario);cursor:pointer}.mobile-overlay{display:none}
        .content{width:100%;max-width:1580px;margin:0 auto}.page-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin:0 0 20px}.page-hero h2{margin:0;color:#192440;font-size:25px;font-weight:700;letter-spacing:-.35px;line-height:1.25}.page-hero p{margin:8px 0 0;color:var(--suave);font-size:14px}.hero-meta{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap}
        .panel{margin:0 0 20px;padding:24px 26px;border:1px solid var(--borde);border-radius:20px;background:var(--panel);box-shadow:var(--sombra)}.panel h2{margin:0 0 12px;color:#17213c;font-size:19px;font-weight:650;letter-spacing:-.15px}.panel h3{color:#192440;font-size:16px;font-weight:650}.descripcion{margin:8px 0;color:var(--suave);font-size:13px;line-height:1.7}
        .mensaje{padding:13px 16px;margin:0 0 18px;border:1px solid transparent;border-radius:12px;font-size:13px;line-height:1.55}.mensaje.exito{background:var(--verde-fondo);border-color:#ccebd9;color:#176338}.mensaje.error{background:var(--rojo-fondo);border-color:#f2d0d3;color:#922b2b}.mensaje.info{background:#f0efff;border-color:#ded9fb;color:#49358e}
        .instrucciones{padding:15px 17px;margin:18px 0;background:#f5f3ff;border:1px solid #e2ddfb;border-left:4px solid var(--primario);border-radius:12px;color:#4e4772;font-size:13px;line-height:1.7}.instrucciones strong{color:var(--primario)}
        .resumen{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:20px}.dato{min-width:0;padding:17px 18px;border:1px solid var(--borde);border-radius:15px;background:#fafbff}.dato span{display:block;margin-bottom:7px;color:var(--suave);font-size:12px}.dato strong{display:block;overflow-wrap:anywhere;color:#192440;font-size:15px;font-weight:650}
        .estado{display:inline-flex;align-items:center;gap:5px;padding:6px 11px;border-radius:99px;background:#eceef5;color:#515a70;font-size:11px;font-weight:700;letter-spacing:.15px}.estado.enviado,.estado.finalizado,.estado.revisado{background:#e5f6ed;color:#137449}.estado.borrador,.estado.en_revision,.estado.pendiente{background:#fff2d9;color:#8a5a0a}
        .boton{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:42px;padding:10px 17px;border:1px solid var(--primario);border-radius:11px;background:var(--primario);color:#fff;font:600 13px var(--fuente);text-align:center;text-decoration:none;cursor:pointer;transition:transform .16s,background .16s,box-shadow .16s}.boton:hover:not(:disabled){background:var(--primario-oscuro);box-shadow:0 7px 17px rgba(56,32,128,.16);transform:translateY(-1px)}.boton:disabled{background:#aab1c2;border-color:#aab1c2;cursor:not-allowed}.boton-secundario{border-color:#dcd5f6;background:#fff;color:var(--primario)}.boton-secundario:hover:not(:disabled){background:#f5f2ff;border-color:#d6cef4;color:var(--primario-oscuro)}
        .acciones{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:20px}.acciones form{margin:0}.registro-card{margin:18px 0;padding:20px;border:1px solid var(--borde);border-radius:16px;background:#fff}.registro-card.eliminando{opacity:.58;background:#fff8f8;border-color:#e5b7bb}.registro-card h3{margin:0 0 12px}.grid-general{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:14px}.campo{display:flex;flex-direction:column;gap:7px;margin-bottom:12px}.campo label{color:#38415e;font-size:12px;font-weight:650}.campo input,.campo select{width:100%;min-height:42px;padding:10px 12px;border:1px solid #d9ddeb;border-radius:10px;background:#fff;color:var(--texto);font-size:13px;transition:border-color .18s,box-shadow .18s}.campo input:focus,.campo select:focus{outline:0;border-color:#8b7bd0;box-shadow:0 0 0 3px rgba(87,65,160,.12)}
        details.seccion{overflow:hidden;margin:14px 0;border:1px solid var(--borde);border-radius:13px;background:#fff}details.seccion summary{padding:13px 16px;background:#f7f6fc;color:#514b70;font-size:13px;font-weight:650;cursor:pointer;list-style-position:inside}details.seccion[open] summary{border-bottom:1px solid var(--borde)}
        .tabla-contenedor{width:100%;overflow-x:auto;border:1px solid var(--borde);border-radius:13px}table{width:100%;min-width:770px;border-collapse:separate;border-spacing:0}th,td{padding:12px 13px;border-bottom:1px solid #edf0f6;text-align:left;vertical-align:middle}th{background:#f7f6fc;color:#514b70;font-size:12px;font-weight:650;white-space:nowrap}td{color:#26314e;font-size:13px}tbody tr:last-child td{border-bottom:0}tbody tr:hover{background:#fbfaff}
        .campo-numero{width:100%;min-width:105px;min-height:40px;padding:9px 10px;border:1px solid #d9ddeb;border-radius:9px;background:#fff;color:var(--texto);font-size:13px;text-align:right;font-variant-numeric:tabular-nums}.campo-numero:focus{outline:0;border-color:#8b7bd0;box-shadow:0 0 0 3px rgba(87,65,160,.12)}.campo-numero:disabled{background:#f4f5f9;color:#68738c;cursor:not-allowed}.campo-motivo{width:100%;min-width:190px;min-height:72px;padding:9px 10px;border:1px solid #d9ddeb;border-radius:9px;background:#fff;color:var(--texto);font:13px var(--fuente);resize:vertical}.ayuda-motivo{display:block;min-width:180px;margin-top:5px;color:var(--suave);font-size:11px;line-height:1.45}.valor-ref{display:inline-block;min-width:75px;padding:8px 10px;border-radius:9px;background:#f1f3f9;color:#46516d;font-weight:650;font-variant-numeric:tabular-nums}
        .check-eliminar{display:flex;gap:8px;align-items:center;margin:12px 0;color:#9b3840;font-size:12px}.vacio{padding:18px;border:1px dashed #d8ddec;border-radius:12px;background:#fafbfe;color:var(--suave);line-height:1.6}.relaciones{padding-left:22px;color:#4c5873;font-size:13px;line-height:1.9}
        .bottom-navigation{display:flex;justify-content:flex-start;gap:10px;flex-wrap:wrap;margin:24px 0 8px;padding-top:2px}.bottom-navigation a{text-decoration:none}.footer{padding:17px 0 4px;color:#8a92a6;text-align:center;font-size:11px}
        @media(max-width:1180px){.main{padding-right:24px;padding-left:24px}.topbar{margin-right:-24px;margin-left:-24px;padding-right:24px;padding-left:24px}.panel{padding:21px}.page-hero{flex-wrap:wrap}}
        @media(max-width:820px){.sidebar{width:275px;transform:translateX(-105%);transition:transform .22s ease;border-radius:0 22px 22px 0}.sidebar-open .sidebar{transform:translateX(0)}.mobile-overlay{position:fixed;z-index:25;inset:0;display:block;width:100%;height:100%;padding:0;border:0;background:rgba(18,15,45,.42);opacity:0;pointer-events:none;transition:opacity .22s}.sidebar-open .mobile-overlay{opacity:1;pointer-events:auto}.main{margin-left:0;padding:0 18px 22px}.topbar{min-height:76px;gap:10px;margin-right:-18px;margin-left:-18px;margin-bottom:20px;padding:12px 18px}.menu-toggle{display:grid}.topbar-user .user-copy{display:none}.panel{padding:18px}.page-hero{flex-direction:column}.resumen{grid-template-columns:1fr}.grid-general{grid-template-columns:1fr}.registro-card{padding:14px}.acciones{align-items:stretch}.acciones .boton,.acciones button{flex:1}}
        @media(max-width:560px){.main{padding-right:13px;padding-left:13px}.topbar{margin-right:-13px;margin-left:-13px;padding-right:13px;padding-left:13px}.panel{padding:15px}.page-title{font-size:20px}.page-hero h2{font-size:21px}.bottom-navigation{flex-direction:column}.bottom-navigation .boton{width:100%}.acciones{flex-direction:column}.acciones form,.acciones button,.acciones .boton{width:100%}.resumen{gap:9px}}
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
                <?= \csrfField() ?>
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
            <div class="page-hero">
                <div>
                    <h2><?= $esNacional ? 'Consolidación nacional' : 'Estadística Regional' ?></h2>
                    <p><?= $esNacional ? 'Revisa los registros importados de las regiones y documenta los valores finales nacionales.' : 'Completa los registros de institución y estado correspondientes a tu región.' ?></p>
                </div>
                <div class="hero-meta"><span class="estado <?= $estadoInforme === 'ENVIADO' ? 'enviado' : ($estadoInforme === 'BORRADOR' ? 'borrador' : '') ?>"><?= $escapar($estadoInforme) ?></span><span class="estado">Período: <?= $escapar($nombreMes) ?> <?= $escapar($anioPeriodo) ?></span></div>
            </div>

    <?php if ($mensaje !== null): ?>
        <div class="mensaje <?= $escapar($claseMensaje) ?>" role="status"><?= $escapar($mensaje) ?></div>
    <?php endif; ?>

    <?php if (!empty($mensajeLimite)): ?>
        <div class="mensaje error" role="alert"><?= $escapar($mensajeLimite) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2><?= $esNacional ? 'Consolidación nacional' : 'Información del informe' ?></h2>
        <p class="descripcion">
            <?php if ($esNacional): ?>
                Se mantienen separados los registros de institución/estado de cada región de origen. La columna calculada conserva los valores importados y los valores finales permiten documentar los ajustes realizados por la Coordinación Nacional.
            <?php else: ?>
                Registra un renglón por institución y estado. Completa las dos dimensiones de los 22 indicadores activos que aparecen agrupados por sección. Solo puedes seleccionar estados activos de tu región.
            <?php endif; ?>
        </p>
        <div class="resumen">
            <div class="dato"><span>Número de informe</span><strong>#<?= $idInformeVista ?></strong></div>
            <div class="dato"><span>Período</span><strong><?= $escapar($nombreMes) ?> <?= $escapar($anioPeriodo) ?></strong></div>
            <div class="dato"><span>Estado</span><strong><span class="estado <?= $estadoInforme === 'ENVIADO' ? 'enviado' : 'borrador' ?>"><?= $escapar($estadoInforme) ?></span></strong></div>
        </div>
        <?php if (!$esNacional): ?>
            <p class="descripcion">Región asignada: <strong><?= $escapar($informe['nombre_region_creador'] ?? 'Región no definida') ?></strong></p>
        <?php endif; ?>
    </section>

    <?php if ($esNacional): ?>
        <section class="panel">
            <h2>Informes regionales de origen</h2>
            <?php if ($relaciones === []): ?>
                <p class="vacio">Aún no hay informes regionales relacionados con este consolidado.</p>
            <?php else: ?>
                <p class="descripcion">Estos son los informes fuente que se importaron. Las relaciones se conservan para trazabilidad.</p>
                <ul class="relaciones">
                    <?php foreach ($relaciones as $relacion): ?>
                        <li>Informe regional #<?= (int) $relacion['id_informe_origen'] ?> — estado: <strong><?= $escapar($relacion['estado_informe'] ?? 'DESCONOCIDO') ?></strong> — relación: <?= $escapar($relacion['tipo_relacion']) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($puedeImportar): ?>
                <div class="instrucciones"><strong>Disponibilidad:</strong> <?= $escapar($disponibilidad['mensaje'] ?? 'Todos los informes regionales están listos.') ?></div>
                <form action="/informes/estadistica-regional/importar" method="POST" onsubmit="return confirm('¿Importar una sola vez todos los informes regionales enviados al consolidado nacional?');">
                    <?= \csrfField() ?>
                    <input type="hidden" name="id_informe" value="<?= $idInformeVista ?>">
                    <button type="submit" class="boton">Importar informes regionales enviados</button>
                </form>
            <?php elseif ($disponibilidad !== null && $registros === [] && $relaciones === []): ?>
                <div class="mensaje info"><?= $escapar($disponibilidad['mensaje'] ?? 'La importación no está disponible por ahora.') ?></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($registros === [] && (!$esNacional || !$puedeImportar)): ?>
        <section class="panel"><div class="vacio">Todavía no hay registros de institución/estado en este informe.</div></section>
    <?php endif; ?>

    <?php if (!$esNacional): ?>
        <section class="panel">
            <h2>Registros de institución y estado</h2>
            <p class="descripcion">Completa todos los valores de cada registro antes de guardar. Puedes agregar varios registros en el mismo informe. Para quitar uno antes del envío, marca “Eliminar este registro” y guarda los cambios.</p>
            <div class="instrucciones"><strong>Dimensiones:</strong> los indicadores 1–16 utilizan Capellán y Voluntario. Los indicadores 17–22 utilizan Dentro de las instalaciones y Fuera de las instalaciones, tal como está definido en el catálogo. Guarda primero los cambios y luego utiliza el botón de envío; el envío trabaja con los datos guardados en la base de datos.</div>

            <?php if ($editableActual): ?>
                <form id="form-regional" action="/informes/estadistica-regional/guardar" method="POST">
                    <?= \csrfField() ?>
                    <input type="hidden" name="id_informe" value="<?= $idInformeVista ?>">
                    <div id="contenedor-registros">
                        <?php foreach ($registros as $indice => $registro): ?>
                            <?php
                            $idRegistro = (int) $registro['id_registro'];
                            $detalles = $detallesPorRegistro[$idRegistro] ?? [];
                            ?>
                            <article class="registro-card" data-registro-card>
                                <h3>Registro <?= (int) $registro['numero'] ?> · <?= $escapar($registro['nombre_institucion']) ?></h3>
                                <input type="hidden" name="registros[<?= $indice ?>][id_registro]" value="<?= $idRegistro ?>">
                                <div class="grid-general" data-campos-registro>
                                    <div class="campo">
                                        <label for="estado_<?= $indice ?>">Estado</label>
                                        <select id="estado_<?= $indice ?>" name="registros[<?= $indice ?>][id_estado]" required>
                                            <option value="">Selecciona un estado</option>
                                            <?php foreach ($estados as $estado): ?>
                                                <option value="<?= (int) $estado['id_estado'] ?>" <?= (int) $estado['id_estado'] === (int) $registro['id_estado'] ? 'selected' : '' ?>><?= $escapar($estado['nombre_estado']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="campo">
                                        <label for="institucion_<?= $indice ?>">Nombre de la institución</label>
                                        <input type="text" id="institucion_<?= $indice ?>" name="registros[<?= $indice ?>][nombre_institucion]" maxlength="255" value="<?= $escapar($registro['nombre_institucion']) ?>" required>
                                    </div>
                                </div>
                                <label class="check-eliminar"><input type="checkbox" name="registros[<?= $indice ?>][eliminar]" value="1" data-delete-toggle> Eliminar este registro al guardar</label>
                                <?php foreach ($grupos as $seccion => $indicadoresGrupo): ?>
                                    <details class="seccion" open>
                                        <summary><?= $escapar($seccion) ?></summary>
                                        <div class="tabla-contenedor"><table>
                                            <thead><tr><th>Indicador</th><th><?= $escapar($indicadoresGrupo[0]['dimension_1']) ?></th><th><?= $escapar($indicadoresGrupo[0]['dimension_2']) ?></th></tr></thead>
                                            <tbody>
                                            <?php foreach ($indicadoresGrupo as $indicador): ?>
                                                <?php
                                                $idIndicador = (int) $indicador['id_indicador_2'];
                                                $detalle = $detalles[$idIndicador] ?? [];
                                                ?>
                                                <tr>
                                                    <td><strong><?= (int) $indicador['orden'] ?>.</strong> <?= $escapar($indicador['nombre']) ?></td>
                                                    <td><input class="campo-numero" type="number" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" name="registros[<?= $indice ?>][valores][<?= $idIndicador ?>][valor_1]" value="<?= $escapar($detalle['valor_1'] ?? '') ?>" required></td>
                                                    <td><input class="campo-numero" type="number" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" name="registros[<?= $indice ?>][valores][<?= $idIndicador ?>][valor_2]" value="<?= $escapar($detalle['valor_2'] ?? '') ?>" required></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table></div>
                                    </details>
                                <?php endforeach; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <template id="plantilla-registro">
                        <article class="registro-card" data-registro-card>
                            <h3>Nuevo registro</h3>
                            <div class="grid-general" data-campos-registro>
                                <div class="campo">
                                    <label for="estado___INDEX__">Estado</label>
                                    <select id="estado___INDEX__" name="registros[__INDEX__][id_estado]" required>
                                        <option value="">Selecciona un estado</option>
                                        <?php foreach ($estados as $estado): ?>
                                            <option value="<?= (int) $estado['id_estado'] ?>"><?= $escapar($estado['nombre_estado']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="campo">
                                    <label for="institucion___INDEX__">Nombre de la institución</label>
                                    <input type="text" id="institucion___INDEX__" name="registros[__INDEX__][nombre_institucion]" maxlength="255" required>
                                </div>
                            </div>
                            <button type="button" class="boton boton-secundario" data-quitar-nuevo>Quitar registro nuevo</button>
                            <?php foreach ($grupos as $seccion => $indicadoresGrupo): ?>
                                <details class="seccion" open>
                                    <summary><?= $escapar($seccion) ?></summary>
                                    <div class="tabla-contenedor"><table>
                                        <thead><tr><th>Indicador</th><th><?= $escapar($indicadoresGrupo[0]['dimension_1']) ?></th><th><?= $escapar($indicadoresGrupo[0]['dimension_2']) ?></th></tr></thead>
                                        <tbody>
                                        <?php foreach ($indicadoresGrupo as $indicador): ?>
                                            <?php $idIndicador = (int) $indicador['id_indicador_2']; ?>
                                            <tr>
                                                <td><strong><?= (int) $indicador['orden'] ?>.</strong> <?= $escapar($indicador['nombre']) ?></td>
                                                <td><input class="campo-numero" type="number" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" id="v1___INDEX___<?= $idIndicador ?>" name="registros[__INDEX__][valores][<?= $idIndicador ?>][valor_1]" required></td>
                                                <td><input class="campo-numero" type="number" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" id="v2___INDEX___<?= $idIndicador ?>" name="registros[__INDEX__][valores][<?= $idIndicador ?>][valor_2]" required></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table></div>
                                </details>
                            <?php endforeach; ?>
                        </article>
                    </template>

                    <div class="acciones">
                        <button type="button" class="boton boton-secundario" id="agregar-registro">+ Agregar institución/estado</button>
                        <button type="submit" class="boton">Guardar borrador</button>
                    </div>
                </form>

                <form action="/informes/estadistica-regional/enviar" method="POST" class="acciones" onsubmit="return confirm('¿Confirmas que el informe está completo y deseas enviarlo? Después del envío no podrás editarlo.');">
                    <?= \csrfField() ?>
                    <input type="hidden" name="id_informe" value="<?= $idInformeVista ?>">
                    <button type="submit" class="boton">Enviar informe regional</button>
                </form>
            <?php else: ?>
                <?php if ($registros === []): ?>
                    <div class="vacio">No hay registros guardados en este informe.</div>
                <?php else: ?>
                    <?php foreach ($registros as $registro): ?>
                        <?php $idRegistro = (int) $registro['id_registro']; $detalles = $detallesPorRegistro[$idRegistro] ?? []; ?>
                        <article class="registro-card">
                            <h3>Registro <?= (int) $registro['numero'] ?> · <?= $escapar($registro['nombre_institucion']) ?></h3>
                            <p class="descripcion">Estado: <strong><?= $escapar($registro['nombre_estado']) ?></strong></p>
                            <?php foreach ($grupos as $seccion => $indicadoresGrupo): ?>
                                <details class="seccion"><summary><?= $escapar($seccion) ?></summary><div class="tabla-contenedor"><table>
                                    <thead><tr><th>Indicador</th><th><?= $escapar($indicadoresGrupo[0]['dimension_1']) ?></th><th><?= $escapar($indicadoresGrupo[0]['dimension_2']) ?></th></tr></thead>
                                    <tbody><?php foreach ($indicadoresGrupo as $indicador): ?>
                                        <?php $d = $detalles[(int) $indicador['id_indicador_2']] ?? []; ?>
                                        <tr><td><?= (int) $indicador['orden'] ?>. <?= $escapar($indicador['nombre']) ?></td><td><?= $escapar($d['valor_1'] ?? '') ?></td><td><?= $escapar($d['valor_2'] ?? '') ?></td></tr>
                                    <?php endforeach; ?></tbody>
                                </table></div></details>
                            <?php endforeach; ?>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if (!$esNacional && $registros !== []): ?>
                    <?php $pdfRegionalDisponible = true; foreach ($registros as $registroPdf) { $idRegistroPdf = (int)($registroPdf['id_registro'] ?? 0); $detallesPdf = $detallesPorRegistro[$idRegistroPdf] ?? []; foreach ($catalogo as $indicadorPdf) { $detallePdf = $detallesPdf[(int)($indicadorPdf['id_indicador_2'] ?? 0)] ?? []; if (!is_numeric($detallePdf['valor_1'] ?? null) || !is_numeric($detallePdf['valor_2'] ?? null)) { $pdfRegionalDisponible = false; break 2; } } } ?>
                    <?php if ($pdfRegionalDisponible): ?>
                        <div class="acciones"><a class="boton" href="/informes/estadistica-regional/pdf?id=<?= $idInformeVista ?>">Generar PDF regional</a></div>
                    <?php else: ?>
                        <p class="mensaje info">Completa los valores de todos los indicadores antes de generar el PDF.</p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="panel">
            <h2>Revisión nacional de los registros importados</h2>
            <?php if ($pdfInforme2Disponible): ?>
                <div class="acciones">
                    <a class="boton" href="/informes/estadistica-regional/pdf?id=<?= $idInformeVista ?>">Generar PDF <?= $esNacional ? 'del consolidado nacional' : 'regional' ?></a>
                </div>
                <p class="descripcion">El PDF presenta las cinco secciones, mantiene cada indicador y sus dos dimensiones por separado, y agrega una fila de totales por columna usando <?= $esNacional ? 'los valores finales nacionales guardados' : 'los valores registrados por esta región' ?>.</p>
            <?php elseif ($registros !== []): ?>
                <p class="mensaje info"><?= $esNacional ? 'Para generar el PDF, completa y guarda primero los valores finales de todos los indicadores de cada institución.' : 'Para generar el PDF, completa primero los valores de todos los indicadores de cada institución.' ?></p>
            <?php endif; ?>
            <?php if ($registros === []): ?>
                <div class="vacio">Importa primero los informes regionales enviados para mostrar los registros y sus valores de referencia.</div>
            <?php else: ?>
                <p class="descripcion">Los valores fuente/calculados se muestran como referencia. Los campos finales son los únicos editables; no alteran los informes regionales originales.</p>
                <?php if ($puedeGuardarFinalesActual): ?>
                    <form action="/informes/estadistica-regional/guardar-finales" method="POST">
                        <?= \csrfField() ?>
                        <input type="hidden" name="id_informe" value="<?= $idInformeVista ?>">
                <?php endif; ?>
                <?php foreach ($registros as $registro): ?>
                    <?php $idRegistro = (int) $registro['id_registro']; $detalles = $detallesPorRegistro[$idRegistro] ?? []; ?>
                    <article class="registro-card">
                        <h3>Registro <?= (int) $registro['numero'] ?> · <?= $escapar($registro['nombre_institucion']) ?></h3>
                        <p class="descripcion">Estado: <strong><?= $escapar($registro['nombre_estado']) ?></strong> · Región: <strong><?= $escapar($registro['nombre_region']) ?></strong></p>
                        <?php foreach ($grupos as $seccion => $indicadoresGrupo): ?>
                            <details class="seccion" open><summary><?= $escapar($seccion) ?></summary><div class="tabla-contenedor"><table>
                                <thead><tr><th>Indicador</th><th><?= $escapar($indicadoresGrupo[0]['dimension_1']) ?> · cálculo</th><th><?= $escapar($indicadoresGrupo[0]['dimension_1']) ?> · final</th><th><?= $escapar($indicadoresGrupo[0]['dimension_2']) ?> · cálculo</th><th><?= $escapar($indicadoresGrupo[0]['dimension_2']) ?> · final</th><?php if ($puedeGuardarFinalesActual): ?><th>Motivo de modificación</th><?php endif; ?></tr></thead>
                                <tbody>
                                <?php foreach ($indicadoresGrupo as $indicador): ?>
                                    <?php
                                    $idIndicador = (int) $indicador['id_indicador_2'];
                                    $d = $detalles[$idIndicador] ?? [];
                                    $valor1Ref = $d['valor_1_calculado'] ?? $d['valor_1'] ?? '';
                                    $valor2Ref = $d['valor_2_calculado'] ?? $d['valor_2'] ?? '';
                                    $valor1Final = $d['valor_1_final'] ?? $valor1Ref;
                                    $valor2Final = $d['valor_2_final'] ?? $valor2Ref;
                                    $valor1Base = is_numeric($d['valor_1_final'] ?? null) ? $d['valor_1_final'] : $valor1Ref;
                                    $valor2Base = is_numeric($d['valor_2_final'] ?? null) ? $d['valor_2_final'] : $valor2Ref;
                                    ?>
                                    <tr>
                                        <td><strong><?= (int) $indicador['orden'] ?>.</strong> <?= $escapar($indicador['nombre']) ?></td>
                                        <td><span class="valor-ref"><?= $escapar($valor1Ref) ?></span></td>
                                        <td>
                                            <?php if ($puedeGuardarFinalesActual): ?>
                                                <input class="campo-numero" type="number" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" name="valores_finales[<?= $idRegistro ?>][<?= $idIndicador ?>][valor_1]" value="<?= $escapar($valor1Final) ?>" data-final-valor="1" data-baseline="<?= $escapar(number_format((float) $valor1Base, 2, '.', '')) ?>" required>
                                            <?php else: ?><span class="valor-ref"><?= $escapar($valor1Final) ?></span><?php endif; ?>
                                        </td>
                                        <td><span class="valor-ref"><?= $escapar($valor2Ref) ?></span></td>
                                        <td>
                                            <?php if ($puedeGuardarFinalesActual): ?>
                                                <input class="campo-numero" type="number" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" name="valores_finales[<?= $idRegistro ?>][<?= $idIndicador ?>][valor_2]" value="<?= $escapar($valor2Final) ?>" data-final-valor="2" data-baseline="<?= $escapar(number_format((float) $valor2Base, 2, '.', '')) ?>" required>
                                            <?php else: ?><span class="valor-ref"><?= $escapar($valor2Final) ?></span><?php endif; ?>
                                        </td>
                                        <?php if ($puedeGuardarFinalesActual): ?>
                                            <td>
                                                <textarea class="campo-motivo" name="motivos_modificacion[<?= $idRegistro ?>][<?= $idIndicador ?>]" rows="2" maxlength="500" data-motivo-modificacion placeholder="Explica el motivo si cambias alguno de los dos valores."></textarea>
                                                <small class="ayuda-motivo">Obligatorio únicamente cuando el valor sea diferente del calculado o del último valor guardado.</small>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table></div></details>
                        <?php endforeach; ?>
                    </article>
                <?php endforeach; ?>
                <?php if ($puedeGuardarFinalesActual): ?>
                    <div class="acciones"><button type="submit" class="boton">Guardar valores finales nacionales</button></div>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($puedeEnviarNacional): ?>
                <form action="/informes/estadistica-regional/enviar-nacional" method="POST" class="acciones" onsubmit="return confirm('¿Confirmas que revisaste los valores finales y deseas finalizar el informe nacional? No podrás modificarlo después del envío.');">
                    <?= \csrfField() ?>
                    <input type="hidden" name="id_informe" value="<?= $idInformeVista ?>">
                    <button type="submit" class="boton">Guardar revisión previamente y enviar informe nacional</button>
                </form>
                <p class="descripcion">Antes de enviarlo, pulsa “Guardar valores finales nacionales” para registrar los últimos cambios. El servidor verificará que todos los registros tengan los valores finales completos.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
            <nav class="bottom-navigation" aria-label="Navegación secundaria">
                <a class="boton boton-secundario" href="/informes/estadistica-regional">← Volver a informes de Estadística Regional</a>
                <a class="boton boton-secundario" href="/informes">Gestión general de informes</a>
                <a class="boton boton-secundario" href="/dashboard">Panel principal</a>
            </nav>
            <footer class="footer">Sistema de Informes Ministeriales</footer>
        </div>
    </main>
</div>
<script>
(function () {
    const app = document.getElementById('appShell');
    const toggle = document.getElementById('menuToggle');
    const overlay = document.getElementById('mobileOverlay');
    if (!app || !toggle || !overlay) return;
    function setOpen(open) {
        app.classList.toggle('sidebar-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.style.overflow = open ? 'hidden' : '';
    }
    toggle.addEventListener('click', function () {
        setOpen(!app.classList.contains('sidebar-open'));
    });
    overlay.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') setOpen(false);
    });
    window.addEventListener('resize', function () {
        if (window.innerWidth > 820) setOpen(false);
    });
})();
</script>
<?php if ($editableActual): ?>
<script>
(function () {
    const contenedor = document.getElementById('contenedor-registros');
    const plantilla = document.getElementById('plantilla-registro');
    const botonAgregar = document.getElementById('agregar-registro');
    if (!contenedor || !plantilla || !botonAgregar) return;

    let siguienteIndice = <?= count($registros) ?>;

    botonAgregar.addEventListener('click', function () {
        const html = plantilla.innerHTML.replaceAll('__INDEX__', String(siguienteIndice));
        const temporal = document.createElement('div');
        temporal.innerHTML = html.trim();
        const tarjeta = temporal.firstElementChild;
        contenedor.appendChild(tarjeta);
        siguienteIndice++;
    });

    contenedor.addEventListener('change', function (evento) {
        if (!evento.target.matches('[data-delete-toggle]')) return;
        const tarjeta = evento.target.closest('[data-registro-card]');
        if (!tarjeta) return;
        tarjeta.classList.toggle('eliminando', evento.target.checked);
        tarjeta.querySelectorAll('[data-campos-registro] input, [data-campos-registro] select, .seccion input').forEach(function (campo) {
            campo.disabled = evento.target.checked;
        });
        tarjeta.querySelectorAll('.seccion input').forEach(function (campo) {
            campo.required = !evento.target.checked;
        });
    });

    contenedor.addEventListener('click', function (evento) {
        const boton = evento.target.closest('[data-quitar-nuevo]');
        if (boton) {
            const tarjeta = boton.closest('[data-registro-card]');
            if (tarjeta && !tarjeta.querySelector('input[name$="[id_registro]"]')) {
                tarjeta.remove();
            }
        }
    });
})();
</script>
<?php endif; ?>
<?php if ($puedeGuardarFinalesActual): ?>
<script>
(function () {
    function normalizarNumero(valor) {
        if (valor === '' || !Number.isFinite(Number(valor))) return '';
        return Number(valor).toFixed(2);
    }

    function actualizarMotivo(fila) {
        const v1 = fila.querySelector('[data-final-valor="1"]');
        const v2 = fila.querySelector('[data-final-valor="2"]');
        const motivo = fila.querySelector('[data-motivo-modificacion]');
        if (!v1 || !v2 || !motivo) return;

        const cambio = normalizarNumero(v1.value) !== normalizarNumero(v1.dataset.baseline)
            || normalizarNumero(v2.value) !== normalizarNumero(v2.dataset.baseline);
        motivo.required = cambio;
        motivo.setAttribute('aria-required', cambio ? 'true' : 'false');
        motivo.placeholder = cambio
            ? 'Obligatorio: explica por qué corriges este indicador.'
            : 'Explica el motivo solo si cambias alguno de los valores.';
    }

    document.querySelectorAll('form[action="/informes/estadistica-regional/guardar-finales"] tr').forEach(function (fila) {
        fila.querySelectorAll('[data-final-valor]').forEach(function (campo) {
            campo.addEventListener('input', function () { actualizarMotivo(fila); });
            campo.addEventListener('change', function () { actualizarMotivo(fila); });
        });
        actualizarMotivo(fila);
    });
})();
</script>
<?php endif; ?>
</body>
</html>
