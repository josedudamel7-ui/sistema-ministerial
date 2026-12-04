<?php

declare(strict_types=1);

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

$estadoInforme = (string) (
    $informe['estado_informe'] ?? 'DESCONOCIDO'
);

$claseMensaje = match ($tipoMensaje ?? 'info') {
    'exito' => 'exito',
    'error' => 'error',
    default => 'info',
};

$idInformeVista = (int) $informe['id_informe'];

$nombreMes = $periodo !== null
    ? ($meses[$periodo->mes] ?? (string) $periodo->mes)
    : 'No disponible';

$anioPeriodo = $periodo !== null
    ? $periodo->anio
    : 'No disponible';

$esConsolidadoEstadal = $esConsolidadoEstadal ?? false;
$esConsolidadoRegional = $esConsolidadoRegional ?? false;
$esConsolidadoNacional = $esConsolidadoNacional ?? false;
$editableFinal = $editableFinal ?? false;
$editableFinalNacional = $editableFinalNacional ?? false;
$puedeEditarFinales = $puedeEditarFinales ?? false;
$puedeGuardarValores = $puedeGuardarValores ?? false;
$editable = $editable ?? false;

$nombreUsuarioVista = trim((string) ($_SESSION['nombre'] ?? '') . ' ' . (string) ($_SESSION['apellido'] ?? ''));
if ($nombreUsuarioVista === '') {
    $nombreUsuarioVista = (string) ($_SESSION['usuario_login'] ?? 'Usuario');
}
$rolUsuarioVista = (string) ($_SESSION['nombre_rol'] ?? 'Usuario');
$inicialesUsuarioVista = '';
foreach (preg_split('/\s+/', trim($nombreUsuarioVista)) ?: [] as $parteNombreVista) {
    if ($parteNombreVista !== '') {
        $inicialesUsuarioVista .= function_exists('mb_substr')
            ? mb_strtoupper(mb_substr($parteNombreVista, 0, 1, 'UTF-8'), 'UTF-8')
            : strtoupper(substr($parteNombreVista, 0, 1));
    }
    if (strlen($inicialesUsuarioVista) >= 2) { break; }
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

    <title>
        <?= $esConsolidadoNacional
            ? 'Consolidación nacional del Informe 1'
            : ($esConsolidadoEstadal
                ? 'Consolidación estadal del Informe 1'
                : 'Captura del Informe 1') ?>
    </title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{--fondo:#f3f5fb;--panel:#fff;--texto:#17213c;--suave:#68738c;--borde:#e1e6f0;--primario:#382080;--primario-oscuro:#25135c;--primario-claro:#eeeaff;--azul:#2a8bf2;--verde:#117a51;--dorado:#edc66c;--fuente:"Outfit",system-ui,-apple-system,"Segoe UI",sans-serif;--sombra:0 12px 35px rgba(26,23,72,.07)}
        *{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;min-height:100vh;background:var(--fondo);color:var(--texto);font:400 14px/1.55 var(--fuente)}button,input{font:inherit}a{color:var(--primario)}
        .sidebar{position:fixed;z-index:30;inset:0 auto 0 0;width:264px;display:flex;flex-direction:column;padding:25px 16px 18px;overflow-x:hidden;overflow-y:auto;overscroll-behavior-y:contain;-webkit-overflow-scrolling:touch;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.42) transparent;color:#fff;background:linear-gradient(180deg,#382080 0%,#302070 58%,#25135c 100%);border-radius:0 0 28px 0;box-shadow:10px 0 35px rgba(30,17,82,.10)}
        .sidebar>*{flex-shrink:0}.sidebar::-webkit-scrollbar{width:7px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,.34);border:2px solid transparent;border-radius:99px;background-clip:padding-box}.brand{display:flex;align-items:center;gap:12px;padding:0 11px 25px;border-bottom:1px solid rgba(255,255,255,.16)}.brand-mark{width:48px;height:48px;flex:0 0 48px;display:grid;place-items:center;overflow:hidden;border-radius:13px;background:#fff}.brand-mark img{width:100%;height:100%;object-fit:contain}.brand-name{margin:0;font-size:14px;font-weight:700;letter-spacing:.055em}.brand-subtitle{margin:4px 0 0;color:rgba(255,255,255,.72);font-size:11px;line-height:1.35}.nav-title{padding:24px 13px 9px;color:rgba(255,255,255,.56);font-size:10px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}.nav-menu{display:grid;gap:6px}.nav-link{display:flex;align-items:center;gap:13px;width:100%;min-height:47px;padding:11px 13px;border:0;border-radius:13px;background:transparent;color:rgba(255,255,255,.84);font:500 14px/1.25 var(--fuente);text-align:left;text-decoration:none;cursor:pointer;transition:background .18s,color .18s}.nav-link:hover{background:rgba(255,255,255,.10);color:#fff}.nav-link.active{color:var(--primario-oscuro);background:#fff;font-weight:600}.nav-icon{width:20px;height:20px;display:inline-grid;place-items:center;flex:0 0 20px}.nav-icon svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.75;stroke-linecap:round;stroke-linejoin:round}.sidebar-spacer{flex:1;min-height:25px}.sidebar-note{display:flex;gap:10px;align-items:flex-start;padding:13px 12px;border:1px solid rgba(255,255,255,.14);border-radius:14px;color:rgba(255,255,255,.76);font-size:11px;line-height:1.45}.sidebar-note strong{display:block;color:#fff;font-size:12px;margin-bottom:3px}.sidebar-footer{margin-top:14px;padding-top:13px;border-top:1px solid rgba(255,255,255,.16)}.logout-form{margin:0}.logout-button{color:rgba(255,255,255,.9)}
        .mobile-overlay{display:none}.main{min-height:100vh;margin-left:264px;padding:0 30px 35px}.topbar{position:sticky;top:0;z-index:15;display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:82px;margin:0 -30px 28px;padding:16px 30px;background:rgba(255,255,255,.94);border-bottom:1px solid rgba(225,230,240,.85);backdrop-filter:blur(14px)}.topbar-left{display:flex;align-items:center;gap:14px;min-width:0}.menu-toggle{display:none;width:40px;height:40px;place-items:center;border:1px solid var(--borde);border-radius:12px;background:#fff;color:var(--primario);cursor:pointer}.page-title{margin:0;font-size:clamp(20px,2vw,26px);line-height:1.2;font-weight:600;letter-spacing:-.035em}.page-kicker{display:block;margin-top:4px;color:var(--suave);font-size:12px}.topbar-user{display:flex;align-items:center;gap:10px}.avatar{display:grid;place-items:center;width:42px;height:42px;flex:0 0 42px;border:2px solid #fff;border-radius:50%;color:#fff;background:linear-gradient(145deg,#5d48b0,#2a8bf2);box-shadow:0 0 0 1px #e5e3f4;font-size:13px;font-weight:700}.user-mini-name{display:block;max-width:210px;overflow:hidden;color:var(--texto);font-size:13px;font-weight:600;text-overflow:ellipsis;white-space:nowrap}.user-mini-role{display:block;margin-top:1px;color:var(--suave);font-size:11px}
        .content{width:min(100%,1360px);margin:0 auto}.page-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:20px}.page-hero h2{margin:0;font-size:clamp(22px,2.3vw,29px);font-weight:600;letter-spacing:-.035em}.page-hero p{margin:5px 0 0;color:var(--suave);font-size:13px}.navegacion{margin-bottom:16px}.navegacion a{display:inline-flex;align-items:center;gap:7px;color:var(--primario);font-size:13px;font-weight:600;text-decoration:none}.navegacion a:hover{text-decoration:underline}
        .panel{min-width:0;padding:24px;margin-bottom:18px;border:1px solid var(--borde);border-radius:18px;background:var(--panel);box-shadow:0 5px 22px rgba(22,31,66,.025)}.panel h2{margin:0 0 8px;font-size:18px;font-weight:600;letter-spacing:-.02em}.descripcion{color:var(--suave);font-size:13px;line-height:1.65}.resumen{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:19px}.dato{min-width:0;padding:16px;border:1px solid var(--borde);border-radius:14px;background:#fafbfe}.dato span{display:block;margin-bottom:7px;color:var(--suave);font-size:12px}.dato strong{overflow-wrap:anywhere;font-size:14px}.estado{display:inline-flex;align-items:center;padding:6px 11px;border-radius:99px;background:#eeeaff;color:#51409a;font-size:11px;font-weight:700}.estado.editable{background:#e6f6ee;color:#117a51}.estado.solo-lectura{background:#fff4dc;color:#8c6513}
        .mensaje{padding:13px 16px;margin-bottom:18px;border:1px solid transparent;border-radius:13px;line-height:1.5;font-size:13px}.mensaje.exito{background:#e9f7ef;color:#176338;border-color:#ccebd8}.mensaje.error{background:#fff0f0;color:#922b2b;border-color:#f4d1d1}.mensaje.info{background:#f1efff;color:#51409a;border-color:#ded8ff}.instrucciones{padding:14px 16px;margin:16px 0;background:#f5f2ff;border:1px solid #e7e1ff;border-left:4px solid var(--primario);border-radius:12px;color:#514b70;font-size:13px;line-height:1.7}.tabla-contenedor{width:100%;overflow-x:auto;border:1px solid var(--borde);border-radius:13px}table{width:100%;min-width:680px;border-collapse:separate;border-spacing:0}th,td{padding:13px 12px;border-bottom:1px solid #edf0f6;text-align:left;vertical-align:middle}th{background:#f7f6fc;color:#514b70;font-size:12px;font-weight:600;white-space:nowrap}td{font-size:13px}tbody tr:last-child td{border-bottom:0}tbody tr:hover{background:#fbfaff}.columna-numero{width:55px;color:var(--suave);text-align:center}.columna-indicador{min-width:300px}.columna-valor{min-width:155px}.campo-numero{width:100%;min-width:115px;padding:10px 12px;border:1px solid #d9ddeb;border-radius:10px;background:#fff;color:var(--texto);font-size:14px;transition:border-color .18s,box-shadow .18s}.campo-numero:focus{outline:0;border-color:#8b7bd0;box-shadow:0 0 0 3px rgba(87,65,160,.12)}.campo-numero:disabled{background:#f4f5f9;color:#68738c;cursor:not-allowed}.valor-calculado{display:inline-flex;min-width:75px;padding:9px 11px;border:1px solid #e5e1f5;border-radius:9px;background:#f6f4ff;color:#45358c;font-weight:600;font-variant-numeric:tabular-nums}.acciones{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:20px}.boton{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:42px;padding:11px 17px;border:1px solid var(--primario);border-radius:11px;background:var(--primario);color:#fff;font:600 13px var(--fuente);text-decoration:none;cursor:pointer;transition:transform .16s,background .16s,box-shadow .16s}.boton:hover:not(:disabled){background:var(--primario-oscuro);box-shadow:0 7px 17px rgba(56,32,128,.16);transform:translateY(-1px)}.boton:disabled{background:#aab1c2;border-color:#aab1c2;cursor:not-allowed}.boton-secundario{border-color:var(--borde);background:#fff;color:var(--primario)}.boton-secundario:hover:not(:disabled){background:#f5f2ff;border-color:#d6cef4;color:var(--primario-oscuro)}.vacio{padding:17px;border:1px dashed #d8ddec;border-radius:12px;background:#fafbfe;color:var(--suave);line-height:1.6}.etiqueta-campo{display:block;margin-bottom:6px}footer{margin:28px 0 0;padding-top:16px;border-top:1px solid var(--borde);color:#8790a5;text-align:center;font-size:11px}
        @media(max-width:1120px){.main{margin-left:244px;padding-right:22px;padding-left:22px}.topbar{margin-right:-22px;margin-left:-22px;padding-right:22px;padding-left:22px}}
        @media(max-width:820px){.sidebar{width:275px;transform:translateX(-105%);transition:transform .22s ease;border-radius:0 22px 22px 0}.sidebar-open .sidebar{transform:translateX(0)}.mobile-overlay{position:fixed;z-index:25;inset:0;display:block;background:rgba(18,15,45,.42);opacity:0;pointer-events:none;transition:opacity .22s}.sidebar-open .mobile-overlay{opacity:1;pointer-events:auto}.main{margin-left:0;padding:0 18px 28px}.topbar{min-height:72px;gap:10px;margin-right:-18px;margin-left:-18px;margin-bottom:18px;padding:12px 18px}.menu-toggle{display:grid}.topbar-user .user-copy{display:none}.resumen{grid-template-columns:1fr}.panel{padding:18px}.page-hero{flex-direction:column}.acciones{align-items:stretch;flex-direction:column}.boton{text-align:center;width:100%}}
        @media(prefers-reduced-motion:reduce){*,*::before,*::after{scroll-behavior:auto!important;transition-duration:.01ms!important}}
    </style>
</head>

<body>
<div class="app">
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
            <a class="nav-link" href="/dashboard"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7"></path><path d="M5 9v11h14V9M9 20v-6h6v6"></path></svg></span><span>Inicio</span></a>
            <a class="nav-link" href="/dashboard#mi-informacion"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg></span><span>Mi información</span></a>
            <a class="nav-link active" href="/informes" aria-current="page"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"></path><path d="M14 2v6h6M8 13h8M8 17h8"></path></svg></span><span>Informes ministeriales</span></a>
        </nav>
        <div class="sidebar-spacer"></div>
        <div class="sidebar-note"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"></path><path d="m9 12 2 2 4-4"></path></svg></span><div><strong>Acceso seguro</strong>Tu sesión y tus permisos se gestionan de acuerdo con tu rol.</div></div>
        <div class="sidebar-footer"><form class="logout-form" action="/logout" method="POST"><?= \csrfField() ?><button class="nav-link logout-button" type="submit"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3"></path><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg></span><span>Cerrar sesión</span></button></form></div>
    </aside>
    <button class="mobile-overlay" id="mobileOverlay" type="button" aria-label="Cerrar menú"></button>
    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="sidebar"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"></path></svg></button>
                <div><h1 class="page-title">Informe 1 · Estadística ministerial</h1><span class="page-kicker">Sistema de Informes Ministeriales · Buenas Nuevas</span></div>
            </div>
            <div class="topbar-user"><div class="avatar" aria-hidden="true"><?= $escapar($inicialesUsuarioVista) ?></div><div class="user-copy"><span class="user-mini-name"><?= $escapar($nombreUsuarioVista) ?></span><span class="user-mini-role"><?= $escapar($rolUsuarioVista) ?></span></div></div>
        </header>
        <div class="content">
            <div class="page-hero"><div><h2>Informe Mensual del Ministerio del Equipo</h2><p>Registra, consulta y gestiona los indicadores correspondientes al período seleccionado.</p></div><a class="boton" href="/informes/detalle/pdf?id=<?= $idInformeVista ?>" target="_blank" rel="noopener noreferrer">Ver PDF</a></div>
        <nav class="navegacion"><a href="/informes">← Volver a informes</a></nav>

        <?php if (!empty($mensaje)): ?>
            <div class="mensaje <?= $escapar($claseMensaje) ?>" role="status">
                <?= $escapar($mensaje) ?>
            </div>
        <?php endif; ?>

        <section class="panel">
            <h2>
                <?= $esConsolidadoNacional
                    ? 'Consolidación nacional'
                    : ($esConsolidadoEstadal
                        ? 'Consolidación estadal'
                        : ($esConsolidadoRegional
                            ? 'Consolidación regional'
                            : 'Captura de indicadores')) ?>
            </h2>

            <p class="descripcion">
                <?= $esConsolidadoNacional
                    ? 'Consulta los acumulados calculados de todas las coordinaciones regionales que ya fueron revisadas. Los valores consolidados son definitivos en este nivel y no se pueden editar.'
                    : ($esConsolidadoEstadal
                        ? 'Consulta y ajusta los valores finales del consolidado estadal. Los valores calculados se conservan como referencia.'
                        : ($esConsolidadoRegional
                            ? 'Revisa los valores consolidados de las coordinaciones estadales y los tres indicadores propios de la coordinación regional.'
                            : 'Registra y consulta los valores correspondientes a los indicadores de tu informe.')) ?>
            </p>

            <div class="resumen">

                <div class="dato">
                    <span>Identificador del informe</span>
                    <strong>#<?= $idInformeVista ?></strong>
                </div>
                <div class="dato">
                    <span>País / Equipo</span>
                    <strong><?= $escapar($informe['pais_equipo'] ?? 'No especificado') ?></strong>
                </div>

                <div class="dato">
                    <span>Período</span>
                    <strong>
                        <?= $escapar($nombreMes) ?>
                        <?= $escapar($anioPeriodo) ?>
                    </strong>
                </div>

                <div class="dato">
                    <span>Estado del informe</span>
                    <strong>
                        <span class="estado <?= ($esConsolidadoNacional || !$puedeGuardarValores)
                            ? 'solo-lectura'
                            : 'editable' ?>">
                            <?= $escapar($estadoInforme) ?>
                        </span>
                    </strong>
                </div>

            </div>
        </section>

        <section class="panel">

            <h2>
                <?= $esConsolidadoNacional
                    ? 'Indicadores consolidados a nivel nacional'
                    : ($esConsolidadoEstadal
                        ? 'Indicadores consolidados de Lara'
                        : ($esConsolidadoRegional
                            ? 'Indicadores consolidados y regionales'
                            : 'Indicadores del informe')) ?>
            </h2>

            <?php if ($esConsolidadoNacional): ?>

                <p class="descripcion">
                    Los valores mostrados son la suma de los informes regionales ya revisados. La Coordinación Nacional consulta estos acumulados, sin editar ni reemplazar los resultados calculados.
                </p>

                <div class="instrucciones">
                    <strong>Importante:</strong>
                    los 22 indicadores son de solo lectura. Para corregir un dato, debe hacerse en la revisión del informe regional de origen y regenerarse la consolidación nacional.
                </div>

            <?php elseif ($esConsolidadoEstadal): ?>

                <p class="descripcion">
                    Los valores calculados son la suma de los informes de tus
                    subcoordinadores, ya revisados por ti. Los valores finales de esta
                    pantalla son de solo lectura: para corregir un dato, hazlo en la
                    revisión del informe del subcoordinador correspondiente y vuelve a
                    generar el consolidado.
                    <a href="/informes/revision-informe-1?id_periodo=<?= (int) $informe['id_periodo'] ?>">Ver la revisión de los informes de subcoordinadores</a>.
                </p>

                <div class="instrucciones">
                    <strong>Importante:</strong>
                    las columnas calculadas y finales son de solo lectura. Los valores
                    finales son iguales a los calculados y se envían junto con el consolidado.
                </div>

            <?php elseif ($esConsolidadoRegional): ?>

                <p class="descripcion">
                    Los indicadores 1–19 son la suma de los informes estadales que ya revisaste.
                    Se muestran en modo de solo lectura y no se pueden ajustar desde este consolidado.
                    Si un valor requiere corrección, vuelve a la revisión del estado de origen y regenera
                    la consolidación. Solo puedes editar los tres indicadores propios de la Coordinación
                    Regional (20–22).
                    <a href="/informes/revision-informe-1-regional?id_periodo=<?= (int) $informe['id_periodo'] ?>">Revisar informes estadales</a>.
                </p>

                <div class="instrucciones">
                    <strong>Importante:</strong>
                    los primeros 19 indicadores se calculan a partir de los valores revisados de los estados.
                    En esta pantalla únicamente se guardan los valores propios de los indicadores 20–22.
                </div>

            <?php else: ?>

                <p class="descripcion">
                    Introduce los valores correspondientes a cada indicador en
                    las columnas Capellán y Voluntario. Los valores previamente
                    guardados aparecerán en sus respectivos campos.
                </p>

                <div class="instrucciones">
                    <strong>Importante:</strong>
                    registra los valores correspondientes al período informado.
                    Si no hubo actividad para un indicador durante el período,
                    registra 0. No dejes campos vacíos al guardar.
                </div>

            <?php endif; ?>

            <?php if ($indicadores === []): ?>

                <div class="vacio" role="status">
                    No se encontraron indicadores activos autorizados para
                    tu nivel de captura. Verifica la configuración de los
                    indicadores con el administrador.
                </div>

            <?php else: ?>

                <form action="<?= $esConsolidadoNacional
                    ? '/informes/detalle/enviar-nacional'
                    : ($esConsolidadoEstadal
                        ? '/informes/detalle/guardar-finales'
                        : ($esConsolidadoRegional
                            ? '/informes/detalle/guardar-regional'
                            : '/informes/detalle/guardar')) ?>" method="POST">

                    <?= \csrfField() ?>

                    <input type="hidden" name="id_informe" value="<?= $idInformeVista ?>">

                    <div class="tabla-contenedor">

                        <table>

                            <thead>
                                <tr>
                                    <th class="columna-numero">N.º</th>
                                    <th class="columna-indicador">Indicador</th>

                                    <?php if ($esConsolidadoEstadal): ?>

                                        <th class="columna-valor">Capellán calculado</th>
                                        <th class="columna-valor">Voluntario calculado</th>
                                        <th class="columna-valor">Capellán final</th>
                                        <th class="columna-valor">Voluntario final</th>

                                    <?php elseif ($esConsolidadoNacional): ?>

                                        <th class="columna-valor">Valor 1 calculado</th>
                                        <th class="columna-valor">Valor 2 calculado</th>

                                    <?php elseif ($esConsolidadoRegional): ?>

                                        <th class="columna-valor">Valor 1 calculado</th>
                                        <th class="columna-valor">Valor 2 calculado</th>
                                        <th class="columna-valor">Valor 1 regional (20–22)</th>
                                        <th class="columna-valor">Valor 2 regional (20–22)</th>

                                    <?php else: ?>

                                        <th class="columna-valor">Capellán</th>
                                        <th class="columna-valor">Voluntario</th>

                                    <?php endif; ?>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($indicadores as $indice => $indicador): ?>

                                    <?php
                                    $idIndicador = (int) $indicador['id_indicador'];

                                    $valores = $valoresGuardados[$idIndicador] ?? [];

                                    $valorCapellan = $valores['capellan'] ?? '';
                                    $valorVoluntario = $valores['voluntario'] ?? '';

                                    $valorCapellanCalculado =
                                        $valores['capellan_calculado'] ?? '';

                                    $valorVoluntarioCalculado =
                                        $valores['voluntario_calculado'] ?? '';

                                    $valorCapellanFinal =
                                        $valores['capellan_final']
                                        ?? $valorCapellanCalculado;

                                    $valorVoluntarioFinal =
                                        $valores['voluntario_final']
                                        ?? $valorVoluntarioCalculado;

                                    $idCampoCapellan =
                                        'capellan_' . $idIndicador;

                                    $idCampoVoluntario =
                                        'voluntario_' . $idIndicador;
                                    ?>

                                    <tr>

                                        <td class="columna-numero">
                                            <?= $indice + 1 ?>
                                        </td>

                                        <td class="columna-indicador">
                                            <?= $escapar($indicador['nombre'] ?? '') ?>
                                        </td>
                                        <?php $esIndicadorHeredado = strtoupper(trim((string) ($indicador['nivel_desde'] ?? ''))) === 'SUBCOORDINADOR'; $esMovilizacionComunitaria = $idIndicador >= 17 && $idIndicador <= 22; $etiquetaValor1 = $esMovilizacionComunitaria ? 'Dentro de la instalación' : 'Capellán'; $etiquetaValor2 = $esMovilizacionComunitaria ? 'Exterior de la instalación' : 'Voluntario'; ?>

                                        <?php if ($esConsolidadoEstadal): ?>

                                            <td>
                                                <output class="valor-calculado">
                                                    <?= $escapar($valorCapellanCalculado) ?>
                                                </output>
                                            </td>

                                            <td>
                                                <output class="valor-calculado">
                                                    <?= $escapar($valorVoluntarioCalculado) ?>
                                                </output>
                                            </td>

                                            <td>
                                                <label for="<?= $escapar($idCampoCapellan) ?>" class="descripcion">
                                                    <?= $esMovilizacionComunitaria ? 'Dentro de la instalación (final)' : 'Capellán final' ?>
                                                </label>

                                                <input type="number" class="campo-numero" id="<?= $escapar($idCampoCapellan) ?>"
                                                    name="valores_finales[<?= $idIndicador ?>][capellan]"
                                                    value="<?= $escapar($valorCapellanFinal) ?>" min="0" max="9999999999999.99"
                                                    step="0.01" inputmode="decimal" required <?= $puedeEditarFinales ? 'readonly' : 'disabled' ?>>
                                            </td>

                                            <td>
                                                <label for="<?= $escapar($idCampoVoluntario) ?>" class="descripcion">
                                                    <?= $esMovilizacionComunitaria ? 'Exterior de la instalación (final)' : 'Voluntario final' ?>
                                                </label>

                                                <input type="number" class="campo-numero" id="<?= $escapar($idCampoVoluntario) ?>"
                                                    name="valores_finales[<?= $idIndicador ?>][voluntario]"
                                                    value="<?= $escapar($valorVoluntarioFinal) ?>" min="0" max="9999999999999.99"
                                                    step="0.01" inputmode="decimal" required <?= $puedeGuardarValores ? 'readonly' : 'disabled' ?>>
                                            </td>

                                        <?php elseif ($esConsolidadoNacional): ?>

                                            <td>
                                                <span class="descripcion etiqueta-campo"><?= $escapar($etiquetaValor1) ?></span>
                                                <output class="valor-calculado"><?= $escapar($valorCapellanCalculado) ?></output>
                                            </td>

                                            <td>
                                                <span class="descripcion etiqueta-campo"><?= $escapar($etiquetaValor2) ?></span>
                                                <output class="valor-calculado"><?= $escapar($valorVoluntarioCalculado) ?></output>
                                            </td>

                                        <?php elseif ($esConsolidadoRegional): ?>

                                            <td>
                                                <?php if ($esIndicadorHeredado): ?>
                                                    <span class="descripcion etiqueta-campo"><?= $escapar($etiquetaValor1) ?> · suma de valores revisados</span>
                                                    <output class="valor-calculado"><?= $escapar($valorCapellanCalculado) ?></output>
                                                <?php else: ?>
                                                    <output class="valor-calculado">—</output>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <?php if ($esIndicadorHeredado): ?>
                                                    <span class="descripcion etiqueta-campo"><?= $escapar($etiquetaValor2) ?> · suma de valores revisados</span>
                                                    <output class="valor-calculado"><?= $escapar($valorVoluntarioCalculado) ?></output>
                                                <?php else: ?>
                                                    <output class="valor-calculado">—</output>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <?php if ($esIndicadorHeredado): ?>
                                                    <span class="descripcion">No editable · el total se muestra en las columnas calculadas.</span>
                                                <?php else: ?>
                                                    <label for="<?= $escapar($idCampoCapellan) ?>" class="descripcion">
                                                        <?= $escapar($etiquetaValor1) ?>
                                                    </label>
                                                    <input type="number" class="campo-numero" id="<?= $escapar($idCampoCapellan) ?>"
                                                        name="valores[<?= $idIndicador ?>][capellan]"
                                                        value="<?= $escapar($valorCapellan) ?>" min="0" max="9999999999999.99"
                                                        step="0.01" inputmode="decimal" required <?= $editable ? '' : 'disabled' ?>>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <?php if ($esIndicadorHeredado): ?>
                                                    <span class="descripcion">No editable · el total se muestra en las columnas calculadas.</span>
                                                <?php else: ?>
                                                    <label for="<?= $escapar($idCampoVoluntario) ?>" class="descripcion">
                                                        <?= $escapar($etiquetaValor2) ?>
                                                    </label>
                                                    <input type="number" class="campo-numero" id="<?= $escapar($idCampoVoluntario) ?>"
                                                        name="valores[<?= $idIndicador ?>][voluntario]"
                                                        value="<?= $escapar($valorVoluntario) ?>" min="0" max="9999999999999.99"
                                                        step="0.01" inputmode="decimal" required <?= $editable ? '' : 'disabled' ?>>
                                                <?php endif; ?>
                                            </td>

                                        <?php else: ?>

                                            <td>
                                                <label for="<?= $escapar($idCampoCapellan) ?>" class="descripcion">
                                                    <?= $escapar($etiquetaValor1) ?>
                                                </label>

                                                <input type="number" class="campo-numero" id="<?= $escapar($idCampoCapellan) ?>"
                                                    name="valores[<?= $idIndicador ?>][capellan]"
                                                    value="<?= $escapar($valorCapellan) ?>" min="0" max="9999999999999.99"
                                                    step="0.01" inputmode="decimal" required <?= $editable ? '' : 'disabled' ?>>
                                            </td>

                                            <td>
                                                <label for="<?= $escapar($idCampoVoluntario) ?>" class="descripcion">
                                                    <?= $escapar($etiquetaValor2) ?>
                                                </label>

                                                <input type="number" class="campo-numero" id="<?= $escapar($idCampoVoluntario) ?>"
                                                    name="valores[<?= $idIndicador ?>][voluntario]"
                                                    value="<?= $escapar($valorVoluntario) ?>" min="0" max="9999999999999.99"
                                                    step="0.01" inputmode="decimal" required <?= $editable ? '' : 'disabled' ?>>
                                            </td>

                                        <?php endif; ?>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="acciones">

                        <?php if ($esConsolidadoNacional): ?>

                            <?php if ($puedeGuardarValores && $editableFinalNacional): ?>
                                <button type="submit" class="boton boton-secundario"
                                    onclick="return confirm('¿Confirmas que deseas enviar la consolidación nacional con los acumulados calculados? Los valores no se modifican en este nivel.');">
                                    Enviar consolidación nacional
                                </button>
                            <?php else: ?>
                                <button type="button" class="boton" disabled>
                                    Consolidación nacional de solo lectura
                                </button>
                            <?php endif; ?>

                        <?php elseif ($puedeGuardarValores): ?>

                            <button type="submit" class="boton">
                                <?= $esConsolidadoEstadal
                                    ? 'Guardar valores finales'
                                    : ($esConsolidadoRegional
                                        ? 'Guardar indicadores regionales (20–22)'
                                        : 'Guardar indicadores') ?>
                            </button>

                            <?php if ($esConsolidadoEstadal && $editableFinal): ?>
                                <button type="submit" class="boton boton-secundario" formaction="/informes/detalle/enviar-estadal"
                                    formmethod="POST" onclick="return confirm(
                                        '¿Confirmas que deseas guardar los valores finales y enviar el consolidado estadal? Después del envío no podrás editarlo.'
                                    );">
                                    Guardar y enviar consolidado
                                </button>
                            <?php endif; ?>

                            <?php if ($esConsolidadoRegional && $editable): ?>
                                <button type="submit" class="boton boton-secundario" formaction="/informes/detalle/enviar-regional"
                                    formmethod="POST" onclick="return confirm(
                                        '¿Confirmas que deseas guardar y enviar el consolidado regional? Después del envío no podrás editarlo.'
                                    );">
                                    Guardar y enviar consolidado regional
                                </button>
                            <?php endif; ?>

                            <?php if (
                                !$esConsolidadoEstadal
                                && !$esConsolidadoRegional
                                && isset($asignacion)
                                && $asignacion->idRol === 5
                                && $editable
                            ): ?>
                                <button type="submit" class="boton boton-secundario" formaction="/informes/detalle/enviar"
                                    formmethod="POST" onclick="return confirm(
                                        '¿Confirmas que los datos son correctos y deseas enviar el informe? Después del envío no podrás editarlo.'
                                    );">
                                    Enviar informe
                                </button>
                            <?php endif; ?>

                        <?php else: ?>

                            <button type="button" class="boton" disabled>
                                Edición no disponible
                            </button>

                        <?php endif; ?>

                        <a href="/informes" class="boton boton-secundario">
                            Volver a informes
                        </a>

                    </div>

                    <?php if (!$puedeGuardarValores): ?>

                        <p class="descripcion">
                            Este informe no está disponible para edición.
                            Puede encontrarse enviado o pertenecer a un período
                            que ya no está abierto.
                        </p>

                    <?php endif; ?>

                </form>

            <?php endif; ?>

        </section>

        <footer>Sistema de Informes Ministeriales · Buenas Nuevas</footer>
        </div>
    </main>
</div>
<script>
(() => {
    const toggle = document.getElementById('menuToggle');
    const overlay = document.getElementById('mobileOverlay');
    const closeMenu = () => { document.body.classList.remove('sidebar-open'); toggle?.setAttribute('aria-expanded', 'false'); };
    toggle?.addEventListener('click', () => {
        const open = document.body.classList.toggle('sidebar-open');
        toggle.setAttribute('aria-expanded', String(open));
    });
    overlay?.addEventListener('click', closeMenu);
    document.querySelectorAll('.sidebar a').forEach(link => link.addEventListener('click', closeMenu));
})();
</script>
</body>
</html>