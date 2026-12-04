<?php

declare(strict_types=1);

// Datos de presentación: no alteran la consulta ni las reglas de revisión.
$nombreUsuarioVista = trim(
    (string) ($_SESSION['nombre'] ?? '') . ' ' . (string) ($_SESSION['apellido'] ?? '')
);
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

$claseMensaje = match ($tipoMensaje ?? 'info') {
    'exito' => 'exito',
    'error' => 'error',
    default => 'info',
};

$etiquetasRevision = [
    'SIN_INICIAR' => 'Sin iniciar',
    'EN_REVISION' => 'En revisión',
    'REVISADO' => 'Revisado',
];
$claveEstadoRevision = strtolower((string) ($estadoRevision ?? 'SIN_INICIAR'));
$etiquetaEstado = $etiquetasRevision[(string) ($estadoRevision ?? 'SIN_INICIAR')]
    ?? (string) ($estadoRevision ?? 'Sin iniciar');
$idOrigen = (int) $fuente['id_informe'];
$urlLista = '/informes/revision-informe-1?id_periodo=' . (int) $fuente['id_periodo'];

// Los valores que llegan del servicio ya están normalizados a dos decimales.
// Esta función permite compararlos como cadenas decimales sin errores de flotantes.
$normalizarValorComparacion = static function (mixed $valor): string {
    $texto = str_replace(',', '.', trim((string) ($valor ?? '')));
    if ($texto === '') {
        return '';
    }
    if (!preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $texto, $coincidencias)) {
        return $texto;
    }
    $entero = ltrim($coincidencias[1], '0');
    if ($entero === '') {
        $entero = '0';
    }
    $decimal = str_pad($coincidencias[2] ?? '', 2, '0');
    return $entero . '.' . $decimal;
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#382080">
    <title>Revisión del Informe 1 | Sistema de Informes Ministeriales</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{
            --fondo:#f3f5fb;--panel:#fff;--texto:#17213c;--suave:#68738c;--borde:#e1e6f0;
            --primario:#382080;--primario-oscuro:#25135c;--primario-claro:#eeeaff;
            --verde:#117a51;--dorado:#9a6a08;--dorado-fondo:#fff7e3;--dorado-borde:#e9c66e;
            --fuente:"Outfit",system-ui,-apple-system,"Segoe UI",sans-serif;
            --sombra:0 12px 35px rgba(26,23,72,.07)
        }
        *{box-sizing:border-box}
        html{scroll-behavior:smooth}
        body{margin:0;min-height:100vh;background:var(--fondo);color:var(--texto);font:400 14px/1.55 var(--fuente)}
        a{color:var(--primario)}button,input{font:inherit}
        .sidebar{position:fixed;z-index:30;inset:0 auto 0 0;width:264px;display:flex;flex-direction:column;padding:25px 16px 18px;overflow-x:hidden;overflow-y:auto;overscroll-behavior-y:contain;-webkit-overflow-scrolling:touch;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.42) transparent;color:#fff;background:linear-gradient(180deg,#382080 0%,#302070 58%,#25135c 100%);border-radius:0 0 28px 0;box-shadow:10px 0 35px rgba(30,17,82,.10)}
        .sidebar>*{flex-shrink:0}.sidebar::-webkit-scrollbar{width:7px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,.34);border:2px solid transparent;border-radius:99px;background-clip:padding-box}
        .brand{display:flex;align-items:center;gap:12px;padding:0 11px 25px;border-bottom:1px solid rgba(255,255,255,.16)}.brand-mark{width:48px;height:48px;flex:0 0 48px;display:grid;place-items:center;overflow:hidden;border-radius:13px;background:#fff}.brand-mark img{width:100%;height:100%;object-fit:contain}.brand-name{margin:0;font-size:14px;font-weight:700;letter-spacing:.055em}.brand-subtitle{margin:4px 0 0;color:rgba(255,255,255,.72);font-size:11px;line-height:1.35}
        .nav-title{padding:24px 13px 9px;color:rgba(255,255,255,.56);font-size:10px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}.nav-menu{display:grid;gap:6px}.nav-link{display:flex;align-items:center;gap:13px;width:100%;min-height:47px;padding:11px 13px;border:0;border-radius:13px;background:transparent;color:rgba(255,255,255,.84);font:500 14px/1.25 var(--fuente);text-align:left;text-decoration:none;cursor:pointer;transition:background .18s,color .18s}.nav-link:hover{background:rgba(255,255,255,.10);color:#fff}.nav-link.active{color:var(--primario-oscuro);background:#fff;font-weight:600}.nav-icon{width:20px;height:20px;display:inline-grid;place-items:center;flex:0 0 20px}.nav-icon svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.75;stroke-linecap:round;stroke-linejoin:round}
        .sidebar-spacer{flex:1;min-height:25px}.sidebar-note{display:flex;gap:10px;align-items:flex-start;padding:13px 12px;border:1px solid rgba(255,255,255,.14);border-radius:14px;color:rgba(255,255,255,.76);font-size:11px;line-height:1.45}.sidebar-note strong{display:block;color:#fff;font-size:12px;margin-bottom:3px}.sidebar-footer{margin-top:14px;padding-top:13px;border-top:1px solid rgba(255,255,255,.16)}.logout-form{margin:0}.logout-button{color:rgba(255,255,255,.9)}
        .mobile-overlay{display:none}.main{min-height:100vh;margin-left:264px;padding:0 30px 35px}.topbar{position:sticky;top:0;z-index:15;display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:82px;margin:0 -30px 28px;padding:16px 30px;background:rgba(255,255,255,.94);border-bottom:1px solid rgba(225,230,240,.85);backdrop-filter:blur(14px)}.topbar-left{display:flex;align-items:center;gap:14px;min-width:0}.menu-toggle{display:none;width:40px;height:40px;place-items:center;border:1px solid var(--borde);border-radius:12px;background:#fff;color:var(--primario);cursor:pointer}.page-title{margin:0;font-size:clamp(20px,2vw,26px);line-height:1.2;font-weight:600;letter-spacing:-.035em}.page-kicker{display:block;margin-top:4px;color:var(--suave);font-size:12px}.topbar-user{display:flex;align-items:center;gap:10px}.avatar{display:grid;place-items:center;width:42px;height:42px;flex:0 0 42px;border:2px solid #fff;border-radius:50%;color:#fff;background:linear-gradient(145deg,#5d48b0,#2a8bf2);box-shadow:0 0 0 1px #e5e3f4;font-size:13px;font-weight:700}.user-mini-name{display:block;max-width:210px;overflow:hidden;color:var(--texto);font-size:13px;font-weight:600;text-overflow:ellipsis;white-space:nowrap}.user-mini-role{display:block;margin-top:1px;color:var(--suave);font-size:11px}
        .content{width:min(100%,1360px);margin:0 auto}.page-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:20px}.page-hero h2{margin:0;font-size:clamp(22px,2.3vw,29px);font-weight:600;letter-spacing:-.035em}.page-hero p{margin:5px 0 0;color:var(--suave);font-size:13px}
        .panel{min-width:0;padding:24px;margin-bottom:18px;border:1px solid var(--borde);border-radius:18px;background:var(--panel);box-shadow:0 5px 22px rgba(22,31,66,.025)}.panel h2{margin:0 0 8px;font-size:18px;font-weight:600;letter-spacing:-.02em}.descripcion{color:var(--suave);font-size:13px;line-height:1.65}
        .mensaje{padding:13px 16px;margin-bottom:18px;border:1px solid transparent;border-radius:13px;line-height:1.5;font-size:13px}.mensaje.exito{background:#e9f7ef;color:#176338;border-color:#ccebd8}.mensaje.error{background:#fff0f0;color:#922b2b;border-color:#f4d1d1}.mensaje.info{background:#f1efff;color:#51409a;border-color:#ded8ff}
        .ficha{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-top:18px}.ficha-item{min-width:0;padding:15px;border:1px solid var(--borde);border-radius:14px;background:#fafbfe}.ficha-item>span{display:block;margin-bottom:6px;color:var(--suave);font-size:11px}.ficha-item strong{display:block;overflow-wrap:anywhere;color:var(--texto);font-size:13px;font-weight:600}.estado{display:inline-flex;align-items:center;padding:6px 11px;border-radius:99px;background:#eeeaff;color:#51409a;font-size:11px;font-weight:700}.estado.revisado{background:#e6f6ee;color:#117a51}.estado.en_revision{background:#fff4dc;color:#8c6513}.estado.sin_iniciar{background:#eceff3;color:#5a6577}
        .bloqueo{display:flex;align-items:flex-start;gap:10px;padding:13px 15px;margin-top:17px;border:1px solid #eadfbf;border-radius:12px;background:#fff9e9;color:#74551b;font-size:13px;line-height:1.55}.bloqueo strong{display:block;margin-bottom:2px}.instrucciones{padding:14px 16px;margin:16px 0;background:#f5f2ff;border:1px solid #e7e1ff;border-left:4px solid var(--primario);border-radius:12px;color:#514b70;font-size:13px;line-height:1.7}
        .legend{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin:14px 0 16px;padding:11px 13px;border:1px solid #f0dfb2;border-radius:11px;background:#fffbef;color:#755618;font-size:12px}.legend-mark{width:12px;height:12px;border:2px solid #d5a33c;border-radius:4px;background:#fff2cc;flex:0 0 12px}
        .tabla-contenedor{width:100%;overflow-x:auto;border:1px solid var(--borde);border-radius:13px}table{width:100%;min-width:1080px;border-collapse:separate;border-spacing:0}th,td{padding:13px 12px;border-bottom:1px solid #edf0f6;text-align:left;vertical-align:middle}th{background:#f7f6fc;color:#514b70;font-size:12px;font-weight:600;white-space:nowrap}td{font-size:13px}tbody tr:last-child td{border-bottom:0}tbody tr:hover{background:#fbfaff}.fila-indicador.cambiado td{background:#fffdf7}.columna-numero{width:55px;color:var(--suave);text-align:center}.columna-indicador{min-width:245px}.columna-valor{min-width:150px}.valor-original{font-variant-numeric:tabular-nums;color:#59647b;font-weight:500}.etiqueta-campo{display:block;margin-bottom:6px;color:var(--suave);font-size:11px;line-height:1.25}
        .campo-numero{width:100%;min-width:115px;padding:10px 11px;border:1px solid #d9ddeb;border-radius:10px;background:#fff;color:var(--texto);font-size:13px;text-align:right;font-variant-numeric:tabular-nums;transition:border-color .18s,box-shadow .18s,background .18s}.campo-numero:focus{outline:0;border-color:#8b7bd0;box-shadow:0 0 0 3px rgba(87,65,160,.12)}.campo-numero:disabled{background:#f4f5f9;color:#68738c;cursor:not-allowed}.campo-numero.valor-modificado{border:2px solid var(--dorado-borde);background:var(--dorado-fondo);color:#684700;font-weight:700;box-shadow:inset 0 0 0 1px rgba(214,163,44,.08)}.celda-modificada{background:#fff8e5!important}.celda-modificada .etiqueta-campo{color:#8a681c;font-weight:600}.campo-revisado-wrap{display:flex;flex-direction:column;align-items:flex-start;gap:6px}.etiqueta-cambio{display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border:1px solid #ead18f;border-radius:99px;background:#fff2cc;color:#79580e;font-size:10px;font-weight:700;white-space:nowrap}.etiqueta-cambio[hidden]{display:none}
        .acciones{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:20px}.acciones form{margin:0}.boton{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:42px;padding:11px 17px;border:1px solid var(--primario);border-radius:11px;background:var(--primario);color:#fff;font:600 13px var(--fuente);text-decoration:none;cursor:pointer;transition:transform .16s,background .16s,box-shadow .16s}.boton:hover:not(:disabled){background:var(--primario-oscuro);box-shadow:0 7px 17px rgba(56,32,128,.16);transform:translateY(-1px)}.boton:disabled{background:#aab1c2;border-color:#aab1c2;cursor:not-allowed}.boton-secundario{border-color:#dcd5f6;background:#fff;color:var(--primario)}.boton-secundario:hover:not(:disabled){background:#f5f2ff;border-color:#d6cef4;color:var(--primario-oscuro)}.boton-exito{border-color:#117a51;background:#117a51}.boton-exito:hover:not(:disabled){background:#0d6542}
        .bottom-navigation{display:flex;justify-content:flex-start;gap:10px;flex-wrap:wrap;margin:24px 0 8px;padding-top:2px}.bottom-navigation a{text-decoration:none}.sin-datos{padding:18px;border:1px dashed #d8ddec;border-radius:12px;background:#fafbfe;color:var(--suave);line-height:1.6}
        @media(max-width:1180px){.ficha{grid-template-columns:repeat(3,minmax(0,1fr))}}
        @media(max-width:820px){.sidebar{width:275px;transform:translateX(-105%);transition:transform .22s ease;border-radius:0 22px 22px 0}.sidebar-open .sidebar{transform:translateX(0)}.mobile-overlay{position:fixed;z-index:25;inset:0;display:block;width:100%;height:100%;padding:0;border:0;background:rgba(18,15,45,.42);opacity:0;pointer-events:none;transition:opacity .22s}.sidebar-open .mobile-overlay{opacity:1;pointer-events:auto}.main{margin-left:0;padding:0 18px 28px}.topbar{min-height:72px;gap:10px;margin-right:-18px;margin-left:-18px;margin-bottom:18px;padding:12px 18px}.menu-toggle{display:grid}.topbar-user .user-copy{display:none}.panel{padding:18px}.page-hero{flex-direction:column}.ficha{grid-template-columns:repeat(2,minmax(0,1fr))}.acciones{align-items:stretch}.acciones .boton,.acciones button{flex:1}}
        @media(max-width:560px){.main{padding-right:13px;padding-left:13px}.topbar{margin-right:-13px;margin-left:-13px;padding-right:13px;padding-left:13px}.panel{padding:16px}.ficha{grid-template-columns:1fr}.page-title{font-size:19px}.bottom-navigation{flex-direction:column}.bottom-navigation .boton{width:100%}.acciones{flex-direction:column}.acciones form,.acciones button,.acciones .boton{width:100%}}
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
                <div><h1 class="page-title">Revisión de informes</h1><span class="page-kicker">Sistema de Informes Ministeriales · Informe 1</span></div>
            </div>
            <div class="topbar-user"><div class="avatar" aria-hidden="true"><?= $escapar($inicialesUsuarioVista) ?></div><div class="user-copy"><span class="user-mini-name"><?= $escapar($nombreUsuarioVista) ?></span><span class="user-mini-role"><?= $escapar($rolUsuarioVista) ?></span></div></div>
        </header>

        <div class="content">
            <div class="page-hero">
                <div>
                    <h2>Revisión del informe de <?= $escapar($fuente['autor']) ?></h2>
                    <p>Estado: <?= $escapar($fuente['nombre_estado']) ?> · Revisa, corrige y valida los indicadores enviados.</p>
                </div>
            </div>

            <?php if ($mensaje !== null): ?>
                <div class="mensaje <?= $escapar($claseMensaje) ?>" role="status"><?= $escapar($mensaje) ?></div>
            <?php endif; ?>

            <?php if ($motivoBloqueo !== null): ?>
                <div class="bloqueo" role="status"><div><strong>Modo de solo lectura</strong><?= $escapar($motivoBloqueo) ?></div></div>
            <?php endif; ?>

            <?php if (!empty($consolidadoEnBorrador) && $motivoBloqueo === null): ?>
                <div class="mensaje info" role="status">
                    <strong>Atención:</strong> este informe ya está incluido en tu consolidado en borrador.
                    Si reabres o cambias esta revisión, tendrás que volver a marcarla como revisada y volver
                    a generar el consolidado desde Gestión de informes antes de poder enviarlo.
                </div>
            <?php endif; ?>

            <section class="panel">
                <h2>Datos del informe de origen</h2>
                <p class="descripcion">Información de identificación del informe enviado por el subcoordinador.</p>
                <div class="ficha">
                    <div class="ficha-item"><span>Subcoordinador</span><strong><?= $escapar($fuente['autor']) ?></strong></div>
                    <div class="ficha-item"><span>Estado</span><strong><?= $escapar($fuente['nombre_estado']) ?></strong></div>
                    <div class="ficha-item"><span>Enviado el</span><strong><?= $escapar($fuente['fecha_envio'] ?? '—') ?></strong></div>
                    <div class="ficha-item"><span>Estado de revisión</span><strong><span class="estado <?= $escapar($claveEstadoRevision) ?>"><?= $escapar($etiquetaEstado) ?></span></strong></div>
                    <div class="ficha-item"><span>Indicadores con cambios</span><strong><?= (int) $totalModificados ?></strong></div>
                </div>

                <?php if ($puedeIniciar): ?>
                    <div class="instrucciones">
                        Todavía no iniciaste la revisión de este informe. Al iniciarla, los valores del subcoordinador
                        quedarán como punto de partida y podrás corregirlos indicando el motivo de cada cambio.
                    </div>
                    <form method="post" action="/informes/revision-informe-1/iniciar">
                        <?= \csrfField() ?>
                        <input type="hidden" name="id_informe_origen" value="<?= $idOrigen ?>">
                        <button type="submit" class="boton">Iniciar revisión</button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="panel">
                <h2>Indicadores del informe</h2>
                <p class="descripcion">
                    Las columnas «Original» muestran los valores que envió el subcoordinador y no se pueden modificar.
                    En las columnas «Revisado» puedes ajustar los datos cuando la revisión esté habilitada.
                    Cada modificación requiere indicar su motivo.
                </p>
                <div class="legend"><span class="legend-mark" aria-hidden="true"></span><strong>Valor modificado:</strong> los campos resaltados en dorado son diferentes del valor original enviado.</div>

                <?php $editable = (bool) $puedeEditar; ?>
                <form method="post" action="/informes/revision-informe-1/guardar" id="form-revision">
                    <?= \csrfField() ?>
                    <input type="hidden" name="id_informe_origen" value="<?= $idOrigen ?>">

                    <div class="tabla-contenedor">
                        <table>
                            <thead>
                            <tr>
                                <th class="columna-numero">N.º</th>
                                <th class="columna-indicador">Indicador</th>
                                <th class="columna-valor">Valor 1 · Original</th>
                                <th class="columna-valor">Valor 2 · Original</th>
                                <th class="columna-valor">Valor 1 · Revisado</th>
                                <th class="columna-valor">Valor 2 · Revisado</th>
                                <th>Motivo del cambio</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($detalles as $d): ?>
                                <?php
                                $id = (int) $d['id_indicador'];
                                $orden = (int) $d['orden'];
                                $etiquetaValor1 = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                                $etiquetaValor2 = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                                $capellanCambio = $normalizarValorComparacion($d['capellan_original'])
                                    !== $normalizarValorComparacion($d['capellan_revisado']);
                                $voluntarioCambio = $normalizarValorComparacion($d['voluntario_original'])
                                    !== $normalizarValorComparacion($d['voluntario_revisado']);
                                $filaCambiada = $capellanCambio || $voluntarioCambio;
                                ?>
                                <tr class="fila-indicador <?= $filaCambiada ? 'cambiado' : '' ?>">
                                    <td class="columna-numero"><?= $orden ?></td>
                                    <td>
                                        <strong><?= $escapar($d['nombre']) ?></strong>
                                        <?php if ($filaCambiada): ?><span class="etiqueta-cambio">Indicador modificado</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="etiqueta-campo"><?= $escapar($etiquetaValor1) ?></span>
                                        <span class="valor-original"><?= $escapar($d['capellan_original']) ?></span>
                                    </td>
                                    <td>
                                        <span class="etiqueta-campo"><?= $escapar($etiquetaValor2) ?></span>
                                        <span class="valor-original"><?= $escapar($d['voluntario_original']) ?></span>
                                    </td>
                                    <td class="<?= $capellanCambio ? 'celda-modificada' : '' ?>">
                                        <label class="etiqueta-campo" for="valor1_<?= $id ?>"><?= $escapar($etiquetaValor1) ?> · Revisado</label>
                                        <div class="campo-revisado-wrap">
                                            <input id="valor1_<?= $id ?>" class="campo-numero <?= $capellanCambio ? 'valor-modificado' : '' ?>" type="number" name="valores[<?= $id ?>][capellan]"
                                                   value="<?= $escapar($d['capellan_revisado']) ?>"
                                                   data-original="<?= $escapar($d['capellan_original']) ?>"
                                                   min="0" max="9999999999999.99" step="0.01" inputmode="decimal" required
                                                   aria-label="<?= $escapar($etiquetaValor1) ?> revisado, indicador <?= $orden ?>"
                                                   <?= $editable ? '' : 'disabled' ?>>
                                            <span class="etiqueta-cambio js-etiqueta-modificado" <?= $capellanCambio ? '' : 'hidden' ?>>Valor modificado</span>
                                        </div>
                                    </td>
                                    <td class="<?= $voluntarioCambio ? 'celda-modificada' : '' ?>">
                                        <label class="etiqueta-campo" for="valor2_<?= $id ?>"><?= $escapar($etiquetaValor2) ?> · Revisado</label>
                                        <div class="campo-revisado-wrap">
                                            <input id="valor2_<?= $id ?>" class="campo-numero <?= $voluntarioCambio ? 'valor-modificado' : '' ?>" type="number" name="valores[<?= $id ?>][voluntario]"
                                                   value="<?= $escapar($d['voluntario_revisado']) ?>"
                                                   data-original="<?= $escapar($d['voluntario_original']) ?>"
                                                   min="0" max="9999999999999.99" step="0.01" inputmode="decimal" required
                                                   aria-label="<?= $escapar($etiquetaValor2) ?> revisado, indicador <?= $orden ?>"
                                                   <?= $editable ? '' : 'disabled' ?>>
                                            <span class="etiqueta-cambio js-etiqueta-modificado" <?= $voluntarioCambio ? '' : 'hidden' ?>>Valor modificado</span>
                                        </div>
                                    </td>
                                    <td>
                                        <input class="campo-numero campo-motivo" type="text" name="motivos[<?= $id ?>]" maxlength="500"
                                               value="<?= $escapar($d['motivo']) ?>"
                                               placeholder="Obligatorio si cambias el valor"
                                               aria-label="Motivo del cambio, indicador <?= $orden ?>"
                                               <?= $editable ? '' : 'disabled' ?>>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($editable): ?>
                        <div class="acciones">
                            <button type="submit" class="boton">Guardar cambios</button>
                            <span class="descripcion">Guarda tus cambios antes de marcar el informe como revisado.</span>
                        </div>
                    <?php endif; ?>
                </form>

                <?php if ($puedeMarcarRevisado || $puedeReabrir): ?>
                    <div class="acciones">
                        <?php if ($puedeMarcarRevisado): ?>
                            <form method="post" action="/informes/revision-informe-1/marcar-revisado" class="form-secundario">
                                <?= \csrfField() ?>
                                <input type="hidden" name="id_informe_origen" value="<?= $idOrigen ?>">
                                <button type="submit" class="boton boton-exito">Marcar como revisado</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($puedeReabrir): ?>
                            <form method="post" action="/informes/revision-informe-1/reabrir" class="form-secundario">
                                <?= \csrfField() ?>
                                <input type="hidden" name="id_informe_origen" value="<?= $idOrigen ?>">
                                <button type="submit" class="boton boton-secundario">Reabrir revisión</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <div class="bottom-navigation">
                <a class="boton boton-secundario" href="<?= $escapar($urlLista) ?>">← Volver a la lista de subcoordinadores</a>
                <a class="boton boton-secundario" href="/dashboard">Panel principal</a>
            </div>
        </div>
    </main>
</div>

<script>
(function () {
    var formulario = document.getElementById('form-revision');
    var menuToggle = document.getElementById('menuToggle');
    var mobileOverlay = document.getElementById('mobileOverlay');

    function cerrarMenu() {
        document.body.classList.remove('sidebar-open');
        if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
    }
    if (menuToggle) {
        menuToggle.addEventListener('click', function () {
            var abierto = document.body.classList.toggle('sidebar-open');
            menuToggle.setAttribute('aria-expanded', abierto ? 'true' : 'false');
        });
    }
    if (mobileOverlay) mobileOverlay.addEventListener('click', cerrarMenu);
    window.addEventListener('resize', function () {
        if (window.innerWidth > 820) cerrarMenu();
    });

    if (!formulario) return;

    var sinGuardar = false;

    function normalizarNumero(valor) {
        var texto = String(valor == null ? '' : valor).trim().replace(',', '.');
        if (texto === '') return '';
        var numero = Number(texto);
        return Number.isFinite(numero) ? numero.toFixed(2) : texto;
    }

    function actualizarFila(fila) {
        var cambiado = false;
        fila.querySelectorAll('input[type="number"][data-original]').forEach(function (campo) {
            var esModificado = normalizarNumero(campo.value) !== normalizarNumero(campo.getAttribute('data-original'));
            cambiado = cambiado || esModificado;
            campo.classList.toggle('valor-modificado', esModificado);
            var celda = campo.closest('td');
            if (celda) celda.classList.toggle('celda-modificada', esModificado);
            var etiqueta = campo.parentElement ? campo.parentElement.querySelector('.js-etiqueta-modificado') : null;
            if (etiqueta) etiqueta.hidden = !esModificado;
        });

        fila.classList.toggle('cambiado', cambiado);
        var motivo = fila.querySelector('input.campo-motivo');
        if (motivo && !motivo.disabled) motivo.required = cambiado;
        var etiquetaFila = fila.querySelector('td:nth-child(2) .etiqueta-cambio');
        if (etiquetaFila) etiquetaFila.hidden = !cambiado;
    }

    formulario.querySelectorAll('tr.fila-indicador').forEach(actualizarFila);

    formulario.addEventListener('input', function (evento) {
        if (evento.target.matches('input[type="number"], input[type="text"]')) sinGuardar = true;
        var fila = evento.target.closest('tr.fila-indicador');
        if (fila) actualizarFila(fila);
    });

    formulario.addEventListener('submit', function () { sinGuardar = false; });

    document.querySelectorAll('form.form-secundario').forEach(function (otro) {
        otro.addEventListener('submit', function (evento) {
            if (sinGuardar && !confirm('Tienes cambios sin guardar que se perderán. ¿Quieres continuar de todos modos?')) {
                evento.preventDefault();
            }
        });
    });
})();
</script>
</body>
</html>
